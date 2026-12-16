<?php

declare(strict_types=1);

namespace OCA\Note4All\Migration;

use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Notes-address logins are bound to the Nextcloud login they were opened from: `parent` is the id of that login's
 * Nextcloud auth token (lib/Service/Tokens.php).
 */
class Version000100Date20261216000000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, \Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$t = $schema->getTable('note4all_tokens');
		if ($t->hasColumn('parent')) {
			return null;
		}
		$t->addColumn('parent', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
		$t->addIndex(['parent'], 'n4a_tokens_parent');
		return $schema;
	}
}
