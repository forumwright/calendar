<?php

namespace Forumwright\Calendar\Telling\Kinds;

use Forumwright\Calendar\Event;
use Forumwright\Calendar\Occurrence;
use Forumwright\Notifications\Line;
use Forumwright\Notifications\Told;

/** There's a new event. One that repeats is one, too. */
final class Fresh extends Saying
{
    protected function say(Told $told, Event $event, ?Occurrence $o, int $day, string $what, string $more): ?Line
    {
        if ($o === null || $o->isCanceled()) {
            return null;
        }
        $text = __('calendar::tell.fresh.'.($event->group === null ? 'line' : 'group'), ['title' => $o->title(), 'when' => $this->when($o), 'group' => $event->group?->name]);

        return new Line($text, $event->url(), bold: $o->title(), more: array_values(array_filter([$this->facts($o), $event->line])), button: __('calendar::messages.open'));
    }
}
