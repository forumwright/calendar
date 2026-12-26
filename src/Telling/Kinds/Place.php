<?php

namespace Forumwright\Calendar\Telling\Kinds;

use Forumwright\Calendar\Event;
use Forumwright\Calendar\Occurrence;
use Forumwright\Calendar\Telling\News;
use Forumwright\Notifications\Line;
use Forumwright\Notifications\Told;

/** They moved up from the waiting list, or a host took them off the list. */
final class Place extends Saying
{
    protected function say(Told $told, Event $event, ?Occurrence $o, int $day, string $what, string $more): ?Line
    {
        if ($o === null || $o->isCanceled() || ! in_array($what, [News::UP, News::OFF], true)) {
            return null;
        }
        $text = __('calendar::tell.place.'.$what, ['title' => $o->title(), 'when' => $this->when($o)]);

        return new Line($text, $o->url(), subject: __('calendar::tell.place.'.$what.'_subject', ['title' => $o->title()]), bold: $o->title(), more: [$this->facts($o), __('calendar::tell.place.'.$what.'_help')], button: __('calendar::messages.open'));
    }
}
