<?php
/** @var array $_ */
/** @var \OCP\IL10N $l */
// Texts with markup come from the app's own translation files (l10n/), values from the config are escaped.
$code = fn (string $v): string => '<code>' . \OCP\Util::sanitizeHTML($v) . '</code>';
$msg = [
	'saved' => $l->t('Saved.'),
	'invalid' => $l->t('Not saved: give an address like https://notes.example.com (scheme and host, optional port, nothing after it).'),
	'insecure' => $l->t('Not saved: the notes address must use https (its login cookie is only safe there).'),
	'same' => $l->t('Not saved: the notes address must be a second name, not the address you use Nextcloud at.'),
	'untrusted' => $l->t('Not saved: Nextcloud does not answer to this name yet. Add it to trusted_domains first (see below).'),
	'notes' => $l->t('Not saved: change these settings at the Nextcloud address, not at the notes address.'),
][$_['result']] ?? '';
$sh = $_['share'];
$shareMsg = [
	'saved' => $l->t('Saved.'),
	'deleted' => $l->t('All shared links were deleted.'),
][$_['shareResult']] ?? '';
$modes = [
	'notes' => $l->t('notes address'),
	'shared' => $l->t('shared origin (opt-in, weaker isolation)'),
	'off' => $l->t('not set up: the notes app does not start'),
];
?>
<style>#note4all-admin .n4a-error{color:#b91c1c}#note4all-admin .n4a-warn{color:#92400e}#note4all-admin .n4a-ok{color:#15803d}#note4all-admin p,#note4all-admin li{max-width:52em}#note4all-admin select[multiple]{height:auto;padding:4px}</style>
<div id="note4all-admin" class="section">
	<h2>Note4ALL</h2>
	<?php if ($msg !== '') { ?><p class="<?php p($_['result'] === 'saved' ? 'n4a-ok' : 'n4a-error'); ?>" id="n4a-result"><strong><?php p($msg); ?></strong></p><?php } ?>
	<section id="n4a-webapp">
	<h3><?php p($l->t('Joplin web app')); ?></h3>
	<?php if ($_['webAppResult'] === 'saved') { ?><p class="n4a-ok" id="n4a-webapp-result"><strong><?php p($l->t('Saved.')); ?></strong></p><?php } ?>
	<p><?php p($l->t('“Note4ALL” in the Nextcloud menu opens the online view: notes read, written and organised on the server, nothing stored in the browser. In addition, Note4ALL can serve the full Joplin web app, which keeps a copy of the notes in each browser it is opened in and syncs it with the sync folder. It is off unless you switch it on here; the online view and shared links do not need it.')); ?></p>
	<form method="post" action="<?php p($_['webAppAction']); ?>">
		<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">
		<p><input id="n4a-webapp-enabled" type="checkbox" class="checkbox" name="webapp_enabled" value="yes" <?php if ($_['webApp']) { p('checked'); } ?>>
		<label for="n4a-webapp-enabled"><?php p($l->t('Offer the Joplin web app (a second entry in the Nextcloud menu)')); ?></label></p>
		<p><em><?php p($l->t('Switching it off deletes nothing: the sync folder stays as it is, and changes the web app has not synced yet stay in the user\'s browser until it is switched on again. It also needs the notes address below (or the opt-in to the Nextcloud address).')); ?></em></p>
		<p><button type="submit" class="primary" id="n4a-webapp-save"><?php p($l->t('Save')); ?></button></p>
	</form>
	</section>

	<p><?php print_unescaped($l->t('The notes app (the Joplin web app) runs best at an <strong>address of its own</strong>, a second name of this Nextcloud, e.g. <code>notes.example.com</code> next to <code>cloud.example.com</code>. There it never sees your users\' Nextcloud login: it signs in with its own key that opens only the sync folder <code>Joplin/</code>. Users still open it from the Nextcloud menu; they are handed over to the notes address.')); ?></p>
	<p><?php p($l->t('Current mode:')); ?> <strong id="n4a-mode"><?php p($modes[$_['mode']]); ?></strong></p>

	<form method="post" action="<?php p($_['action']); ?>">
		<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">
		<p><label for="n4a-notes"><?php p($l->t('Notes address')); ?></label><br>
		<input id="n4a-notes" type="url" name="notes_origin" value="<?php p($_['notes']); ?>" placeholder="https://notes.example.com" style="width:28em"></p>
		<?php if ($_['candidates'] !== []) { ?>
		<p><?php p($l->t('Nextcloud also answers to:')); ?> <?php foreach ($_['candidates'] as $c) { ?><code><?php p($c); ?></code> <?php } ?>
		<?php p($l->t('(from trusted_domains; one of them can be the notes address if it is used for nothing else)')); ?></p>
		<?php } ?>
		<?php if ($_['notes'] !== '' && !$_['trusted']) { ?><p class="n4a-error"><?php p($l->t('The notes address is not in trusted_domains: Nextcloud refuses requests to it.')); ?></p><?php } ?>
		<?php if ($_['notes'] !== '' && $_['sameSite']) { ?>
		<p class="n4a-warn"><?php print_unescaped($l->t('The notes address is a subdomain of the same site as this Nextcloud (same registrable domain). That works and keeps the Nextcloud login away from the notes app, but a script running there could still set cookies for the whole domain or send same-site requests. A name on a <strong>different domain</strong> isolates better (Hetzner Storage Share: the instance\'s own <code>nx….your-storageshare.de</code> name next to your own domain is a different site).')); ?></p>
		<?php } ?>
		<?php if ($_['testInsecure']) { ?><p class="n4a-error" id="n4a-test-insecure"><?php print_unescaped($l->t('Test switch <code>test_insecure</code> is on: http notes addresses and a Nextcloud address on localhost are accepted. For test setups only: <code>occ config:app:delete note4all test_insecure</code>.')); ?></p><?php } ?>
		<?php if ($_['notes'] !== '' && $_['mode'] === 'off') { ?><p class="n4a-error"><?php p($l->t('The notes address is not used: it must be https (or the Nextcloud address it was saved from is not usable). The notes app does not start.')); ?></p><?php } ?>
		<?php if ($_['overwritehost'] !== '') { ?><p class="n4a-error"><?php print_unescaped($l->t('overwritehost is set (%s): Nextcloud then treats every name as that one; a notes address needs overwritehost to be empty.', [$code($_['overwritehost'])])); ?></p><?php } ?>
		<?php if ($_['cookieDomain'] !== '') { ?><p class="n4a-warn"><?php print_unescaped($l->t('cookie_domain is set (%s): if it covers the notes address, the Nextcloud login reaches it and the notes app refuses to start there.', [$code($_['cookieDomain'])])); ?></p><?php } ?>
		<p><input id="n4a-shared" type="checkbox" class="checkbox" name="shared_origin" value="yes" <?php if ($_['shared']) { p('checked'); } ?><?php if (!$_['sharedAllowed']) { p(' disabled'); } ?>>
		<label for="n4a-shared"><?php p($l->t('Without a notes address: run the notes app on the Nextcloud address itself (opt-in)')); ?></label><br>
		<?php if (!$_['sharedAllowed']) { ?><span id="n4a-shared-admin"><?php p($l->t('Only an admin can change this.')); ?></span><br><?php } ?>
		<em><?php p($l->t('Weaker isolation: a flaw in the notes app (for example a malicious note or plugin) could then act with the user\'s whole Nextcloud login. Users see a warning in the app. See SECURITY.md of the app.')); ?></em></p>
		<p><button type="submit" class="primary"><?php p($l->t('Save')); ?></button></p>
	</form>

	<section id="n4a-share">
	<h3><?php p($l->t('Share by link')); ?></h3>
	<?php if ($shareMsg !== '') { ?><p class="<?php p($_['shareResult'] === 'saved' || $_['shareResult'] === 'deleted' ? 'n4a-ok' : 'n4a-error'); ?>" id="n4a-share-result"><strong><?php p($shareMsg); ?></strong></p><?php } ?>
	<p><?php p($l->t('Users of the allowed groups can share notes, notebooks and tags of their online view with a link: a public page, read only, without login. Every link ends after the number of days its owner chose, at most the maximum below.')); ?></p>
	<?php $core = $_['shareCore']; if (!$core['links'] || $core['password'] || $core['days'] !== null) { ?>
	<div id="n4a-share-core" class="n4a-warn"><p><?php p($l->t('Nextcloud\'s own sharing settings (Administration settings > Sharing) apply in addition; the stricter rule wins:')); ?></p><ul>
		<?php if (!$core['links']) { ?><li id="n4a-share-core-links"><?php p($l->t('Nextcloud does not allow sharing by public link: no link works and none can be made.')); ?></li><?php } ?>
		<?php if ($core['password']) { ?><li id="n4a-share-core-password"><?php p($l->t('Nextcloud requires a password for public links (except for the groups it excludes from that rule).')); ?></li><?php } ?>
		<?php if ($core['days'] !== null) { ?><li id="n4a-share-core-days"><?php p($l->t('Nextcloud limits public links to %s days.', [(string)$core['days']])); ?></li><?php } ?>
	</ul></div>
	<?php } ?>
	<form method="post" action="<?php p($_['shareAction']); ?>">
		<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">
		<p><input id="n4a-share-enabled" type="checkbox" class="checkbox" name="share_enabled" value="yes" <?php if ($sh['enabled']) { p('checked'); } ?>>
		<label for="n4a-share-enabled"><?php p($l->t('Allow sharing by link')); ?></label></p>
		<p><label for="n4a-share-groups"><?php p($l->t('Groups whose members may share (none selected: nobody)')); ?></label><br>
		<select id="n4a-share-groups" name="share_groups[]" multiple size="<?php p((string)max(3, min(8, count($_['allGroups'])))); ?>" style="min-width:20em">
		<?php foreach ($_['allGroups'] as $gid => $gname) { ?><option value="<?php p($gid); ?>"<?php if (in_array($gid, $sh['groups'], true)) { p(' selected'); } ?>><?php p($gname); ?></option><?php } ?>
		</select><br><em><?php p($l->t('Hold Ctrl (Cmd on a Mac) to select several groups.')); ?></em></p>
		<p><label for="n4a-share-default"><?php p($l->t('Default expiry in days')); ?></label>
		<input id="n4a-share-default" type="number" name="share_default_days" min="1" max="<?php p((string)$_['hardMaxDays']); ?>" required value="<?php p((string)$sh['defaultDays']); ?>" style="width:6em">
		<label for="n4a-share-max"><?php p($l->t('Maximum expiry in days')); ?></label>
		<input id="n4a-share-max" type="number" name="share_max_days" min="1" max="<?php p((string)$_['hardMaxDays']); ?>" required value="<?php p((string)$sh['maxDays']); ?>" style="width:6em"><br>
		<em><?php p($l->t('1 to 90 days; the default cannot be longer than the maximum. Every link has an end, there is no "never".')); ?></em></p>
		<p><input id="n4a-share-password" type="checkbox" class="checkbox" name="share_password_required" value="yes" <?php if ($sh['password']) { p('checked'); } ?>>
		<label for="n4a-share-password"><?php p($l->t('Every link needs a password')); ?></label></p>
		<p><input id="n4a-share-folders" type="checkbox" class="checkbox" name="share_folders" value="yes" <?php if ($sh['folders']) { p('checked'); } ?>>
		<label for="n4a-share-folders"><?php p($l->t('Notebooks may be shared')); ?></label><br>
		<input id="n4a-share-tags" type="checkbox" class="checkbox" name="share_tags" value="yes" <?php if ($sh['tags']) { p('checked'); } ?>>
		<label for="n4a-share-tags"><?php p($l->t('Tags may be shared')); ?></label></p>
		<p><label for="n4a-share-peruser"><?php p($l->t('Most active links per user')); ?></label>
		<input id="n4a-share-peruser" type="number" name="share_max_per_user" min="1" max="<?php p((string)$_['maxPerUserLimit']); ?>" required value="<?php p((string)$sh['maxPerUser']); ?>" style="width:7em"></p>
		<p><button type="submit" class="primary" id="n4a-share-save"><?php p($l->t('Save')); ?></button></p>
	</form>
	<p><?php p($l->t('Active links:')); ?> <strong id="n4a-share-count"><?php p((string)$_['shareCount']['active']); ?></strong>
	<br><?php p($l->t('Stored, including deactivated and ended ones:')); ?> <span id="n4a-share-stored"><?php p((string)$_['shareCount']['all']); ?></span></p>
	<form method="post" action="<?php p($_['shareDeleteAction']); ?>">
		<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">
		<p><input id="n4a-share-confirm" type="checkbox" class="checkbox" name="confirm" value="yes" required>
		<label for="n4a-share-confirm"><?php p($l->t('Yes, delete all shared links of all users. They stop working at once; this cannot be undone.')); ?></label></p>
		<p><button type="submit" id="n4a-share-delete"><?php p($l->t('Delete all links')); ?></button></p>
	</form>
	<p><em><?php p($l->t('Disabling the app keeps the links (they work again when it is enabled). Before removing the app, delete all links here.')); ?></em></p>
	</section>

	<section id="n4a-edit">
	<h3><?php p($l->t('Edit in the online view')); ?></h3>
	<?php if ($_['editResult'] === 'saved') { ?><p class="n4a-ok" id="n4a-edit-result"><strong><?php p($l->t('Saved.')); ?></strong></p><?php } ?>
	<p><?php p($l->t('Users can change their notes in the online view: title and text, new notes and notebooks, moving, tags, attachments and the trash (never deleted for good: only Joplin empties its trash). The server writes only the affected files in the user\'s own Joplin sync folder; Joplin takes the changes at the next sync. A note that was changed elsewhere in the meantime is never overwritten: the user\'s version is saved as a new note. Not possible for end-to-end encrypted sync targets, read-only shared folders and shared links.')); ?></p>
	<form method="post" action="<?php p($_['editAction']); ?>">
		<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">
		<p><input id="n4a-edit-enabled" type="checkbox" class="checkbox" name="edit_enabled" value="yes" <?php if ($_['editEnabled']) { p('checked'); } ?>>
		<label for="n4a-edit-enabled"><?php p($l->t('Allow editing notes in the online view')); ?></label></p>
		<p><em><?php p($l->t('From the check to the write Note4ALL holds Nextcloud’s file lock: a Joplin upload of the same note in that moment is refused and comes again with the next sync. Not covered: files changed past Nextcloud (directly on an external storage); there the online version wins, the other one stays in the file versions of Nextcloud (app Versions) and in that Joplin app.')); ?></em></p>
		<?php if ($_['versions']) { ?><p class="n4a-ok" id="n4a-versions" data-on="1"><?php p($l->t('Nextcloud keeps earlier versions of files (app Versions is enabled): users see the earlier versions of a note in the online view (version history) and can restore them; also in Files → Versions.')); ?></p>
		<?php } else { ?><p class="n4a-warn" id="n4a-versions" data-on="0"><strong><?php p($l->t('Nextcloud keeps no earlier versions of files (app Versions is disabled): the online view has no version history, and an earlier state of a note can only be recovered from a Joplin app. Enable the app Versions for this safety net.')); ?></strong></p><?php } ?>
		<p><button type="submit" class="primary" id="n4a-edit-save"><?php p($l->t('Save')); ?></button></p>
	</form>
	</section>

	<section id="n4a-test">
	<h3><?php p($l->t('Test features')); ?></h3>
	<?php if ($_['testResult'] === 'saved') { ?><p class="n4a-ok" id="n4a-test-result"><strong><?php p($l->t('Saved.')); ?></strong></p><?php } ?>
	<p><?php p($l->t('Unfinished functions of the online view, for trying them out: without any promise, they may change or go away in the next version. Users see them only after they switch them on in their personal settings; they are marked "Test". Test features that write a note use the same safeguards as editing (version check, read back, never overwrite). Switched off, nobody can reach them. Test features now: export of a note as a ZIP download in Markdown.')); ?></p>
	<form method="post" action="<?php p($_['testAction']); ?>">
		<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">
		<p><input id="n4a-test-enabled" type="checkbox" class="checkbox" name="test_features" value="yes" <?php if ($_['testAllowed']) { p('checked'); } ?>>
		<label for="n4a-test-enabled"><?php p($l->t('Allow test features (each user still opts in)')); ?></label></p>
		<p><button type="submit" class="primary" id="n4a-test-save"><?php p($l->t('Save')); ?></button></p>
	</form>
	</section>

	<h3><?php p($l->t('Setting up a notes address')); ?></h3>
	<ol>
		<li><?php print_unescaped($l->t('DNS: a second name for this Nextcloud server (CNAME or A/AAAA record), e.g. <code>notes.example.com</code>.')); ?></li>
		<li><?php p($l->t('Certificate (HTTPS) for that name on the web server; the web server must send it to this Nextcloud.')); ?></li>
		<li><?php print_unescaped($l->t('Add the name to trusted_domains: <code>occ config:system:set trusted_domains 5 --value=notes.example.com</code> (a free index).')); ?></li>
		<li><?php print_unescaped($l->t('Enter <code>https://notes.example.com</code> above and save, at the Nextcloud address.')); ?></li>
	</ol>
	<p><?php print_unescaped($l->t('<strong>Hetzner Storage Share:</strong> your instance already has its own name <code>nx….your-storageshare.de</code> (with certificate). If your users use your own domain (e.g. <code>cloud.example.com</code> as CNAME), enter the <code>https://nx….your-storageshare.de</code> name here – it is a different site, the best case. Otherwise add a subdomain in konsoleH (Storage Share → your instance → domains; CNAME to the nx name, certificate is issued automatically). Do not use the notes address for anything else (no Nextcloud login, no desktop/mobile sync clients).')); ?></p>
	<p><?php p($l->t('Details: README of the app, section "Notes address".')); ?></p>
</div>
