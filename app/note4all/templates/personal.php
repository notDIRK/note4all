<?php
/** @var array $_ */
/** @var \OCP\IL10N $l */
?>
<div id="note4all-personal" class="section">
	<h2>Note4ALL</h2>
	<p><?php print_unescaped($l->t('The notes app runs at %s with its own login, which opens only your sync folder <code>Joplin/</code>. It ends by itself after 7 days without use (30 days at most) and when you change your password.', ['<code>' . \OCP\Util::sanitizeHTML($_['notes']) . '</code>'])); ?></p>
	<?php if ($_['revoked']) { ?><p id="n4a-revoked"><strong><?php p($l->t('Signed out of Note4ALL everywhere.')); ?></strong></p><?php } ?>
	<form method="post" action="<?php p($_['action']); ?>">
		<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">
		<button type="submit"><?php p($l->t('Sign out of Note4ALL in all browsers')); ?></button>
	</form>
</div>
