<?php

declare(strict_types=1);

namespace OCA\Note4All\Service;

use OCA\Note4All\Online\Index;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Security\ICrypto;
use OCP\Security\IHasher;
use OCP\Security\ISecureRandom;
use Psr\Log\LoggerInterface;

/**
 * Share by link (0.3): links to a note, a notebook (optionally with its sub-notebooks) or a tag of the owner's
 * Joplin data, shown read only on a public page (ShareController). Only this table is written here; never a file.
 *
 * - Token: 43 characters [A-Za-z0-9] from ISecureRandom (256 bit). Found only by its SHA-256 (`token_hash`, unique).
 *   For "copy the link again" (F2) it is also stored encrypted with ICrypto (authenticated, keyed by the instance
 *   secret of config.php; the app keeps no key). If the secret changed, copying fails ("new link needed") while the
 *   link itself stays valid. A database dump alone reveals no link.
 * - Expiry: every link has one (no "never"), 1 day up to the admin's maximum, which is itself capped at 90 days (F7);
 *   enforced here, not only in the dialog. Extending is possible at any time (again up to the maximum from now). A
 *   maximum lowered later ends a link at its last change + the new maximum (effectiveExpiry).
 * - Password: only IHasher's hash; after the right password the page sets a cookie bound to the link (cookieValue).
 *   After MAX_FAILS wrong passwords the link is locked for LOCK_SECONDS (shown in the owner's list). Nothing is logged
 *   while a link is visited: Nextcloud adds the request's URL, and so the token, to every log entry.
 * - Deactivate / activate, new link (old token invalid at once; expiry, password and counter stay), revoke (row
 *   deleted). Counter and last access per link, no IP address (F8).
 */
class Shares {
	public const KINDS = ['note', 'folder', 'tag'];
	public const HARD_MAX_DAYS = 90;
	public const TOKEN_LENGTH = 43;
	public const MAX_FAILS = 10;
	public const LOCK_SECONDS = 900;
	public const COOKIE_TTL = 12 * 3600;
	/** Expired links are deleted this long after their end (they stay listed as expired until then). */
	public const PURGE_AFTER = 30 * 86400;
	private const TABLE = 'note4all_shares';
	private const TOKEN_RE = '/^[A-Za-z0-9]{43}\z/';
	private const COLUMNS = ['id', 'uid', 'kind', 'item_id', 'with_sub', 'token_hash', 'pw_hash', 'active', 'show_name', 'created',
		'changed', 'expires', 'last_access', 'hits', 'fail_count', 'locked_until', 'geo'];

	public function __construct(
		private IDBConnection $db,
		private ISecureRandom $random,
		private ITimeFactory $time,
		private ICrypto $crypto,
		private IHasher $hasher,
		private ShareSettings $settings,
		private Index $index,
		private LoggerInterface $logger,
		private ShareCache $cache,
	) {
	}

	/** @var array<string, bool> per request: may the user share the sync folder further (Index::syncFolderShareable) */
	private array $shareable = [];

	/** The user's sync folder may be shared further (not a folder shared with the user without that right). */
	public function folderShareable(string $uid): bool {
		return $this->shareable[$uid] ??= $this->index->syncFolderShareable($uid);
	}

	// ---- Rules (pure) ----

	public static function newToken(ISecureRandom $random): string {
		return $random->generate(self::TOKEN_LENGTH, ISecureRandom::CHAR_ALPHANUMERIC);
	}

	public static function validToken(string $token): bool {
		return (bool)preg_match(self::TOKEN_RE, $token);
	}

	public static function hashToken(#[\SensitiveParameter] string $token): string {
		return hash('sha256', $token);
	}

	/** The admin's maximum in days, within 1 .. HARD_MAX_DAYS. */
	public static function maxDays(int $admin): int {
		return max(1, min(self::HARD_MAX_DAYS, $admin));
	}

	/** End of a link valid $days from $now, or null if $days is not within 1 .. maxDays($maxDays). */
	public static function expiry(int $now, int $days, int $maxDays): ?int {
		return $days >= 1 && $days <= self::maxDays($maxDays) ? $now + $days * 86400 : null;
	}

	/**
	 * End of a link under the admin's current maximum: its own end, but at most the maximum after its last change
	 * (creation, or a change by its owner). A maximum lowered later so ends existing links early; setting the
	 * expiry again (within the maximum) brings the link back.
	 */
	public static function effectiveExpiry(int $expires, int $created, int $changed, int $maxDays): int {
		return min($expires, max($created, $changed) + self::maxDays($maxDays) * 86400);
	}

	/** Cookie after the right password: "<end>.<HMAC>" over the share, its token, its password hash and the end. */
	public static function cookieValue(#[\SensitiveParameter] string $key, int $id, string $tokenHash, string $pwHash, int $until): string {
		return $until . '.' . hash_hmac('sha256', $id . '|' . $tokenHash . '|' . $pwHash . '|' . $until, $key);
	}

	public static function cookieValid(#[\SensitiveParameter] string $key, string $value, int $id, string $tokenHash, string $pwHash, int $now): bool {
		if ($pwHash === '' || !preg_match('/^([0-9]{1,12})\.[0-9a-f]{64}\z/', $value, $m) || (int)$m[1] < $now) {
			return false;
		}
		return hash_equals(self::cookieValue($key, $id, $tokenHash, $pwHash, (int)$m[1]), $value);
	}

	// ---- Owner's operations ----

	/**
	 * A new link. $days: validity from now; $password: null or '' = none (refused if the admin requires one).
	 * Whether the item exists and may be shown is decided on every visit (ShareScope); an id the owner does not have
	 * simply shows "not valid".
	 * @return array{id: int, token: string}
	 * @throws \InvalidArgumentException with the reason: not-allowed, reshare, kind, item, days, password, limit
	 */
	public function create(string $uid, string $kind, string $itemId, bool $withSub, int $days, #[\SensitiveParameter] ?string $password, bool $showName, bool $geo = false): array {
		if (!$this->settings->mayShare($uid)) {
			throw new \InvalidArgumentException('not-allowed');
		}
		if (!$this->folderShareable($uid)) {
			throw new \InvalidArgumentException('reshare');
		}
		if (!in_array($kind, self::KINDS, true) || ($kind === 'folder' && !$this->settings->foldersAllowed())
			|| ($kind === 'tag' && !$this->settings->tagsAllowed())) {
			throw new \InvalidArgumentException('kind');
		}
		if (!preg_match('/^[0-9a-f]{32}\z/', $itemId)) {
			throw new \InvalidArgumentException('item');
		}
		$now = $this->time->getTime();
		$expires = self::expiry($now, $days, $this->settings->maxDays());
		if ($expires === null) {
			throw new \InvalidArgumentException('days');
		}
		$password = (string)$password;
		if ($password === '' && $this->settings->passwordRequired($uid)) {
			throw new \InvalidArgumentException('password');
		}
		if ($this->countActive($uid) >= $this->settings->maxPerUser()) {
			throw new \InvalidArgumentException('limit');
		}
		$token = self::newToken($this->random);
		$q = $this->db->getQueryBuilder();
		$q->insert(self::TABLE)->values([
			'uid' => $q->createNamedParameter($uid),
			'kind' => $q->createNamedParameter($kind),
			'item_id' => $q->createNamedParameter($itemId),
			'with_sub' => $q->createNamedParameter($kind === 'folder' && $withSub ? 1 : 0, IQueryBuilder::PARAM_INT),
			'token_hash' => $q->createNamedParameter(self::hashToken($token)),
			'token_enc' => $q->createNamedParameter($this->crypto->encrypt($token)),
			'pw_hash' => $q->createNamedParameter($password === '' ? null : $this->hasher->hash($password), $password === '' ? IQueryBuilder::PARAM_NULL : IQueryBuilder::PARAM_STR),
			'active' => $q->createNamedParameter(1, IQueryBuilder::PARAM_INT),
			'show_name' => $q->createNamedParameter($showName ? 1 : 0, IQueryBuilder::PARAM_INT),
			'geo' => $q->createNamedParameter($geo ? 1 : 0, IQueryBuilder::PARAM_INT),
			'created' => $q->createNamedParameter($now, IQueryBuilder::PARAM_INT),
			'changed' => $q->createNamedParameter($now, IQueryBuilder::PARAM_INT),
			'expires' => $q->createNamedParameter($expires, IQueryBuilder::PARAM_INT),
		])->executeStatement();
		$id = $q->getLastInsertId();
		$this->logger->info('Note4ALL: share link ' . $id . ' created (' . $kind . ') by ' . $uid);
		return ['id' => $id, 'token' => $token];
	}

	/** The owner's links (no token, no hashes; `password`: whether one is set). @return list<array> */
	public function listFor(string $uid): array {
		$q = $this->db->getQueryBuilder();
		$rows = $q->select(...self::COLUMNS)->from(self::TABLE)
			->where($q->expr()->eq('uid', $q->createNamedParameter($uid)))
			->orderBy('id')->executeQuery()->fetchAll();
		return array_map([$this, 'public'], $rows);
	}

	/** One link of the owner (as listFor), or null. */
	public function get(string $uid, int $id): ?array {
		$row = $this->row($uid, $id);
		return $row === null ? null : $this->public($row);
	}

	public function setActive(string $uid, int $id, bool $active): bool {
		return $this->change($uid, $id, ['active' => $active ? 1 : 0], $active ? 'activated' : 'deactivated');
	}

	/** New end, $days from now (within the admin's maximum, never over 90 days). */
	public function setExpiry(string $uid, int $id, int $days): bool {
		$expires = self::expiry($this->time->getTime(), $days, $this->settings->maxDays());
		return $expires !== null && $this->change($uid, $id, ['expires' => $expires], 'expiry changed');
	}

	/** New password, or none ('' / null; refused if the admin requires one). Cookies of the old password end. */
	public function setPassword(string $uid, int $id, #[\SensitiveParameter] ?string $password): bool {
		$password = (string)$password;
		if ($password === '' && $this->settings->passwordRequired($uid)) {
			return false;
		}
		return $this->change($uid, $id, ['pw_hash' => $password === '' ? null : $this->hasher->hash($password), 'fail_count' => 0, 'locked_until' => 0], 'password changed');
	}

	public function setShowName(string $uid, int $id, bool $show): bool {
		return $this->change($uid, $id, ['show_name' => $show ? 1 : 0], 'name display changed');
	}

	/** "Share location data" (0.5): on, images go out as they are; off (default), without location and photo data. */
	public function setGeo(string $uid, int $id, bool $geo): bool {
		return $this->change($uid, $id, ['geo' => $geo ? 1 : 0], $geo ? 'location data shared' : 'location data not shared');
	}

	/** New token: the old link is invalid at once; expiry, password and counter stay. The new token, or null. */
	public function renew(string $uid, int $id): ?string {
		$token = self::newToken($this->random);
		$ok = $this->change($uid, $id, ['token_hash' => self::hashToken($token), 'token_enc' => $this->crypto->encrypt($token)], 'renewed');
		return $ok ? $token : null;
	}

	/** Deletes the link for good. */
	public function revoke(string $uid, int $id): bool {
		$q = $this->db->getQueryBuilder();
		$n = $q->delete(self::TABLE)->where($q->expr()->eq('id', $q->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('uid', $q->createNamedParameter($uid)))->executeStatement();
		if ($n > 0) {
			$this->cache->delete($id);
			$this->logger->info('Note4ALL: share link ' . $id . ' revoked by ' . $uid);
		}
		return $n > 0;
	}

	/**
	 * The token of the owner's link, to copy it again; null if it is not the owner's link, or if it cannot be
	 * decrypted any more (instance secret changed): then only a new link helps.
	 * @return array{token: ?string}|null null: no such link of this owner
	 */
	public function copy(string $uid, int $id): ?array {
		$q = $this->db->getQueryBuilder();
		$row = $q->select('token_hash', 'token_enc')->from(self::TABLE)
			->where($q->expr()->eq('id', $q->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('uid', $q->createNamedParameter($uid)))->executeQuery()->fetch();
		if ($row === false) {
			return null;
		}
		try {
			$token = $this->crypto->decrypt((string)$row['token_enc']);
		} catch (\Throwable $e) {
			return ['token' => null];
		}
		return ['token' => self::validToken($token) && hash_equals((string)$row['token_hash'], self::hashToken($token)) ? $token : null];
	}

	// ---- Public side ----

	/**
	 * The link of a token, if it exists, is active and has not expired (row with token_hash and pw_hash), else null.
	 * Whether its owner may share and what it shows is checked by the caller.
	 */
	public function find(#[\SensitiveParameter] string $token): ?array {
		if (!self::validToken($token)) {
			return null;
		}
		$q = $this->db->getQueryBuilder();
		$row = $q->select(...self::COLUMNS)->from(self::TABLE)
			->where($q->expr()->eq('token_hash', $q->createNamedParameter(self::hashToken($token))))
			->executeQuery()->fetch();
		if ($row === false) {
			return null;
		}
		foreach (['id', 'with_sub', 'active', 'show_name', 'created', 'changed', 'expires', 'last_access', 'hits', 'fail_count', 'locked_until', 'geo'] as $k) {
			$row[$k] = (int)$row[$k];
		}
		$row['expires'] = self::effectiveExpiry($row['expires'], $row['created'], $row['changed'], $this->settings->maxDays());
		if ($row['active'] !== 1 || $row['expires'] <= $this->time->getTime()) {
			return null;
		}
		$row['pw_hash'] = (string)($row['pw_hash'] ?? '');
		return $row;
	}

	/** Counts a visit of a page of the link (no IP, F8). */
	public function countHit(int $id): void {
		$q = $this->db->getQueryBuilder();
		$q->update(self::TABLE)->set('hits', $q->func()->add('hits', $q->createNamedParameter(1, IQueryBuilder::PARAM_INT)))
			->set('last_access', $q->createNamedParameter($this->time->getTime(), IQueryBuilder::PARAM_INT))
			->where($q->expr()->eq('id', $q->createNamedParameter($id, IQueryBuilder::PARAM_INT)))->executeStatement();
	}

	public function locked(array $row): bool {
		return $row['locked_until'] > $this->time->getTime();
	}

	/** Whether the link is locked now, read fresh from the table (wrong passwords may arrive at the same time). */
	public function lockedNow(int $id): bool {
		$q = $this->db->getQueryBuilder();
		$until = $q->select('locked_until')->from(self::TABLE)
			->where($q->expr()->eq('id', $q->createNamedParameter($id, IQueryBuilder::PARAM_INT)))->executeQuery()->fetchOne();
		return $until !== false && (int)$until > $this->time->getTime();
	}

	public function passwordMatches(array $row, #[\SensitiveParameter] string $password): bool {
		return $row['pw_hash'] !== '' && $this->hasher->verify($password, $row['pw_hash']);
	}

	/**
	 * A wrong password: counted in the table itself (fail_count + 1, so parallel attempts are all counted); the
	 * MAX_FAILS-th locks the link for LOCK_SECONDS and starts the count again (one conditional update: only one of
	 * parallel attempts sets the lock).
	 */
	public function passwordFailed(array $row): void {
		$id = $row['id'];
		$q = $this->db->getQueryBuilder();
		$q->update(self::TABLE)->set('fail_count', $q->createFunction($q->getColumnName('fail_count') . ' + 1'))
			->where($q->expr()->eq('id', $q->createNamedParameter($id, IQueryBuilder::PARAM_INT)))->executeStatement();
		$q = $this->db->getQueryBuilder();
		$fails = (int)$q->select('fail_count')->from(self::TABLE)
			->where($q->expr()->eq('id', $q->createNamedParameter($id, IQueryBuilder::PARAM_INT)))->executeQuery()->fetchOne();
		if ($fails < self::MAX_FAILS) {
			return;
		}
		$q = $this->db->getQueryBuilder();
		// No log entry here: Nextcloud adds the request's URL (with the token) to every entry, at any level. The owner's
		// list shows the lock.
		$q->update(self::TABLE)
			->set('locked_until', $q->createNamedParameter($this->time->getTime() + self::LOCK_SECONDS, IQueryBuilder::PARAM_INT))
			->set('fail_count', $q->createNamedParameter(0, IQueryBuilder::PARAM_INT))
			->where($q->expr()->eq('id', $q->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->gte('fail_count', $q->createNamedParameter(self::MAX_FAILS, IQueryBuilder::PARAM_INT)))->executeStatement();
	}

	public function passwordAccepted(array $row): void {
		if ($row['fail_count'] !== 0) {
			$this->set($row['id'], ['fail_count' => 0]);
		}
	}

	/** Key of the password cookies: derived from the instance secret (changes with it). */
	public function cookieKey(): string {
		return bin2hex($this->crypto->calculateHMAC('note4all share cookie'));
	}

	// ---- Life cycle ----

	/** All links of a user (the user was deleted). */
	public function deleteForUser(string $uid): void {
		$q = $this->db->getQueryBuilder();
		$q->delete(self::TABLE)->where($q->expr()->eq('uid', $q->createNamedParameter($uid)))->executeStatement();
		$this->pruneCache();
	}

	/**
	 * All links (the admin's "Delete all links"). Not on disabling or removing the app: Nextcloud runs an app's uninstall
	 * steps on both and cannot tell them apart, and links survive disabling.
	 */
	public function deleteAll(): void {
		$this->db->getQueryBuilder()->delete(self::TABLE)->executeStatement();
		$this->cache->deleteAll();
	}

	/**
	 * Number of links: all stored, and active now (not deactivated, not ended under the admin's current maximum;
	 * admin page). @return array{all: int, active: int}
	 */
	public function countAll(): array {
		$all = $active = 0;
		$now = $this->time->getTime();
		foreach ($this->ends(null) as [, $end, $on]) {
			$all++;
			$active += $on && $end > $now ? 1 : 0;
		}
		return ['all' => $all, 'active' => $active];
	}

	/** Links that ended more than PURGE_AFTER ago (their end under the admin's current maximum, effectiveExpiry). */
	public function purgeExpired(): void {
		$cut = $this->time->getTime() - self::PURGE_AFTER;
		$old = [];
		foreach ($this->ends(null) as [$id, $end]) {
			if ($end < $cut) {
				$old[] = $id;
			}
		}
		foreach (array_chunk($old, 500) as $ids) {
			$q = $this->db->getQueryBuilder();
			$q->delete(self::TABLE)->where($q->expr()->in('id', $q->createNamedParameter($ids, IQueryBuilder::PARAM_INT_ARRAY)))->executeStatement();
		}
		$this->pruneCache(); // also leftovers (e.g. a copy cached while its link was revoked)
	}

	/** Cleaned copies (ShareCache) only of links that still exist, are active and have not ended. */
	private function pruneCache(): void {
		$now = $this->time->getTime();
		$this->cache->keepOnly(array_values(array_map(fn (array $e) => $e[0], array_filter($this->ends(null), fn (array $e) => $e[2] && $e[1] > $now))), $now);
	}

	/** The user's links that have not ended (under the admin's current maximum; deactivated ones count too). */
	private function countActive(string $uid): int {
		$now = $this->time->getTime();
		return count(array_filter($this->ends($uid), fn (array $e): bool => $e[1] > $now));
	}

	/**
	 * Id, end under the admin's current maximum and active flag of every link (of $uid, or of all users).
	 * @return list<array{0: int, 1: int, 2: bool}>
	 */
	private function ends(?string $uid): array {
		$max = $this->settings->maxDays();
		$q = $this->db->getQueryBuilder();
		$q->select('id', 'expires', 'created', 'changed', 'active')->from(self::TABLE);
		if ($uid !== null) {
			$q->where($q->expr()->eq('uid', $q->createNamedParameter($uid)));
		}
		$out = [];
		$res = $q->executeQuery();
		while (($r = $res->fetch()) !== false) {
			$out[] = [(int)$r['id'], self::effectiveExpiry((int)$r['expires'], (int)$r['created'], (int)$r['changed'], $max), (int)$r['active'] === 1];
		}
		$res->closeCursor();
		return $out;
	}

	private function row(string $uid, int $id): ?array {
		$q = $this->db->getQueryBuilder();
		$row = $q->select(...self::COLUMNS)->from(self::TABLE)
			->where($q->expr()->eq('id', $q->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('uid', $q->createNamedParameter($uid)))->executeQuery()->fetch();
		return $row === false ? null : $row;
	}

	/**
	 * A link for its owner. `expires`: its end under the admin's current maximum (effectiveExpiry; also Nextcloud's
	 * enforced expiry). `reason`: why a rule made stricter later stops it: 'reshare' (the sync folder is shared with
	 * the owner without the right to share it again), 'password' (password now required by the app's or Nextcloud's
	 * settings, the link has none), 'max-days' (ended by a lowered maximum), else ''.
	 */
	private function public(array $row): array {
		$now = $this->time->getTime();
		$password = (string)($row['pw_hash'] ?? '') !== '';
		$expires = self::effectiveExpiry((int)$row['expires'], (int)$row['created'], (int)$row['changed'], $this->settings->maxDays());
		$reason = !$this->folderShareable((string)$row['uid']) ? 'reshare'
			: (!$password && $this->settings->passwordRequired((string)$row['uid']) ? 'password'
			: ($expires < (int)$row['expires'] && $expires <= $now ? 'max-days' : ''));
		return ['id' => (int)$row['id'], 'kind' => (string)$row['kind'], 'item' => (string)$row['item_id'], 'withSub' => (int)$row['with_sub'] === 1,
			'active' => (int)$row['active'] === 1, 'showName' => (int)$row['show_name'] === 1, 'geo' => (int)($row['geo'] ?? 0) === 1, 'password' => $password,
			'created' => (int)$row['created'], 'changed' => (int)$row['changed'], 'expires' => $expires, 'reason' => $reason,
			'lastAccess' => (int)$row['last_access'], 'hits' => (int)$row['hits'], 'locked' => (int)$row['locked_until'] > $now];
	}

	/** Changes columns of the owner's link (and its time of change); false if there is no such link. */
	private function change(string $uid, int $id, array $set, string $what): bool {
		if ($this->row($uid, $id) === null) {
			return false;
		}
		$this->set($id, $set + ['changed' => $this->time->getTime()]);
		$this->logger->info('Note4ALL: share link ' . $id . ' ' . $what . ' by ' . $uid);
		return true;
	}

	private function set(int $id, array $set): void {
		$q = $this->db->getQueryBuilder();
		$q->update(self::TABLE);
		foreach ($set as $k => $v) {
			$q->set($k, $q->createNamedParameter($v, match (true) {
				$v === null => IQueryBuilder::PARAM_NULL,
				is_int($v) => IQueryBuilder::PARAM_INT,
				default => IQueryBuilder::PARAM_STR,
			}));
		}
		$q->where($q->expr()->eq('id', $q->createNamedParameter($id, IQueryBuilder::PARAM_INT)))->executeStatement();
	}
}
