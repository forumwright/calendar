<?php

namespace Forumwright\Calendar\Feed;

use Forumwright\Calendar\Dates\Day;
use Forumwright\Calendar\Going\Place;
use Forumwright\Calendar\Occurrence;

/**
 * Dates as calendar programs read them (RFC 5545 and 7986). Times are in UTC and rules aren't in it: so it's right in each of them, also
 * where they'd disagree about a rule, or about the night when a country changes its clocks.
 */
final class Ical
{
    /**
     * @param  list<array{Occurrence, Place|null, bool}>  $dates  each with what the reader said about it, and whether they may read the hidden link
     */
    public static function write(string $name, array $dates): string
    {
        $host = (string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost');
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Forumwright//Calendar//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
            'NAME:'.self::text($name), 'X-WR-CALNAME:'.self::text($name), 'REFRESH-INTERVAL;VALUE=DURATION:PT4H', 'X-PUBLISHED-TTL:PT4H'];
        foreach ($dates as [$o, $said, $inside]) {
            array_push($lines, ...self::event($o, $said, $inside, $host));
        }
        $lines[] = 'END:VCALENDAR';

        return implode('', array_map(self::fold(...), $lines));
    }

    /** @return list<string> */
    private static function event(Occurrence $o, ?Place $said, bool $inside, string $host): array
    {
        $e = $o->event;
        $changed = gmdate('Ymd\THis\Z', $e->updated_at?->getTimestamp() ?? $o->start);
        // One of another extension has no number that stays, so its address and day are its name
        $id = $e->address === null ? $e->id.'-'.Day::text($o->day) : substr(hash('sha256', $e->address.'@'.$o->start), 0, 32);
        $link = $inside || $o->get('link_hidden') === false ? $o->get('link') : null;
        $place = $o->get('place') !== null && ($inside || ! $o->get('place_hidden')) ? $o->get('place') : $o->get('area');
        $waits = $said?->isWaiting() ?? false;
        $words = array_filter([
            $o->isCanceled() ? $o->why() : null, $waits ? __('calendar::feed.you_wait') : null, $e->line,
            $o->placeComes(now()->getTimestamp()) ? __('calendar::messages.place_later').'.' : null, // not as its place: programs look for that on a map
            $link === null ? null : __('calendar::feed.link', ['url' => $link]), url($o->url()),
        ]);

        return array_values(array_filter([
            'BEGIN:VEVENT', "UID:{$id}@{$host}", 'DTSTAMP:'.$changed, 'LAST-MODIFIED:'.$changed,
            ...($o->isWhole()
                ? ['DTSTART;VALUE=DATE:'.str_replace('-', '', Day::text($o->first)), 'DTEND;VALUE=DATE:'.str_replace('-', '', Day::text($o->last + 1))]
                : ['DTSTART:'.gmdate('Ymd\THis\Z', $o->start), 'DTEND:'.gmdate('Ymd\THis\Z', $o->end)]),
            // Not every program shows that something is canceled, so its name says it too
            'SUMMARY:'.self::text($o->isCanceled() ? __('calendar::feed.canceled', ['title' => $o->title()]) : $o->title()),
            'STATUS:'.($o->isCanceled() ? 'CANCELLED' : ($waits || ($said !== null && ! $said->comes()) ? 'TENTATIVE' : 'CONFIRMED')),
            // Only what somebody goes to makes them busy
            'TRANSP:'.(! $o->isWhole() && ! $o->isCanceled() && ($e->yours || ($said?->comes() ?? false)) ? 'OPAQUE' : 'TRANSPARENT'),
            $place !== null || $link !== null ? 'LOCATION:'.self::text($place ?? $link) : null,
            'DESCRIPTION:'.self::text(implode("\n\n", $words)), 'URL:'.url($o->url()), 'END:VEVENT',
        ]));
    }

    private static function text(string $words): string
    {
        $words = (string) preg_replace('/[^\P{C}\n]/u', '', str_replace(["\r\n", "\r"], "\n", $words));

        return str_replace(['\\', ';', ',', "\n"], ['\\\\', '\;', '\,', '\n'], trim($words));
    }

    /** No line has more than 75 bytes, and none is cut inside a letter. */
    private static function fold(string $line): string
    {
        $out = '';
        while (strlen($line) > 75) {
            $part = mb_strcut($line, 0, 75, 'UTF-8');
            $out .= $part."\r\n";
            $line = ' '.substr($line, strlen($part));
        }

        return $out.$line."\r\n";
    }
}
