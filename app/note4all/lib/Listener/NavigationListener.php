<?php

declare(strict_types=1);

namespace OCA\Note4All\Listener;

use OCA\Note4All\AppInfo\Application;
use OCA\Note4All\Service\Origins;
use OCP\App\IAppManager;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\INavigationManager;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\L10N\IFactory;
use OCP\Navigation\Events\LoadAdditionalEntriesEvent;

/**
 * The Nextcloud menu (0.6, here instead of in info.xml): one entry "Note4ALL", the online view; the Joplin web app gets
 * a second entry only while the admin has it switched on (Origins::webApp). Only for a logged-in account the app is
 * enabled for. Nextcloud builds its menu when it is first needed (after the login, also for OCS requests), and then
 * asks for additional entries with this event.
 *
 * @template-implements IEventListener<LoadAdditionalEntriesEvent>
 */
class NavigationListener implements IEventListener {
	public function __construct(
		private INavigationManager $nav,
		private IUserSession $session,
		private IAppManager $apps,
		private IURLGenerator $urls,
		private IFactory $l10n,
		private Origins $origins,
	) {
	}

	public function handle(Event $event): void {
		if (!$event instanceof LoadAdditionalEntriesEvent) {
			return;
		}
		$user = $this->session->getUser();
		if ($user === null || !$this->apps->isEnabledForUser(Application::APP_ID, $user)) {
			return;
		}
		$icon = $this->urls->imagePath(Application::APP_ID, 'app.svg');
		$this->nav->add([
			'id' => Application::APP_ID,
			'app' => Application::APP_ID,
			'order' => 10,
			'href' => $this->urls->linkToRoute('note4all.online.page'),
			'icon' => $icon,
			'name' => 'Note4ALL',
		]);
		if ($this->origins->webApp()) {
			$this->nav->add([
				'id' => Application::APP_ID . '_webapp',
				'app' => Application::APP_ID,
				'order' => 11,
				'href' => $this->urls->linkToRoute('note4all.page.index'),
				'icon' => $icon,
				'name' => $this->l10n->get(Application::APP_ID)->t('Joplin web app'),
			]);
		}
	}
}
