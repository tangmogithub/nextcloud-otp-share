<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 OTP Share contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\OtpShare\Service;

use OCA\OtpShare\AppInfo\Application;
use OCP\IConfig;

/**
 * Typed access to the admin settings (declarative settings write to
 * app config). Values are clamped so a bad stored value can never
 * weaken the security limits below their documented minimums.
 */
class ConfigService {
	/** Audit retention (1.4.0): default 365 days, never below 90. */
	public const DEFAULT_AUDIT_RETENTION_DAYS = 365;
	public const MIN_AUDIT_RETENTION_DAYS = 90;

	public function __construct(
		private IConfig $config,
	) {
	}

	/** @return string[] */
	public function getAllowedDomains(): array {
		$raw = $this->getString('allowed_domains', '');
		$parts = preg_split('/[\s,;]+/', $raw) ?: [];
		$domains = [];
		foreach ($parts as $part) {
			$part = strtolower(trim($part));
			$part = ltrim($part, '@');
			if ($part !== '') {
				$domains[] = $part;
			}
		}
		return array_values(array_unique($domains));
	}

	public function getCodeLifetimeMinutes(): int {
		return $this->getInt('code_lifetime_minutes', 10, 1, 60);
	}

	public function getMaxVerifyAttempts(): int {
		return $this->getInt('max_verify_attempts', 5, 1, 20);
	}

	public function getResendCooldownSeconds(): int {
		return $this->getInt('resend_cooldown_seconds', 60, 0, 3600);
	}

	public function getMaxCodesPerEmailPerHour(): int {
		return $this->getInt('max_codes_per_email_per_hour', 5, 1, 100);
	}

	public function getMaxCodesPerIpPerHour(): int {
		return $this->getInt('max_codes_per_ip_per_hour', 20, 1, 500);
	}

	public function getDefaultLinkExpiryDays(): int {
		return $this->getInt('default_link_expiry_days', 30, 1, 365);
	}

	public function getSessionLifetimeHours(): int {
		return $this->getInt('session_lifetime_hours', 24, 1, 720);
	}

	/**
	 * How long audit entries (and ended links) are kept, in days.
	 * ISO/IEC 27001:2022 A.5.33 design reference; the 90-day floor
	 * stops the trail being configured away to near-zero.
	 */
	public function getAuditRetentionDays(): int {
		return $this->getInt('audit_retention_days', self::DEFAULT_AUDIT_RETENTION_DAYS, self::MIN_AUDIT_RETENTION_DAYS, 3650);
	}

	public function getPublicHeading(): string {
		return $this->getString('public_heading', 'This file is shared with email verification');
	}

	public function getPublicIntro(): string {
		return $this->getString('public_intro', 'Enter your email address and we will send you a one-time code to open the file. Only email addresses allowed by the sender can receive a code.');
	}

	public function getPublicHelp(): string {
		return $this->getString('public_help', 'The code is short-lived. No account is needed. If you do not receive it, check your spam folder or request a new code.');
	}

	private function getString(string $key, string $default): string {
		$value = trim($this->config->getAppValue(Application::APP_ID, $key, $default));
		return $value === '' ? $default : $value;
	}

	private function getInt(string $key, int $default, int $min, int $max): int {
		$value = (int)$this->config->getAppValue(Application::APP_ID, $key, (string)$default);
		return max($min, min($max, $value));
	}
}
