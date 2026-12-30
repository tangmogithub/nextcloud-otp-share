<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 OTP Share contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\OtpShare\Settings;

use OCA\OtpShare\Service\ConfigService;
use OCP\Settings\DeclarativeSettingsTypes;
use OCP\Settings\IDeclarativeSettingsForm;

/**
 * Declarative admin settings, shown under Administration settings > Sharing.
 * Values are stored in appconfig under the field ids below.
 */
class AdminSettings implements IDeclarativeSettingsForm {
	#[\Override]
	public function getSchema(): array {
		return [
			'id' => 'otp_share_admin_settings',
			'priority' => 60,
			'section_type' => DeclarativeSettingsTypes::SECTION_TYPE_ADMIN,
			'section_id' => 'sharing',
			'storage_type' => DeclarativeSettingsTypes::STORAGE_TYPE_INTERNAL,
			'title' => 'OTP Share',
			'description' => 'Share links that require a one-time code sent to an email address at an allowed domain.',
			'fields' => [
				[
					'id' => 'allowed_domains',
					'title' => 'Default allowed email domains (policy)',
					'description' => 'Default for links without a per-link recipient restriction. If a link restricts recipients (email addresses or domains, max 50), only those can request a code and they replace these domains for that link. Comma or space separated, for example: example.org, example.com. Only recipients with an email address at one of these domains can request a code. Leave empty to disable code requests.',
					'type' => DeclarativeSettingsTypes::TEXT,
					'placeholder' => 'example.org',
					'default' => '',
				],
				[
					'id' => 'otp_email_message',
					'title' => 'Custom OTP email message (admin template)',
					'description' => 'Shown above the code in the OTP email and on the recipient page. A per-link message overrides this. Max 1000 characters. Placeholders: {file} {sender} {expiry} {recipients} (recipients are masked). Privacy warning: {file} reveals the file name before verification.',
					'type' => DeclarativeSettingsTypes::TEXT,
					'placeholder' => 'Hello, {sender} shared a file with you. It expires {expiry}.',
					'default' => '',
				],
				[
					'id' => 'watermark_enabled',
					'title' => 'Show recipient watermark on document preview',
					'description' => 'Overlay the recipient email, date and link id on the full-screen preview. This deters and helps trace leaks; it does not prevent copying.',
					'type' => DeclarativeSettingsTypes::CHECKBOX,
					'default' => true,
				],
				[
					'id' => 'watermark_text',
					'title' => 'Watermark text',
					'description' => 'Placeholders: {email} for the recipient email, {date} for the server date and time, and {link} for the link id.',
					'type' => DeclarativeSettingsTypes::TEXT,
					'default' => '{email} · {date} · link #{link}',
				],
				[
					'id' => 'public_heading',
					'title' => 'Public page heading',
					'description' => 'Shown on the public share page. Use {domains} for the allowed domains. Leave empty to use the default.',
					'type' => DeclarativeSettingsTypes::TEXT,
					'placeholder' => ConfigService::DEFAULT_PUBLIC_HEADING,
					'default' => ConfigService::DEFAULT_PUBLIC_HEADING,
				],
				[
					'id' => 'public_intro',
					'title' => 'Public page introduction',
					'description' => 'Shown on the public share page. Use {domains} for the allowed domains. Leave empty to use the default.',
					'type' => DeclarativeSettingsTypes::TEXT,
					'placeholder' => ConfigService::DEFAULT_PUBLIC_INTRO,
					'default' => ConfigService::DEFAULT_PUBLIC_INTRO,
				],
				[
					'id' => 'public_help',
					'title' => 'Public page help text',
					'description' => 'Shown on the public share page. Use {domains} for the allowed domains. Leave empty to use the default.',
					'type' => DeclarativeSettingsTypes::TEXT,
					'placeholder' => ConfigService::DEFAULT_PUBLIC_HELP,
					'default' => ConfigService::DEFAULT_PUBLIC_HELP,
				],
				[
					'id' => 'otp_length',
					'title' => 'Code length (digits)',
					'type' => DeclarativeSettingsTypes::NUMBER,
					'default' => 6,
				],
				[
					'id' => 'otp_expiry_minutes',
					'title' => 'Code expiry (minutes)',
					'type' => DeclarativeSettingsTypes::NUMBER,
					'default' => 10,
				],
				[
					'id' => 'otp_max_attempts',
					'title' => 'Maximum code attempts',
					'type' => DeclarativeSettingsTypes::NUMBER,
					'default' => 5,
				],
				[
					'id' => 'otp_resend_cooldown_seconds',
					'title' => 'Resend cooldown (seconds)',
					'type' => DeclarativeSettingsTypes::NUMBER,
					'default' => 60,
				],
				[
					'id' => 'session_duration_minutes',
					'title' => 'Verified session duration (minutes)',
					'type' => DeclarativeSettingsTypes::NUMBER,
					'default' => 60,
				],
				[
					'id' => 'audit_retention_days', 'title' => 'Audit log retention (days)', 'description' => 'How long audit entries are kept before cleanup. Minimum 90 days; values below 90 are treated as 90.', 'type' => DeclarativeSettingsTypes::NUMBER, 'default' => 365, 'min' => 90,], ['id' => 'default_link_expiry_days',
					'title' => 'Default link expiry (days, 0 = never)',
					'type' => DeclarativeSettingsTypes::NUMBER,
					'default' => 30,
				],
			],
		];
	}
}
