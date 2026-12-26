<?php

namespace Forumwright\Calendar\Look;

/** A category's color is behind white letters and, mixed lighter, on a dark page. So it has to be dark enough itself. */
final class Color
{
    /** To pick from. White is easy to read on each of them. */
    public const PICKS = ['#2b59c3', '#0f6a92', '#0a746c', '#2a6f3a', '#596818', '#8a5a00', '#ad4f08', '#b42318', '#bd2458', '#93369e', '#6b3fd4', '#4c566a'];

    /** The same color, darker where white couldn't be read on it. */
    public static function readable(string $color): string
    {
        if (preg_match('/^#[0-9a-f]{6}$/i', $color) !== 1) {
            return self::PICKS[0];
        }
        $parts = array_map(fn (string $p): int => (int) hexdec($p), str_split(substr($color, 1), 2));
        while (self::light($parts) > 1.05 / 4.5 - .05) { // 4.5 to 1 with white, WCAG AA
            $parts = array_map(fn (int $p): int => (int) floor($p * .96), $parts);
        }

        return sprintf('#%02x%02x%02x', ...$parts);
    }

    /** @param  list<int>  $parts */
    private static function light(array $parts): float
    {
        [$r, $g, $b] = array_map(fn (int $p): float => $p / 255 <= .04045 ? $p / 255 / 12.92 : (($p / 255 + .055) / 1.055) ** 2.4, $parts);

        return .2126 * $r + .7152 * $g + .0722 * $b;
    }
}
