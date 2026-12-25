<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 OTP Share contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\OtpShare\Settings;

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
					'title' => 'Allowed email domains',
					'description' => 'Comma or space separated, for example: example.org, example.com. Only recipients with an email address at one of these domains can request a code. Leave empty to disable code requests.',
					'type' => DeclarativeSettingsTypes::TEXT,
					'placeholder' => 'example.org',
					'default' => '',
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
					'id' => 'default_link_expiry_days',
					'title' => 'Default link expiry (days, 0 = never)',
					'type' => DeclarativeSettingsTypes::NUMBER,
					'default' => 30,
				],
			],
		];
	}
}
