<?php

declare(strict_types=1);

namespace OCA\Note4All\Migration;

use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Share by link (0.3, lib/Service/Shares.php): one row per link. The link's token is stored as its SHA-256 (the only
 * value used to find a link) and, for "copy the link again", encrypted with Nextcloud's ICrypto (instance secret);
 * the password only as Nextcloud's IHasher hash. No IP address, no recipient data. Lengths fit SQLite, MySQL/MariaDB
 * (utf8mb4 index keys) and PostgreSQL (tests/share/unit.php).
 */
class Version000300Date20261223000000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, \Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if ($schema->hasTable('note4all_shares')) {
			return null;
		}
		$t = $schema->createTable('note4all_shares');
		$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
		$t->addColumn('uid', Types::STRING, ['notnull' => true, 'length' => 64]);
		$t->addColumn('kind', Types::STRING, ['notnull' => true, 'length' => 8]);
		$t->addColumn('item_id', Types::STRING, ['notnull' => true, 'length' => 32]);
		$t->addColumn('with_sub', Types::SMALLINT, ['notnull' => true, 'default' => 0, 'unsigned' => true]);
		$t->addColumn('token_hash', Types::STRING, ['notnull' => true, 'length' => 64]);
		$t->addColumn('token_enc', Types::TEXT, ['notnull' => false]);
		$t->addColumn('pw_hash', Types::STRING, ['notnull' => false, 'length' => 1024]);
		$t->addColumn('active', Types::SMALLINT, ['notnull' => true, 'default' => 1, 'unsigned' => true]);
		$t->addColumn('show_name', Types::SMALLINT, ['notnull' => true, 'default' => 1, 'unsigned' => true]);
		$t->addColumn('created', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$t->addColumn('changed', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$t->addColumn('expires', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$t->addColumn('last_access', Types::BIGINT, ['notnull' => true, 'unsigned' => true, 'default' => 0]);
		$t->addColumn('hits', Types::BIGINT, ['notnull' => true, 'unsigned' => true, 'default' => 0]);
		$t->addColumn('fail_count', Types::INTEGER, ['notnull' => true, 'unsigned' => true, 'default' => 0]);
		$t->addColumn('locked_until', Types::BIGINT, ['notnull' => true, 'unsigned' => true, 'default' => 0]);
		$t->setPrimaryKey(['id']);
		$t->addUniqueIndex(['token_hash'], 'n4a_shares_token');
		$t->addIndex(['uid'], 'n4a_shares_uid');
		return $schema;
	}
}
