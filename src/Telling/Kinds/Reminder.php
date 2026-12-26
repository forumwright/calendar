<?php

namespace Forumwright\Calendar\Telling\Kinds;

use Forumwright\Calendar\Event;
use Forumwright\Calendar\Going\Crowd;
use Forumwright\Calendar\Occurrence;
use Forumwright\Notifications\Line;
use Forumwright\Notifications\Told;

/** "Tomorrow at 4 PM: First loaf, live from the school kitchen" */
final class Reminder extends Saying
{
    protected function say(Told $told, Event $event, ?Occurrence $o, int $day, string $what, string $more): ?Line
    {
        if ($o === null || $o->isCanceled()) {
            return null; // that has news of its own
        }
        $going = ($this->numbers[Crowd::key($o)] ?? null)->going ?? 0;
        $is = $o->end <= $this->reader->now ? 'was' : ($o->isOn($this->reader->now) ? 'now' : 'soon');
        $text = __('calendar::tell.reminder.'.$is, ['when' => $this->when($o), 'title' => $o->title()]);

        return new Line($text, $o->url(), subject: $text, bold: $o->title(), wide: $this->pictures->url($event), heading: $o->title(), more: array_values(array_filter([
            $this->facts($o), $going > 1 ? trans_choice('calendar::tell.reminder.people', $going, ['count' => $this->words->number($going)]).' '.__('calendar::tell.reminder.cant'.($event->places === null ? '' : '_place')) : __('calendar::tell.reminder.cant'),
        ])), button: __('calendar::messages.open'));
    }
}
