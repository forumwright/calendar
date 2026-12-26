<?php

namespace Forumwright\Calendar\Telling\Kinds;

use Forumwright\Calendar\Event;
use Forumwright\Calendar\Occurrence;
use Forumwright\Notifications\Line;
use Forumwright\Notifications\Told;

/** A host put them on the list: do they come? Asked a second time, a day before, nobody's name stands there. */
final class Asked extends Saying
{
    protected function say(Told $told, Event $event, ?Occurrence $o, int $day, string $what, string $more): ?Line
    {
        if ($o === null || $o->isCanceled()) {
            return null;
        }
        $text = __('calendar::tell.asked.'.($told->names === '' ? 'again' : 'first'), ['name' => $told->names, 'title' => $o->title(), 'when' => $this->when($o)]);

        return new Line($text, $o->url(), subject: __('calendar::tell.asked.subject', ['title' => $o->title()]), bold: array_values(array_filter([$told->names, $o->title()])), more: [$this->facts($o), __('calendar::going.added_help')], button: __('calendar::tell.asked.button'));
    }
}
