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
	public const DEFAULT_PUBLIC_INTRO = 'Enter your email address and we will send you a one-time code to open the file. Only email addresses allowed by the sender can receive a code.';
	public const DEFAULT_PUBLIC_HELP = 'The code is short-lived. No account is needed. If you do not receive it, check your spam folder or request a new code.';
	/** Audit retention (1.4.0): default 365 days, never below 90. */
	public const DEFAULT_AUDIT_RETENTION_DAYS = 365;
	public const MIN_AUDIT_RETENTION_DAYS = 90;

	public function __construct(
		private IAppConfig $appConfig,
	) {
	}

	public function getAllowedDomains(): array {
		$raw = trim($this->appConfig->getValueString(Application::APP_ID, 'allowed_domains', '')); return DomainValidator::parseDomainList($raw);
	}

	/** Admin template (1.7.0); per-link message overrides it. Placeholders: {file} {sender} {expiry} {recipients}. */
	public function getOtpEmailMessage(): ?string {
		$raw = trim($this->appConfig->getValueString(Application::APP_ID, 'otp_email_message', ''));
		return $raw === '' ? null : mb_substr($raw, 0, MessageTemplate::MAX_LENGTH);
	}

	public function getOtpLength(): int {
		return $this->clampInt('otp_length', 6, 4, 10);
	}

	public function getOtpExpiryMinutes(): int {
		return $this->clampInt('otp_expiry_minutes', 10, 1, 120);
	}

	public function getMaxAttempts(): int {
		return $this->clampInt('otp_max_attempts', 5, 1, 20);
	}

	public function getResendCooldownSeconds(): int {
		return $this->clampInt('otp_resend_cooldown_seconds', 60, 0, 3600);
	}

	public function getMaxCodesPerHour(): int {
		return $this->clampInt('max_codes_per_hour', 5, 1, 100);
	}

	public function getMaxCodesPerIpPerHour(): int {
		return $this->clampInt('max_codes_per_ip_per_hour', 20, 1, 1000);
	}

	/** Days a new link lives by default; 0 = never expires. */
	public function getDefaultLinkExpiryDays(): int {
		return $this->clampInt('default_link_expiry_days', 30, 0, 3650);
	}

	public function getSessionDurationMinutes(): int {
		return $this->clampInt('session_duration_minutes', 60, 5, 10080);
	}

	/**
	 * How long audit entries (and ended links) are kept, in days.
	 * ISO/IEC 27001:2022 A.5.33 design reference; the 90-day floor
	 * stops the trail being configured away to near-zero.
	 */
	public function getAuditRetentionDays(): int {
		return $this->clampInt('audit_retention_days', self::DEFAULT_AUDIT_RETENTION_DAYS, self::MIN_AUDIT_RETENTION_DAYS, 3650);
	}

	public function getPublicHeading(): string {
		return $this->textOrDefault('public_heading', self::DEFAULT_PUBLIC_HEADING);
	}

	public function getPublicIntro(): string {
		return $this->textOrDefault('public_intro', self::DEFAULT_PUBLIC_INTRO);
	}

	public function getPublicHelp(): string {
		return $this->textOrDefault('public_help', self::DEFAULT_PUBLIC_HELP);
	}

	private function clampInt(string $key, int $default, int $min, int $max): int {
		$value = $this->appConfig->getValueInt(Application::APP_ID, $key, $default);
		return max($min, min($max, $value));
	}

	private function textOrDefault(string $key, string $default): string {
		$value = trim($this->appConfig->getValueString(Application::APP_ID, $key, ''));
		$text = $value === '' ? $default : $value; return str_replace('{domains}', implode(', ', $this->getAllowedDomains()), $text);
	}

	public function watermarkEnabled(): bool {
		$value = strtolower(trim($this->appConfig->getValueString(Application::APP_ID, 'watermark_enabled', '1')));
		return !in_array($value, ['0', 'false', 'no', 'off', ''], true);
	}

	public function watermarkText(): string {
		return $this->textOrDefault('watermark_text', '{email} · {date} · link #{link}');
	}
}
