<?php

declare(strict_types=1);

namespace OCA\Note4All\Settings;

use OCA\Note4All\Service\OnlineSettings;
use OCA\Note4All\Service\Origins;
use OCA\Note4All\Service\Shares;
use OCA\Note4All\Service\ShareSettings;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\Security\ITrustedDomainHelper;
use OCP\Settings\IDelegatedSettings;

/**
 * Admin page: the notes address and the shared-origin opt-in, with what the app can check itself
 * (trusted_domains, same site or not, overwritehost, cookie_domain) and the addresses Nextcloud already answers to.
 * Delegable: an admin can grant this setting to a group (Administration privileges); that group then opens
 * and saves exactly this page (SettingsController::save) and sees the admin hint of the setup notice, nothing more;
 * the shared-origin opt-in stays with the admins. Also the settings of "share by link" (0.3, SettingsController::saveShare,
 * deleteShares), for the delegated group too, the switch "allow editing" of the online view (0.4, saveEdit) and the
 * switch that offers the Joplin web app (0.6, saveWebApp, default off).
 */
class Admin implements IDelegatedSettings {
	public function __construct(
		private Origins $origins,
		private IConfig $config,
		private IRequest $request,
		private IURLGenerator $urls,
		private ITrustedDomainHelper $trusted,
		private IUserSession $userSession,
		private IGroupManager $groupManager,
		private ShareSettings $shareSettings,
		private Shares $shares,
		private OnlineSettings $onlineSettings,
		private IAppManager $appManager,
	) {
	}

	public function getForm(): TemplateResponse {
		$notes = $this->origins->notes();
		$here = $this->origins->request();
		$scheme = $this->origins->testInsecure() ? $this->request->getServerProtocol() : 'https';
		$candidates = [];
		foreach ((array)$this->config->getSystemValue('trusted_domains', []) as $d) {
			$o = Origins::normalize($scheme . '://' . (string)$d);
			if ($o !== null && $o !== $here && !str_contains((string)$d, '*') && !in_array($o, $candidates, true)
				&& !preg_match('/^[a-z]+:\/\/(localhost|[0-9.]+)(:[0-9]+)?\z/', $o)) {
				$candidates[] = $o;
			}
		}
		return new TemplateResponse('note4all', 'admin', [
			'action' => $this->urls->linkToRoute('note4all.settings.save'),
			'notes' => $notes ?? $this->origins->notesConfigured(),
			'testInsecure' => $this->origins->testInsecure(),
			'shared' => $this->origins->sharedOptIn(),
			// The opt-in (weaker isolation) stays with the admins, not with a delegated group (SettingsController).
			'sharedAllowed' => self::isAdmin($this->userSession, $this->groupManager),
			'mode' => $this->origins->mode(),
			'here' => $here,
			'onNotes' => $this->origins->onNotes(),
			'candidates' => $candidates,
			'trusted' => $notes === null || $this->trusted->isTrustedUrl($notes . '/'),
			'sameSite' => $notes !== null && Origins::sameSite($notes, $here),
			'overwritehost' => (string)$this->config->getSystemValue('overwritehost', ''),
			'cookieDomain' => (string)$this->config->getSystemValue('cookie_domain', ''),
			'result' => (string)$this->request->getParam('n4a', ''),
			'shareAction' => $this->urls->linkToRoute('note4all.settings.saveShare'),
			'shareDeleteAction' => $this->urls->linkToRoute('note4all.settings.deleteShares'),
			'shareResult' => (string)$this->request->getParam('n4a-share', ''),
			'share' => [
				'enabled' => $this->shareSettings->enabled(), 'groups' => $this->shareSettings->groups(),
				'defaultDays' => $this->shareSettings->ownDefaultDays(), 'maxDays' => $this->shareSettings->ownMaxDays(),
				'password' => $this->shareSettings->ownPasswordRequired(), 'folders' => $this->shareSettings->foldersAllowed(),
				'tags' => $this->shareSettings->tagsAllowed(), 'maxPerUser' => $this->shareSettings->maxPerUser(),
			],
			// Nextcloud's own sharing rules that apply in addition (shown, not changed here)
			'shareCore' => ['links' => $this->shareSettings->coreAllowsLinks(null), 'password' => $this->shareSettings->corePasswordRequired(),
				'days' => $this->shareSettings->coreMaxDays()],
			'hardMaxDays' => Shares::HARD_MAX_DAYS,
			'maxPerUserLimit' => ShareSettings::MAX_PER_USER_LIMIT,
			'allGroups' => $this->groupList(),
			'shareCount' => $this->shares->countAll(),
			'editAction' => $this->urls->linkToRoute('note4all.settings.saveEdit'),
			'editEnabled' => $this->onlineSettings->editEnabled(),
			// H3 (critic 0.4): Nextcloud's file versions, the safety net of the last milliseconds before a write
			'versions' => $this->appManager->isEnabledForAnyone('files_versions'),
			'testAction' => $this->urls->linkToRoute('note4all.settings.saveTest'),
			'testAllowed' => $this->onlineSettings->testAllowed(),
			'testResult' => (string)$this->request->getParam('n4a-test', ''),
			'editResult' => (string)$this->request->getParam('n4a-edit', ''),
			// 0.6: the Joplin web app behind the admin's switch, off by default
			'webAppAction' => $this->urls->linkToRoute('note4all.settings.saveWebApp'),
			'webApp' => $this->origins->webApp(),
			'webAppResult' => (string)$this->request->getParam('n4a-webapp', ''),
		], '');
	}

	/** @return array<string, string> group id => display name, sorted by name */
	private function groupList(): array {
		$list = [];
		foreach ($this->groupManager->search('') as $g) {
			$list[$g->getGID()] = $g->getDisplayName();
		}
		asort($list, SORT_NATURAL | SORT_FLAG_CASE);
		return $list;
	}

	public function getSection(): string {
		return 'note4all';
	}

	public function getPriority(): int {
		return 10;
	}

	/** Whether the current account is a Nextcloud admin (not only delegated this setting). */
	public static function isAdmin(IUserSession $session, IGroupManager $groups): bool {
		$user = $session->getUser();
		return $user !== null && $groups->isAdmin($user->getUID());
	}

	/** The section's name is enough (one setting in it). */
	public function getName(): ?string {
		return null;
	}

	/** No app config through Nextcloud's provisioning API: the page saves through SettingsController::save only. */
	public function getAuthorizedAppConfig(): array {
		return [];
	}
}
