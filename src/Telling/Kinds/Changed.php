<?php

namespace Forumwright\Calendar\Telling\Kinds;

use Forumwright\Calendar\Event;
use Forumwright\Calendar\Occurrence;
use Forumwright\Calendar\Telling\News;
use Forumwright\Notifications\Line;
use Forumwright\Notifications\Told;
use Illuminate\Support\Facades\DB;

/** It's at another time or somewhere else, canceled, back, or gone. Or a host wrote to everybody who's going. */
final class Changed extends Saying
{
    protected function say(Told $told, Event $event, ?Occurrence $o, int $day, string $what, string $more): ?Line
    {
        if ($what === News::GONE) {
            $text = __('calendar::tell.changed.gone', ['title' => $event->title, 'day' => $this->words->dated($day)]);

            return $o !== null ? null : new Line($text, $event->url(), bold: $event->title, more: [__('calendar::tell.changed.gone_help')], button: __('calendar::messages.open'));
        }
        if ($o === null || $o->isCanceled() !== ($what === News::CANCELED)) {
            return null; // it isn't so anymore
        }
        $title = $o->title();
        if ($what === News::WROTE) {
            $words = $this->wrote[(int) $more] ?? null;

            return $words === null ? null : new Line(__('calendar::tell.changed.wrote', ['name' => $told->names, 'title' => $title, 'words' => $words]), $o->url(), subject: __('calendar::tell.changed.wrote_subject', ['title' => $title]), bold: [$told->names, $title], heading: $title, more: [$words, $this->facts($o)], button: __('calendar::messages.open'));
        }
        // It says where it is now, and not that it was somewhere else: often nobody knew before
        $where = match (true) {
            $what !== News::PLACE => '',
            $o->get('place') !== null => $o->get('place_hidden') ? '_hidden' : '',
            $o->get('link') !== null => '_link',
            default => $o->isOnline() ? '_online' : '_later',
        };
        $text = __('calendar::tell.changed.'.$what.$where, ['title' => $title, 'day' => $this->words->dated($o->first), 'when' => $this->when($o), 'where' => $o->get('place')]);
        $why = $what === News::CANCELED && $o->why() !== null ? __('calendar::tell.changed.why', ['why' => $o->why()]) : null;

        return new Line($text.($why === null ? '' : ' '.$why), $o->url(), subject: $text, bold: $title, heading: $text, more: array_values(array_filter([$why, $what === News::CANCELED ? null : $this->facts($o), __('calendar::tell.changed.still_'.($what === News::CANCELED ? 'canceled' : 'going'))])), button: __('calendar::messages.open'));
    }

    protected function read(array $rows): array
    {
        return $rows === [] ? [] : DB::table('forumwright_calendar_news')->whereIn('id', $rows)->whereNotNull('text')->pluck('text', 'id')->all();
    }
}
