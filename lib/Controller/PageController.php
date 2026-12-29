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
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Management page: the current user's OTP links, their status, audit
 * history and revoke buttons. Server-rendered; revoke uses the existing
 * DELETE /api/links/{id} endpoint.
 */
class PageController extends Controller {
	public function __construct(
		IRequest $request,
		private OtpShareLinkMapper $linkMapper,
		private AuditLogMapper $auditMapper,
		private IUserSession $userSession,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(): TemplateResponse {
		$user = $this->userSession->getUser();
		$links = [];
		if ($user !== null) {
			$now = time();
			foreach ($this->linkMapper->findByOwner($user->getUID()) as $link) {
				$status = 'active';
				if ($link->getRevoked()) {
					$status = 'revoked';
				} elseif ($link->getExpiresAt() !== null && $link->getExpiresAt() <= $now) {
					$status = 'expired';
				}
				$audit = [];
				foreach ($this->auditMapper->findByLink($link->getId()) as $entry) {
					$audit[] = [
						'action' => $entry->getAction(),
						'email' => $entry->getEmail(),
						'createdAt' => $entry->getCreatedAt(),
					];
				}
				$links[] = [
					'id' => $link->getId(),
					'fileName' => $link->getFileName(),
					'isFolder' => $link->getIsFolder(),
					'status' => $status,
					'expiresAt' => $link->getExpiresAt(),
					'downloadCount' => $link->getDownloadCount(),
					'createdAt' => $link->getCreatedAt(),
					'audit' => $audit,
				];
			}
		}
		return new TemplateResponse(Application::APP_ID, 'manage', ['links' => $links]);
	}
}
