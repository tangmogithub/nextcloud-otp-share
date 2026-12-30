<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 OTP Share contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\OtpShare\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<AuditLog>
 */
class AuditLogMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'otp_share_audit', AuditLog::class);
	}

	/**
	 * Insert one audit entry. The 1.4.0 fields are optional so legacy
	 * callers keep working; AuditService::record() fills them all and
	 * computes the hash chain. Values are truncated to column length
	 * so an over-long user agent / path can never break the insert.
	 */
	public function log(int $linkId, string $email, string $action, string $ip, int $now, ?string $actorType = null, ?string $userId = null, ?string $userAgent = null, ?string $filePath = null, ?string $result = null, ?string $detail = null, ?string $prevHash = null, ?string $rowHash = null): AuditLog {
		$entry = new AuditLog();
		$entry->setLinkId($linkId);
		$entry->setEmail(self::clip($email, 255) ?? '');
		$entry->setAction(self::clip($action, 64) ?? '');
		$entry->setIp(self::clip($ip, 64) ?? '');
		$entry->setCreatedAt($now);
		$entry->setActorType(self::clip($actorType, 64));
		$entry->setUserId(self::clip($userId, 64));
		$entry->setUserAgent(self::clip($userAgent, 255));
		$entry->setFilePath(self::clip($filePath, 1024));
		$entry->setResult(self::clip($result, 32));
		$entry->setDetail(self::clip($detail, 1024));
		$entry->setPrevHash(self::clip($prevHash, 64));
		$entry->setRowHash(self::clip($rowHash, 64));
		/** @var AuditLog $inserted */
		$inserted = $this->insert($entry);
		return $inserted;
	}

	/**
	 * All entries for a link, newest first (id breaks same-second ties).
	 *
	 * @return AuditLog[]
	 */
	public function findByLink(int $linkId, int $limit = 500): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('link_id', $qb->createNamedParameter($linkId, IQueryBuilder::PARAM_INT)))
			->orderBy('created_at', 'DESC')
			->addOrderBy('id', 'DESC')
			->setMaxResults(max(1, $limit));
		return $this->findEntities($qb);
	}

	/** Most recent entry for a link (hash-chain head), or null. */
	public function latestByLink(int $linkId): ?AuditLog {
		$entries = $this->findByLink($linkId, 1);
		return $entries[0] ?? null;
	}

	/** Timestamp of the most recent entry for a link, or null if none. */
	public function latestCreatedAt(int $linkId): ?int {
		$latest = $this->latestByLink($linkId);
		return $latest === null ? null : $latest->getCreatedAt();
	}

	public function deleteByLinkId(int $linkId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('link_id', $qb->createNamedParameter($linkId, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}

	/** Retention (A.5.33): drop entries created before $cutoff. Returns rows deleted. */
	public function deleteOlderThan(int $cutoff): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->lt('created_at', $qb->createNamedParameter($cutoff, IQueryBuilder::PARAM_INT)));
		return $qb->executeStatement();
	}

	private static function clip(?string $value, int $length): ?string {
		if ($value === null) {
			return null;
		}
		return mb_strlen($value) > $length ? mb_substr($value, 0, $length) : $value;
	}
}
