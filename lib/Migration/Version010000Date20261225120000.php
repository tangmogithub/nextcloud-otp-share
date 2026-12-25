<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 OTP Share contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\OtpShare\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version010000Date20261225120000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable('otp_share_links')) {
			$table = $schema->createTable('otp_share_links');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$table->addColumn('token_hash', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('owner_uid', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('file_id', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('file_name', Types::STRING, ['notnull' => true, 'length' => 512, 'default' => '']);
			$table->addColumn('is_folder', Types::BOOLEAN, ['notnull' => true, 'default' => false]);
			$table->addColumn('expires_at', Types::BIGINT, ['notnull' => false]);
			$table->addColumn('revoked', Types::BOOLEAN, ['notnull' => true, 'default' => false]);
			$table->addColumn('download_count', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$table->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['token_hash'], 'otp_share_token_hash');
			$table->addIndex(['owner_uid', 'file_id'], 'otp_share_owner_file');
		}

		if (!$schema->hasTable('otp_share_codes')) {
			$table = $schema->createTable('otp_share_codes');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$table->addColumn('link_id', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('email', Types::STRING, ['notnull' => true, 'length' => 254]);
			$table->addColumn('code_hash', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('salt', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('attempts', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$table->addColumn('used', Types::BOOLEAN, ['notnull' => true, 'default' => false]);
			$table->addColumn('ip', Types::STRING, ['notnull' => true, 'length' => 64, 'default' => '']);
			$table->addColumn('expires_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$table->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['link_id', 'email'], 'otp_share_code_link_email');
			$table->addIndex(['ip', 'created_at'], 'otp_share_code_ip');
		}

		if (!$schema->hasTable('otp_share_audit')) {
			$table = $schema->createTable('otp_share_audit');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$table->addColumn('link_id', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('email', Types::STRING, ['notnull' => true, 'length' => 254, 'default' => '']);
			$table->addColumn('action', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('ip', Types::STRING, ['notnull' => true, 'length' => 64, 'default' => '']);
			$table->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['link_id', 'created_at'], 'otp_share_audit_link');
		}

		return $schema;
	}
}
