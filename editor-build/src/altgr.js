// AltGr or Ctrl+Alt? Windows reports "AltGraph" for both: the AltGr key (Ctrl + AltRight) and the physical keys
// Ctrl + left Alt (B26 0.5.1, tested by Dirk on Windows 26.12.: Ctrl+Alt+2/3 gave "²"/"³" instead of the heading).
// The Alt key actually held tells them apart; without one (other systems, synthetic events) the browser's flag counts.
let left = false, right = false;
if (typeof document !== 'undefined') {
	const on = e => {
		if (e.code === 'AltLeft') left = e.type === 'keydown';
		else if (e.code === 'AltRight') right = e.type === 'keydown';
	};
	document.addEventListener('keydown', on, true);
	document.addEventListener('keyup', on, true);
	window.addEventListener('blur', () => { left = right = false; });
}
export function isAltGr(e) {
	if (right) return true;
	if (left) return false;
	return e.getModifierState ? e.getModifierState('AltGraph') : false;
}
