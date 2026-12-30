<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 OTP Share contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\OtpShare\BackgroundJob;

use OCA\OtpShare\Db\AuditLogMapper;
use OCA\OtpShare\Db\OtpCodeMapper;
use OCA\OtpShare\Db\OtpShareLinkMapper;
use OCA\OtpShare\Service\ConfigService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;

/**
 * Deletes expired codes, and applies the audit retention policy
 * (1.4.0; ISO/IEC 27001:2022 A.5.33 design reference): audit
 * entries older than the configured retention (default 365 days,
 * minimum 90) are deleted, and an ended (expired or revoked) link
 * is deleted only when it ended before the retention cutoff AND
 * its latest audit entry is also older than the cutoff (or it has
 * none), so a recently-revoked old link keeps its trail.
 * Expiry is also enforced at request time, so a delayed cron run
 * does not extend access.
 */
class CleanupJob extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private OtpCodeMapper $codeMapper,
		private OtpShareLinkMapper $linkMapper,
		private AuditLogMapper $auditMapper,
		private ConfigService $config,
	) {
		parent::__construct($time);
		$this->setInterval(24 * 60 * 60);
		$this->setTimeSensitivity(IJob::TIME_SENSITIVE);
	}

	protected function run($argument): void {
		$now = time();
		$this->codeMapper->deleteExpired($now);
		$cutoff = $now - $this->config->getAuditRetentionDays() * 86400;
		// Decide ended-link deletion before pruning audit rows, so the
		// latest-entry check sees the full trail.
		foreach ($this->linkMapper->findEndedBefore($cutoff) as $link) {
			$latestAudit = $this->auditMapper->latestCreatedAt($link->getId());
			if ($latestAudit === null || $latestAudit < $cutoff) {
				$this->auditMapper->deleteByLinkId($link->getId());
				$this->linkMapper->deleteById($link->getId());
			}
		}
		$this->auditMapper->deleteOlderThan($cutoff);
	}
}
