<?php

declare(strict_types=1);

namespace OCA\Note4All\Service;

use OCA\Note4All\Online\ImageMeta;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFolder;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * Cleaned copies of pictures on shared links (critic 0.5 E3 L2): a picture without location and photo data is made
 * once per file version, not on every request. In the app's app data only (never in the users' files), one folder per
 * link (`sharecache-<link id>`): nothing cleaned for one link is ever served for another one, also not of the same
 * owner. Keyed by the attachment's Nextcloud file id, its ETag (a changed file is a new key) and ImageMeta::CLEANER
 * (a changed cleaner makes new copies). A file that could not be cleaned is remembered as such (empty entry).
 * Bounded: at most PER_LINK bytes per link (the oldest copies go first) and TOTAL bytes for all links, each entry
 * counted as at least MIN_ENTRY bytes; when all is full with other links' copies, nothing is cached for FULL_PAUSE
 * seconds (cleaned on each request as before, without listing the cache each time). Removed with the link (revoke,
 * the owner's deletion, "delete all links"), for links that ended or are deactivated, and copies older than MAX_AGE
 * (a copy of a picture the owner has deleted meanwhile is gone after that, critic 0.5 E3b L5) by the daily purge,
 * and when the app is disabled.
 * Best effort: any error of the app data means "not cached", never a failed answer.
 */
class ShareCache {
	public const PER_LINK = 64 * 1024 * 1024;
	public const TOTAL = 512 * 1024 * 1024;
	public const MIN_ENTRY = 4096;
	public const MAX_AGE = 7 * 24 * 3600;
	private const FULL_PAUSE = 3600;
	private const FULL_KEY = 'share_cache_full_until';
	private const PREFIX = 'sharecache-';
	private IAppData $appData;

	public function __construct(
		IAppDataFactory $appDataFactory,
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
	) {
		$this->appData = $appDataFactory->get('note4all');
	}

	public static function key(int $fileId, string $etag): string {
		return hash('sha256', $fileId . '/' . $etag . '/' . ImageMeta::CLEANER);
	}

	/** The cleaned copy; '' = known not to be cleanable; null = not cached. */
	public function get(int $link, string $key): ?string {
		try {
			return $this->appData->getFolder(self::PREFIX . $link)->getFile($key)->getContent();
		} catch (\Throwable $e) {
			return null;
		}
	}

	/** Remembers the cleaned copy ('' = not cleanable) of a link, within the bounds. */
	public function put(int $link, string $key, string $bytes): void {
		$size = max(self::MIN_ENTRY, strlen($bytes));
		if ($size > ImageMeta::MAX_CLEAN || $size > self::PER_LINK || time() < $this->appConfig->getValueInt('note4all', self::FULL_KEY, 0)) {
			return;
		}
		try {
			$total = 0;
			$mine = [];
			foreach ($this->folders() as $name => $dir) {
				foreach ($dir->getDirectoryListing() as $f) {
					$total += max(self::MIN_ENTRY, $f->getSize());
					if ($name === self::PREFIX . $link) {
						$mine[] = $f;
					}
				}
			}
			usort($mine, fn ($a, $b) => $a->getMTime() <=> $b->getMTime());
			$own = array_sum(array_map(fn ($f) => max(self::MIN_ENTRY, $f->getSize()), $mine));
			while ($mine !== [] && ($own + $size > self::PER_LINK || $total + $size > self::TOTAL)) {
				$old = array_shift($mine);
				$cost = max(self::MIN_ENTRY, $old->getSize());
				$own -= $cost;
				$total -= $cost;
				$old->delete();
			}
			if ($own + $size > self::PER_LINK || $total + $size > self::TOTAL) {
				// full with copies of other links: not cached, and no listing on every request for a while
				$this->appConfig->setValueInt('note4all', self::FULL_KEY, time() + self::FULL_PAUSE);
				return;
			}
			$dir = $this->folder($link);
			try {
				$dir->getFile($key)->putContent($bytes);
			} catch (NotFoundException $e) {
				$dir->newFile($key, $bytes);
			}
		} catch (\Throwable $e) {
			$this->logger->info('Note4ALL: cleaned copy not cached: ' . $e->getMessage());
		}
	}

	/** The cached copies of a link (it was deleted). */
	public function delete(int $link): void {
		try {
			$this->appData->getFolder(self::PREFIX . $link)->delete();
		} catch (\Throwable $e) {
		}
	}

	/**
	 * Everything except the copies of these links (the links that still exist and are active), and of those only the
	 * copies younger than MAX_AGE. @param list<int> $links
	 */
	public function keepOnly(array $links, ?int $now = null): void {
		$keep = array_flip(array_map(fn ($id) => self::PREFIX . $id, $links));
		$cut = ($now ?? time()) - self::MAX_AGE;
		try {
			foreach ($this->folders() as $name => $dir) {
				if (!isset($keep[$name])) {
					$dir->delete();
					continue;
				}
				foreach ($dir->getDirectoryListing() as $f) {
					if ($f->getMTime() < $cut) {
						$f->delete();
					}
				}
			}
		} catch (\Throwable $e) {
		}
		try {
			$this->appConfig->deleteKey('note4all', self::FULL_KEY);
		} catch (\Throwable $e) {
		}
	}

	public function deleteAll(): void {
		$this->keepOnly([]);
	}

	/** @return array<string, ISimpleFolder> the cache folders by name */
	private function folders(): array {
		$out = [];
		foreach ($this->appData->getDirectoryListing() as $dir) {
			if (str_starts_with($dir->getName(), self::PREFIX)) {
				$out[$dir->getName()] = $dir;
			}
		}
		return $out;
	}

	private function folder(int $link): ISimpleFolder {
		try {
			return $this->appData->getFolder(self::PREFIX . $link);
		} catch (NotFoundException $e) {
			return $this->appData->newFolder(self::PREFIX . $link);
		}
	}
}
