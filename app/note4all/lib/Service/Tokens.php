<?php

declare(strict_types=1);

namespace OCA\Note4All\Service;

use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Security\ISecureRandom;

/**
 * Login of the web app on the notes address (D-b83). Two kinds of secrets, both 256 bit, stored only as SHA-256:
 *
 * - code: one-time hand-over code. Issued on the Nextcloud address to the logged-in user, bound to the notes address
 *   it is valid for and to the Nextcloud address that issued it, valid CODE_TTL seconds, deleted on the first
 *   attempt to use it (successful or not), so it can never be replayed.
 * - token: the web app's login on the notes address (HttpOnly session cookie there). Bound to the notes address and
 *   to the Nextcloud login it was opened from (`parent`: the id of that login's Nextcloud auth token); valid only
 *   for the app's sync passthrough (the user's sync folder `Joplin/`). It is no Nextcloud login and no app
 *   password: Nextcloud's WebDAV, OCS and pages do not know it. Ends with its Nextcloud login (logout, session
 *   revoked or expired: the parent token is gone), after TOKEN_IDLE without use, after TOKEN_MAX in any case, on
 *   "sign out everywhere", on a password change and when the user is deleted or disabled.
 *
 * Abuse by other sites (they can open the entry page in the user's browser, which then hands over by itself): at most
 * CODE_RATE codes per user in RATE_WINDOW, and a new token never pushes out one in use (only tokens unused for
 * EVICT_IDLE make room; otherwise the new login is refused).
 */
class Tokens {
	public const CODE_TTL = 60;
	public const TOKEN_IDLE = 7 * 86400;
	public const TOKEN_MAX = 30 * 86400;
	/** Tokens kept per user (each opening from Nextcloud creates one). */
	public const PER_USER = 20;
	/** Only tokens unused this long make room for a new one. */
	public const EVICT_IDLE = 86400;
	/** Codes per user and window. */
	public const CODE_RATE = 30;
	public const RATE_WINDOW = 600;
	private const TABLE = 'note4all_tokens';

	public function __construct(
		private IDBConnection $db,
		private ISecureRandom $random,
		private ITimeFactory $time,
	) {
	}

	private function secret(): string {
		return $this->random->generate(64, '0123456789abcdef');
	}

	private static function hash(#[\SensitiveParameter] string $secret): string {
		return hash('sha256', $secret);
	}

	private function insert(string $kind, string $uid, #[\SensitiveParameter] string $secret, string $origin, ?string $issuer, int $ttl, ?int $parent): void {
		$now = $this->time->getTime();
		$q = $this->db->getQueryBuilder();
		$q->insert(self::TABLE)->values([
			'kind' => $q->createNamedParameter($kind),
			'uid' => $q->createNamedParameter($uid),
			'hash' => $q->createNamedParameter(self::hash($secret)),
			'origin' => $q->createNamedParameter($origin),
			'issuer' => $q->createNamedParameter($issuer),
			'created' => $q->createNamedParameter($now, IQueryBuilder::PARAM_INT),
			'expires' => $q->createNamedParameter($now + $ttl, IQueryBuilder::PARAM_INT),
			'last_used' => $q->createNamedParameter($now, IQueryBuilder::PARAM_INT),
			'parent' => $q->createNamedParameter($parent, $parent === null ? IQueryBuilder::PARAM_NULL : IQueryBuilder::PARAM_INT),
		])->executeStatement();
	}

	/**
	 * A new hand-over code for $uid, valid on the notes address $notes, issued on the Nextcloud address $issuer from
	 * the Nextcloud login whose auth token has the id $parent; null if the user had CODE_RATE codes in RATE_WINDOW.
	 */
	public function issueCode(string $uid, string $notes, string $issuer, int $parent): ?string {
		$this->purge();
		$q = $this->db->getQueryBuilder();
		$n = (int)$q->select($q->func()->count('*'))->from(self::TABLE)
			->where($q->expr()->eq('uid', $q->createNamedParameter($uid)))
			->andWhere($q->expr()->in('kind', $q->createNamedParameter(['code', 'used'], IQueryBuilder::PARAM_STR_ARRAY)))
			->andWhere($q->expr()->gte('created', $q->createNamedParameter($this->time->getTime() - self::RATE_WINDOW, IQueryBuilder::PARAM_INT)))
			->executeQuery()->fetchOne();
		if ($n >= self::CODE_RATE) {
			return null;
		}
		$code = $this->secret();
		$this->insert('code', $uid, $code, $notes, $issuer, self::CODE_TTL, $parent);
		return $code;
	}

	/**
	 * Takes a code out of the store (whatever happens next, it is used up) and returns it if it was still valid:
	 * ['uid' => …, 'origin' => notes address, 'issuer' => Nextcloud address, 'parent' => auth token id], or null.
	 * The update decides: of two concurrent requests with the same code only one gets it. (Used codes stay until
	 * RATE_WINDOW is over, only for counting.)
	 */
	public function takeCode(#[\SensitiveParameter] string $code): ?array {
		if (!preg_match('/^[0-9a-f]{64}\z/', $code)) {
			return null;
		}
		$q = $this->db->getQueryBuilder();
		$row = $q->select('id', 'uid', 'origin', 'issuer', 'expires', 'parent')->from(self::TABLE)
			->where($q->expr()->eq('hash', $q->createNamedParameter(self::hash($code))))
			->andWhere($q->expr()->eq('kind', $q->createNamedParameter('code')))
			->executeQuery()->fetch();
		if ($row === false) {
			return null;
		}
		$d = $this->db->getQueryBuilder();
		$gone = $d->update(self::TABLE)->set('kind', $d->createNamedParameter('used'))
			->where($d->expr()->eq('id', $d->createNamedParameter((int)$row['id'], IQueryBuilder::PARAM_INT)))
			->andWhere($d->expr()->eq('kind', $d->createNamedParameter('code')))
			->executeStatement();
		if ($gone !== 1 || (int)$row['expires'] < $this->time->getTime() || $row['parent'] === null) {
			return null;
		}
		return ['uid' => (string)$row['uid'], 'origin' => (string)$row['origin'], 'issuer' => (string)$row['issuer'], 'parent' => (int)$row['parent']];
	}

	/**
	 * A new token for $uid on the notes address $notes, from the Nextcloud login with the auth token id $parent.
	 * At most PER_USER tokens per user: to make room only tokens unused for EVICT_IDLE go (least recently used
	 * first); if there are none, null (the new login is refused, the ones in use stay).
	 */
	public function issueToken(string $uid, string $notes, int $parent): ?string {
		// Opening the app again from the same Nextcloud login (that is: the same browser) replaces its notes token, and
		// tokens of ended Nextcloud logins are dead anyway: neither counts against the limit below.
		// (Tokens only: used codes stay for the issuing limit.)
		$same = $this->db->getQueryBuilder();
		$same->delete(self::TABLE)->where($same->expr()->eq('parent', $same->createNamedParameter($parent, IQueryBuilder::PARAM_INT)))
			->andWhere($same->expr()->eq('kind', $same->createNamedParameter('token')))->executeStatement();
		$dead = $this->db->getQueryBuilder();
		$ids = $dead->select('t.id')->from(self::TABLE, 't')
			->leftJoin('t', 'authtoken', 'a', $dead->expr()->andX($dead->expr()->eq('a.id', 't.parent'), $dead->expr()->eq('a.uid', 't.uid')))
			->where($dead->expr()->eq('t.uid', $dead->createNamedParameter($uid)))
			->andWhere($dead->expr()->eq('t.kind', $dead->createNamedParameter('token')))
			->andWhere($dead->expr()->isNull('a.id'))
			->executeQuery()->fetchAll(\PDO::FETCH_COLUMN);
		if ($ids !== []) {
			$d = $this->db->getQueryBuilder();
			$d->delete(self::TABLE)->where($d->expr()->in('id', $d->createNamedParameter(array_map('intval', $ids), IQueryBuilder::PARAM_INT_ARRAY)))->executeStatement();
		}
		$q = $this->db->getQueryBuilder();
		$rows = $q->select('id', 'last_used')->from(self::TABLE)
			->where($q->expr()->eq('uid', $q->createNamedParameter($uid)))
			->andWhere($q->expr()->eq('kind', $q->createNamedParameter('token')))
			->orderBy('last_used', 'ASC')->addOrderBy('id', 'ASC')->executeQuery()->fetchAll();
		$excess = count($rows) - self::PER_USER + 1;
		if ($excess > 0) {
			$idle = $this->time->getTime() - self::EVICT_IDLE;
			$old = [];
			foreach ($rows as $r) {
				if (count($old) < $excess && (int)$r['last_used'] < $idle) {
					$old[] = (int)$r['id'];
				}
			}
			if (count($old) < $excess) {
				return null;
			}
			$d = $this->db->getQueryBuilder();
			$d->delete(self::TABLE)->where($d->expr()->in('id', $d->createNamedParameter($old, IQueryBuilder::PARAM_INT_ARRAY)))->executeStatement();
		}
		$token = $this->secret();
		$this->insert('token', $uid, $token, $notes, null, self::TOKEN_MAX, $parent);
		return $token;
	}

	/**
	 * The user of a valid token for the notes address $notes, or null. Marks it used. Valid means also: the Nextcloud
	 * login it came from still exists (its auth token; Nextcloud deletes it on logout, when the session is revoked
	 * and when the session has expired).
	 */
	public function user(#[\SensitiveParameter] string $token, string $notes): ?string {
		if (!preg_match('/^[0-9a-f]{64}\z/', $token)) {
			return null;
		}
		$now = $this->time->getTime();
		$q = $this->db->getQueryBuilder();
		$row = $q->select('t.id', 't.uid', 't.origin', 't.expires', 't.last_used')->selectAlias('a.id', 'login')
			->from(self::TABLE, 't')
			->leftJoin('t', 'authtoken', 'a', $q->expr()->andX($q->expr()->eq('a.id', 't.parent'), $q->expr()->eq('a.uid', 't.uid')))
			->where($q->expr()->eq('t.hash', $q->createNamedParameter(self::hash($token))))
			->andWhere($q->expr()->eq('t.kind', $q->createNamedParameter('token')))
			->executeQuery()->fetch();
		if ($row === false || $row['login'] === null || !hash_equals((string)$row['origin'], $notes)
			|| (int)$row['expires'] < $now || (int)$row['last_used'] + self::TOKEN_IDLE < $now) {
			return null;
		}
		if ((int)$row['last_used'] < $now - 60) {
			$u = $this->db->getQueryBuilder();
			$u->update(self::TABLE)->set('last_used', $u->createNamedParameter($now, IQueryBuilder::PARAM_INT))
				->where($u->expr()->eq('id', $u->createNamedParameter((int)$row['id'], IQueryBuilder::PARAM_INT)))->executeStatement();
		}
		return (string)$row['uid'];
	}

	/** Ends one token (no matter whose). */
	public function revokeToken(#[\SensitiveParameter] string $token): void {
		$q = $this->db->getQueryBuilder();
		$q->delete(self::TABLE)->where($q->expr()->eq('hash', $q->createNamedParameter(self::hash($token))))->executeStatement();
	}

	/** Ends the codes and tokens that came from the Nextcloud login with the auth token id $parent. */
	public function revokeParent(int $parent): void {
		$q = $this->db->getQueryBuilder();
		$q->delete(self::TABLE)->where($q->expr()->eq('parent', $q->createNamedParameter($parent, IQueryBuilder::PARAM_INT)))->executeStatement();
	}

	/** Ends all codes and tokens of a user. */
	public function revokeUser(string $uid): void {
		$q = $this->db->getQueryBuilder();
		$q->delete(self::TABLE)->where($q->expr()->eq('uid', $q->createNamedParameter($uid)))->executeStatement();
	}

	/** Ends all codes and tokens (the notes address changed). */
	public function revokeAll(): void {
		$this->db->getQueryBuilder()->delete(self::TABLE)->executeStatement();
	}

	/** Removes what has expired. */
	public function purge(): void {
		$now = $this->time->getTime();
		$q = $this->db->getQueryBuilder();
		$q->delete(self::TABLE)
			->where($q->expr()->andX(
				$q->expr()->eq('kind', $q->createNamedParameter('token')),
				$q->expr()->lt('expires', $q->createNamedParameter($now, IQueryBuilder::PARAM_INT)),
			))
			->orWhere($q->expr()->andX(
				$q->expr()->neq('kind', $q->createNamedParameter('token')),
				$q->expr()->lt('created', $q->createNamedParameter($now - max(self::RATE_WINDOW, self::CODE_TTL), IQueryBuilder::PARAM_INT)),
			))
			->orWhere($q->expr()->andX(
				$q->expr()->eq('kind', $q->createNamedParameter('token')),
				$q->expr()->lt('last_used', $q->createNamedParameter($now - self::TOKEN_IDLE, IQueryBuilder::PARAM_INT)),
			))->executeStatement();
	}
}
