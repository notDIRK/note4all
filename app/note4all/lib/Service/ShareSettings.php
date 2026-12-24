<?php

declare(strict_types=1);

namespace OCA\Note4All\Service;

use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\Share\IManager;

/**
 * Admin settings of "share by link" (0.3, entwurf §4): Administration settings > Note4ALL (SettingsController::saveShare),
 * or by occ:
 *   occ config:app:set note4all share_enabled --value=yes            (default: off)
 *   occ config:app:set note4all share_groups --value='["family"]'    (groups whose members may share; empty: nobody)
 *   share_default_days (14), share_max_days (90, never more), share_password_required (yes), share_folders (yes),
 *   share_tags (yes), share_max_per_user (100).
 * Checked on every visit of a link: sharing switched off, the owner disabled, deleted or no longer in an allowed group
 * makes the owner's links show "not valid" at once; the links stay stored and work again when that changes back.
 *
 * Nextcloud's own sharing rules apply in addition (Administration settings > Sharing; the stricter one wins, also at
 * once for existing links): sharing or public links off for the owner (shareapi_enabled, shareapi_allow_links and its
 * excluded groups, shareapi_exclude_groups) = may not share; a password enforced for links
 * (shareapi_enforce_links_password, except its excluded groups) = password required; an expiry enforced for links
 * (shareapi_enforce_expire_date with shareapi_expire_after_n_days) = maximum days at most Nextcloud's; Nextcloud's
 * default expiry, if set, lowers the default days.
 */
class ShareSettings {
	public const APP = 'note4all';
	public const ENABLED = 'share_enabled';
	public const GROUPS = 'share_groups';
	public const DEFAULT_DAYS = 'share_default_days';
	public const MAX_DAYS = 'share_max_days';
	public const PASSWORD = 'share_password_required';
	public const FOLDERS = 'share_folders';
	public const TAGS = 'share_tags';
	public const MAX_PER_USER = 'share_max_per_user';

	public function __construct(
		private IAppConfig $config,
		private IUserManager $users,
		private IGroupManager $groups,
		private IManager $core,
		private IConfig $coreConfig,
	) {
	}

	private function flag(string $key, bool $default): bool {
		$v = strtolower($this->config->getValueString(self::APP, $key, $default ? 'yes' : 'no'));
		return in_array($v, ['yes', '1', 'true'], true);
	}

	private function int(string $key, int $default): int {
		$v = $this->config->getValueString(self::APP, $key, '');
		return ctype_digit($v) ? (int)$v : $default;
	}

	public function enabled(): bool {
		return $this->flag(self::ENABLED, false);
	}

	/** @return list<string> */
	public function groups(): array {
		$v = json_decode($this->config->getValueString(self::APP, self::GROUPS, '[]'), true);
		return is_array($v) ? array_values(array_filter($v, 'is_string')) : [];
	}

	/** The admin's maximum days of this app (admin page). */
	public function ownMaxDays(): int {
		return Shares::maxDays($this->int(self::MAX_DAYS, Shares::HARD_MAX_DAYS));
	}

	/** Nextcloud's enforced maximum days of public links, or null if it enforces none. */
	public function coreMaxDays(): ?int {
		return $this->core->shareApiLinkDefaultExpireDateEnforced() ? Shares::maxDays($this->core->shareApiLinkDefaultExpireDays()) : null;
	}

	/** The maximum that applies: the app's, at most Nextcloud's enforced one. */
	public function maxDays(): int {
		return min($this->ownMaxDays(), $this->coreMaxDays() ?? Shares::HARD_MAX_DAYS);
	}

	/** The admin's default days of this app (admin page). */
	public function ownDefaultDays(): int {
		return max(1, min($this->ownMaxDays(), $this->int(self::DEFAULT_DAYS, 14)));
	}

	/** The default that applies: the app's, at most the maximum and Nextcloud's default expiry if it has one. */
	public function defaultDays(): int {
		$core = $this->core->shareApiLinkDefaultExpireDate() ? Shares::maxDays($this->core->shareApiLinkDefaultExpireDays()) : Shares::HARD_MAX_DAYS;
		return max(1, min($this->maxDays(), $core, $this->int(self::DEFAULT_DAYS, 14)));
	}

	/** The admin's "password required" of this app (admin page). */
	public function ownPasswordRequired(): bool {
		return $this->flag(self::PASSWORD, true);
	}

	/**
	 * Nextcloud enforces a password for public links: for $uid unless the user is in one of its excluded groups; without
	 * $uid regardless of them (the stricter answer).
	 */
	public function corePasswordRequired(?string $uid = null): bool {
		if (!$this->core->shareApiLinkEnforcePassword(false)) {
			return false;
		}
		$user = $uid === null ? null : $this->users->get($uid);
		$excluded = json_decode($this->coreConfig->getAppValue('core', 'shareapi_enforce_links_password_excluded_groups', '[]'), true);
		return $user === null || !is_array($excluded) || $excluded === []
			|| array_intersect(array_filter($excluded, 'is_string'), $this->groups->getUserGroupIds($user)) === [];
	}

	/** A password is required (the app's setting or Nextcloud's, for the owner $uid). */
	public function passwordRequired(?string $uid = null): bool {
		return $this->ownPasswordRequired() || $this->corePasswordRequired($uid);
	}

	public function foldersAllowed(): bool {
		return $this->flag(self::FOLDERS, true);
	}

	public function tagsAllowed(): bool {
		return $this->flag(self::TAGS, true);
	}

	public function maxPerUser(): int {
		return max(1, $this->int(self::MAX_PER_USER, 100));
	}

	public const MAX_PER_USER_LIMIT = 10000;

	/**
	 * The admin page's form (posted values) as config values, or null if a value is invalid: days and the number per
	 * user digits only, maximum 1 .. 90, default 1 .. maximum, number per user 1 .. MAX_PER_USER_LIMIT, every group
	 * known ($groupExists). Unchecked boxes (not posted) mean "no".
	 * @param array<string, mixed> $in
	 * @return array<string, string>|null
	 */
	public static function fromForm(array $in, callable $groupExists): ?array {
		$num = function (string $k, int $min, int $max) use ($in): ?int {
			$v = $in[$k] ?? null;
			return is_string($v) && preg_match('/^[0-9]{1,6}\z/', $v) && (int)$v >= $min && (int)$v <= $max ? (int)$v : null;
		};
		$max = $num(self::MAX_DAYS, 1, Shares::HARD_MAX_DAYS);
		$default = $max === null ? null : $num(self::DEFAULT_DAYS, 1, $max);
		$perUser = $num(self::MAX_PER_USER, 1, self::MAX_PER_USER_LIMIT);
		$groups = $in[self::GROUPS] ?? [];
		if ($max === null || $default === null || $perUser === null || !is_array($groups)) {
			return null;
		}
		$list = [];
		foreach ($groups as $g) {
			if (!is_string($g) || $g === '' || !$groupExists($g)) {
				return null;
			}
			$list[$g] = true;
		}
		$yes = fn (string $k): string => ($in[$k] ?? '') === 'yes' ? 'yes' : 'no';
		return [self::ENABLED => $yes(self::ENABLED), self::GROUPS => json_encode(array_keys($list)),
			self::DEFAULT_DAYS => (string)$default, self::MAX_DAYS => (string)$max, self::PASSWORD => $yes(self::PASSWORD),
			self::FOLDERS => $yes(self::FOLDERS), self::TAGS => $yes(self::TAGS), self::MAX_PER_USER => (string)$perUser];
	}

	/** @param array<string, string> $values from fromForm() */
	public function store(array $values): void {
		foreach ($values as $k => $v) {
			$this->config->setValueString(self::APP, $k, $v);
		}
	}

	/** Sharing is on, the user exists, is enabled and is in one of the allowed groups. */
	public function mayShare(string $uid): bool {
		if (!$this->enabled()) {
			return false;
		}
		$user = $this->users->get($uid);
		if ($user === null || !$user->isEnabled()) {
			return false;
		}
		$allowed = $this->groups();
		return $allowed !== [] && array_intersect($allowed, $this->groups->getUserGroupIds($user)) !== []
			&& $this->coreAllowsLinks($uid);
	}

	/** Nextcloud lets the user share by public link (sharing on, links on, the user not excluded from either). */
	public function coreAllowsLinks(?string $uid): bool {
		$user = $uid === null ? null : $this->users->get($uid);
		if (!$this->core->shareApiEnabled() || ($uid !== null && $this->core->sharingDisabledForUser($uid))) {
			return false;
		}
		// Without a user, Nextcloud would look at the session: only the global switch then.
		return $user !== null ? $this->core->shareApiAllowLinks($user) : $this->coreConfig->getAppValue('core', 'shareapi_allow_links', 'yes') === 'yes';
	}

	/** Display name of the user (for "shared by"), '' if unknown. */
	public function displayName(string $uid): string {
		return $this->users->get($uid)?->getDisplayName() ?? '';
	}
}
