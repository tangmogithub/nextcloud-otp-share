<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 OTP Share contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\OtpShare\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<OtpShareLink>
 */
class OtpShareLinkMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'otp_share_links', OtpShareLink::class);
	}

	/**
	 * @throws DoesNotExistException
	 */
	public function findByTokenHash(string $tokenHash): OtpShareLink {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('token_hash', $qb->createNamedParameter($tokenHash)));
		/** @var OtpShareLink $link */
		$link = $this->findEntity($qb);
		return $link;
	}

	/**
	 * @return OtpShareLink[]
	 */
	public function findByOwnerAndFile(string $ownerUid, int $fileId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('owner_uid', $qb->createNamedParameter($ownerUid)))
			->andWhere($qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)))
			->orderBy('created_at', 'DESC');
		return $this->findEntities($qb);
	}

	/**
	 * @throws DoesNotExistException
	 */
	public function findByIdAndOwner(int $id, string $ownerUid): OtpShareLink {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('owner_uid', $qb->createNamedParameter($ownerUid)));
		/** @var OtpShareLink $link */
		$link = $this->findEntity($qb);
		return $link;
	}

	/**
	 * @return OtpShareLink[]
	 */
	public function findByOwner(string $ownerUid): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('owner_uid', $qb->createNamedParameter($ownerUid)))
			->orderBy('created_at', 'DESC');
		return $this->findEntities($qb);
	}

	/**
	 * Links that have ended before $cutoff: expired before it, or
	 * revoked and created before it. There is no revoked_at column,
	 * so for revoked links the caller (CleanupJob) must additionally
	 * check the latest audit entry (link_revoked) before deleting.
	 *
	 * @return OtpShareLink[]
	 */
	public function findEndedBefore(int $cutoff): array {
		$qb = $this->db->getQueryBuilder();
		$expired = $qb->expr()->andX(
			$qb->expr()->isNotNull('expires_at'),
			$qb->expr()->lt('expires_at', $qb->createNamedParameter($cutoff, IQueryBuilder::PARAM_INT))
		);
		$revoked = $qb->expr()->andX(
			$qb->expr()->eq('revoked', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)),
			$qb->expr()->lt('created_at', $qb->createNamedParameter($cutoff, IQueryBuilder::PARAM_INT))
		);
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->orX($expired, $revoked))
			->orderBy('created_at', 'ASC');
		return $this->findEntities($qb);
	}

	public function deleteById(int $id): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		return $qb->executeStatement();
	}

	/**
	 * Remove expired links and return how many rows were deleted.
	 * Audit rows are intentionally retained here; CleanupJob owns
	 * the retention policy (see findEndedBefore()).
	 */
	public function deleteExpired(int $now): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->isNotNull('expires_at'))
			->andWhere($qb->expr()->lt('expires_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT)));
		return $qb->executeStatement();
	}
}
