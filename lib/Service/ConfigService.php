<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 OTP Share contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\OtpShare\Service;

use OCA\OtpShare\AppInfo\Application;
use OCP\IAppConfig;

/**
 * Reads admin settings stored by the declarative settings form in appconfig.
 * Values are clamped to safe ranges regardless of what was entered.
 */
class ConfigService {
	public function __construct(
		private IAppConfig $appConfig,
	) {
	}

	/**
	 * @return string[] normalised allowed domains; empty means nobody can
	 *                  request a code (safe default until configured)
	 */
	public function getAllowedDomains(): array {
		$raw = $this->appConfig->getValueString(Application::APP_ID, 'allowed_domains', '');
		return DomainValidator::parseDomainList($raw);
	}

	public function getOtpLength(): int {
		return $this->clampInt('otp_length', 6, 4, 10);
	}

	public function getOtpExpiryMinutes(): int {
		return $this->clampInt('otp_expiry_minutes', 10, 1, 60);
	}

	public function getMaxAttempts(): int {
		return $this->clampInt('otp_max_attempts', 5, 1, 20);
	}

	public function getResendCooldownSeconds(): int {
		return $this->clampInt('otp_resend_cooldown_seconds', 60, 0, 3600);
	}

	public function getSessionDurationMinutes(): int {
		return $this->clampInt('session_duration_minutes', 60, 5, 1440);
	}

	/** 0 = links do not expire by default. */
	public function getDefaultLinkExpiryDays(): int {
		return $this->clampInt('default_link_expiry_days', 30, 0, 3650);
	}

	private function clampInt(string $key, int $default, int $min, int $max): int {
		try {
			$value = $this->appConfig->getValueInt(Application::APP_ID, $key, $default);
		} catch (\Throwable) {
			// Value may have been stored as string by an older form version.
			$value = (int)$this->appConfig->getValueString(Application::APP_ID, $key, (string)$default);
		}
		return max($min, min($max, $value));
	}
}
