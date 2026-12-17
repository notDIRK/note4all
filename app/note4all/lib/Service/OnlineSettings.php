<?php

declare(strict_types=1);

namespace OCA\Note4All\Service;

use OCP\IAppConfig;
use OCP\IConfig;

/**
 * Settings of the online view (read-only notes view on the Nextcloud address).
 *
 * - Per user: the folder of the user's Joplin sync target, relative to the user's files (default `Joplin`, the folder
 *   the web app's sync preset uses). Set in Personal settings > Note4ALL. Only a path below the user's files: no
 *   empty segment, no `.` or `..`, no backslash or control character (normalize()).
 * - Per instance (occ, tests and very large collections): `online_index_step` = how many sync files one request reads
 *   at most while the index is built or updated (default 1000; 0 = no limit, only the time budget).
 */
class OnlineSettings {
	public const APP = 'note4all';
	public const FOLDER_KEY = 'online_folder';
	public const DEFAULT_FOLDER = 'Joplin';
	public const STEP_KEY = 'online_index_step';
	private const MAX_LENGTH = 250;

	public function __construct(
		private IConfig $config,
		private IAppConfig $appConfig,
	) {
	}

	/**
	 * The folder as a clean relative path (`a/b`, without leading or trailing slash), or null if it is not one.
	 */
	public static function normalize(string $folder): ?string {
		$f = trim($folder);
		if ($f === '' || strlen($f) > self::MAX_LENGTH || !mb_check_encoding($f, 'UTF-8')
			|| preg_match('/[\x00-\x1F\x7F\\\\]/', $f)) {
			return null;
		}
		$f = trim($f, '/');
		if ($f === '') {
			return null;
		}
		foreach (explode('/', $f) as $segment) {
			if ($segment === '' || $segment === '.' || $segment === '..' || trim($segment) !== $segment) {
				return null;
			}
		}
		return $f;
	}

	/** The user's sync folder (relative to the user's files). */
	public function folder(string $uid): string {
		$v = $this->config->getUserValue($uid, self::APP, self::FOLDER_KEY, '');
		return ($v !== '' ? self::normalize($v) : null) ?? self::DEFAULT_FOLDER;
	}

	/** Stores the folder; false if it is not a clean relative path. The default is stored as "not set". */
	public function setFolder(string $uid, string $folder): bool {
		$f = self::normalize($folder);
		if ($f === null) {
			return false;
		}
		if ($f === self::DEFAULT_FOLDER) {
			$this->config->deleteUserValue($uid, self::APP, self::FOLDER_KEY);
		} else {
			$this->config->setUserValue($uid, self::APP, self::FOLDER_KEY, $f);
		}
		return true;
	}

	/** Most sync files read per request while building or updating the index (0 = only the time budget). */
	public function step(): int {
		return max(0, (int)$this->appConfig->getValueString(self::APP, self::STEP_KEY, '1000'));
	}
}
