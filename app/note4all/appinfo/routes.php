<?php

declare(strict_types=1);

$path = ['requirements' => ['path' => '.*'], 'defaults' => ['path' => '']];

$routes = [
	'routes' => [
		['name' => 'page#index', 'url' => '/', 'verb' => 'GET'],
		['name' => 'page#asset', 'url' => '/web/{path}', 'verb' => 'GET'] + $path,
		// Sync passthrough (sync folder only, Joplin's WebDAV methods only; GET also answers HEAD).
		['name' => 'dav#get', 'url' => '/dav/{path}', 'verb' => 'GET'] + $path,
		['name' => 'dav#put', 'url' => '/dav/{path}', 'verb' => 'PUT'] + $path,
		['name' => 'dav#delete', 'url' => '/dav/{path}', 'verb' => 'DELETE'] + $path,
		['name' => 'dav#mkcol', 'url' => '/dav/{path}', 'verb' => 'MKCOL'] + $path,
		['name' => 'dav#propfind', 'url' => '/dav/{path}', 'verb' => 'PROPFIND'] + $path,
		// Hand-over to the notes address (one-time code, posted), sign out everywhere, admin settings.
		['name' => 'handover#redeem', 'url' => '/handover', 'verb' => 'POST'],
		['name' => 'handover#revoke', 'url' => '/revoke', 'verb' => 'POST'],
		['name' => 'settings#save', 'url' => '/settings', 'verb' => 'POST'],
		['name' => 'settings#saveShare', 'url' => '/settings/share', 'verb' => 'POST'],
		['name' => 'settings#deleteShares', 'url' => '/settings/share/delete', 'verb' => 'POST'],
		['name' => 'settings#saveOnline', 'url' => '/settings/online', 'verb' => 'POST'],
		['name' => 'settings#saveEdit', 'url' => '/settings/edit', 'verb' => 'POST'],
		['name' => 'settings#saveTest', 'url' => '/settings/test', 'verb' => 'POST'],
		['name' => 'settings#saveWebApp', 'url' => '/settings/webapp', 'verb' => 'POST'],
		['name' => 'settings#saveTestOptIn', 'url' => '/settings/test/optin', 'verb' => 'POST'],
		// Online view: read only (the one POST stores the page's settings as user settings, no file).
		// The two fonts of the online view and the shared pages (0.5, notDIRK style): files of the app, the same for everyone.
		['name' => 'font#font', 'url' => '/font/{name}', 'verb' => 'GET', 'requirements' => ['name' => '(Montserrat|RobotoMono)\.woff2']],
		['name' => 'online#page', 'url' => '/online/', 'verb' => 'GET'],
		['name' => 'online#script', 'url' => '/online/app.js', 'verb' => 'GET'],
		// The formatted editor (0.5): loaded only when a note is edited.
		['name' => 'editor_asset#script', 'url' => '/online/editor.js', 'verb' => 'GET'],
		['name' => 'editor_asset#style', 'url' => '/online/editor.css', 'verb' => 'GET'],
		['name' => 'editor_asset#graph', 'url' => '/online/graph.js', 'verb' => 'GET'],
		['name' => 'online#tree', 'url' => '/online/api/tree', 'verb' => 'GET'],
		['name' => 'online#notes', 'url' => '/online/api/notes', 'verb' => 'GET'],
		// Network view (0.6 B36): ids, titles, notebooks, links, tree; never a note body.
		['name' => 'online#graph', 'url' => '/online/api/graph', 'verb' => 'GET'],
		['name' => 'online#note', 'url' => '/online/note/{id}', 'verb' => 'GET'],
		['name' => 'online#resource', 'url' => '/online/res/{id}', 'verb' => 'GET'],
		// Version history (0.5 B1): Nextcloud's earlier versions of a note's file, read only (restore: edit#restore).
		['name' => 'online#versions', 'url' => '/online/api/note/{id}/versions', 'verb' => 'GET', 'requirements' => ['id' => '[0-9a-f]{32}']],
		['name' => 'online#version', 'url' => '/online/api/note/{id}/versions/{rev}', 'verb' => 'GET', 'requirements' => ['id' => '[0-9a-f]{32}', 'rev' => '[A-Za-z0-9._-]{1,128}']],
		['name' => 'online#savePrefs', 'url' => '/online/api/prefs', 'verb' => 'POST'],
		['name' => 'online#prefs', 'url' => '/online/api/prefs', 'verb' => 'GET'],
		// Home screen web app (PWA stage 1): manifest and its icons, the same for everyone, no service worker.
		['name' => 'online#manifest', 'url' => '/online/manifest.webmanifest', 'verb' => 'GET'],
		['name' => 'online#icon', 'url' => '/online/icon/{name}', 'verb' => 'GET', 'requirements' => ['name' => '(192|512|maskable-512|apple-180)\.png']],
		// Edit a note (0.4): the owner's own note file only, logged in, CSRF token; NoteWriter is the only writer.
		['name' => 'edit#source', 'url' => '/online/api/note/{id}/source', 'verb' => 'GET', 'requirements' => ['id' => '[0-9a-f]{32}']],
		['name' => 'edit#save', 'url' => '/online/api/note/{id}', 'verb' => 'POST', 'requirements' => ['id' => '[0-9a-f]{32}']],
		// Restore an earlier version (0.5 B1): its text written as a new current version, or as a note of its own.
		['name' => 'edit#restore', 'url' => '/online/api/note/{id}/restore', 'verb' => 'POST', 'requirements' => ['id' => '[0-9a-f]{32}']],
		// Stage C (0.5): create, move, tags, attachments, trash; logged in, CSRF token, NoteWriter is the only writer.
		['name' => 'write#createNote', 'url' => '/online/api/create/note', 'verb' => 'POST'],
		['name' => 'write#createFolder', 'url' => '/online/api/create/folder', 'verb' => 'POST'],
		['name' => 'write#moveNote', 'url' => '/online/api/note/{id}/move', 'verb' => 'POST', 'requirements' => ['id' => '[0-9a-f]{32}']],
		['name' => 'write#moveFolder', 'url' => '/online/api/folder/{id}/move', 'verb' => 'POST', 'requirements' => ['id' => '[0-9a-f]{32}']],
		['name' => 'write#renameFolder', 'url' => '/online/api/folder/{id}/rename', 'verb' => 'POST', 'requirements' => ['id' => '[0-9a-f]{32}']],
		['name' => 'write#tags', 'url' => '/online/api/note/{id}/tags', 'verb' => 'POST', 'requirements' => ['id' => '[0-9a-f]{32}']],
		['name' => 'write#attach', 'url' => '/online/api/note/{id}/attach', 'verb' => 'POST', 'requirements' => ['id' => '[0-9a-f]{32}']],
		['name' => 'write#unlinkResource', 'url' => '/online/api/note/{id}/unlink', 'verb' => 'POST', 'requirements' => ['id' => '[0-9a-f]{32}']],
		['name' => 'write#trashNote', 'url' => '/online/api/note/{id}/trash', 'verb' => 'POST', 'requirements' => ['id' => '[0-9a-f]{32}']],
		['name' => 'write#trashFolder', 'url' => '/online/api/folder/{id}/trash', 'verb' => 'POST', 'requirements' => ['id' => '[0-9a-f]{32}']],
		['name' => 'write#untrashNote', 'url' => '/online/api/note/{id}/untrash', 'verb' => 'POST', 'requirements' => ['id' => '[0-9a-f]{32}']],
		['name' => 'write#untrashFolder', 'url' => '/online/api/folder/{id}/untrash', 'verb' => 'POST', 'requirements' => ['id' => '[0-9a-f]{32}']],
		['name' => 'write#restoreGroup', 'url' => '/online/api/trash/restore', 'verb' => 'POST'],
		// 0.6 P1: marks (icon, colour, order, favourite, pin) and bulk move/trash; shapes in WriteController
		['name' => 'write#folderMarks', 'url' => '/online/api/folder/{id}/marks', 'verb' => 'POST', 'requirements' => ['id' => '[0-9a-f]{32}']],
		['name' => 'write#noteMarks', 'url' => '/online/api/note/{id}/marks', 'verb' => 'POST', 'requirements' => ['id' => '[0-9a-f]{32}']],
		['name' => 'write#bulk', 'url' => '/online/api/bulk', 'verb' => 'POST'],
		// the trash (read): what is in Joplin's trash
		['name' => 'online#trash', 'url' => '/online/api/trash', 'verb' => 'GET'],
		// Test features: only below /online/api/test/, every one through TestGate (404 unless the admin allows
		// test features and the user opted in; never on the notes address). test#ping only checks the gate itself.
		['name' => 'test#ping', 'url' => '/online/api/test/ping', 'verb' => 'GET'],
		// D1 (0.5): export as Markdown + Front Matter / for Nextcloud Notes (read only, downloaded)
		['name' => 'test#export', 'url' => '/online/api/test/export', 'verb' => 'GET'],
		// Share by link (0.3), the owner's API: list and preview read; the POSTs change only the share table.
		['name' => 'sharing#list', 'url' => '/online/api/shares', 'verb' => 'GET'],
		['name' => 'sharing#preview', 'url' => '/online/api/shares/preview', 'verb' => 'GET'],
		['name' => 'sharing#create', 'url' => '/online/api/shares', 'verb' => 'POST'],
		['name' => 'sharing#change', 'url' => '/online/api/shares/{id}', 'verb' => 'POST', 'requirements' => ['id' => '[0-9]{1,18}']],
		['name' => 'sharing#renew', 'url' => '/online/api/shares/{id}/renew', 'verb' => 'POST', 'requirements' => ['id' => '[0-9]{1,18}']],
		['name' => 'sharing#copyLink', 'url' => '/online/api/shares/{id}/copy', 'verb' => 'POST', 'requirements' => ['id' => '[0-9]{1,18}']],
		['name' => 'sharing#revoke', 'url' => '/online/api/shares/{id}/revoke', 'verb' => 'POST', 'requirements' => ['id' => '[0-9]{1,18}']],
		// Shared links (0.3): public, read only, no login (the password form posts to the link itself).
		['name' => 'share#show', 'url' => '/s/{token}', 'verb' => 'GET'],
		['name' => 'share#unlock', 'url' => '/s/{token}', 'verb' => 'POST'],
		['name' => 'share#note', 'url' => '/s/{token}/n/{ref}', 'verb' => 'GET'],
		['name' => 'share#resource', 'url' => '/s/{token}/r/{ref}', 'verb' => 'GET'],
		// Any other path of the app: not found, with the app's policy.
		['name' => 'page#notFound', 'url' => '/{path}', 'verb' => 'GET', 'requirements' => ['path' => '.+']],
	],
];
// Any other method on any path of the app: not allowed, with the app's policy (not Nextcloud's error page).
foreach (['POST', 'PATCH', 'OPTIONS', 'PUT', 'DELETE', 'MKCOL', 'PROPFIND', 'PROPPATCH', 'COPY', 'MOVE', 'LOCK', 'UNLOCK', 'REPORT', 'SEARCH'] as $verb) {
	$routes['routes'][] = ['name' => 'page#notAllowed', 'postfix' => strtolower($verb), 'url' => '/{path}', 'verb' => $verb] + $path;
}
return $routes;
