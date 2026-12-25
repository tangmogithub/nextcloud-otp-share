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
 * @method string getAction()
 * @method void setAction(string $action)
 * @method string getIp()
 * @method void setIp(string $ip)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 */
class AuditLog extends Entity {
	protected int $linkId = 0;
	protected string $email = '';
	protected string $action = '';
	protected string $ip = '';
	protected int $createdAt = 0;

	public function __construct() {
		$this->addType('linkId', 'integer');
		$this->addType('createdAt', 'integer');
	}
}
