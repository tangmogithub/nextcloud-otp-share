<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 OTP Share contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\OtpShare\Controller;

use OCA\OtpShare\AppInfo\Application;
use OCA\OtpShare\Db\AuditLogMapper;
use OCA\OtpShare\Db\OtpShareLinkMapper;
use OCA\OtpShare\Service\AuditService;
use OCA\OtpShare\Service\ConfigService;
use OCA\OtpShare\Service\ShareService;use OCA\OtpShare\Service\TimezoneService;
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
			private TimezoneService $timezone,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	public function create(int $fileId, ?int $expiryDays = null, ?string $expiryDate = null, ?string $recipients = null, ?string $message = null): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'not authenticated'], Http::STATUS_UNAUTHORIZED);
		}
		try {
			$result = $this->shareService->createLink(
				$user->getUID(),
				$fileId,
				$expiryDays,
				$expiryDate,
				$this->request->getRemoteAddress(),
				$this->request->getHeader('User-Agent'),
				$recipients,
				$message,
			);
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (NotFoundException) {
			return new JSONResponse(['error' => 'file not found'], Http::STATUS_NOT_FOUND);
		}
		$link = $result['link'];
		return new JSONResponse([
			'link' => $link,
			'url' => $this->urlGenerator->linkToRouteAbsolute('otp_share.public.show', ['token' => $result['token']]),
		], Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	public function index(int $fileId): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'not authenticated'], Http::STATUS_UNAUTHORIZED);
		}
		$links = $this->linkMapper->findByOwnerAndFile($user->getUID(), $fileId);
		return new JSONResponse(['links' => $links, 'allowedDomains' => $this->config->getAllowedDomains(), 'otpEmailMessage' => $this->config->getOtpEmailMessage()]);
	}

	#[NoAdminRequired]
	public function destroy(int $id): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'not authenticated'], Http::STATUS_UNAUTHORIZED);
		}
		try {
			$link = $this->linkMapper->findByIdAndOwner($id, $user->getUID());
		} catch (\OCP\AppFramework\Db\DoesNotExistException) {
			return new JSONResponse(['error' => 'link not found'], Http::STATUS_NOT_FOUND);
		}
		$this->shareService->revokeLink($user->getUID(), $link->getId(),
			$this->request->getRemoteAddress(),
			$this->request->getHeader('User-Agent'),
		);
		return new JSONResponse(['revoked' => true]);
	}

	#[NoAdminRequired]
	public function audit(int $id): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'not authenticated'], Http::STATUS_UNAUTHORIZED);
		}
		try {
			$link = $this->linkMapper->findByIdAndOwner($id, $user->getUID());
		} catch (\OCP\AppFramework\Db\DoesNotExistException) {
			return new JSONResponse(['error' => 'link not found'], Http::STATUS_NOT_FOUND);
		}
		$entries = [];
		foreach ($this->auditMapper->findByLink($link->getId()) as $entry) {
			$entries[] = [
				'action' => $entry->getAction(),
				'result' => $entry->getResult(),
				'actorType' => $entry->getActorType(),
				'userId' => $entry->getUserId(),
				'email' => $entry->getEmail(),
				'filePath' => $entry->getFilePath(),
				'ip' => $entry->getIp(),
				'userAgent' => $entry->getUserAgent(),
				'detail' => $entry->getDetail(),
				'createdAt' => $entry->getCreatedAt(),
			];
		}
		return new JSONResponse([
			'entries' => $entries,            'timezone' => $this->timezone->userTimezoneName(),
			'summary' => $this->auditService->summary($link->getId()),
			'integrity' => $this->auditService->verifyChain($link->getId()),
		]);
	}

	#[NoAdminRequired]
	public function exportCsv(int $id): DataDownloadResponse|JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'not authenticated'], Http::STATUS_UNAUTHORIZED);
		}
		try {
			$link = $this->linkMapper->findByIdAndOwner($id, $user->getUID());
		} catch (\OCP\AppFramework\Db\DoesNotExistException) {
			return new JSONResponse(['error' => 'link not found'], Http::STATUS_NOT_FOUND);
		}
		// Log the export first so the exported file includes this event.
		$this->auditService->record(
			$link->getId(),
			actorType: 'owner', userId: $user->getUID(), email: '', action: 'audit_exported', result: 'success', ip: $this->request->getRemoteAddress(), userAgent: $this->request->getHeader('User-Agent'),
		);
		$entries = array_reverse($this->auditMapper->findByLink($link->getId(), 10000));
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
		$filename = 'otp-share-audit-' . $link->getId() . '-' . gmdate('Ymd-His') . '.csv';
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
}
