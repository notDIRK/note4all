<?php

declare(strict_types=1);

namespace OCA\Note4All\Migration;

use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Hand-over codes and notes-address tokens (lib/Service/Tokens.php). Only SHA-256 hashes of the secrets are stored.
 */
class Version000100Date20261215000000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, \Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if ($schema->hasTable('note4all_tokens')) {
			return null;
		}
		$t = $schema->createTable('note4all_tokens');
		$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
		$t->addColumn('kind', Types::STRING, ['notnull' => true, 'length' => 8]);
		$t->addColumn('uid', Types::STRING, ['notnull' => true, 'length' => 64]);
		$t->addColumn('hash', Types::STRING, ['notnull' => true, 'length' => 64]);
		$t->addColumn('origin', Types::STRING, ['notnull' => true, 'length' => 255]);
		$t->addColumn('issuer', Types::STRING, ['notnull' => false, 'length' => 255]);
		$t->addColumn('created', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$t->addColumn('expires', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$t->addColumn('last_used', Types::BIGINT, ['notnull' => true, 'unsigned' => true, 'default' => 0]);
		$t->setPrimaryKey(['id']);
		$t->addUniqueIndex(['hash'], 'n4a_tokens_hash');
		$t->addIndex(['uid'], 'n4a_tokens_uid');
		return $schema;
	}
}
