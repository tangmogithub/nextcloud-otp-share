<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 OTP Share contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\OtpShare\Db;

use OCP\AppFramework\Db\Entity;

/**
 * @method int getLinkId()
 * @method void setLinkId(int $linkId)
 * @method string getEmail()
 * @method void setEmail(string $email)
 * @method string getCodeHash()
 * @method void setCodeHash(string $codeHash)
 * @method string getSalt()
 * @method void setSalt(string $salt)
 * @method int getAttempts()
 * @method void setAttempts(int $attempts)
 * @method bool getUsed()
 * @method void setUsed(bool $used)
 * @method string getIp()
 * @method void setIp(string $ip)
 * @method int getExpiresAt()
 * @method void setExpiresAt(int $expiresAt)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 */
class OtpCode extends Entity {
	protected int $linkId = 0;
	protected string $email = '';
	protected string $codeHash = '';
	protected string $salt = '';
	protected int $attempts = 0;
	protected bool $used = false;
	protected string $ip = '';
	protected int $expiresAt = 0;
	protected int $createdAt = 0;

	public function __construct() {
		$this->addType('linkId', 'integer');
		$this->addType('attempts', 'integer');
		$this->addType('used', 'boolean');
		$this->addType('expiresAt', 'integer');
		$this->addType('createdAt', 'integer');
	}
}
