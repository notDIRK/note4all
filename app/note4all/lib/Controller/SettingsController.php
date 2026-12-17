<?php

declare(strict_types=1);

namespace OCA\Note4All\Controller;

use OCA\Note4All\Online\IndexStore;
use OCA\Note4All\Service\OnlineSettings;
use OCA\Note4All\Service\Origins;
use OCA\Note4All\Service\Tokens;
use OCA\Note4All\Settings\Admin;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\Security\ITrustedDomainHelper;

/** Admin settings (Administration settings → Note4ALL, lib/Settings/Admin.php): notes address and shared-origin opt-in. */
class SettingsController extends Controller {
	public function __construct(
		string $appName,
		IRequest $request,
		private IAppConfig $config,
		private Origins $origins,
		private Tokens $tokens,
		private IURLGenerator $urlGenerator,
		private ITrustedDomainHelper $trusted,
		private IUserSession $userSession,
		private IGroupManager $groupManager,
		private OnlineSettings $onlineSettings,
		private IndexStore $indexStore,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * Admins, and accounts of a group the admin delegated exactly this setting to (D-bb0), with Nextcloud's CSRF
	 * token (form of the admin page). The shared-origin opt-in only from admins.
	 */
	#[AuthorizedAdminSetting(settings: Admin::class)]
	public function save(string $notes_origin = '', string $shared_origin = ''): RedirectResponse {
		$result = 'saved';
		$raw = trim($notes_origin);
		$notes = $raw === '' ? '' : Origins::normalize($raw);
		$here = $this->origins->request();
		if ($notes === null) {
			$result = 'invalid';
		} elseif ($notes !== '' && $notes === $here) {
			$result = 'same';
		} elseif ($notes !== '' && !str_starts_with($notes, 'https://')) {
			$result = 'insecure'; // the login cookie needs https (http only for test setups, by occ)
		} elseif ($notes !== '' && !$this->trusted->isTrustedUrl($notes . '/')) {
			$result = 'untrusted';
		} elseif ($this->origins->onNotes()) {
			$result = 'notes'; // settings are changed on the Nextcloud address only
		}
		if ($result === 'saved') {
			if ($notes !== (string)$this->origins->notes()) {
				$this->tokens->revokeAll(); // tokens are bound to the old address
			}
			if ($notes === '') {
				$this->config->deleteKey(Origins::APP, Origins::NOTES);
			} else {
				$this->config->setValueString(Origins::APP, Origins::NOTES, $notes);
			}
			$this->config->setValueString(Origins::APP, Origins::MAIN, $here);
			// The opt-in to the Nextcloud address itself (weaker isolation) is the admins' decision: a delegated
			// account's save leaves it as it is (its form shows it disabled, so it posts nothing for it).
			if (Admin::isAdmin($this->userSession, $this->groupManager)) {
				$this->config->setValueString(Origins::APP, Origins::SHARED, $shared_origin === 'yes' ? 'yes' : 'no');
			}
		}
		return new RedirectResponse($this->urlGenerator->linkToRoute('settings.AdminSettings.index', ['section' => 'note4all']) . '?n4a=' . $result);
	}

	/**
	 * Personal settings > Note4ALL: the folder of the user's own Joplin sync target that the online view reads
	 * (relative to the user's files). Any logged-in user, for themselves only, with Nextcloud's CSRF token. A changed
	 * folder drops the stored index (it is built again for the new folder).
	 */
	#[NoAdminRequired]
	public function saveOnline(string $folder = ''): RedirectResponse {
		$uid = $this->userSession->getUser()?->getUID();
		$result = 'invalid';
		if ($uid !== null && !$this->origins->onNotes()) {
			$before = $this->onlineSettings->folder($uid);
			if ($this->onlineSettings->setFolder($uid, $folder)) {
				$result = 'saved';
				if ($this->onlineSettings->folder($uid) !== $before) {
					$this->indexStore->delete($uid);
				}
			}
		}
		return new RedirectResponse($this->urlGenerator->linkToRoute('settings.PersonalSettings.index', ['section' => 'note4all']) . '?n4a-online=' . $result);
	}
}
