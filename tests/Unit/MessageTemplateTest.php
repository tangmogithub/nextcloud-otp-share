<?php

declare(strict_types=1);

namespace OCA\OtpShare\Tests\Unit;

use InvalidArgumentException;
use OCA\OtpShare\Service\MessageTemplate;
use PHPUnit\Framework\TestCase;

class MessageTemplateTest extends TestCase {
	public function testNormalize(): void {
		self::assertNull(MessageTemplate::normalize(null));
		self::assertNull(MessageTemplate::normalize('  '));
		self::assertSame('hi', MessageTemplate::normalize(' hi '));
		self::assertSame(1000, MessageTemplate::MAX_LENGTH);
	}
	public function testNormalizeTooLong(): void {
		$this->expectException(InvalidArgumentException::class);
		MessageTemplate::normalize(str_repeat('a', 1001));
	}
	public function testRenderPlaceholdersMasked(): void {
		self::assertNull(MessageTemplate::render('', []));
		self::assertSame('report.pdf by alice until 2027-01-01 09:00 (GMT+7) for s***@partner.com', MessageTemplate::render('{file} by {sender} until {expiry} for {recipients}', ['file' => 'report.pdf', 'sender' => 'alice', 'expiry' => '2027-01-01 09:00 (GMT+7)', 'recipients' => 's***@partner.com']));
	}
}
