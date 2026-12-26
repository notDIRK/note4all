<?php

declare(strict_types=1);

namespace OCA\Note4All\Controller;

use OCA\Note4All\Online\IndexStore;
use OCA\Note4All\Service\OnlineSettings;
use OCA\Note4All\Service\Origins;
use OCA\Note4All\Service\Shares;
use OCA\Note4All\Service\ShareSettings;
use OCA\Note4All\Service\Tokens;
use OCA\Note4All\Settings\Admin;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IURLGenerator;
use Psr\Log\LoggerInterface;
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
		private ShareSettings $shareSettings,
		private Shares $shares,
		private LoggerInterface $logger,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * Admins, and accounts of a group the admin delegated exactly this setting to, with Nextcloud's CSRF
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
	 * Share by link (0.3): the admin's settings, from the form of the admin page (admins and the delegated group, with
	 * Nextcloud's CSRF token). Invalid values (the form's limits checked here again): 400, nothing stored.
	 */
	#[AuthorizedAdminSetting(settings: Admin::class)]
	public function saveShare(): RedirectResponse|TemplateResponse {
		if ($this->origins->onNotes()) {
			return $this->invalid('notes');
		}
		$values = ShareSettings::fromForm($this->request->getParams(), fn (string $g): bool => $this->groupManager->groupExists($g));
		if ($values === null) {
			return $this->invalid('share-invalid');
		}
		$this->shareSettings->store($values);
		return $this->toAdmin('saved');
	}

	/**
	 * Edit in the online view (0.4): the admin's switch "Allow editing notes in the online view", from the form
	 * of the admin page (admins and the delegated group, with Nextcloud's CSRF token). The unchecked box posts nothing.
	 */
	#[AuthorizedAdminSetting(settings: Admin::class)]
	public function saveEdit(string $edit_enabled = ''): RedirectResponse|TemplateResponse {
		if ($this->origins->onNotes()) {
			return $this->invalid('notes');
		}
		$this->onlineSettings->setEditEnabled($edit_enabled === 'yes');
		return new RedirectResponse($this->urlGenerator->linkToRoute('settings.AdminSettings.index', ['section' => 'note4all']) . '?n4a-edit=saved#n4a-edit');
	}

	/**
	 * The Joplin web app (0.6): the admin's switch "Offer the Joplin web app", from the form of the admin page (admins
	 * and the delegated group, with Nextcloud's CSRF token; the unchecked box posts nothing). Switching it on also ends
	 * the update hint (it told how to do exactly this). Changes no user file.
	 */
	#[AuthorizedAdminSetting(settings: Admin::class)]
	public function saveWebApp(string $webapp_enabled = ''): RedirectResponse|TemplateResponse {
		if ($this->origins->onNotes()) {
			return $this->invalid('notes');
		}
		if ($webapp_enabled === 'yes') {
			$this->config->setValueString(Origins::APP, Origins::WEBAPP, 'yes');
			if ($this->config->getValueString(Origins::APP, Origins::WEBAPP_NOTICE, '') === 'pending') {
				$this->config->setValueString(Origins::APP, Origins::WEBAPP_NOTICE, 'done');
			}
		} else {
			$this->config->deleteKey(Origins::APP, Origins::WEBAPP);
		}
		return new RedirectResponse($this->urlGenerator->linkToRoute('settings.AdminSettings.index', ['section' => 'note4all']) . '?n4a-webapp=saved#n4a-webapp');
	}

	/** Test features: the admin's switch, from the form of the admin page; the unchecked box posts nothing. */
	#[AuthorizedAdminSetting(settings: Admin::class)]
	public function saveTest(string $test_features = ''): RedirectResponse|TemplateResponse {
		if ($this->origins->onNotes()) {
			return $this->invalid('notes');
		}
		$this->onlineSettings->setTestAllowed($test_features === 'yes');
		return new RedirectResponse($this->urlGenerator->linkToRoute('settings.AdminSettings.index', ['section' => 'note4all']) . '?n4a-test=saved#n4a-test');
	}

	/** Test features: the user's own opt-in on the personal page (kept even while the admin has them off). */
	#[NoAdminRequired]
	public function saveTestOptIn(string $test_features = ''): RedirectResponse {
		$uid = $this->userSession->getUser()?->getUID();
		if ($uid !== null && !$this->origins->onNotes()) {
			$this->onlineSettings->setTestOptIn($uid, $test_features === 'on');
		}
		return new RedirectResponse($this->urlGenerator->linkToRoute('settings.PersonalSettings.index', ['section' => 'note4all']) . '?n4a-online=saved#n4a-test');
	}

	/** "Delete all links" of the admin page: only with the posted confirmation (the form's checkbox). */
	#[AuthorizedAdminSetting(settings: Admin::class)]
	public function deleteShares(string $confirm = ''): RedirectResponse|TemplateResponse {
		if ($confirm !== 'yes' || $this->origins->onNotes()) {
			return $this->invalid($confirm !== 'yes' ? 'share-confirm' : 'notes');
		}
		$n = $this->shares->countAll()['all'];
		$this->shares->deleteAll();
		$this->logger->warning('Note4ALL: all ' . $n . ' share links deleted by ' . ($this->userSession->getUser()?->getUID() ?? '?'));
		return $this->toAdmin('deleted');
	}

	private function toAdmin(string $result): RedirectResponse {
		return new RedirectResponse($this->urlGenerator->linkToRoute('settings.AdminSettings.index', ['section' => 'note4all']) . '?n4a-share=' . $result . '#n4a-share');
	}

	/** 400 with the reason and a link back to the admin page. */
	private function invalid(string $reason): TemplateResponse {
		$r = new TemplateResponse('note4all', 'share-invalid', [
			'reason' => $reason,
			'back' => $this->urlGenerator->linkToRoute('settings.AdminSettings.index', ['section' => 'note4all']) . '#n4a-share',
		], 'user');
		$r->setStatus(Http::STATUS_BAD_REQUEST);
		return $r;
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
