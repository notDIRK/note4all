<?php

declare(strict_types=1);

namespace OCA\Note4All\Service;

use OCP\Config\IUserConfig;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;

/**
 * Settings of the online view (read-only notes view on the Nextcloud address).
 *
 * - Per user: the folder of the user's Joplin sync target, relative to the user's files (default `Joplin`, the folder
 *   the web app's sync preset uses). Set in Personal settings > Note4ALL. Only a path below the user's files: no
 *   empty segment, no `.` or `..`, no backslash or control character (normalize()).
 * - Per instance (occ, tests and very large collections): `online_index_step` = how many sync files one request reads
 *   at most while the index is built or updated (default 1000; 0 = no limit, only the time budget);
 *   `online_lock_stale` = seconds after which the index lock of a killed process is taken over (default 300).
 * - Per instance, admin page: `edit_enabled` = whether users may edit notes in the online view (default yes;
 *   `occ config:app:set note4all edit_enabled --value=no` switches it off).
 */
class OnlineSettings {
	public const APP = 'note4all';
	public const FOLDER_KEY = 'online_folder';
	public const DEFAULT_FOLDER = 'Joplin';
	public const STEP_KEY = 'online_index_step';
	public const STALE_KEY = 'online_lock_stale';
	public const LAYOUT_KEY = 'online_layout';
	// 0.6 P1: navigation column: notebook sort (custom = the Multitool's order, then A-Z), section sizes (px), closed sections
	public const NAV_KEY = 'online_nav';
	public const NAV_SORTS = ['custom', 'az', 'za'];
	public const NAV_SECTIONS = ['nb', 'links', 'tags', 'hidden'];
	private const NAV_SIZED = ['links', 'tags', 'hidden']; // the notebooks take the rest
	/** Notebooks the user hid in the online view (ids; with their sub-notebooks). Only here, never in Joplin's data. */
	public const HIDDEN_KEYS = ['folders' => 'online_hidden', 'notes' => 'online_hidden_notes', 'tags' => 'online_hidden_tags'];
	/** Request keys of savePrefs for the three lists. */
	public const HIDDEN_PARAMS = ['hidden' => 'folders', 'hiddenNotes' => 'notes', 'hiddenTags' => 'tags'];
	private const MAX_HIDDEN = 1000;
	/** Column widths (px, clamped) and collapsed columns of the online view; kept on the server, not in the browser. */
	public const LAYOUT_DEFAULT = ['w1' => 260, 'w2' => 340, 'c1' => false, 'c2' => false];
	private const LAYOUT_LIMITS = ['w1' => [150, 800], 'w2' => [200, 900]];
	private const MAX_LENGTH = 250;

	public function __construct(
		private IConfig $config,
		private IAppConfig $appConfig,
		private ?ILockingProvider $locks = null,
		private ?IUserConfig $userConfig = null,
	) {
	}

	/** The home screen hint of the online view (PWA stage 1): shown on phones until the user turns it off. */
	public const PWA_HINT_KEY = 'online_pwa_hint';

	public function pwaHint(string $uid): bool {
		return $this->config->getUserValue($uid, self::APP, self::PWA_HINT_KEY, '') !== 'off';
	}

	public function setPwaHint(string $uid, bool $on): void {
		if ($on) {
			$this->config->deleteUserValue($uid, self::APP, self::PWA_HINT_KEY);
		} else {
			$this->config->setUserValue($uid, self::APP, self::PWA_HINT_KEY, 'off');
		}
	}

	/** The admins' hint after the update to 0.6 how to switch the Joplin web app on: closed = never again. */
	public const WEBAPP_HINT_KEY = 'online_webapp_hint';

	public function webAppHintClosed(string $uid): bool {
		return $this->config->getUserValue($uid, self::APP, self::WEBAPP_HINT_KEY, '') === 'off';
	}

	public function closeWebAppHint(string $uid): void {
		$this->config->setUserValue($uid, self::APP, self::WEBAPP_HINT_KEY, 'off');
	}

	/** Autosave in the online editor (A1): on unless the user switched it off; kept for the account. */
	public const AUTOSAVE_KEY = 'online_autosave';

	public function autosave(string $uid): bool {
		return $this->config->getUserValue($uid, self::APP, self::AUTOSAVE_KEY, '') !== 'off';
	}

	public function setAutosave(string $uid, bool $on): void {
		if ($on) {
			$this->config->deleteUserValue($uid, self::APP, self::AUTOSAVE_KEY);
		} else {
			$this->config->setUserValue($uid, self::APP, self::AUTOSAVE_KEY, 'off');
		}
	}

	/** Attachments (0.5 C4): keep the photo data (capture time, place, camera) of uploaded images; on unless off. */
	public const KEEP_META_KEY = 'online_keep_meta';

	public function keepMeta(string $uid): bool {
		return $this->config->getUserValue($uid, self::APP, self::KEEP_META_KEY, '') !== 'off';
	}

	public function setKeepMeta(string $uid, bool $on): void {
		if ($on) {
			$this->config->deleteUserValue($uid, self::APP, self::KEEP_META_KEY);
		} else {
			$this->config->setUserValue($uid, self::APP, self::KEEP_META_KEY, 'off');
		}
	}

	/** The map service of the place link under photos (0.5 C4, mockup point 3), per account; OpenStreetMap by default. */
	public const MAPS_KEY = 'online_maps';
	public const MAPS = ['osm', 'google', 'apple', 'ncmaps'];

	public function maps(string $uid): string {
		$v = $this->config->getUserValue($uid, self::APP, self::MAPS_KEY, 'osm');
		return in_array($v, self::MAPS, true) ? $v : 'osm';
	}

	public function setMaps(string $uid, string $v): bool {
		if (!in_array($v, self::MAPS, true)) {
			return false;
		}
		$this->config->setUserValue($uid, self::APP, self::MAPS_KEY, $v);
		return true;
	}

	/** Notes open straight in the editor (0.5, a view setting of the account; off by default, only where editing is allowed). */
	public const OPEN_EDIT_KEY = 'online_open_edit';

	public function openEdit(string $uid): bool {
		return $this->config->getUserValue($uid, self::APP, self::OPEN_EDIT_KEY, '') === 'yes';
	}

	public function setOpenEdit(string $uid, bool $on): void {
		if ($on) {
			$this->config->setUserValue($uid, self::APP, self::OPEN_EDIT_KEY, 'yes');
		} else {
			$this->config->deleteUserValue($uid, self::APP, self::OPEN_EDIT_KEY);
		}
	}

	/**
	 * Light or dark (B24 0.6): 'auto' (the default: Nextcloud's own theme of the user if it is light or dark, else the
	 * system), 'light' or 'dark'; kept for the account. Display only.
	 */
	public const THEME_KEY = 'online_theme';
	public const THEMES = ['auto', 'light', 'dark'];

	public function theme(string $uid): string {
		$v = $this->config->getUserValue($uid, self::APP, self::THEME_KEY, '');
		return in_array($v, ['light', 'dark'], true) ? $v : 'auto';
	}

	public function setTheme(string $uid, string $theme): void {
		if (in_array($theme, ['light', 'dark'], true)) {
			$this->config->setUserValue($uid, self::APP, self::THEME_KEY, $theme);
		} else {
			$this->config->deleteUserValue($uid, self::APP, self::THEME_KEY);
		}
	}

	/** "Automatic": Nextcloud's theme chosen by the user (Settings › Appearance), 'light' | 'dark', or '' (the system). */
	public function ncTheme(string $uid): string {
		$on = json_decode($this->config->getUserValue($uid, 'theming', 'enabled-themes', '[]'), true);
		foreach (is_array($on) ? $on : [] as $t) {
			if (is_string($t) && str_starts_with($t, 'dark')) {
				return 'dark';
			}
			if (is_string($t) && str_starts_with($t, 'light')) {
				return 'light';
			}
		}
		return '';
	}

	/** The value of data-theme for the user's pages: 'light', 'dark' or '' (no attribute: the system decides). */
	public function themeAttr(string $uid): string {
		$t = $this->theme($uid);
		return $t === 'auto' ? $this->ncTheme($uid) : $t;
	}

	/**
	 * The default notebook for new notes (B11 0.6): the notebook "Quick note" (head, Alt+N) writes into, a Joplin
	 * notebook id or none. Only here (a Nextcloud user setting), never in Joplin's data. Whether the id is a notebook of
	 * the user that is not in the trash and not encrypted is checked against the index where it is set and where it is
	 * used (OnlineController::usableFolder); here only its form.
	 */
	public const DEFAULT_NB_KEY = 'online_default_folder';

	public function defaultFolder(string $uid): string {
		$v = $this->config->getUserValue($uid, self::APP, self::DEFAULT_NB_KEY, '');
		return preg_match('/^[0-9a-f]{32}\z/', $v) ? $v : '';
	}

	/** Stores the id ('' = none); false if it is not one. */
	public function setDefaultFolder(string $uid, string $id): bool {
		if ($id === '') {
			$this->config->deleteUserValue($uid, self::APP, self::DEFAULT_NB_KEY);
			return true;
		}
		if (!preg_match('/^[0-9a-f]{32}\z/', $id)) {
			return false;
		}
		$this->config->setUserValue($uid, self::APP, self::DEFAULT_NB_KEY, $id);
		return true;
	}

	/** Editor of the online view (0.5, W): 'wysiwyg' (formatted, the default) or 'markdown'; kept for the account. */
	public const EDITOR_KEY = 'online_editor';
	public const EDITOR_MODES = ['wysiwyg', 'markdown'];

	/** B31 (0.6): the editor's ribbon: simplified (default) or classic, each also collapsed. Display only. */
	public const RIBBON_KEY = 'online_ribbon';
	public const RIBBON_MODES = ['simple', 'classic', 'simple-collapsed', 'classic-collapsed'];

	public function ribbon(string $uid): string {
		$v = $this->config->getUserValue($uid, self::APP, self::RIBBON_KEY, '');
		return in_array($v, self::RIBBON_MODES, true) ? $v : 'simple';
	}

	public function setRibbon(string $uid, string $mode): void {
		if ($mode === 'simple') {
			$this->config->deleteUserValue($uid, self::APP, self::RIBBON_KEY);
		} else {
			$this->config->setUserValue($uid, self::APP, self::RIBBON_KEY, $mode);
		}
	}

	public function editorMode(string $uid): string {
		return $this->config->getUserValue($uid, self::APP, self::EDITOR_KEY, '') === 'markdown' ? 'markdown' : 'wysiwyg';
	}

	public function setEditorMode(string $uid, string $mode): void {
		if ($mode === 'markdown') {
			$this->config->setUserValue($uid, self::APP, self::EDITOR_KEY, 'markdown');
		} else {
			$this->config->deleteUserValue($uid, self::APP, self::EDITOR_KEY);
		}
	}

	/**
	 * View settings of the account (0.5, W): line spacing, font size, font, width of the text, for reading and
	 * editing. Display only: never written into a note.
	 */
	public const VIEW_KEY = 'online_view';
	public const VIEW_OPTIONS = ['lh' => ['s', 'm', 'l', 'xl'], 'fs' => ['s', 'm', 'l', 'xl'], 'ff' => ['sans', 'serif', 'mono'], 'w' => ['narrow', 'normal', 'wide', 'full']];
	public const VIEW_DEFAULT = ['lh' => 'm', 'fs' => 'm', 'ff' => 'sans', 'w' => 'full'];

	/** Known keys with allowed values only, at least one; merged into $base (default: VIEW_DEFAULT). Else null. */
	public static function normalizeView(mixed $in, ?array $base = null): ?array {
		if (!is_array($in) || $in === [] || array_diff_key($in, self::VIEW_OPTIONS) !== []) {
			return null;
		}
		$out = $base ?? self::VIEW_DEFAULT;
		foreach ($in as $k => $v) {
			if (!is_string($v) || !in_array($v, self::VIEW_OPTIONS[$k], true)) {
				return null;
			}
			$out[$k] = $v;
		}
		return $out;
	}

	public function view(string $uid): array {
		$v = json_decode($this->config->getUserValue($uid, self::APP, self::VIEW_KEY, ''), true);
		return (is_array($v) && $v !== [] ? self::normalizeView($v) : null) ?? self::VIEW_DEFAULT;
	}

	public function setView(string $uid, mixed $in): bool {
		$v = self::normalizeView($in, $this->view($uid));
		if ($v === null) {
			return false;
		}
		$this->config->setUserValue($uid, self::APP, self::VIEW_KEY, (string)json_encode($v));
		return true;
	}

	public const TEXT_PART_KEY = 'online_text_part_max';
	public const EDIT_KEY = 'edit_enabled';

	/**
	 * Conflict copies per user and hour (H5, critic 0.4): every save with an old version makes a new note; over this
	 * number nothing is written ("copylimit", the text stays in the page), so no script and no stuck page fills the
	 * sync folder with copies. Kept as the times of the copies of the last hour (user setting).
	 */
	public const COPIES_PER_HOUR = 30;
	public const COPIES_KEY = 'edit_copies';

	public function copyAllowed(string $uid): bool {
		return count(self::copyWindow($this->config->getUserValue($uid, self::APP, self::COPIES_KEY, ''), time())) < self::COPIES_PER_HOUR;
	}

	public function countCopy(string $uid): void {
		$t = self::copyWindow($this->config->getUserValue($uid, self::APP, self::COPIES_KEY, ''), time());
		$t[] = time();
		$this->config->setUserValue($uid, self::APP, self::COPIES_KEY, (string)json_encode(array_slice($t, -self::COPIES_PER_HOUR)));
	}

	/** @return list<int> the stored copy times within the last hour (not in the future), at most COPIES_PER_HOUR */
	public static function copyWindow(string $stored, int $now): array {
		$in = json_decode($stored, true);
		if (!is_array($in) || !array_is_list($in)) {
			return [];
		}
		$t = array_values(array_filter($in, fn ($x) => is_int($x) && $x > $now - 3600 && $x <= $now));
		return array_slice($t, -self::COPIES_PER_HOUR);
	}

	/**
	 * Notebook trash runs of the online view (critic 0.5 E3 M1): each run is recorded before its first write (its
	 * deleted_time, the sync folder's file id, the notebook) and the record removed when the run is done. A record left
	 * means that run stopped midway: only then does the next trash of that notebook take the items of that time along
	 * (NoteWriter::trashFolder) and the trash list call them a notebook trash that stopped. Items of one time without a
	 * record (e.g. notes Joplin deleted together: Note::batchDelete gives them one time) are never re-stamped.
	 * At most TRASH_RUNS_MAX records (the oldest go first); only here, never in Joplin's data.
	 */
	public const TRASH_RUNS_KEY = 'trash_runs';
	public const TRASH_RUNS_MAX = 50;

	/** @return list<array{t: string, root: string, folder: string}> */
	public function trashRuns(string $uid): array {
		return self::normalizeRuns($this->config->getUserValue($uid, self::APP, self::TRASH_RUNS_KEY, ''));
	}

	public function addTrashRun(string $uid, string $root, string $folder, string $t): void {
		$runs = $this->trashRuns($uid);
		$runs[] = ['t' => $t, 'root' => $root, 'folder' => $folder];
		$this->config->setUserValue($uid, self::APP, self::TRASH_RUNS_KEY, (string)json_encode(array_slice(self::normalizeRuns((string)json_encode($runs)), -self::TRASH_RUNS_MAX)));
	}

	/** @param list<string> $times */
	public function removeTrashRuns(string $uid, array $times): void {
		$runs = array_values(array_filter($this->trashRuns($uid), fn (array $r) => !in_array($r['t'], $times, true)));
		if ($runs === []) {
			$this->config->deleteUserValue($uid, self::APP, self::TRASH_RUNS_KEY);
		} else {
			$this->config->setUserValue($uid, self::APP, self::TRASH_RUNS_KEY, (string)json_encode($runs));
		}
	}

	/** @return list<array{t: string, root: string, folder: string}> the valid records of a stored value */
	public static function normalizeRuns(string $stored): array {
		$in = json_decode($stored, true);
		if (!is_array($in) || !array_is_list($in)) {
			return [];
		}
		$out = [];
		foreach ($in as $r) {
			if (is_array($r) && is_string($r['t'] ?? null) && preg_match('/^[1-9][0-9]{0,15}\z/', $r['t']) && is_string($r['root'] ?? null)
				&& preg_match('/^[0-9]{1,20}\z/', $r['root']) && is_string($r['folder'] ?? null) && preg_match('/^[0-9a-f]{32}\z/', $r['folder'])) {
				$out[] = ['t' => $r['t'], 'root' => $r['root'], 'folder' => $r['folder']];
			}
		}
		return array_slice($out, -self::TRASH_RUNS_MAX);
	}

	/**
	 * Test features: unfinished functions, only where the admin allows them (app config test_features = yes,
	 * off by default) AND the user opted in (user setting test_features = on). Off, their server routes answer 404
	 * (TestGate), not just a hidden button.
	 */
	public const TEST_KEY = 'test_features';

	public function testAllowed(): bool {
		return strtolower($this->appConfig->getValueString(self::APP, self::TEST_KEY, 'no')) === 'yes';
	}

	public function setTestAllowed(bool $on): void {
		if ($on) {
			$this->appConfig->setValueString(self::APP, self::TEST_KEY, 'yes');
		} else {
			$this->appConfig->deleteKey(self::APP, self::TEST_KEY);
		}
	}

	public function testOptIn(string $uid): bool {
		return $this->config->getUserValue($uid, self::APP, self::TEST_KEY, '') === 'on';
	}

	public function setTestOptIn(string $uid, bool $on): void {
		if ($on) {
			$this->config->setUserValue($uid, self::APP, self::TEST_KEY, 'on');
		} else {
			$this->config->deleteUserValue($uid, self::APP, self::TEST_KEY);
		}
	}

	/** Test features are on for this user: allowed by the admin and chosen by the user. */
	public function testFeatures(string $uid): bool {
		return $this->testAllowed() && $this->testOptIn($uid);
	}

	/** Editing notes in the online view is allowed (admin switch; on unless set to no). */
	public function editEnabled(): bool {
		return !in_array(strtolower($this->appConfig->getValueString(self::APP, self::EDIT_KEY, 'yes')), ['no', '0', 'false'], true);
	}

	public function setEditEnabled(bool $on): void {
		$this->appConfig->setValueString(self::APP, self::EDIT_KEY, $on ? 'yes' : 'no');
	}

	/** Bytes of note text per text part of the index (IndexStore); default 16 MB, at least 1 KB (for tests). */
	public function textPartMax(): int {
		return max(1024, (int)$this->appConfig->getValueString(self::APP, self::TEXT_PART_KEY, '16777216'));
	}

	/**
	 * Key of the hash that spreads the note texts over the index's text parts (IndexStore::textPart): derived from
	 * the instance's secret, so that nobody can choose note ids that all land in one part.
	 */
	public function textPartKey(): string {
		$secret = $this->config->getSystemValueString('secret', '');
		return hash('sha256', 'note4all-text-part|' . ($secret !== '' ? $secret : $this->config->getSystemValueString('instanceid', '')), true);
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

	/**
	 * A layout from untrusted input: some of w1, w2 (numbers, clamped) and c1, c2 (booleans); null if anything else.
	 * Keys not given keep their value in $base (the stored layout; the defaults if $base is not a valid layout).
	 */
	public static function normalizeLayout(mixed $in, ?array $base = null): ?array {
		if (!is_array($in) || array_is_list($in) || array_diff(array_keys($in), array_keys(self::LAYOUT_DEFAULT)) !== []) {
			return null;
		}
		$out = $base !== null && $base !== [] ? (self::normalizeLayout($base) ?? self::LAYOUT_DEFAULT) : self::LAYOUT_DEFAULT;
		foreach (self::LAYOUT_LIMITS as $k => [$min, $max]) {
			if (array_key_exists($k, $in)) {
				if (!is_int($in[$k]) && !is_float($in[$k]) || !is_finite((float)$in[$k])) {
					return null;
				}
				$out[$k] = (int)max($min, min($max, round((float)$in[$k])));
			}
		}
		foreach (['c1', 'c2'] as $k) {
			if (array_key_exists($k, $in)) {
				if (!is_bool($in[$k])) {
					return null;
				}
				$out[$k] = $in[$k];
			}
		}
		return $out;
	}

	/**
	 * Navigation settings from untrusted input (0.6 P1): {sort?: custom|az|za, sizes?: {links|tags|hidden: px 48-2000},
	 * closed?: [section names]}; keys not given keep their value in $base. Null if anything else.
	 * @return array{sort: string, sizes: array<string, int>, closed: list<string>}|null
	 */
	public static function normalizeNav(mixed $in, ?array $base = null): ?array {
		if (!is_array($in) || ($in !== [] && array_is_list($in)) || array_diff(array_keys($in), ['sort', 'sizes', 'closed']) !== []) {
			return null;
		}
		$out = ($base !== null ? self::normalizeNav($base) : null) ?? ['sort' => 'custom', 'sizes' => [], 'closed' => []];
		if (array_key_exists('sort', $in)) {
			if (!in_array($in['sort'], self::NAV_SORTS, true)) {
				return null;
			}
			$out['sort'] = $in['sort'];
		}
		if (array_key_exists('sizes', $in)) {
			$sz = $in['sizes'];
			if (!is_array($sz) || ($sz !== [] && array_is_list($sz)) || array_diff(array_keys($sz), self::NAV_SIZED) !== []) {
				return null;
			}
			$out['sizes'] = [];
			foreach ($sz as $k => $v) {
				if (!is_int($v) && !is_float($v) || !is_finite((float)$v)) {
					return null;
				}
				$out['sizes'][$k] = (int)max(48, min(2000, round((float)$v)));
			}
		}
		if (array_key_exists('closed', $in)) {
			$c = $in['closed'];
			if (!is_array($c) || !array_is_list($c) || count(array_filter($c, 'is_string')) !== count($c) || array_diff($c, self::NAV_SECTIONS) !== []) {
				return null;
			}
			$out['closed'] = array_values(array_unique($c));
		}
		return $out;
	}

	public function nav(string $uid): array {
		$raw = $this->config->getUserValue($uid, self::APP, self::NAV_KEY, '');
		return ($raw !== '' ? self::normalizeNav(json_decode($raw, true)) : null) ?? self::normalizeNav([]);
	}

	/** Stores the navigation settings (keys not given keep their stored value); false if they are not valid. */
	public function setNav(string $uid, mixed $in): bool {
		$n = self::normalizeNav($in, $this->nav($uid));
		if ($n === null) {
			return false;
		}
		$this->config->setUserValue($uid, self::APP, self::NAV_KEY, (string)json_encode($n));
		return true;
	}

	public function layout(string $uid): array {
		$raw = $this->config->getUserValue($uid, self::APP, self::LAYOUT_KEY, '');
		return ($raw !== '' ? self::normalizeLayout(json_decode($raw, true)) : null) ?? self::LAYOUT_DEFAULT;
	}

	/** Stores the layout (keys not given keep their stored value); false if it is not one. */
	public function setLayout(string $uid, mixed $in): bool {
		$l = self::normalizeLayout($in, $this->layout($uid));
		if ($l === null) {
			return false;
		}
		$this->config->setUserValue($uid, self::APP, self::LAYOUT_KEY, (string)json_encode($l));
		return true;
	}

	/** A list of notebook ids from untrusted input: unique, at most 1000; null if anything is not an id. */
	public static function normalizeHidden(mixed $in): ?array {
		if (!is_array($in) || !array_is_list($in) || count($in) > self::MAX_HIDDEN) {
			return null;
		}
		$out = [];
		foreach ($in as $id) {
			if (!is_string($id) || !preg_match('/^[0-9a-f]{32}\z/', $id)) {
				return null;
			}
			$out[$id] = true;
		}
		return array_keys($out);
	}

	/**
	 * A stored list changed by hiding ($add) and showing ($remove) some ids (B38, 0.6): the page sends only what the
	 * user changed, so that a page loaded earlier (another device, another tab) cannot undo what another one hid or
	 * showed meanwhile. The stored ids keep their order, new ones go at the end. Null if more than 1000 would be hidden.
	 * @param list<string> $stored @param list<string> $add @param list<string> $remove (all checked by normalizeHidden)
	 */
	public static function changeHiddenList(array $stored, array $add, array $remove): ?array {
		$out = array_flip($stored);
		foreach ($add as $id) {
			$out[$id] = true;
		}
		foreach ($remove as $id) {
			unset($out[$id]);
		}
		return count($out) > self::MAX_HIDDEN ? null : array_map('strval', array_keys($out));
	}

	/**
	 * What the user hid in the online view: 'folders' (notebooks, with their sub-notebooks), 'notes', 'tags' (ids as
	 * stored; unknown or deleted ones are ignored when used). Only Nextcloud user settings, never Joplin's data.
	 */
	public function hidden(string $uid, string $kind = 'folders'): array {
		$raw = $this->config->getUserValue($uid, self::APP, self::HIDDEN_KEYS[$kind], '');
		return ($raw !== '' ? self::normalizeHidden(json_decode($raw, true)) : null) ?? [];
	}

	public function setHidden(string $uid, mixed $in, string $kind = 'folders'): bool {
		$ids = self::normalizeHidden($in);
		if ($ids === null) {
			return false;
		}
		if ($ids === []) {
			$this->config->deleteUserValue($uid, self::APP, self::HIDDEN_KEYS[$kind]);
		} else {
			$this->config->setUserValue($uid, self::APP, self::HIDDEN_KEYS[$kind], (string)json_encode($ids));
		}
		return true;
	}

	/**
	 * Stores whole hidden lists and applies hide / unhide changes under an exclusive lock of the user, read fresh
	 * from the database (not the request's cache of user settings), so that two devices saving at the same moment
	 * both keep their change. $lists: whole lists by request key (hidden, hiddenNotes, hiddenTags); $changes: by request
	 * key ['add' => ids, 'remove' => ids], ids checked by normalizeHidden. True when stored; 'busy' (lock held for
	 * 2 s) or 'too-many' (more than 1000 ids) and nothing stored.
	 */
	public function changeHidden(string $uid, array $lists, array $changes): bool|string {
		$key = 'n4a-prefs/' . substr(hash('sha256', $uid), 0, 48);
		for ($try = 0; ; $try++) {
			try {
				$this->locks()->acquireLock($key, ILockingProvider::LOCK_EXCLUSIVE, 'Note4ALL hidden items');
				break;
			} catch (LockedException $e) {
				if ($try >= 40) {
					return 'busy';
				}
				usleep(50000);
			}
		}
		try {
			$this->userConfig()->clearCache($uid); // what another request stored meanwhile
			$next = [];
			foreach ($lists as $k => $v) {
				$next[$k] = $v;
			}
			foreach ($changes as $k => $c) {
				$ids = self::changeHiddenList($this->hidden($uid, self::HIDDEN_PARAMS[$k]), $c['add'], $c['remove']);
				if ($ids === null) {
					return 'too-many';
				}
				$next[$k] = $ids;
			}
			foreach ($next as $k => $ids) {
				$this->setHidden($uid, $ids, self::HIDDEN_PARAMS[$k]);
			}
			return true;
		} finally {
			$this->locks()->releaseLock($key, ILockingProvider::LOCK_EXCLUSIVE);
		}
	}

	/** The settings of the online page (its data-prefs, the answer of api/prefs). */
	public function all(string $uid): array {
		$out = ['nav' => $this->nav($uid), 'ribbon' => $this->ribbon($uid), 'layout' => $this->layout($uid), 'pwaHint' => $this->pwaHint($uid), 'autosave' => $this->autosave($uid),
			'keepMeta' => $this->keepMeta($uid), 'maps' => $this->maps($uid),
			'editor' => $this->editorMode($uid), 'view' => $this->view($uid), 'openEdit' => $this->openEdit($uid), 'theme' => $this->theme($uid),
			'defaultFolder' => $this->defaultFolder($uid)];
		foreach (self::HIDDEN_PARAMS as $key => $kind) {
			$out[$key] = $this->hidden($uid, $kind);
		}
		return $out;
	}

	private function locks(): ILockingProvider {
		return $this->locks ??= \OCP\Server::get(ILockingProvider::class);
	}

	private function userConfig(): IUserConfig {
		return $this->userConfig ??= \OCP\Server::get(IUserConfig::class);
	}

	/**
	 * Seconds one run of the background job may work: at most 5 minutes, and at most half of PHP's
	 * max_execution_time (web or AJAX cron), so that the run ends on its own and releases the index lock.
	 */
	public static function jobSeconds(int $maxExecutionTime): int {
		return $maxExecutionTime > 0 ? max(1, min(300, intdiv($maxExecutionTime, 2))) : 300;
	}

	/** Seconds after which the index lock of a process that stopped without releasing it is taken over (min. 5). */
	public function lockStale(): int {
		return max(5, (int)$this->appConfig->getValueString(self::APP, self::STALE_KEY, '300'));
	}

	/** Most sync files read per request while building or updating the index (0 = only the time budget). */
	public function step(): int {
		return max(0, (int)$this->appConfig->getValueString(self::APP, self::STEP_KEY, '1000'));
	}
}
