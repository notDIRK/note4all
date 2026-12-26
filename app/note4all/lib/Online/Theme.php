<?php

declare(strict_types=1);

namespace OCA\Note4All\Online;

/**
 * The notDIRK look (0.5): colours, fonts and the logo of the online view, the editor and the pages of shared links,
 * in one place. Rules of the style: the header is dark with the logo top left; buttons are cyan with dark text; cyan on
 * a light background only as an area or a border, never as text (links are a dark cyan there); magenta sparingly, for
 * notices; body text in the system font, Montserrat for headings and buttons, Roboto Mono for dates and codes.
 * Every pair of text and background meets WCAG 2.2 AA in both modes (tests/check-style.py computes them).
 * The fonts are files of the app (fonts/, Latin subsets, SIL OFL 1.1 in fonts/OFL.txt): nothing is loaded from elsewhere.
 */
final class Theme {
	/** Light mode. Names: see the CSS variables of css(). */
	public const LIGHT = [
		'bg' => '#FFFFFF', 'bg2' => '#F4F6F7', 'fg' => '#1A1A1A', 'muted' => '#5C6370', 'line' => '#E1E4E8',
		'hov' => '#ECEFF1', 'sel' => '#D6FDFF', 'selbar' => '#1A1A1A', 'chip' => '#ECEFF1',
		'hdr' => '#0D0D0D', 'hdrfg' => '#FFFFFF', 'hdrmuted' => '#C9CDD2', 'hdrin' => '#2A2A2A', 'hdrline' => '#3A3A3A', 'hdracc' => '#00F2FF',
		'acc' => '#00F2FF', 'acch' => '#5CF7FF', 'on' => '#1A1A1A', 'link' => '#00636B', 'ring' => '#1A1A1A',
		'field' => '#8A919C', 'mag' => '#FF00D4', 'note' => '#FFE6FA', 'badgefg' => '#1A1A1A',
		'danger' => '#B42318', 'ok' => '#1F7A3F', 'swoff' => '#6B7280', 'swon' => '#1A1A1A',
		'toast' => '#1A1A1A', 'toastfg' => '#FFFFFF', 'toastacc' => '#00F2FF',
	];
	/** Dark mode: only what differs from light. */
	public const DARK = [
		'bg' => '#1A1A1A', 'bg2' => '#222222', 'fg' => '#EDEDED', 'muted' => '#A8ADB5', 'line' => '#333333',
		'hov' => '#2A2A2A', 'sel' => '#0B3A3D', 'selbar' => '#00F2FF', 'chip' => '#2E2E2E',
		'link' => '#00F2FF', 'ring' => '#00F2FF', 'field' => '#6B7280', 'note' => '#3A1033',
		'danger' => '#FF7A70', 'ok' => '#4CC38A', 'swoff' => '#8A919C', 'swon' => '#00F2FF', 'toast' => '#2A2A2A',
	];
	public const FONT_HEAD = '"Montserrat",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif';
	public const FONT_BODY = 'system-ui,-apple-system,"Segoe UI",Roboto,sans-serif';
	public const FONT_MONO = '"Roboto Mono",ui-monospace,SFMono-Regular,Menlo,Consolas,monospace';
	public const FONTS = ['Montserrat.woff2', 'RobotoMono.woff2'];

	/** The logo (images/logo.svg of the repository, drawn small): decoration next to the app name. */
	public const LOGO = '<svg class="logo" viewBox="0 0 128 128" width="28" height="28" aria-hidden="true" focusable="false">'
		. '<rect x="4" y="4" width="120" height="120" rx="26" fill="#1a1a1a" stroke="#2a2a2a" stroke-width="2"/>'
		. '<path d="M34 24 H78 L96 42 V104 H34 Z" fill="none" stroke="#00f2ff" stroke-width="7" stroke-linejoin="round"/>'
		. '<path d="M78 24 V42 H96" fill="none" stroke="#00f2ff" stroke-width="7" stroke-linejoin="round"/>'
		. '<path d="M70 92 V54 L46 80 H82" fill="none" stroke="#ff00d4" stroke-width="9" stroke-linecap="round" stroke-linejoin="round"/></svg>';

	/**
	 * Variables (light, dark), the two fonts and the brand in the header (.brand). $fonts: URL of the app's font
	 * route ending in /, on the origin of the page (the page's CSP allows exactly it as font-src).
	 */
	public static function css(string $fonts): string {
		$vars = fn (array $p) => implode(';', array_map(fn ($k, $v) => '--' . $k . ':' . strtolower($v), array_keys($p), $p));
		$face = fn (string $family, string $file, string $weight) => '@font-face{font-family:"' . $family . '";src:url("' . $fonts . $file
			. '") format("woff2");font-weight:' . $weight . ';font-style:normal;font-display:swap}';
		return $face('Montserrat', 'Montserrat.woff2', '100 900') . $face('Roboto Mono', 'RobotoMono.woff2', '400')
			. ':root{' . $vars(self::LIGHT) . ';--fh:' . self::FONT_HEAD . ';--fb:' . self::FONT_BODY . ';--fm:' . self::FONT_MONO . ';color-scheme:light dark}'
			. '@media (prefers-color-scheme:dark){:root{' . $vars(self::DARK) . '}}'
			. '.brand{display:flex;align-items:center;gap:9px;margin:0;font:700 16px/1.2 var(--fh);letter-spacing:.2px;white-space:nowrap;color:var(--hdrfg)}'
			. '.brand b{color:var(--hdracc);font-weight:800}.brand i{font-style:normal;font-weight:500;color:var(--hdrmuted);font-size:14px}.brand .logo{flex:none}';
	}

	/**
	 * Light or dark chosen by the user (B24 0.6): the pages of the account carry data-theme="light" | "dark" on <html>
	 * (none: the system decides). Every "@media (prefers-color-scheme:dark){…}" block of $css is turned into one that
	 * applies only without data-theme="light", plus the same rules for data-theme="dark" whatever the system says.
	 * Only flat blocks (selector{declarations}), as this app writes them.
	 */
	public static function modes(string $css): string {
		$auto = ':root:not([data-theme=light])';
		$dark = ':root[data-theme=dark]';
		$scope = fn (string $rules, string $p) => preg_replace_callback('/([^{}]+)\{([^{}]*)\}/', function (array $m) use ($p): string {
			$sels = array_map(function (string $x) use ($p): string {
				$x = trim($x);
				return str_starts_with($x, ':root') ? $p . substr($x, 5) : $p . ' ' . $x;
			}, explode(',', $m[1]));
			return implode(',', $sels) . '{' . $m[2] . '}';
		}, $rules);
		$out = preg_replace_callback('/@media \(prefers-color-scheme:dark\)\{((?:[^{}]+\{[^{}]*\})*)\}/', fn (array $m) =>
			'@media (prefers-color-scheme:dark){' . $scope($m[1], $auto) . '}' . $scope($m[1], $dark), $css);
		return $out . ':root[data-theme=light]{color-scheme:light}:root[data-theme=dark]{color-scheme:dark}';
	}

	/** The brand for the dark header: logo, "Note4ALL" and an optional second word (e.g. "Online"), escaped. */
	public static function brand(string $sub = ''): string {
		return '<h1 class="brand">' . self::LOGO . '<span>Note4<b>ALL</b></span>' . ($sub !== '' ? ' <i>' . Sanitizer::e($sub) . '</i>' : '') . '</h1>';
	}
}
