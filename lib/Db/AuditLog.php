<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 OTP Share contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\OtpShare\Db;

use OCP\AppFramework\Db\Entity;

/**
 * One audit-trail entry for a share link.
 *
 * ISO/IEC 27001:2022 A.8.15 (logging) / A.8.16 (monitoring) /
 * A.5.33 (protection of records) are design references only;
 * no certification is claimed. Entries written before 1.4.0 have
 * null actor/result/hash fields and are treated as legacy rows by
 * AuditService::verifyChain().
 *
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
 * @method string|null getActorType()
 * @method void setActorType(?string $actorType)
 * @method string|null getUserId()
 * @method void setUserId(?string $userId)
 * @method string|null getUserAgent()
 * @method void setUserAgent(?string $userAgent)
 * @method string|null getFilePath()
 * @method void setFilePath(?string $filePath)
 * @method string|null getResult()
 * @method void setResult(?string $result)
 * @method string|null getDetail()
 * @method void setDetail(?string $detail)
 * @method string|null getPrevHash()
 * @method void setPrevHash(?string $prevHash)
 * @method string|null getRowHash()
 * @method void setRowHash(?string $rowHash)
 */
class AuditLog extends Entity {
	protected int $linkId = 0;
	protected string $email = '';
	protected string $action = '';
	protected string $ip = '';
	protected int $createdAt = 0;
	/** owner|recipient|system|null (legacy) */
	protected ?string $actorType = null;
	protected ?string $userId = null;
	protected ?string $userAgent = null;
	protected ?string $filePath = null;
	/** success|failure|denied|null (legacy) */
	protected ?string $result = null;
	protected ?string $detail = null;
	protected ?string $prevHash = null;
	protected ?string $rowHash = null;

	public function __construct() {
		$this->addType('linkId', 'integer');
		$this->addType('email', 'string');
		$this->addType('action', 'string');
		$this->addType('ip', 'string');
		$this->addType('createdAt', 'integer');
		$this->addType('actorType', 'string');
		$this->addType('userId', 'string');
		$this->addType('userAgent', 'string');
		$this->addType('filePath', 'string');
		$this->addType('result', 'string');
		$this->addType('detail', 'string');
		$this->addType('prevHash', 'string');
		$this->addType('rowHash', 'string');
	}
}
