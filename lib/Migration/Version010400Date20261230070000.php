<?php

declare(strict_types=1);

namespace OCA\OtpShare\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * OTP Share 1.4.0: extend the audit log for ISO/IEC 27001:2022-aligned
 * auditability (design reference: A.8.15 logging, A.8.16 monitoring,
 * A.5.33 protection of records; this is not a certification claim).
 *
 * All new columns are nullable: Nextcloud rejects adding a NOT NULL
 * string column with an empty-string default, and pre-1.4.0 rows
 * legitimately have no value for these fields (legacy entries).
 */
class Version010400Date20261230070000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$table = $schema->getTable('otp_share_audit');

		$columns = [
			'actor_type' => 64,
			'user_id' => 64,
			'user_agent' => 255,
			'file_path' => 1024,
			'result' => 32,
			'detail' => 1024,
			'prev_hash' => 64,
			'row_hash' => 64,
		];
		foreach ($columns as $name => $length) {
			if (!$table->hasColumn($name)) {
				$table->addColumn($name, Types::STRING, [
					'notnull' => false,
					'length' => $length,
				]);
			}
		}

		return $schema;
	}
}
