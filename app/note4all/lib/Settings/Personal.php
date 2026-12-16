<?php

declare(strict_types=1);

namespace OCA\Note4All\Settings;

use OCA\Note4All\Service\Origins;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\Settings\ISettings;

/** Personal settings → Security: "sign out of Note4ALL everywhere" (ends all notes-address logins of the user). */
class Personal implements ISettings {
	public function __construct(
		private Origins $origins,
		private IRequest $request,
		private IURLGenerator $urls,
	) {
	}

	public function getForm(): TemplateResponse {
		return new TemplateResponse('note4all', 'personal', [
			'action' => $this->urls->linkToRoute('note4all.handover.revoke'),
			'notes' => $this->origins->notes() ?? '',
			'revoked' => $this->request->getParam('n4a', '') === 'revoked',
		], '');
	}

	public function getSection(): ?string {
		return $this->origins->mode() === 'notes' ? 'security' : null;
	}

	public function getPriority(): int {
		return 90;
	}
}
