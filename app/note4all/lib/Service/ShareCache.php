<?php

declare(strict_types=1);

namespace OCA\Note4All\Service;

use OCA\Note4All\Online\ImageMeta;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFolder;
use Psr\Log\LoggerInterface;

/**
 * Cleaned copies of pictures on shared links (critic 0.5 E3 L2): a picture without location and photo data is made
 * once per file version, not on every request. In the app's app data only (never in the users' files), one folder per
 * link (`sharecache-<link id>`): nothing cleaned for one link is ever served for another one, also not of the same
 * owner. Keyed by the attachment's Nextcloud file id, its ETag (a changed file is a new key) and ImageMeta::CLEANER
 * (a changed cleaner makes new copies). A file that could not be cleaned is remembered as such (empty entry).
 * Bounded: at most PER_LINK bytes per link (the oldest copies go first) and TOTAL bytes for all links (above it,
 * nothing more is cached: cleaned on each request as before). Removed with the link (revoke, purge, the owner's
 * deletion, "delete all links"; leftovers by the daily purge) and when the app is disabled.
 * Best effort: any error of the app data means "not cached", never a failed answer.
 */
class ShareCache {
	public const PER_LINK = 64 * 1024 * 1024;
	public const TOTAL = 512 * 1024 * 1024;
	private const PREFIX = 'sharecache-';
	private IAppData $appData;

	public function __construct(
		IAppDataFactory $appDataFactory,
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
		$size = strlen($bytes);
		if ($size > ImageMeta::MAX_CLEAN || $size > self::PER_LINK) {
			return;
		}
		try {
			$total = 0;
			$mine = [];
			foreach ($this->folders() as $name => $dir) {
				foreach ($dir->getDirectoryListing() as $f) {
					$total += $f->getSize();
					if ($name === self::PREFIX . $link) {
						$mine[] = $f;
					}
				}
			}
			usort($mine, fn ($a, $b) => $a->getMTime() <=> $b->getMTime());
			$own = array_sum(array_map(fn ($f) => $f->getSize(), $mine));
			while ($mine !== [] && ($own + $size > self::PER_LINK || $total + $size > self::TOTAL)) {
				$old = array_shift($mine);
				$own -= $old->getSize();
				$total -= $old->getSize();
				$old->delete();
			}
			if ($own + $size > self::PER_LINK || $total + $size > self::TOTAL) {
				return; // full with copies of other links: not cached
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

	/** Everything except the copies of these links (the links that still exist). @param list<int> $links */
	public function keepOnly(array $links): void {
		$keep = array_flip(array_map(fn ($id) => self::PREFIX . $id, $links));
		try {
			foreach ($this->folders() as $name => $dir) {
				if (!isset($keep[$name])) {
					$dir->delete();
				}
			}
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
