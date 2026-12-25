<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 OTP Share contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\OtpShare\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<OtpCode>
 */
class OtpCodeMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'otp_share_codes', OtpCode::class);
	}

	/**
	 * Latest unused code for a link + email pair, or null.
	 */
	public function findLatestActive(int $linkId, string $email, int $now): ?OtpCode {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('link_id', $qb->createNamedParameter($linkId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('email', $qb->createNamedParameter($email)))
			->andWhere($qb->expr()->eq('used', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)))
			->andWhere($qb->expr()->gt('expires_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT)))
			->orderBy('created_at', 'DESC')
			->setMaxResults(1);
		$entities = $this->findEntities($qb);
		return $entities[0] ?? null;
	}

	public function countRecentForEmail(int $linkId, string $email, int $since): int {
		return $this->countRecent('email', $email, $since, $linkId);
	}

	public function countRecentForIp(string $ip, int $since): int {
		return $this->countRecent('ip', $ip, $since, null);
	}

	public function lastCreatedAt(int $linkId, string $email): ?int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->max('created_at', 'last_created'))
			->from($this->getTableName())
			->where($qb->expr()->eq('link_id', $qb->createNamedParameter($linkId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('email', $qb->createNamedParameter($email)));
		$result = $qb->executeQuery();
		$value = $result->fetchOne();
		$result->closeCursor();
		return $value === false || $value === null ? null : (int)$value;
	}

	public function deleteExpired(int $now): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->lt('expires_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT)));
		return $qb->executeStatement();
	}

	private function countRecent(string $column, string $value, int $since, ?int $linkId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'cnt'))
			->from($this->getTableName())
			->where($qb->expr()->eq($column, $qb->createNamedParameter($value)))
			->andWhere($qb->expr()->gt('created_at', $qb->createNamedParameter($since, IQueryBuilder::PARAM_INT)));
		if ($linkId !== null) {
			$qb->andWhere($qb->expr()->eq('link_id', $qb->createNamedParameter($linkId, IQueryBuilder::PARAM_INT)));
		}
		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();
		return $count;
	}
}
