<?php
/** @var array $_ */
/** @var \OCP\IL10N $l */
$msg = [
	'share-invalid' => $l->t('Not saved: the expiry must be 1 to 90 days with the default not longer than the maximum, the number of links per user at least 1, and every group must exist.'),
	'share-confirm' => $l->t('Nothing deleted: tick the confirmation first.'),
	'notes' => $l->t('Not saved: change these settings at the Nextcloud address, not at the notes address.'),
][$_['reason']] ?? '';
?>
<div id="note4all-share-invalid" class="section">
	<h2>Note4ALL</h2>
	<p><strong><?php p($msg); ?></strong></p>
	<p><a href="<?php p($_['back']); ?>"><?php p($l->t('Back to the settings')); ?></a></p>
</div>
