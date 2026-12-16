<?php

declare(strict_types=1);

namespace OCA\Note4All\Settings;

use OCA\Note4All\Service\Origins;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\Security\ITrustedDomainHelper;
use OCP\Settings\IDelegatedSettings;

/**
 * Admin page: the notes address (D-b83) and the shared-origin opt-in (D-b89), with what the app can check itself
 * (trusted_domains, same site or not, overwritehost, cookie_domain) and the addresses Nextcloud already answers to.
 * Delegable (D-bb0): an admin can grant this setting to a group (Administration privileges); that group then opens
 * and saves exactly this page (SettingsController::save) and sees the admin hint of the setup notice, nothing more;
 * the shared-origin opt-in stays with the admins.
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
		], '');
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
