<?php

namespace Forumwright\Calendar\Look;

use Forumwright\Calendar\Dates\Day;
use Forumwright\Calendar\Occurrence;

/** What search engines read about an event (schema.org), so they can show its date. Only what every guest can read anyway. */
final class ForSearch
{
    public static function event(Occurrence $o, bool $address): string
    {
        $at = fn (int $moment): string => $o->isWhole() ? '' : date_create('@'.$moment)->setTimezone(timezone_open((string) $o->when->zone) ?: null)->format('c');
        $online = $o->get('place') === null && $o->isOnline();
        $place = $address ? $o->get('place') : $o->get('area');
        $data = [
            '@context' => 'https://schema.org', '@type' => 'Event', 'name' => $o->title(), 'url' => $o->event->url($o->day),
            'startDate' => $o->isWhole() ? Day::text($o->first) : $at($o->start),
            'endDate' => $o->isWhole() ? Day::text($o->last) : $at($o->end),
            'eventStatus' => 'https://schema.org/'.($o->isCanceled() ? 'EventCancelled' : ($o->moved ? 'EventRescheduled' : 'EventScheduled')),
            'eventAttendanceMode' => $online ? 'https://schema.org/OnlineEventAttendanceMode' : ($o->get('place') !== null ? 'https://schema.org/OfflineEventAttendanceMode' : null),
            'description' => $o->event->line,
            'location' => $online ? ['@type' => 'VirtualLocation', 'url' => $o->event->url($o->day)] : ($place === null ? null : ['@type' => 'Place', 'name' => $place, 'address' => $place]),
        ];

        return json_encode(array_filter($data, fn (mixed $v) => $v !== null), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
    }
}
