<?php
declare(strict_types=1);

namespace OCA\OtpShare\Service;

use InvalidArgumentException;

/** Custom OTP email message (1.7.0). Admin template otp_email_message; a per-link message overrides it. */
final class MessageTemplate {
	public const MAX_LENGTH = 1000;
	public const PLACEHOLDERS = ['{file}', '{sender}', '{expiry}', '{recipients}'];

	public static function normalize(?string $message): ?string {
		$message = trim((string)$message);
		if ($message === '') { return null; }
		if (mb_strlen($message) > self::MAX_LENGTH) { throw new InvalidArgumentException('Message must be at most 1000 characters.', 400); }
		return $message;
	}

	/** $vars keys: file, sender, expiry, recipients (recipients must already be masked). */
	public static function render(?string $template, array $vars): ?string {
		$template = trim((string)$template);
		if ($template === '') { return null; }
		return strtr($template, [
			'{file}' => (string)($vars['file'] ?? ''),
			'{sender}' => (string)($vars['sender'] ?? ''),
			'{expiry}' => (string)($vars['expiry'] ?? ''),
			'{recipients}' => (string)($vars['recipients'] ?? ''),
		]);
	}
}
