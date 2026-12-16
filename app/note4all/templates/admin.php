<?php
/** @var array $_ */
/** @var \OCP\IL10N $l */
$msg = [
	'saved' => 'Saved.',
	'invalid' => 'Not saved: give an address like https://notes.example.com (scheme and host, optional port, nothing after it).',
	'insecure' => 'Not saved: the notes address must use https (its login cookie is only safe there).',
	'same' => 'Not saved: the notes address must be a second name, not the address you use Nextcloud at.',
	'untrusted' => 'Not saved: Nextcloud does not answer to this name yet. Add it to trusted_domains first (see below).',
	'notes' => 'Not saved: change these settings at the Nextcloud address, not at the notes address.',
][$_['result']] ?? '';
?>
<style>#note4all-admin .n4a-error{color:#b91c1c}#note4all-admin .n4a-warn{color:#92400e}#note4all-admin .n4a-ok{color:#15803d}#note4all-admin p,#note4all-admin li{max-width:52em}</style>
<div id="note4all-admin" class="section">
	<h2>Note4ALL</h2>
	<?php if ($msg !== '') { ?><p class="<?php p($_['result'] === 'saved' ? 'n4a-ok' : 'n4a-error'); ?>" id="n4a-result"><strong><?php p($msg); ?></strong></p><?php } ?>
	<p>The notes app (the Joplin web app) runs best at an <strong>address of its own</strong>, a second name of this
	Nextcloud, e.g. <code>notes.example.com</code> next to <code>cloud.example.com</code>. There it never sees your users'
	Nextcloud login: it signs in with its own key that opens only the sync folder <code>Joplin/</code>. Users still open
	it from the Nextcloud menu; they are handed over to the notes address.</p>
	<p>Current mode: <strong id="n4a-mode"><?php p(['notes' => 'notes address', 'shared' => 'shared origin (opt-in, weaker isolation)', 'off' => 'not set up: the notes app does not start'][$_['mode']]); ?></strong></p>

	<form method="post" action="<?php p($_['action']); ?>">
		<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">
		<p><label for="n4a-notes">Notes address</label><br>
		<input id="n4a-notes" type="url" name="notes_origin" value="<?php p($_['notes']); ?>" placeholder="https://notes.example.com" style="width:28em"></p>
		<?php if ($_['candidates'] !== []) { ?>
		<p>Nextcloud also answers to: <?php foreach ($_['candidates'] as $c) { ?><code><?php p($c); ?></code> <?php } ?>
		(from trusted_domains; one of them can be the notes address if it is used for nothing else)</p>
		<?php } ?>
		<?php if ($_['notes'] !== '' && !$_['trusted']) { ?><p class="n4a-error">The notes address is not in trusted_domains: Nextcloud refuses requests to it.</p><?php } ?>
		<?php if ($_['notes'] !== '' && $_['sameSite']) { ?>
		<p class="n4a-warn">The notes address is a subdomain of the same site as this Nextcloud (same registrable domain).
		That works and keeps the Nextcloud login away from the notes app, but a script running there could still set
		cookies for the whole domain or send same-site requests. A name on a <strong>different domain</strong> isolates
		better (Hetzner Storage Share: the instance's own <code>nx….your-storageshare.de</code> name next to your own
		domain is a different site).</p>
		<?php } ?>
		<?php if ($_['testInsecure']) { ?><p class="n4a-error" id="n4a-test-insecure">Test switch <code>test_insecure</code> is on: http notes addresses and a Nextcloud address on localhost are accepted. For test setups only: <code>occ config:app:delete note4all test_insecure</code>.</p><?php } ?>
		<?php if ($_['notes'] !== '' && $_['mode'] === 'off') { ?><p class="n4a-error">The notes address is not used: it must be https (or the Nextcloud address it was saved from is not usable). The notes app does not start.</p><?php } ?>
		<?php if ($_['overwritehost'] !== '') { ?><p class="n4a-error">overwritehost is set (<code><?php p($_['overwritehost']); ?></code>): Nextcloud then treats every name as that one; a notes address needs overwritehost to be empty.</p><?php } ?>
		<?php if ($_['cookieDomain'] !== '') { ?><p class="n4a-warn">cookie_domain is set (<code><?php p($_['cookieDomain']); ?></code>): if it covers the notes address, the Nextcloud login reaches it and the notes app refuses to start there.</p><?php } ?>
		<p><input id="n4a-shared" type="checkbox" class="checkbox" name="shared_origin" value="yes" <?php if ($_['shared']) { p('checked'); } ?>>
		<label for="n4a-shared">Without a notes address: run the notes app on the Nextcloud address itself (opt-in)</label><br>
		<em>Weaker isolation: a flaw in the notes app (for example a malicious note or plugin) could then act with the
		user's whole Nextcloud login. Users see a warning in the app. See SECURITY.md of the app.</em></p>
		<p><button type="submit" class="primary">Save</button></p>
	</form>

	<h3>Setting up a notes address</h3>
	<ol>
		<li>DNS: a second name for this Nextcloud server (CNAME or A/AAAA record), e.g. <code>notes.example.com</code>.</li>
		<li>Certificate (HTTPS) for that name on the web server; the web server must send it to this Nextcloud.</li>
		<li>Add the name to trusted_domains: <code>occ config:system:set trusted_domains 5 --value=notes.example.com</code> (a free index).</li>
		<li>Enter <code>https://notes.example.com</code> above and save, at the Nextcloud address.</li>
	</ol>
	<p><strong>Hetzner Storage Share:</strong> your instance already has its own name <code>nx….your-storageshare.de</code>
	(with certificate). If your users use your own domain (e.g. <code>cloud.example.com</code> as CNAME), enter the
	<code>https://nx….your-storageshare.de</code> name here – it is a different site, the best case. Otherwise add a
	subdomain in konsoleH (Storage Share → your instance → domains; CNAME to the nx name, certificate is issued
	automatically). Do not use the notes address for anything else (no Nextcloud login, no desktop/mobile sync clients).</p>
	<p>Details: README of the app, section "Notes address".</p>
</div>
