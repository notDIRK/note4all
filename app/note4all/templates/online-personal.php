<?php
/** @var array $_ */
/** @var \OCP\IL10N $l */
?>
<div id="note4all-online-personal" class="section">
	<h2><?php p($l->t('Online view')); ?></h2>
	<p><?php p($l->t('The online view shows your Joplin notes straight from your sync folder on this server, without a copy in the browser. Reading changes nothing; the title and text of a note can be edited there. A changed note is saved automatically a moment after you stop typing (you can switch that off in the editor; then it is written only by Save), and a note changed elsewhere meanwhile is never overwritten.')); ?>
		<a href="<?php p($_['online']); ?>"><?php p($l->t('Open the online view')); ?></a></p>
	<?php if ($_['result'] === 'saved') { ?><p id="n4a-online-saved"><strong><?php p($l->t('Saved.')); ?></strong></p><?php } ?>
	<?php if ($_['result'] === 'invalid') { ?><p id="n4a-online-invalid"><strong><?php p($l->t('Not saved: give a folder of your files, e.g. Joplin or Documents/Joplin (no "..", no leading "/").')); ?></strong></p><?php } ?>
	<form method="post" action="<?php p($_['action']); ?>">
		<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">
		<label for="n4a-online-folder"><?php p($l->t('Folder of your Joplin sync target (default: %s)', [$_['default']])); ?></label>
		<input id="n4a-online-folder" type="text" name="folder" value="<?php p($_['folder']); ?>" maxlength="250" required>
		<button type="submit"><?php p($l->t('Save')); ?></button>
	</form>
	<h3 id="n4a-test"><?php p($l->t('Test features')); ?></h3>
	<?php if ($_['testAllowed']) { ?>
	<form method="post" action="<?php p($_['testAction']); ?>">
		<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">
		<p><input id="n4a-test-optin" type="checkbox" class="checkbox" name="test_features" value="on" <?php if ($_['testOptIn']) { p('checked'); } ?>>
		<label for="n4a-test-optin"><?php p($l->t('Show test features in the online view (unfinished, without any promise; marked "Test"; now: export of a note)')); ?></label></p>
		<button type="submit" id="n4a-test-save"><?php p($l->t('Save')); ?></button>
	</form>
	<?php } else { ?><p id="n4a-test-off"><?php p($l->t('Your admin has not allowed test features.')); ?></p><?php } ?>
</div>
