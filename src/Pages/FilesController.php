<?php

namespace Forumwright\Calendar\Pages;

use Illuminate\Http\Response;

/** The calendar's own styles and script, for its pages only. Their address changes with them, so a browser asks once. */
final class FilesController
{
    private const FILES = ['look' => ['calendar.css', 'text/css'], 'times' => ['times.js', 'text/javascript'], 'script' => ['calendar.js', 'text/javascript']];

    public function __invoke(string $what, string $mark): Response
    {
        $right = hash_equals(self::mark($what), $mark);

        return response((string) file_get_contents(self::path($what)), 200, [
            'Content-Type' => self::FILES[$what][1].'; charset=utf-8',
            'X-Content-Type-Options' => 'nosniff',
            // while an update is going on, somebody can ask for the old one and get the new one: that one isn't kept
            'Cache-Control' => $right ? 'public, max-age=31536000, immutable' : 'no-store',
        ]);
    }

    public static function url(string $what): string
    {
        return route('calendar.file', ['what' => $what, 'mark' => self::mark($what)]);
    }

    private static function mark(string $what): string
    {
        return substr(hash_file('xxh128', self::path($what)) ?: '0', 0, 12);
    }

    private static function path(string $what): string
    {
        return dirname(__DIR__, 2).'/resources/'.self::FILES[$what][0];
    }
}
