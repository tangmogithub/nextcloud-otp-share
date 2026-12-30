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

/**
 * Core share-link logic. Every security-relevant event is written
 * to the tamper-evident audit trail via AuditService (1.4.0;
 * ISO/IEC 27001:2022 A.8.15/A.8.16 design reference, no
 * certification claim), with actor, result, IP, user agent and
 * file path where applicable.
 */
class ShareService {
	/** Hard limits for ZIP downloads, to bound memory/disk use. */
	public const ZIP_MAX_FILES = 500;
	public const ZIP_MAX_BYTES = 200 * 1024 * 1024;
	/** A link may live at most this long when set per-link. */
	public const MAX_EXPIRY_DAYS = 365;

	public function __construct(
		private OtpShareLinkMapper $linkMapper,
		private OtpCodeMapper $codeMapper,
		private AuditLogMapper $auditMapper,
		private AuditService $auditService,
		private ConfigService $config,
		private DomainValidator $domainValidator,
		private MailService $mailService,
		private OtpCrypto $crypto,
		private IRootFolder $rootFolder, private TimezoneService $timezone,
	) {
	}

	/**
	 * Create a link for a file/folder owned by $ownerUid.
	 * Expiry: pass $expiryDays (1..365) or $expiryDate (ISO date/datetime,
	 * future, at most 365 days out), not both; neither uses the admin
	 * default. Invalid expiry throws InvalidArgumentException code 400.
	 *
	 * @return array{link: OtpShareLink, token: string}
	 * @throws NotFoundException if the node does not exist for the owner
	 * @throws \InvalidArgumentException (400) on invalid expiry
	 */
	public function createLink(string $ownerUid, int $fileId, ?int $expiryDays = null, ?string $expiryDate = null, ?string $ip = null, ?string $userAgent = null, ?string $recipients = null, ?string $message = null): array {
		$now = time();
		$expiresAt = $this->resolveExpiry($expiryDays, $expiryDate, $now);
		$userFolder = $this->rootFolder->getUserFolder($ownerUid);
		$nodes = $userFolder->getById($fileId);
		if ($nodes === []) {
			throw new NotFoundException('File not found');
		}
		$node = $nodes[0];
		$token = bin2hex(random_bytes(32));
		$link = new OtpShareLink();
		$link->setTokenHash(hash('sha256', $token));
		$link->setOwnerUid($ownerUid);
		$link->setFileId($fileId);
		$link->setFileName($node->getName());
		$link->setIsFolder($node instanceof Folder);
		$link->setExpiresAt($expiresAt);
		$link->setRevoked(false);
		$link->setRecipients(DomainValidator::normalizeRecipients($recipients));
		$link->setMessage(MessageTemplate::normalize($message));
			$link->setCreatedAt($now);
		/** @var OtpShareLink $inserted */
		$inserted = $this->linkMapper->insert($link);
		$this->auditService->record($inserted->getId(), 'owner', $ownerUid, null, 'link_created', 'success', $ip, $userAgent, $node->getPath(), $expiresAt === null ? 'expires=never' : 'expires=' . gmdate('Y-m-d', $expiresAt), $now);
		return ['link' => $inserted, 'token' => $token];
	}

	/**
	 * Revoke a link owned by $ownerUid and audit it.
	 *
	 * @throws DoesNotExistException if the link is not the owner's
	 */
	public function revokeLink(string $ownerUid, int $linkId, ?string $ip = null, ?string $userAgent = null): OtpShareLink {
		$link = $this->linkMapper->findByIdAndOwner($linkId, $ownerUid);
		if (!$link->getRevoked()) {
			$link->setRevoked(true);
			/** @var OtpShareLink $link */
			$link = $this->linkMapper->update($link);
		}
		$this->auditService->record($link->getId(), 'owner', $ownerUid, null, 'link_revoked', 'success', $ip, $userAgent);
		return $link;
	}

	/**
	 * @throws DoesNotExistException
	 */
	public function getLinkByToken(string $token): OtpShareLink {
		return $this->linkMapper->findByTokenHash(hash('sha256', $token));
	}

	/** Rendered custom message (per-link overrides admin template); recipients masked, expiry in the instance timezone with GMT offset label. */
	public function renderMessage(OtpShareLink $link): ?string {
		$template = $link->getMessage() ?? $this->config->getOtpEmailMessage();
		$expiry = $link->getExpiresAt() === null ? 'no expiry' : $this->timezone->formatForInstance((int)$link->getExpiresAt());
		return MessageTemplate::render($template, ['file' => $link->getFileName(), 'sender' => $link->getOwnerUid(), 'expiry' => $expiry, 'recipients' => DomainValidator::maskedRecipientsHint($link->getRecipients()) ?? '']);
	}

	public function isUsable(OtpShareLink $link, ?int $now = null): bool {
		$now ??= time();
		if ($link->getRevoked()) {
			return false;
		}
		$expiresAt = $link->getExpiresAt();
		return $expiresAt === null || $expiresAt > $now;
	}

	/**
	 * Validate the email, apply rate limits, store a hashed code and mail it.
	 * Returns true when a code was sent. Callers should show a generic
	 * response either way so allowed domains cannot be enumerated; the
	 * specific rejection reason goes to the audit trail only.
	 */
	public function requestCode(OtpShareLink $link, string $email, string $ip, ?string $userAgent = null): bool {
		$email = strtolower(trim($email));
		$now = time();
		$reject = function (string $reason) use ($link, $email, $ip, $userAgent, $now): bool {
			$this->auditService->record($link->getId(), 'recipient', null, $email, 'code_request_rejected', 'denied', $ip, $userAgent, null, $reason, $now);
			return false;
		};
		if (DomainValidator::normaliseEmail($email) === null) {
			return $reject('invalid_email');
		}
		$restricted = $link->getRecipients() !== null && trim((string)$link->getRecipients()) !== '';
			if (!$this->domainValidator->isRecipientAllowed($email, $link->getRecipients(), $this->config->getAllowedDomains())) {
			return $reject($restricted ? 'recipient_not_allowed' : 'domain_not_allowed');
		}
		$lastCreatedAt = $this->codeMapper->lastCreatedAt($link->getId(), $email);
		$cooldown = $this->config->getResendCooldownSeconds();
		if ($lastCreatedAt !== null && $cooldown > 0 && $now - $lastCreatedAt < $cooldown) {
			return $reject('cooldown');
		}
		if ($this->codeMapper->countRecentForEmail($link->getId(), $email, $now - 3600) >= $this->config->getMaxCodesPerHour()) {
			return $reject('rate_limit_email');
		}
		if ($this->codeMapper->countRecentForIp($ip, $now - 3600) >= $this->config->getMaxCodesPerIpPerHour()) {
			return $reject('rate_limit_ip');
		}
		$code = $this->crypto->generateCode($this->config->getOtpLength());
		$entity = new OtpCode();
		$entity->setLinkId($link->getId());
		$entity->setEmail($email);
		$salt = OtpCrypto::generateSalt(); 		$entity->setSalt($salt); 		$entity->setCodeHash($this->crypto->hashCode($code, $salt, $link->getId(), $email));
		$entity->setAttempts(0);
		$entity->setUsed(false);
		$entity->setIp($ip);
		$entity->setCreatedAt($now);
		$entity->setExpiresAt($now + $this->config->getOtpExpiryMinutes() * 60);
		$this->codeMapper->insert($entity);
		$this->mailService->sendCode($email, $code, $this->config->getOtpExpiryMinutes(), DomainValidator::maskedRecipientsHint($link->getRecipients()), $this->renderMessage($link));
		$this->auditService->record($link->getId(), 'recipient', null, $email, 'code_requested', 'success', $ip, $userAgent, null, null, $now);
		return true;
	}

	/**
	 * Verify a submitted code. Returns the verified email on success.
	 */
	public function verifyCode(OtpShareLink $link, string $email, string $code, string $ip, ?string $userAgent = null): ?string {
		$email = strtolower(trim($email));
		$code = trim($code);
		$now = time();
		if (DomainValidator::normaliseEmail($email) === null) {
			$this->auditService->record($link->getId(), 'recipient', null, $email, 'verify_failed', 'denied', $ip, $userAgent, null, 'invalid_email', $now);
			return null;
		}
		$entity = $this->codeMapper->findLatestActive($link->getId(), $email, $now);
		if ($entity === null) {
			$this->auditService->record($link->getId(), 'recipient', null, $email, 'verify_failed', 'denied', $ip, $userAgent, null, 'no_active_code', $now);
			return null;
		}
		if (!$this->crypto->verifyCode($code, $entity->getSalt(), $link->getId(), $email, $entity->getCodeHash())) {
			$attempts = $entity->getAttempts() + 1;
			$entity->setAttempts($attempts);
			$maxAttempts = $this->config->getMaxAttempts();
			if ($attempts >= $maxAttempts) {
				$entity->setUsed(true);
				$this->codeMapper->update($entity);
				$this->auditService->record($link->getId(), 'recipient', null, $email, 'verify_locked', 'denied', $ip, $userAgent, null, 'attempts=' . $attempts . '/' . $maxAttempts, $now);
			} else {
				$this->codeMapper->update($entity);
				$this->auditService->record($link->getId(), 'recipient', null, $email, 'verify_failed', 'failure', $ip, $userAgent, null, 'wrong_code attempts=' . $attempts . '/' . $maxAttempts, $now);
			}
			return null;
		}
		$entity->setUsed(true);
		$this->codeMapper->update($entity);
		$this->auditService->record($link->getId(), 'recipient', null, $email, 'verified', 'success', $ip, $userAgent, null, null, $now);
		return $email;
	}

	public function recordDownload(OtpShareLink $link, string $email, string $ip, ?string $userAgent = null, ?string $filePath = null): void {
		$link->setDownloadCount($link->getDownloadCount() + 1); $this->linkMapper->update($link); $this->auditService->record($link->getId(), 'recipient', null, $email, 'download', 'success', $ip, $userAgent, $filePath);
	}

	/** Generic audit hook (e.g. download_zip) routed through the hash chain. */
	public function audit(OtpShareLink $link, string $email, string $action, string $ip, ?string $userAgent = null, ?string $filePath = null, ?string $result = 'success', ?string $detail = null, ?string $actorType = 'recipient', ?string $userId = null): void {
		$this->auditService->record($link->getId(), $actorType, $userId, $email, $action, $result, $ip, $userAgent, $filePath, $detail);
	}

	/**
	 * @return \OCA\OtpShare\Db\AuditLog[]
	 */
	public function getAuditLog(int $linkId): array {
		return $this->auditMapper->findByLink($linkId);
	}

	/**
	 * Resolve the shared node as the owner sees it.
	 *
	 * @throws NotFoundException
	 */
	public function getOwnerNode(OtpShareLink $link): Node {
		$userFolder = $this->rootFolder->getUserFolder($link->getOwnerUid());
		$nodes = $userFolder->getById($link->getFileId());
		if ($nodes === []) {
			throw new NotFoundException('Shared file no longer exists');
		}
		return $nodes[0];
	}

	/**
	 * Resolve a node inside the shared file/folder by relative path.
	 * An empty path returns the shared node itself. Path traversal
	 * outside the shared root is rejected.
	 *
	 * @throws NotFoundException
	 */
	public function resolveSharedNode(OtpShareLink $link, string $relativePath = ''): ?Node {
		try { $root = $this->getOwnerNode($link);
		$relativePath = trim(str_replace('\\', '/', $relativePath), '/');
		if ($relativePath === '') {
			return $root;
		}
		if (!$root instanceof Folder) {
			throw new NotFoundException('Not a folder');
		}
		foreach (explode('/', $relativePath) as $segment) {
			if ($segment === '' || $segment === '.' || $segment === '..') {
				throw new NotFoundException('Invalid path');
			}
		}
		$node = $root->get($relativePath);
		if (!str_starts_with($node->getPath(), $root->getPath() . '/')) {
			throw new NotFoundException('Path outside shared folder');
		}
		return $node; } catch (NotFoundException) { return null; }
	}

	/**
	 * @return array<int, array{name: string, path: string, isFolder: bool, size: int, mtime: int}>
	 */
	public function resolveChild(Node $node, string $relativePath): ?Node { $relativePath = trim(str_replace(chr(92), '/', $relativePath), '/'); if ($relativePath === '') { return $node; } foreach (explode('/', $relativePath) as $segment) { if ($segment === '' || $segment === '.' || $segment === '..') { return null; } } if (!$node instanceof Folder) { return null; } try { $child = $node->get($relativePath); } catch (NotFoundException) { return null; } return str_starts_with($child->getPath(), $node->getPath() . '/') ? $child : null; } public function listFolder(Folder $folder, string $basePath = ''): array {
		$entries = [];
		foreach ($folder->getDirectoryListing() as $node) {
			if (($node->getPermissions() & Constants::PERMISSION_READ) === 0) {
				continue;
			}
			$path = $basePath === '' ? $node->getName() : $basePath . '/' . $node->getName();
			$entries[] = [
				'name' => $node->getName(),
				'path' => $path,
				'isFolder' => $node instanceof Folder,
				'size' => $node instanceof File ? $node->getSize() : 0,
				'mtime' => $node->getMTime(),
			];
		}
		usort($entries, static fn (array $a, array $b): int => [$b['isFolder'], strtolower($a['name'])] <=> [$a['isFolder'], strtolower($b['name'])]);
		return $entries;
	}

	/**
	 * @throws \InvalidArgumentException (400) with a human-readable reason
	 */
	private function resolveExpiry(?int $expiryDays, ?string $expiryDate, int $now): ?int {
		$max = $now + self::MAX_EXPIRY_DAYS * 86400;
		if ($expiryDays !== null && $expiryDate !== null && trim($expiryDate) !== '') {
			throw new \InvalidArgumentException('Provide either expiryDays or expiryDate, not both.', 400);
		}
		if ($expiryDate !== null && trim($expiryDate) !== '') {
			try {
				$parsed = new \DateTimeImmutable(trim($expiryDate));
			} catch (\Exception) {
				throw new \InvalidArgumentException('expiryDate is not a valid date.', 400);
			}
			$expiresAt = $parsed->getTimestamp();
			if ($expiresAt <= $now) {
				throw new \InvalidArgumentException('expiryDate must be in the future.', 400);
			}
			if ($expiresAt > $max) {
				throw new \InvalidArgumentException('expiryDate must be at most ' . self::MAX_EXPIRY_DAYS . ' days from now.', 400);
			}
			return $expiresAt;
		}
		if ($expiryDays !== null) {
			if ($expiryDays < 1 || $expiryDays > self::MAX_EXPIRY_DAYS) {
				throw new \InvalidArgumentException('expiryDays must be between 1 and ' . self::MAX_EXPIRY_DAYS . '.', 400);
			}
			return $now + $expiryDays * 86400;
		}
		$defaultDays = $this->config->getDefaultLinkExpiryDays();
		return $defaultDays > 0 ? $now + $defaultDays * 86400 : null;
	}
}
