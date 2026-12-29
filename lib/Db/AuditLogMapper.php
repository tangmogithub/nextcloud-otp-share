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
 * @template-extends QBMapper<AuditLog>
 */
class AuditLogMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'otp_share_audit', AuditLog::class);
	}

	public function log(int $linkId, string $email, string $action, string $ip, int $now): void {
		$entry = new AuditLog();
		$entry->setLinkId($linkId);
		$entry->setEmail($email);
		$entry->setAction($action);
		$entry->setIp($ip);
		$entry->setCreatedAt($now);
		$this->insert($entry);
	}

	/**
	 * @return AuditLog[]
	 */
	public function findByLink(int $linkId, int $limit = 200): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('link_id', $qb->createNamedParameter($linkId, IQueryBuilder::PARAM_INT)))
			->orderBy('created_at', 'DESC')
			->setMaxResults($limit);
		return $this->findEntities($qb);
	}

	public function deleteOlderThan(int $timestamp): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->lt('created_at', $qb->createNamedParameter($timestamp, IQueryBuilder::PARAM_INT)));
		return $qb->executeStatement();
	}
}
