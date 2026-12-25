<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 OTP Share contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\OtpShare\Tests\Unit;

use OCA\OtpShare\Service\DomainValidator;
use PHPUnit\Framework\TestCase;

class DomainValidatorTest extends TestCase {
	public function testParseDomainList(): void {
		self::assertSame(
			['example.org', 'example.com'],
			DomainValidator::parseDomainList("Example.ORG, example.com\n@example.org; not-a-domain")
		);
		self::assertSame([], DomainValidator::parseDomainList(''));
		self::assertSame([], DomainValidator::parseDomainList('localhost'));
	}

	public function testNormaliseEmail(): void {
		self::assertSame('user.name@example.org', DomainValidator::normaliseEmail('  User.Name@Example.ORG '));
		self::assertNull(DomainValidator::normaliseEmail('no-at-sign'));
		self::assertNull(DomainValidator::normaliseEmail('a@b@example.org'));
		self::assertNull(DomainValidator::normaliseEmail('.user@example.org'));
		self::assertNull(DomainValidator::normaliseEmail('user..name@example.org'));
		self::assertNull(DomainValidator::normaliseEmail('user@localhost'));
		self::assertNull(DomainValidator::normaliseEmail('user@exam ple.org'));
	}

	public function testIsAllowedExactDomainOnly(): void {
		$allowed = ['example.org'];
		self::assertTrue(DomainValidator::isAllowed('user@example.org', $allowed));
		self::assertTrue(DomainValidator::isAllowed('USER@EXAMPLE.ORG', $allowed));
		self::assertFalse(DomainValidator::isAllowed('user@sub.example.org', $allowed));
		self::assertFalse(DomainValidator::isAllowed('user@example.org.evil.com', $allowed));
		self::assertFalse(DomainValidator::isAllowed('user@evil-example.org', $allowed));
		self::assertFalse(DomainValidator::isAllowed('user@example.org', []));
	}
}
