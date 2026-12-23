<?php

declare(strict_types=1);

namespace OCA\Note4All\Online;

/**
 * Xdebug in develop mode (development servers, CI runners) ends every call deeper than xdebug.max_nesting_level
 * (256 in Ubuntu's package, 512 by default) with an \Error: the whole request fails. Parsedown and the Sanitizer recurse
 * once per nesting level of a note, so a deeply nested note would do that. They call check() per level; near the limit
 * it throws \OverflowException, and the Renderer shows the note as plain text instead. Without Xdebug (or with its
 * develop mode off) PHP has no such limit and check() does nothing: recursion is bounded by the time and memory brake.
 */
final class StackGuard {
	/** Frames kept free below Xdebug's limit: what Parsedown/the Sanitizer call between two checks, and the way out. */
	private const MARGIN = 24;
	private static ?int $limit = null;

	/** @throws \OverflowException if the call stack is near Xdebug's nesting limit */
	public static function check(): void {
		if (self::$limit === null) {
			self::$limit = self::limit();
		}
		if (self::$limit > 0 && \xdebug_get_stack_depth() > self::$limit) {
			throw new \OverflowException('Note4ALL: nesting too deep for Xdebug\'s max_nesting_level');
		}
	}

	/** Deepest allowed stack, 0 = no limit (Xdebug not loaded, develop mode off, or its limit switched off). */
	private static function limit(): int {
		if (!function_exists('xdebug_info') || !function_exists('xdebug_get_stack_depth')) {
			return 0;
		}
		$modes = \xdebug_info('mode');
		$max = (int)ini_get('xdebug.max_nesting_level');
		if (!is_array($modes) || !in_array('develop', $modes, true) || $max <= 0) {
			return 0;
		}
		return max(1, $max - self::MARGIN);
	}
}
