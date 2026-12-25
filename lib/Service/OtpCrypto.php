<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 OTP Share contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\OtpShare\Service;

/**
 * Token and one-time-code cryptography. Pure PHP, no Nextcloud dependencies,
 * so it can be unit tested standalone.
 */
class OtpCrypto {
	/** 32 random bytes, base64url encoded (43 characters). */
	public static function generateToken(): string {
		return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
	}

	public static function hashToken(string $token): string {
		return hash('sha256', $token);
	}

	public static function isWellFormedToken(string $token): bool {
		return preg_match('/^[A-Za-z0-9_-]{43}$/', $token) === 1;
	}

	public static function generateCode(int $length): string {
		$length = max(4, min(10, $length));
		$max = (10 ** $length) - 1;
		return str_pad((string)random_int(0, $max), $length, '0', STR_PAD_LEFT);
	}

	public static function generateSalt(): string {
		return bin2hex(random_bytes(16));
	}

	/**
	 * HMAC-SHA256 of the code, bound to the link and the recipient email so a
	 * code cannot be replayed against another link or mailbox.
	 */
	public static function hashCode(string $code, string $salt, int $linkId, string $email): string {
		return hash_hmac('sha256', $linkId . '|' . $email . '|' . $code, $salt);
	}

	public static function verifyCode(string $code, string $salt, int $linkId, string $email, string $expectedHash): bool {
		$actual = self::hashCode($code, $salt, $linkId, $email);
		return hash_equals($expectedHash, $actual);
	}
}
