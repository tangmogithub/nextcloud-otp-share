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
	public const DEFAULT_PUBLIC_HEADING = 'This file is shared with email verification';
	public const DEFAULT_PUBLIC_INTRO = 'Enter your email address and we will send you a one-time code to open the file. Only email addresses at these domains can receive a code: {domains}';
	public const DEFAULT_PUBLIC_HELP = 'The code is short-lived. No account is needed. If you do not receive it, check your spam folder or use a different email address.';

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

	public function getPublicHeading(): string {
		return $this->customText('public_heading', self::DEFAULT_PUBLIC_HEADING);
	}

	public function getPublicIntro(): string {
		return $this->customText('public_intro', self::DEFAULT_PUBLIC_INTRO);
	}

	public function getPublicHelp(): string {
		return $this->customText('public_help', self::DEFAULT_PUBLIC_HELP);
	}

	private function customText(string $key, string $default): string {
		$value = trim($this->appConfig->getValueString(Application::APP_ID, $key, ''));
		$text = $value === '' ? $default : $value;
		return str_replace('{domains}', implode(', ', $this->getAllowedDomains()), $text);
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
