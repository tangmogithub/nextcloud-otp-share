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
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;

/**
 * Deletes expired codes and links, and audit entries older than one year.
 * Expiry is also enforced at request time, so a delayed cron run does not
 * extend access.
 */
class CleanupJob extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private OtpCodeMapper $codeMapper,
		private OtpShareLinkMapper $linkMapper,
		private AuditLogMapper $auditMapper,
	) {
		parent::__construct($time);
		$this->setInterval(3600);
		$this->setTimeSensitivity(IJob::TIME_INSENSITIVE);
		$this->setAllowParallelRuns(false);
	}

	#[\Override]
	protected function run($argument): void {
		$now = time();
		$this->codeMapper->deleteExpired($now);
		$this->linkMapper->deleteExpired($now);
		$this->auditMapper->deleteOlderThan($now - 365 * 86400);
	}
}
