<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 OTP Share contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\OtpShare\Service;

use OCA\OtpShare\Db\AuditLog;
use OCA\OtpShare\Db\AuditLogMapper;

/**
 * Tamper-evident audit trail (OTP Share 1.4.0).
 *
 * ISO/IEC 27001:2022 A.8.15 (logging), A.8.16 (monitoring
 * activities) and A.5.33 (protection of records) are design
 * references only; no certification or conformity is claimed.
 *
 * Each new entry stores prev_hash (the previous entry's row_hash
 * for the same link, '' for the first hashed entry) and
 * row_hash = sha256(prev_hash . '|' . canonical-fields), so
 * editing, deleting or reordering hashed entries breaks
 * verifyChain(). Pre-1.4.0 rows have no hash and are reported
 * as legacy; they cannot be verified retroactively.
 */
class AuditService {
	/** Actions counted as a recipient "view" of the share. */
	private const VIEW_ACTIONS = ['view', 'link_viewed', 'code_requested'];
	private const VERIFIED_ACTIONS = ['verified', 'code_verified'];

	public function __construct(
		private AuditLogMapper $auditMapper,
	) {
	}

	public function record(int $linkId, ?string $actorType, ?string $userId, ?string $email, string $action, ?string $result = null, ?string $ip = null, ?string $userAgent = null, ?string $filePath = null, ?string $detail = null, ?int $now = null): AuditLog {
		$createdAt = $now ?? time();
		$actorType = self::clip($actorType, 64);
		$userId = self::clip($userId, 64);
		$email = self::clip($email, 255) ?? '';
		$action = self::clip($action, 64) ?? '';
		$result = self::clip($result, 32);
		$ip = self::clip($ip, 64) ?? '';
		$userAgent = self::clip($userAgent, 255);
		$filePath = self::clip($filePath, 1024);
		$detail = self::clip($detail, 1024);
		$latest = $this->auditMapper->latestByLink($linkId);
		$prevHash = $latest?->getRowHash() ?? '';
		$rowHash = self::hash($prevHash, $linkId, $actorType, $userId, $email, $action, $result, $ip, $userAgent, $filePath, $detail, $createdAt);
		return $this->auditMapper->log($linkId, $email, $action, $ip, $createdAt, $actorType, $userId, $userAgent, $filePath, $result, $detail, $prevHash, $rowHash);
	}

	/**
	 * @return array{ok: bool, entries: int, hashed: int, legacy: int, brokenAt: int|null}
	 */
	public function verifyChain(int $linkId): array {
		$entries = $this->chronological($linkId);
		$legacy = 0;
		$hashed = 0;
		$expectedPrev = null;
		foreach ($entries as $entry) {
			$rowHash = $entry->getRowHash();
			if ($rowHash === null || $rowHash === '') {
				$legacy++;
				continue;
			}
			$hashed++;
			$prevHash = $entry->getPrevHash() ?? '';
			// First hashed entry anchors the chain (its prev may point
			// at a legacy era); every later entry must link exactly.
			if ($expectedPrev !== null && !hash_equals($expectedPrev, $prevHash)) {
				return ['ok' => false, 'entries' => count($entries), 'hashed' => $hashed, 'legacy' => $legacy, 'brokenAt' => $entry->getId()];
			}
			$recomputed = self::hash($prevHash, $entry->getLinkId(), $entry->getActorType(), $entry->getUserId(), $entry->getEmail(), $entry->getAction(), $entry->getResult(), $entry->getIp(), $entry->getUserAgent(), $entry->getFilePath(), $entry->getDetail(), $entry->getCreatedAt());
			if (!hash_equals($recomputed, $rowHash)) {
				return ['ok' => false, 'entries' => count($entries), 'hashed' => $hashed, 'legacy' => $legacy, 'brokenAt' => $entry->getId()];
			}
			$expectedPrev = $rowHash;
		}
		return ['ok' => true, 'entries' => count($entries), 'hashed' => $hashed, 'legacy' => $legacy, 'brokenAt' => null];
	}

	/**
	 * Aggregates for the owner audit view. People are keyed by
	 * recipient email (falling back to user id); owner/system
	 * entries without either are counted in totals/byDay only.
	 *
	 * @return array<string, mixed>
	 */
	public function summary(int $linkId): array {
		$entries = $this->chronological($linkId);
		$views = 0;
		$downloads = 0;
		$zipDownloads = 0;
		$people = [];
		$verifiedPeople = [];
		$byPerson = [];
		$byDay = [];
		foreach ($entries as $entry) {
			$action = $entry->getAction();
			$isView = in_array($action, self::VIEW_ACTIONS, true);
			$isDownload = $action === 'download';
			$isZip = $action === 'download_zip';
			$views += $isView ? 1 : 0;
			$downloads += $isDownload ? 1 : 0;
			$zipDownloads += $isZip ? 1 : 0;
			$person = $entry->getEmail() !== '' ? $entry->getEmail() : ($entry->getUserId() ?? '');
			if ($person !== '') {
				$people[$person] = true;
				if (in_array($action, self::VERIFIED_ACTIONS, true)) {
					$verifiedPeople[$person] = true;
				}
				if (!isset($byPerson[$person])) {
					$byPerson[$person] = ['person' => $person, 'email' => $entry->getEmail(), 'userId' => $entry->getUserId(), 'firstSeen' => $entry->getCreatedAt(), 'lastSeen' => $entry->getCreatedAt(), 'views' => 0, 'downloads' => 0, 'zipDownloads' => 0, 'verified' => false, 'lastIp' => $entry->getIp()];
				}
				$byPerson[$person]['lastSeen'] = $entry->getCreatedAt();
				$byPerson[$person]['views'] += $isView ? 1 : 0;
				$byPerson[$person]['downloads'] += $isDownload ? 1 : 0;
				$byPerson[$person]['zipDownloads'] += $isZip ? 1 : 0;
				$byPerson[$person]['verified'] = $byPerson[$person]['verified'] || in_array($action, self::VERIFIED_ACTIONS, true);
				if ($entry->getIp() !== '') {
					$byPerson[$person]['lastIp'] = $entry->getIp();
				}
			}
			$day = gmdate('Y-m-d', $entry->getCreatedAt());
			if (!isset($byDay[$day])) {
				$byDay[$day] = ['date' => $day, 'total' => 0, 'views' => 0, 'downloads' => 0, 'zipDownloads' => 0, 'people' => [], 'byAction' => []];
			}
			$byDay[$day]['total']++;
			$byDay[$day]['views'] += $isView ? 1 : 0;
			$byDay[$day]['downloads'] += $isDownload ? 1 : 0;
			$byDay[$day]['zipDownloads'] += $isZip ? 1 : 0;
			$byDay[$day]['byAction'][$action] = ($byDay[$day]['byAction'][$action] ?? 0) + 1;
			if ($person !== '') {
				$byDay[$day]['people'][$person] = true;
			}
		}
		foreach ($byDay as $day => $row) {
			$byDay[$day]['uniquePeople'] = count($row['people']);
			unset($byDay[$day]['people']);
		}
		return [
			'linkId' => $linkId,
			'entries' => count($entries),
			'views' => $views,
			'uniquePeople' => count($people),
			'downloads' => $downloads,
			'zipDownloads' => $zipDownloads,
			'verifiedPeople' => count($verifiedPeople),
			'firstSeen' => $entries === [] ? null : $entries[0]->getCreatedAt(),
			'lastSeen' => $entries === [] ? null : $entries[count($entries) - 1]->getCreatedAt(),
			'byPerson' => array_values($byPerson),
			'byDay' => array_values($byDay),
		];
	}

	/**
	 * @return AuditLog[] oldest first
	 */
	private function chronological(int $linkId): array {
		return array_reverse($this->auditMapper->findByLink($linkId, 100000));
	}

	private static function hash(string $prevHash, int $linkId, ?string $actorType, ?string $userId, string $email, string $action, ?string $result, string $ip, ?string $userAgent, ?string $filePath, ?string $detail, int $createdAt): string {
		$canonical = json_encode([$linkId, $actorType, $userId, $email, $action, $result, $ip, $userAgent, $filePath, $detail, $createdAt], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		return hash('sha256', $prevHash . '|' . ($canonical === false ? '' : $canonical));
	}

	private static function clip(?string $value, int $length): ?string {
		if ($value === null) {
			return null;
		}
		return mb_strlen($value) > $length ? mb_substr($value, 0, $length) : $value;
	}
}
