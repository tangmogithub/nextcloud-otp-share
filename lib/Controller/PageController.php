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
use OCA\OtpShare\Service\DomainValidator;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCA\OtpShare\Service\TimezoneService;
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
		private AuditService $auditService,
		private IUserSession $userSession,
		private TimezoneService $timezone,
			private ConfigService $config,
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
				$links[] = [
					'id' => $link->getId(),
					'fileName' => $link->getFileName(),
					'isFolder' => $link->getIsFolder(),
					'status' => $status,
					'expiresAt' => $link->getExpiresAt(),
					'recipients' => $link->getRecipients(),
					'recipientsHint' => DomainValidator::maskedRecipientsHint($link->getRecipients()),
					'allowedDomains' => $this->config->getAllowedDomains(),
					'downloadCount' => $link->getDownloadCount(),
					'createdAt' => $link->getCreatedAt(),
					'audit' => $audit,
					'summary' => $this->auditService->summary($link->getId()),
					'integrity' => $this->auditService->verifyChain($link->getId()),
				];
			}
		}
		return new TemplateResponse(Application::APP_ID, 'manage', [
			'links' => $links,
			'allowedDomains' => $this->config->getAllowedDomains(),
			'timezone' => $this->timezone->userTimezoneName(),
            'formatTime' => fn (int $ts): string => $this->timezone->formatForUser($ts),
		]);
	}
}
