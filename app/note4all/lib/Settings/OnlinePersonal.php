<?php

declare(strict_types=1);

namespace OCA\Note4All\Settings;

use OCA\Note4All\Service\OnlineSettings;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\Settings\ISettings;

/** Personal settings > Note4ALL: the folder of the user's Joplin sync target that the online view reads. */
class OnlinePersonal implements ISettings {
	public function __construct(
		private OnlineSettings $settings,
		private IUserSession $userSession,
		private IRequest $request,
		private IURLGenerator $urls,
	) {
	}

	public function getForm(): TemplateResponse {
		$uid = $this->userSession->getUser()?->getUID() ?? '';
		$result = $this->request->getParam('n4a-online', '');
		return new TemplateResponse('note4all', 'online-personal', [
			'action' => $this->urls->linkToRoute('note4all.settings.saveOnline'),
			'online' => $this->urls->linkToRoute('note4all.online.page'),
			'folder' => $this->settings->folder($uid),
			'default' => OnlineSettings::DEFAULT_FOLDER,
			'result' => in_array($result, ['saved', 'invalid'], true) ? $result : '',
			'testAction' => $this->urls->linkToRoute('note4all.settings.saveTestOptIn'),
			'testAllowed' => $this->settings->testAllowed(),
			'testOptIn' => $this->settings->testOptIn($uid),
		], '');
	}

	public function getSection(): string {
		return 'note4all';
	}

	public function getPriority(): int {
		return 50;
	}
}
