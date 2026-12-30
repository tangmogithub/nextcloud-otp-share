<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 OTP Share contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\OtpShare\Controller;

use OCA\OtpShare\AppInfo\Application;
use OCA\OtpShare\Db\AuditLogMapper;
use OCA\OtpShare\Db\OtpShareLink;
use OCA\OtpShare\Db\OtpShareLinkMapper;
use OCA\OtpShare\Service\AuditService;
use OCA\OtpShare\Service\ShareService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Files\NotFoundException;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\IURLGenerator;

/**
 * Management API for the Files sidebar. Authenticated users only, CSRF
 * protected by the AppFramework (the sidebar sends the request token).
 */
class ShareController extends Controller {
	public function __construct(
		IRequest $request,
		private ShareService $shareService,
		private OtpShareLinkMapper $linkMapper,
		private AuditLogMapper $auditMapper,
		private AuditService $auditService,
		private IUserSession $userSession,
		private IURLGenerator $urlGenerator,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * @param string[] $emails
	 */
	#[NoAdminRequired]
	public function create(int $fileId, array $emails, bool $allowDownload = true, ?int $expiryDays = null, ?string $expiryDate = null): JSONResponse {
		$uid = $this->userSession->getUser()?->getUID();
		if ($uid === null) {
			return new JSONResponse(['error' => 'not_authenticated'], Http::STATUS_UNAUTHORIZED);
		}
		try {
			$link = $this->shareService->createLink(
				$uid,
				$fileId,
				$emails,
				$allowDownload,
				$expiryDays,
				$expiryDate,
				$this->request->getRemoteAddress(),
				$this->request->getHeader('User-Agent'),
			);
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (NotFoundException) {
			return new JSONResponse(['error' => 'file_not_found'], Http::STATUS_NOT_FOUND);
		}
		return new JSONResponse([
			'id' => $link->getId(),
			'token' => $link->getToken(),
			'url' => $this->urlGenerator->linkToRouteAbsolute('otp_share.public.show', ['token' => $link->getToken()]),
			'expiresAt' => $link->getExpiresAt(),
		]);
	}

	#[NoAdminRequired]
	public function revoke(int $id): JSONResponse {
		$uid = $this->userSession->getUser()?->getUID();
		if ($uid === null) {
			return new JSONResponse(['error' => 'not_authenticated'], Http::STATUS_UNAUTHORIZED);
		}
		$link = $this->ownedLink($id, $uid);
		if ($link === null) {
			return new JSONResponse(['error' => 'not_found'], Http::STATUS_NOT_FOUND);
		}
		$this->shareService->revokeLink(
			$link,
			$uid,
			$this->request->getRemoteAddress(),
			$this->request->getHeader('User-Agent'),
		);
		return new JSONResponse(['revoked' => true]);
	}

	#[NoAdminRequired]
	public function audit(int $id): JSONResponse {
		$uid = $this->userSession->getUser()?->getUID();
		if ($uid === null) {
			return new JSONResponse(['error' => 'not_authenticated'], Http::STATUS_UNAUTHORIZED);
		}
		if ($this->ownedLink($id, $uid) === null) {
			return new JSONResponse(['error' => 'not_found'], Http::STATUS_NOT_FOUND);
		}
		return new JSONResponse([
			'entries' => $this->shareService->audit($id),
			'summary' => $this->auditService->summary($id),
			'integrity' => $this->auditService->verifyChain($id),
		]);
	}

	#[NoAdminRequired]
	public function exportCsv(int $id): DataDownloadResponse|JSONResponse {
		$uid = $this->userSession->getUser()?->getUID();
		if ($uid === null) {
			return new JSONResponse(['error' => 'not_authenticated'], Http::STATUS_UNAUTHORIZED);
		}
		if ($this->ownedLink($id, $uid) === null) {
			return new JSONResponse(['error' => 'not_found'], Http::STATUS_NOT_FOUND);
		}
		// Log the export first so the exported file includes this event.
		$this->auditService->record(
			$id,
			'audit_exported',
			$this->request->getRemoteAddress(),
			'',
			'owner',
			$uid,
			$this->request->getHeader('User-Agent'),
			null,
			'success',
		);
		$entries = array_reverse($this->auditMapper->findByLink($id, 10000));
		$stream = fopen('php://temp', 'r+');
		fputcsv($stream, ['time_utc', 'action', 'result', 'actor_type', 'user_id', 'email', 'file_path', 'ip', 'user_agent', 'detail', 'prev_hash', 'row_hash']);
		foreach ($entries as $entry) {
			fputcsv($stream, [
				gmdate('Y-m-d\TH:i:s\Z', $entry->getCreatedAt()),
				self::csvCell($entry->getAction()),
				self::csvCell($entry->getResult()),
				self::csvCell($entry->getActorType()),
				self::csvCell($entry->getUserId()),
				self::csvCell($entry->getEmail()),
				self::csvCell($entry->getFilePath()),
				self::csvCell($entry->getIp()),
				self::csvCell($entry->getUserAgent()),
				self::csvCell($entry->getDetail()),
				$entry->getPrevHash() ?? '',
				$entry->getRowHash() ?? '',
			]);
		}
		rewind($stream);
		$csv = stream_get_contents($stream);
		fclose($stream);
		$filename = 'otp-share-audit-' . $id . '-' . gmdate('Ymd-His') . '.csv';
		return new DataDownloadResponse($csv === false ? '' : $csv, $filename, 'text/csv; charset=utf-8');
	}

	private static function csvCell(?string $value): string {
		$value ??= '';
		// Neutralise spreadsheet formula injection in user-controlled fields.
		if ($value !== '' && str_contains('=+-@', $value[0])) {
			return "'" . $value;
		}
		return $value;
	}

	private function ownedLink(int $id, string $uid): ?OtpShareLink {
		try {
			$link = $this->linkMapper->find($id);
		} catch (\OCP\AppFramework\Db\DoesNotExistException) {
			return null;
		}
		return $link->getOwnerUid() === $uid ? $link : null;
	}
}
