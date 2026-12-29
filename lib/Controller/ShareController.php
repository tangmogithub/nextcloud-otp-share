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
use OCA\OtpShare\Service\ShareService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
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
		private IUserSession $userSession,
		private IURLGenerator $urlGenerator,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	public function create(int $fileId, ?int $expiryDays = null): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'not authenticated'], Http::STATUS_UNAUTHORIZED);
		}
		try {
			$result = $this->shareService->createLink($user->getUID(), $fileId, $expiryDays);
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
		return new JSONResponse(['links' => $links]);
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
		$link->setRevoked(true);
		$this->linkMapper->update($link);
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
				'email' => $entry->getEmail(),
				'createdAt' => $entry->getCreatedAt(),
			];
		}
		return new JSONResponse(['entries' => $entries]);
	}
}
