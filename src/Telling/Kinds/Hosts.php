<?php

namespace Forumwright\Calendar\Telling\Kinds;

use Forumwright\Calendar\Event;
use Forumwright\Calendar\Occurrence;
use Forumwright\Calendar\Telling\ToHosts;
use Forumwright\Notifications\Line;
use Forumwright\Notifications\Told;

/** For whoever runs an event: somebody signed up, can't come, waits, or said thank you. And what the team said to an event they suggested. */
final class Hosts extends Saying
{
    protected function say(Told $told, Event $event, ?Occurrence $o, int $day, string $what, string $more): ?Line
    {
        if ($what === ToHosts::YES || $what === ToHosts::NO) {
            $text = __('calendar::tell.hosts.'.$what, ['title' => $event->title]);

            return ($what === ToHosts::YES) === $event->draft ? null : new Line($text, $event->url(), bold: $event->title, more: $what === ToHosts::NO && (string) $event->refused !== '' ? [(string) $event->refused] : [], button: __('calendar::messages.open'));
        }
        if ($o === null || $told->names === '' || ! in_array($what, [ToHosts::SIGNED, ToHosts::LEFT, ToHosts::LISTED, ToHosts::THANKS], true)) {
            return null;
        }
        $text = trans_choice('calendar::tell.hosts.'.$what, $told->count, ['names' => $told->names, 'title' => $o->title(), 'day' => $this->words->dated($o->first)]);

        return new Line($text, $o->url(), bold: [$told->names, $o->title()], button: __('calendar::messages.open'));
    }
}
