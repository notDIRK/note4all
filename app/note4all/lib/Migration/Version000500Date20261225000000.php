<?php

declare(strict_types=1);

namespace OCA\Note4All\Migration;

use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Share by link, 0.5 (D-c81): per link "share location data" (`geo`). 0 (the default, also for every link made
 * before 0.5): images are delivered without location and photo data (lib/Online/ImageMeta.php); 1: as they are.
 * Only adds a column to the app's own table; no user file is touched.
 */
class Version000500Date20261225000000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, \Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if (!$schema->hasTable('note4all_shares')) {
			return null;
		}
		$t = $schema->getTable('note4all_shares');
		if ($t->hasColumn('geo')) {
			return null;
		}
		$t->addColumn('geo', Types::SMALLINT, ['notnull' => true, 'default' => 0, 'unsigned' => true]);
		return $schema;
	}
}
