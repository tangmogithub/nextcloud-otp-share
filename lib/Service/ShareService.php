<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 OTP Share contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\OtpShare\Service;

use OCA\OtpShare\Db\AuditLogMapper;
use OCA\OtpShare\Db\OtpCode;
use OCA\OtpShare\Db\OtpCodeMapper;
use OCA\OtpShare\Db\OtpShareLink;
use OCA\OtpShare\Db\OtpShareLinkMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Constants;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;

class ShareService {
	/** Hard limits for ZIP downloads, to bound memory/disk use. */
	public const ZIP_MAX_FILES = 500;
	public const ZIP_MAX_BYTES = 200 * 1024 * 1024;

	private const MAX_CODES_PER_EMAIL_PER_HOUR = 5;
	private const MAX_CODES_PER_IP_PER_HOUR = 20;

	public function __construct(
		private OtpShareLinkMapper $linkMapper,
		private OtpCodeMapper $codeMapper,
		private AuditLogMapper $auditMapper,
		private ConfigService $config,
		private MailService $mailService,
		private IRootFolder $rootFolder,
	) {
	}

	/**
	 * Create a link for a node the owner can read.
	 *
	 * @return array{link: OtpShareLink, token: string} token is shown once
	 * @throws NotFoundException when the node is not accessible to the owner
	 */
	public function createLink(string $ownerUid, int $fileId, ?int $expiryDays): array {
		$node = $this->resolveOwnerNode($ownerUid, $fileId);
		if ($node === null) {
			throw new NotFoundException('File not found or not accessible');
		}

		$days = $expiryDays ?? $this->config->getDefaultLinkExpiryDays();
		$now = time();
		$token = OtpCrypto::generateToken();

		$link = new OtpShareLink();
		$link->setTokenHash(OtpCrypto::hashToken($token));
		$link->setOwnerUid($ownerUid);
		$link->setFileId($fileId);
		$link->setFileName($node->getName());
		$link->setIsFolder($node instanceof Folder);
		$link->setExpiresAt($days > 0 ? $now + $days * 86400 : null);
		$link->setRevoked(false);
		$link->setDownloadCount(0);
		$link->setCreatedAt($now);
		$link = $this->linkMapper->insert($link);

		return ['link' => $link, 'token' => $token];
	}

	public function findValidLink(string $token): ?OtpShareLink {
		if (!OtpCrypto::isWellFormedToken($token)) {
			return null;
		}
		try {
			$link = $this->linkMapper->findByTokenHash(OtpCrypto::hashToken($token));
		} catch (DoesNotExistException) {
			return null;
		}
		return $link->isValid(time()) ? $link : null;
	}

	/**
	 * Request a code. Always behaves the same from the caller's point of
	 * view; a code is only actually sent when the email domain is allowed
	 * and rate limits permit.
	 */
	public function requestCode(OtpShareLink $link, string $rawEmail, string $ip): void {
		$now = time();
		$email = DomainValidator::normaliseEmail($rawEmail);
		if ($email === null || !DomainValidator::isAllowed($email, $this->config->getAllowedDomains())) {
			$this->auditMapper->log($link->getId(), $email ?? '', 'code_request_rejected', $ip, $now);
			return;
		}

		$cooldown = $this->config->getResendCooldownSeconds();
		$last = $this->codeMapper->lastCreatedAt($link->getId(), $email);
		if ($last !== null && $now - $last < $cooldown) {
			return;
		}
		if ($this->codeMapper->countRecentForEmail($link->getId(), $email, $now - 3600) >= self::MAX_CODES_PER_EMAIL_PER_HOUR) {
			return;
		}
		if ($this->codeMapper->countRecentForIp($ip, $now - 3600) >= self::MAX_CODES_PER_IP_PER_HOUR) {
			return;
		}

		$code = OtpCrypto::generateCode($this->config->getOtpLength());
		$salt = OtpCrypto::generateSalt();
		$record = new OtpCode();
		$record->setLinkId($link->getId());
		$record->setEmail($email);
		$record->setSalt($salt);
		$record->setCodeHash(OtpCrypto::hashCode($code, $salt, $link->getId(), $email));
		$record->setAttempts(0);
		$record->setUsed(false);
		$record->setIp($ip);
		$record->setExpiresAt($now + $this->config->getOtpExpiryMinutes() * 60);
		$record->setCreatedAt($now);
		$this->codeMapper->insert($record);

		$this->mailService->sendCode($email, $code, $this->config->getOtpExpiryMinutes());
		$this->auditMapper->log($link->getId(), $email, 'code_requested', $ip, $now);
	}

	/**
	 * Verify a code. Returns the verified email on success, null otherwise.
	 */
	public function verifyCode(OtpShareLink $link, string $rawEmail, string $code, string $ip): ?string {
		$now = time();
		$email = DomainValidator::normaliseEmail($rawEmail);
		if ($email === null) {
			return null;
		}
		$record = $this->codeMapper->findLatestActive($link->getId(), $email, $now);
		if ($record === null) {
			$this->auditMapper->log($link->getId(), $email, 'verify_failed', $ip, $now);
			return null;
		}
		if ($record->getAttempts() >= $this->config->getMaxAttempts()) {
			$record->setUsed(true);
			$this->codeMapper->update($record);
			$this->auditMapper->log($link->getId(), $email, 'verify_locked', $ip, $now);
			return null;
		}

		$ok = OtpCrypto::verifyCode(trim($code), $record->getSalt(), $link->getId(), $email, $record->getCodeHash());
		if (!$ok) {
			$record->setAttempts($record->getAttempts() + 1);
			if ($record->getAttempts() >= $this->config->getMaxAttempts()) {
				$record->setUsed(true);
			}
			$this->codeMapper->update($record);
			$this->auditMapper->log($link->getId(), $email, 'verify_failed', $ip, $now);
			return null;
		}

		$record->setUsed(true);
		$this->codeMapper->update($record);
		$this->auditMapper->log($link->getId(), $email, 'verified', $ip, $now);
		return $email;
	}

	/**
	 * Resolve the shared node through the owner's folder, so access ends
	 * automatically when the owner loses access or the file is deleted.
	 */
	public function resolveSharedNode(OtpShareLink $link): ?Node {
		return $this->resolveOwnerNode($link->getOwnerUid(), $link->getFileId());
	}

	/**
	 * Resolve a child of a shared folder by relative path. Rejects absolute
	 * paths and traversal; the result is always inside the shared folder.
	 */
	public function resolveChild(Folder $folder, string $relativePath): ?Node {
		$relativePath = trim($relativePath, '/');
		if ($relativePath === '') {
			return $folder;
		}
		foreach (explode('/', $relativePath) as $segment) {
			if ($segment === '' || $segment === '.' || $segment === '..') {
				return null;
			}
		}
		try {
			$node = $folder->get($relativePath);
		} catch (NotFoundException) {
			return null;
		}
		// Defence in depth: the resolved path must stay under the folder.
		$folderPath = rtrim($folder->getPath(), '/') . '/';
		if (!str_starts_with($node->getPath(), $folderPath)) {
			return null;
		}
		return $node;
	}

	public function recordDownload(OtpShareLink $link, string $email, string $ip): void {
		$link->setDownloadCount($link->getDownloadCount() + 1);
		$this->linkMapper->update($link);
		$this->auditMapper->log($link->getId(), $email, 'download', $ip, time());
	}

	public function audit(OtpShareLink $link, string $email, string $action, string $ip): void {
		$this->auditMapper->log($link->getId(), $email, $action, $ip, time());
	}

	private function resolveOwnerNode(string $ownerUid, int $fileId): ?Node {
		try {
			$userFolder = $this->rootFolder->getUserFolder($ownerUid);
		} catch (\Throwable) {
			return null;
		}
		$nodes = $userFolder->getById($fileId);
		foreach ($nodes as $node) {
			if (($node->getPermissions() & Constants::PERMISSION_READ) !== 0
				&& ($node instanceof File || $node instanceof Folder)) {
				return $node;
			}
		}
		return null;
	}
}
