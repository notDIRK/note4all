<?php

// Unit tests of 0.6 P1 (D-cad): the writers of Joplin's folder icon and of the Notebook Multitool's user_data entry `m`
// {v, o, f, c, i} and the pin key `pin` (D-cb1). Other plugins' entries and every other byte of user_data stay byte-identical; Joplin's shapes:
// @joplin/lib 3.7 Folder.serializeIcon, models/utils/userData.ts setUserData ({v, t[, d: 1]}).
// Run: php tests/online/unit-userdata.php   (exit code 0 = all pass)
declare(strict_types=1);

$lib = __DIR__ . '/../../app/note4all/lib';
require $lib . '/Online/SyncItem.php';
require $lib . '/Online/JoplinFormat.php';
require $lib . '/Online/Marks.php';
require $lib . '/Online/UserData.php';

use OCA\Note4All\Online\JoplinFormat as J;
use OCA\Note4All\Online\Marks;
use OCA\Note4All\Online\SyncItem;
use OCA\Note4All\Online\UserData as U;

$fail = 0;
$n = 0;
function eq(string $name, $want, $got): void {
	global $fail, $n;
	$n++;
	if ($want !== $got) {
		$fail++;
		echo "FAIL $name: want " . var_export($want, true) . ' got ' . var_export($got, true) . "\n";
	}
}
$P = 'io.github.notdirk.notebook-multitool';
$T = 1766700000000;

// icon: exactly the agreed Joplin shape, '' removes it; only one emoji
// the key order Joplin writes (fixture marks/ea4ab…: Folder.serializeIcon of {...defaultFolderIcon(), emoji})
eq('icon emoji', '{"type":1,"emoji":"📚","name":"","dataUrl":""}', U::icon('📚'));
eq('icon remove', '', U::icon(null));
eq('icon not an emoji', null, U::icon('ab'));
eq('icon read back by Marks', ['icon' => ['type' => 'emoji', 'emoji' => '📚']], Marks::folder(['icon' => U::icon('📚')]));

// empty user_data: a new namespace and key as Joplin's setUserData writes it
eq('new colour', '{"' . $P . '":{"m":{"v":{"v":1,"c":"blue"},"t":' . $T . '}}}', U::setMeta('', ['c' => 'blue'], $T));
eq('version 2 with icon mark', '{"' . $P . '":{"m":{"v":{"v":2,"i":"🌱"},"t":' . $T . '}}}', U::setMeta('', ['i' => '🌱'], $T));
// D-cb1: the pin is its own key `pin` {v: 1, t} (unpinned: deleted {v: 0, t, d: 1}), so `m` stays version 1/2 and the
// Multitool 0.4 (knows m v 1/2) keeps the notebook fully editable
eq('pin in its own key, m stays v1', '{"' . $P . '":{"m":{"v":{"v":1,"f":true},"t":' . $T . '},"pin":{"v":1,"t":' . $T . '}}}', U::setMeta('', ['f' => true, 'p' => true], $T));
eq('pin only', '{"' . $P . '":{"pin":{"v":1,"t":' . $T . '}}}', U::setMeta('', ['p' => true], $T));
eq('unpin: deleted entry', '{"' . $P . '":{"m":{"v":{"v":2,"i":"🌱"},"t":1},"pin":{"v":0,"t":' . $T . ',"d":1}}}', U::setMeta('{"' . $P . '":{"m":{"v":{"v":2,"i":"🌱"},"t":1},"pin":{"v":1,"t":1}}}', ['p' => null], $T));
eq('pin again after unpin', '{"' . $P . '":{"pin":{"v":1,"t":' . $T . '}}}', U::setMeta('{"' . $P . '":{"pin":{"v":0,"t":1,"d":1}}}', ['p' => true], $T));
eq('pinned twice: unchanged', '{"' . $P . '":{"pin":{"v":1,"t":1}}}', U::setMeta('{"' . $P . '":{"pin":{"v":1,"t":1}}}', ['p' => true], $T));
eq('unknown pin shape refused', null, U::setMeta('{"' . $P . '":{"pin":{"v":{"x":1},"t":1}}}', ['p' => true], $T));
eq('m version 3 (never released) refused', null, U::setMeta('{"' . $P . '":{"m":{"v":{"v":3,"c":"red","p":true},"t":1}}}', ['c' => 'blue'], $T));
eq('pin read by Marks', ['pinned' => true], Marks::folder(['user_data' => '{"' . $P . '":{"pin":{"v":1,"t":1}}}']));
eq('deleted pin not read', [], Marks::folder(['user_data' => '{"' . $P . '":{"pin":{"v":0,"t":1,"d":1}}}']));
eq('note flags read', ['favorite' => true, 'pinned' => true], Marks::noteFlags(['user_data' => '{"' . $P . '":{"m":{"v":{"v":1,"f":true},"t":1},"pin":{"v":1,"t":1}}}']));
eq('note flags none', [], Marks::noteFlags(['user_data' => '']));
eq('order integral float as int', '{"' . $P . '":{"m":{"v":{"v":1,"o":2},"t":' . $T . '}}}', U::setMeta('', ['o' => 2.0], $T));
eq('order fraction', '{"' . $P . '":{"m":{"v":{"v":1,"o":1.5},"t":' . $T . '}}}', U::setMeta('', ['o' => 1.5], $T));

// foreign entries byte-identical (odd spacing, escapes, other keys of our plugin)
$foreign = '{"other.plugin" : {"x":{"v":"a\/b \u00e9","t":1}} ,"' . $P . '":{"h":{"v":{"v":1,"p":{}},"t":5},"m":{"v":{"v":1,"c":"red","o":3},"t":7}}, "z":[1,{"q":"}"}]}';
$out = U::setMeta($foreign, ['c' => 'green'], $T);
eq('foreign prefix kept', '{"other.plugin" : {"x":{"v":"a\/b \u00e9","t":1}} ,"' . $P . '":{"h":{"v":{"v":1,"p":{}},"t":5},"m":', substr((string)$out, 0, strpos($foreign, '"m":') + 4));
eq('foreign suffix kept', '}, "z":[1,{"q":"}"}]}', substr((string)$out, -strlen('}, "z":[1,{"q":"}"}]}')));
eq('merged m', ['v' => 1, 'o' => 3, 'c' => 'green'], json_decode((string)$out, true)[$P]['m']['v']);
eq('time set', $T, json_decode((string)$out, true)[$P]['m']['t']);
eq('Marks reads it', ['color' => 'green', 'order' => 3], Marks::folder(['user_data' => (string)$out]));

// our namespace missing: appended, rest untouched
$o2 = U::setMeta('{"a":{"k":{"v":1,"t":2}}}', ['f' => true], $T);
eq('append namespace', '{"a":{"k":{"v":1,"t":2}},"' . $P . '":{"m":{"v":{"v":1,"f":true},"t":' . $T . '}}}', $o2);
// namespace without m: key appended inside
$o3 = U::setMeta('{"' . $P . '":{"h":{"v":1,"t":2}}}', ['c' => 'teal'], $T);
eq('append key', '{"' . $P . '":{"h":{"v":1,"t":2},"m":{"v":{"v":1,"c":"teal"},"t":' . $T . '}}}', $o3);
eq('empty object', '{"' . $P . '":{"m":{"v":{"v":1,"c":"teal"},"t":' . $T . '}}}', U::setMeta('{}', ['c' => 'teal'], $T));

// removing the last field: deleted entry like Joplin's deleteItemUserData; removing a field keeps the others
eq('delete last', '{"' . $P . '":{"m":{"v":0,"t":' . $T . ',"d":1}}}', U::setMeta('{"' . $P . '":{"m":{"v":{"v":1,"f":true},"t":1}}}', ['f' => null], $T));
eq('deleted entry starts fresh', '{"' . $P . '":{"m":{"v":{"v":1,"c":"red"},"t":' . $T . '}}}', U::setMeta('{"' . $P . '":{"m":{"v":0,"t":1,"d":1}}}', ['c' => 'red'], $T));
eq('unknown field kept', ['v' => 1, 'c' => 'red', 'x' => 9], json_decode((string)U::setMeta('{"' . $P . '":{"m":{"v":{"v":1,"x":9},"t":1}}}', ['c' => 'red'], $T), true)[$P]['m']['v']);

// refused (null): newer format, broken JSON, wrong shapes, bad values
eq('newer version refused', null, U::setMeta('{"' . $P . '":{"m":{"v":{"v":9,"c":"red"},"t":1}}}', ['c' => 'blue'], $T));
eq('broken json', null, U::setMeta('{"a":', ['c' => 'blue'], $T));
eq('not an object', null, U::setMeta('[1]', ['c' => 'blue'], $T));
eq('namespace not object', null, U::setMeta('{"' . $P . '":5}', ['c' => 'blue'], $T));
eq('unknown colour', null, U::setMeta('', ['c' => 'black'], $T));
eq('bad icon', null, U::setMeta('', ['i' => 'x'], $T));
eq('unknown field name', null, U::setMeta('', ['zz' => 1], $T));
eq('bad order', null, U::setMeta('', ['o' => INF], $T));
eq('flag must be true or null', null, U::setMeta('', ['f' => false], $T));
eq('duplicate key refused', null, U::setMeta('{"' . $P . '":{"m":{"v":{"v":1},"t":1}},"' . $P . '":{}}', ['c' => 'red'], $T));
// no change: the same bytes (nothing to write)
$same = '{"' . $P . '":{"m":{"v":{"v":1,"c":"red"},"t":1}}}';
eq('same value unchanged', $same, U::setMeta($same, ['c' => 'red'], $T));

// read: pin and favourite of a note or notebook
eq('read pin', ['f' => true, 'p' => true], U::flags('{"' . $P . '":{"m":{"v":{"v":1,"f":true},"t":1},"pin":{"v":1,"t":1}}}'));
eq('read deleted', [], U::flags('{"' . $P . '":{"m":{"v":0,"t":1,"d":1}}}'));

// setProps may add a missing user_data / icon line (items of a Joplin before these props), in Joplin's order
$fx = __DIR__ . '/fixtures/joplin-cli-3.7.4/';
$folder = file_get_contents($fx . 'plain/0f2f6882e0d64b558494df9cfa58cac8.md');
$note = file_get_contents($fx . 'plain/1c1d26a1379141268dd9ec9591f07bab.md');
$now = 1797600000000;
$ud = '{"' . $P . '":{"m":{"v":{"v":1,"c":"red"},"t":1}}}';
// the real file (lines present, empty): only those two lines and updated_time change
$w = J::setProps($folder, SyncItem::FOLDER, ['user_data' => $ud, 'icon' => U::icon('📚')], $now);
eq('folder props set', true, is_string($w) && str_contains($w, "\nicon: " . U::icon('📚') . "\nuser_data: " . $ud . "\ndeleted_time:"));
$old = preg_replace('/^(icon|user_data): .*\n/m', '', $folder);
eq('fixture without the lines', false, str_contains($old, "\nicon:") || str_contains($old, "\nuser_data:"));
$add = J::setProps($old, SyncItem::FOLDER, ['user_data' => $ud, 'icon' => U::icon('📚')], $now);
// added: exactly where Joplin 3.7 writes them (after master_key_id, before deleted_time), equal to the full file's change
eq('folder lines added in place', $w, $add);
$noteOld = preg_replace('/^user_data: .*\n/m', '', $note);
$nAdd = J::setProps($noteOld, SyncItem::NOTE, ['user_data' => $ud], $now);
$nSet = J::setProps($note, SyncItem::NOTE, ['user_data' => $ud], $now);
eq('note user_data added in place', $nSet, $nAdd);
eq('note user_data in Joplin position', true, is_string($nAdd) && str_contains($nAdd, "\nmaster_key_id: \nuser_data: " . $ud . "\ndeleted_time:"));
eq('note has no icon prop', null, J::setProps($note, SyncItem::NOTE, ['icon' => U::icon('📚')], $now));
eq('other props are never added', null, J::setProps($old, SyncItem::FOLDER, ['share_id' => 'x', 'foo' => '1'], $now));
// neither the next prop nor type_ there: before type_ anyway (the last line); no type_ line: refused
$noDel = preg_replace('/^deleted_time: .*\n/m', '', $old);
$x = J::setProps($noDel, SyncItem::FOLDER, ['icon' => U::icon('📚')], $now);
eq('added before type_', true, is_string($x) && str_ends_with($x, "\nicon: " . U::icon('📚') . "\ntype_: 2"));
// foreign user_data stays byte-identical through setMeta + setProps
$foreign = '{"other.plugin":{"x":{"v":{"a":[1,2,{"b":"ü\/"}]},"t":5}} ,  "' . $P . '":{"h":{"v":{"v":1,"p":{}},"t":2}}}';
$withF = preg_replace('/^user_data: .*$/m', 'user_data: ' . $foreign, $folder);
$meta = U::setMeta($foreign, ['p' => true, 'c' => 'blue'], $now);
$w2 = J::setProps($withF, SyncItem::FOLDER, ['user_data' => $meta], $now);
$line = is_string($w2) && preg_match('/^user_data: (.*)$/m', $w2, $mm) ? $mm[1] : '';
eq('foreign entries byte-identical', '{"other.plugin":{"x":{"v":{"a":[1,2,{"b":"ü\/"}]},"t":5}} ,  "' . $P . '":{"h":{"v":{"v":1,"p":{}},"t":2},"m":{"v":{"v":1,"c":"blue"},"t":' . $now . '},"pin":{"v":1,"t":' . $now . '}}}', $line);
$rest = static fn (string $s): string => preg_replace('/^(user_data|updated_time): .*$/m', '', $s);
eq('nothing else changes', $rest($withF), is_string($w2) ? $rest($w2) : '');

// critic: no write for the same value in another key order / 3.0 vs 3; an invalid stored icon does not lift v to 2
$reord = '{"' . $P . '":{"m":{"v":{"c":"red","v":1,"o":3.0},"t":1}}}';
eq('same value, other key order and 3.0: unchanged', $reord, U::setMeta($reord, ['c' => 'red', 'o' => 3], $T));
eq('invalid stored icon keeps v 1', true, str_contains((string)U::setMeta('{"' . $P . '":{"m":{"v":{"v":1,"i":"ab"},"t":1}}}', ['c' => 'red'], $T), '"v":{"v":1,'));
eq('remove an absent mark: unchanged', '', U::setMeta('', ['p' => null, 'f' => null], $T));

echo $fail === 0 ? "unit-userdata: $n/0 ok\n" : "unit-userdata: " . ($n - $fail) . "/$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
