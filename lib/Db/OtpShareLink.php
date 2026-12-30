<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 OTP Share contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\OtpShare\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * @method string getTokenHash()
 * @method void setTokenHash(string $tokenHash)
 * @method string getOwnerUid()
 * @method void setOwnerUid(string $ownerUid)
 * @method int getFileId()
 * @method void setFileId(int $fileId)
 * @method string getFileName()
 * @method void setFileName(string $fileName)
 * @method bool getIsFolder()
 * @method void setIsFolder(bool $isFolder)
 * @method int|null getExpiresAt()
 * @method void setExpiresAt(?int $expiresAt)
 * @method bool getRevoked()
 * @method void setRevoked(bool $revoked)
 * @method int getDownloadCount()
 * @method void setDownloadCount(int $downloadCount)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 * @method string|null getRecipients()
 * @method void setRecipients(?string $recipients)
 * @method string|null getMessage()
 * @method void setMessage(?string $message)
 */
class OtpShareLink extends Entity implements JsonSerializable {
	protected string $tokenHash = '';
	protected string $ownerUid = '';
	protected int $fileId = 0;
	protected string $fileName = '';
	protected bool $isFolder = false;
	protected ?int $expiresAt = null;
	protected bool $revoked = false;
	protected int $downloadCount = 0;
	protected int $createdAt = 0;
	protected ?string $recipients = null;
	protected ?string $message = null;

	public function __construct() {
		$this->addType('fileId', 'integer');
		$this->addType('isFolder', 'boolean');
		$this->addType('expiresAt', 'integer');
		$this->addType('revoked', 'boolean');
		$this->addType('downloadCount', 'integer');
		$this->addType('createdAt', 'integer');
		$this->addType('recipients', 'string');
		$this->addType('message', 'string');
	}

	public function isValid(int $now): bool {
		if ($this->revoked) {
			return false;
		}
		return $this->expiresAt === null || $this->expiresAt > $now;
	}

	#[\Override]
	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'fileId' => $this->fileId,
			'fileName' => $this->fileName,
			'isFolder' => $this->isFolder,
			'expiresAt' => $this->expiresAt,
				'recipients' => $this->recipients,
			'message' => $this->message,
			'revoked' => $this->revoked,
			'downloadCount' => $this->downloadCount,
			'createdAt' => $this->createdAt,
		];
	}
}
