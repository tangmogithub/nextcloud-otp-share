<?php

declare(strict_types=1);

namespace OCA\OtpShare\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/** Add the nullable per-link custom OTP email message column (1.7.0). Existing links keep message = NULL (admin template applies). */
class Version010700Date20261230150000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if ($schema->hasTable('otp_share_links')) {
			$table = $schema->getTable('otp_share_links');
			if (!$table->hasColumn('message')) {
				$table->addColumn('message', Types::TEXT, ['notnull' => false, 'default' => null]);
			}
		}
		return $schema;
	}
}
