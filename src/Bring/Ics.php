<?php

namespace Forumwright\Calendar\Bring;

/** A calendar file (RFC 5545) taken apart: its events and its time zones as lists of lines, each with a name, what's said about it, and a value. */
final class Ics
{
    /** @var list<array<string, list<array{array<string, string>, string}>>> name => [[what's said about it, value], …], for each event */
    public array $events = [];

    /** @var array<string, string> what the file calls a zone => what it says it really is */
    public array $zones = [];

    public ?string $zone = null;

    public string $name = '';

    /** @throws Unreadable when it isn't a calendar at all */
    public function __construct(string $file)
    {
        $file = (string) preg_replace('/^\xEF\xBB\xBF/', '', $file);
        if (! mb_check_encoding($file, 'UTF-8')) {
            $file = mb_convert_encoding($file, 'UTF-8', 'Windows-1252');
        }
        if (stripos($file, 'BEGIN:VCALENDAR') === false) {
            throw new Unreadable('file');
        }
        $in = $event = [];
        $zone = '';
        foreach (explode("\n", (string) preg_replace('/\r\n?/', "\n", (string) preg_replace('/\r?\n[ \t]/', '', $file))) as $line) { // a long line goes on after a space
            [$name, $about, $value] = self::line($line);
            if ($name === 'BEGIN') {
                $in[] = strtoupper(trim($value));
                if (end($in) === 'VEVENT') {
                    $event = [];
                }
            } elseif ($name === 'END') {
                if (array_pop($in) === 'VEVENT' && $event !== []) {
                    $this->events[] = $event;
                }
            } elseif (end($in) === 'VEVENT') {
                $event[$name][] = [$about, $value];
            } elseif (end($in) === 'VTIMEZONE') {
                $zone = $name === 'TZID' ? $value : $zone;
                if ($name === 'X-LIC-LOCATION') {
                    $this->zones[$zone] = $value;
                }
            } elseif (count($in) === 1) {
                $this->zone = $name === 'X-WR-TIMEZONE' ? trim($value) : $this->zone;
                $this->name = in_array($name, ['X-WR-CALNAME', 'NAME'], true) ? self::text($value) : $this->name;
            }
        }
    }

    public static function text(string $value): string
    {
        return trim(strtr($value, ['\\\\' => '\\', '\\n' => "\n", '\\N' => "\n", '\\,' => ',', '\\;' => ';']));
    }

    /**
     * DTSTART;TZID="America/New_York":20270316T190000
     *
     * @return array{string, array<string, string>, string}
     */
    private static function line(string $line): array
    {
        $quoted = false;
        for ($i = 0, $n = strlen($line); $i < $n && ($quoted || $line[$i] !== ':'); $i++) {
            $quoted = $line[$i] === '"' ? ! $quoted : $quoted;
        }
        if ($i === $n) {
            return ['', [], ''];
        }
        $about = [];
        $parts = str_getcsv(substr($line, 0, $i), ';', '"', '');
        foreach (array_slice($parts, 1) as $part) {
            [$key, $value] = [...explode('=', (string) $part, 2), ''];
            $about[strtoupper($key)] = trim($value, '"');
        }

        return [strtoupper(trim((string) $parts[0])), $about, substr($line, $i + 1)];
    }
}
