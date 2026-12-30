<?php

declare(strict_types=1);

namespace OCA\OtpShare\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Add the nullable per-link recipient restriction column.
 * Existing links keep recipients = NULL (admin allowed domains apply).
 */
class Version010600Date20261230140000 extends SimpleMigrationStep {
		public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
			/** @var ISchemaWrapper $schema */
			$schema = $schemaClosure();

			if ($schema->hasTable('otp_share_links')) {
				$table = $schema->getTable('otp_share_links');
				if (!$table->hasColumn('recipients')) {
					$table->addColumn('recipients', Types::TEXT, [
						'notnull' => false,
						'default' => null,
					]);
				}
			}

			return $schema;
		}
}
