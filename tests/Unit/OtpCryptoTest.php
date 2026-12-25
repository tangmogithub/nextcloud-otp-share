<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 OTP Share contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\OtpShare\Tests\Unit;

use OCA\OtpShare\Service\OtpCrypto;
use PHPUnit\Framework\TestCase;

class OtpCryptoTest extends TestCase {
	public function testTokenFormatAndUniqueness(): void {
		$a = OtpCrypto::generateToken();
		$b = OtpCrypto::generateToken();
		self::assertTrue(OtpCrypto::isWellFormedToken($a));
		self::assertNotSame($a, $b);
		self::assertSame(64, strlen(OtpCrypto::hashToken($a)));
		self::assertFalse(OtpCrypto::isWellFormedToken('short'));
		self::assertFalse(OtpCrypto::isWellFormedToken(str_repeat('a', 44)));
	}

	public function testCodeFormat(): void {
		for ($i = 0; $i < 50; $i++) {
			self::assertMatchesRegularExpression('/^[0-9]{6}$/', OtpCrypto::generateCode(6));
		}
		self::assertMatchesRegularExpression('/^[0-9]{4}$/', OtpCrypto::generateCode(4));
	}

	public function testVerifyCodeBoundToLinkAndEmail(): void {
		$salt = OtpCrypto::generateSalt();
		$hash = OtpCrypto::hashCode('123456', $salt, 7, 'user@example.org');
		self::assertTrue(OtpCrypto::verifyCode('123456', $salt, 7, 'user@example.org', $hash));
		self::assertFalse(OtpCrypto::verifyCode('123457', $salt, 7, 'user@example.org', $hash));
		self::assertFalse(OtpCrypto::verifyCode('123456', $salt, 8, 'user@example.org', $hash));
		self::assertFalse(OtpCrypto::verifyCode('123456', $salt, 7, 'other@example.org', $hash));
		self::assertFalse(OtpCrypto::verifyCode('123456', OtpCrypto::generateSalt(), 7, 'user@example.org', $hash));
	}
}
