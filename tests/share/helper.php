<?php

// Test helper for "share by link" (0.3), run inside a test container as www-data: drives the app's Shares service
// like the owner's dialog will (stage 2), and reads the table for the checks. Never part of the app.
// Usage: php helper.php '<json: {"op": …, …}>'   prints JSON.
declare(strict_types=1);

$a = json_decode($argv[1] ?? '{}', true);
// op "public": the request the public page sees (set before Nextcloud builds it)
foreach ($a['server'] ?? [] as $k => $v) {
	$_SERVER[$k] = $v;
}
foreach ($a['post'] ?? [] as $k => $v) {
	$_POST[$k] = $v;
}
require '/var/www/html/lib/base.php';
\OC_App::loadApp('note4all');

use OCA\Note4All\Service\Origins;
use OCA\Note4All\Service\Shares;
use OCP\IDBConnection;
use OCP\Security\ICrypto;

$s = \OCP\Server::get(Shares::class);
$db = \OCP\Server::get(IDBConnection::class);
$raw = function (string $sql, array $p = []) use ($db) {
	return $db->executeQuery($sql, $p)->fetchAll();
};
try {
	$out = match ($a['op']) {
		'create' => $s->create($a['uid'], $a['kind'], $a['item'], (bool)($a['sub'] ?? false), (int)($a['days'] ?? 14),
			$a['password'] ?? null, (bool)($a['showName'] ?? true)),
		'list' => $s->listFor($a['uid']),
		'get' => $s->get($a['uid'], (int)$a['id']),
		'active' => $s->setActive($a['uid'], (int)$a['id'], (bool)$a['value']),
		'expiry' => $s->setExpiry($a['uid'], (int)$a['id'], (int)$a['days']),
		'password' => $s->setPassword($a['uid'], (int)$a['id'], $a['password'] ?? null),
		'showName' => $s->setShowName($a['uid'], (int)$a['id'], (bool)$a['value']),
		'renew' => $s->renew($a['uid'], (int)$a['id']),
		'revoke' => $s->revoke($a['uid'], (int)$a['id']),
		'copy' => $s->copy($a['uid'], (int)$a['id']),
		'url' => \OCP\Server::get(Origins::class)->share($a['token']),
		// test only: let a link end in the past, as if time had passed
		'expire' => $db->executeStatement('UPDATE `*PREFIX*note4all_shares` SET `expires` = ? WHERE `id` = ?', [time() - 10, (int)$a['id']]),
		// test only: the token encrypted with another key, as after a change of the instance secret
		'otherSecret' => $db->executeStatement('UPDATE `*PREFIX*note4all_shares` SET `token_enc` = ? WHERE `id` = ?',
			[\OCP\Server::get(ICrypto::class)->encrypt('x', 'another-secret'), (int)$a['id']]),
		// test only: created and last changed $days days ago (the expiry stays), as if time had passed
		'age' => $db->executeStatement('UPDATE `*PREFIX*note4all_shares` SET `created` = `created` - ?, `changed` = `changed` - ? WHERE `id` = ?',
			[(int)$a['days'] * 86400, (int)$a['days'] * 86400, (int)$a['id']]),
		// test only: the link ended $days days ago (purge 30 days after the end, background job PurgeShares)
		'endedAgo' => $db->executeStatement('UPDATE `*PREFIX*note4all_shares` SET `expires` = ? WHERE `id` = ?', [time() - (int)$a['days'] * 86400, (int)$a['id']]),
		'exists' => $raw('SELECT `id` FROM `*PREFIX*note4all_shares` WHERE `id` = ?', [(int)$a['id']]) !== [],
		'dump' => $raw('SELECT * FROM `*PREFIX*note4all_shares`'),
		'countAll' => $s->countAll(),
		'count' => (int)$raw('SELECT COUNT(*) AS `n` FROM `*PREFIX*note4all_shares`')[0]['n'],
		// test only: an answer of the public page as the app makes it (before the web server adds or changes headers)
		'public' => (function () use ($a) {
			$c = \OCP\Server::get(\OCA\Note4All\Controller\ShareController::class);
			$r = match ($a['action']) {
				'show' => $c->show($a['token']),
				'resource' => $c->resource($a['token'], $a['ref']),
				'unlock' => $c->unlock($a['token']),
			};
			return ['status' => $r->getStatus(), 'robots' => $r->getHeaders()['X-Robots-Tag'] ?? null];
		})(),
		default => throw new \RuntimeException('unknown op'),
	};
	echo json_encode(['ok' => $out]), "\n";
} catch (\InvalidArgumentException $e) {
	echo json_encode(['error' => $e->getMessage()]), "\n";
}
