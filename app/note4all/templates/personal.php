<?php
/** @var array $_ */
?>
<div id="note4all-personal" class="section">
	<h2>Note4ALL</h2>
	<p>The notes app runs at <code><?php p($_['notes']); ?></code> with its own login, which opens only your sync folder
	<code>Joplin/</code>. It ends by itself after 7 days without use (30 days at most) and when you change your password.</p>
	<?php if ($_['revoked']) { ?><p id="n4a-revoked"><strong>Signed out of Note4ALL everywhere.</strong></p><?php } ?>
	<form method="post" action="<?php p($_['action']); ?>">
		<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">
		<button type="submit">Sign out of Note4ALL in all browsers</button>
	</form>
</div>
