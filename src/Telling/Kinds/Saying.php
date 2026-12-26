<?php

namespace Forumwright\Calendar\Telling\Kinds;

use Forumwright\Calendar\Calendar;
use Forumwright\Calendar\Dates\Day;
use Forumwright\Calendar\Event;
use Forumwright\Calendar\Going\Crowd;
use Forumwright\Calendar\Going\Numbers;
use Forumwright\Calendar\Look\Mailed;
use Forumwright\Calendar\Occurrence;
use Forumwright\Calendar\Reader;
use Forumwright\Calendar\Seen;
use Forumwright\Calendar\Words;
use Forumwright\Models\User;
use Forumwright\Notifications\Line;
use Forumwright\Notifications\Lines;
use Forumwright\Notifications\Told;
use Forumwright\Settings\Settings;
use Illuminate\Support\Collection;

/**
 * The words of what the calendar tells, made when somebody looks: for what's so at that moment, in their own time, and only of events
 * they may see. What isn't so anymore is left out. "12@2027-03-16:canceled" is what one is about.
 */
abstract class Saying implements Lines
{
    protected Words $words;

    protected Reader $reader;

    /** @var array<string, Numbers> how many come, by Crowd::key() */
    protected array $numbers = [];

    /** @var array<int, string> what hosts wrote, by the row's number */
    protected array $wrote = [];

    public function __construct(private readonly Calendar $calendar, private readonly Seen $seen, private readonly Crowd $crowd, private readonly Settings $settings, protected readonly Mailed $pictures) {}

    /** @param  Occurrence|null  $o  null: there's no such date anymore */
    abstract protected function say(Told $told, Event $event, ?Occurrence $o, int $day, string $what, string $more): ?Line;

    public function lines(Collection $told, User $reader): array
    {
        $this->reader = new Reader($reader, $this->settings);
        $this->words = new Words($this->reader);
        $about = [];
        foreach ($told as $t) {
            if (preg_match('/^(\d+)@(\d{4}-\d\d-\d\d)(?::([a-z]+))?(?::(\d+))?$/D', $t->about, $m) === 1) {
                $about[$t->id] = [$t, (int) $m[1], Day::of($m[2]), $m[3] ?? '', $m[4] ?? ''];
            }
        }
        $events = Event::query()->with(['times', 'dates', 'group', 'hosts'])->whereKey(array_unique(array_column($about, 1)))->get()->keyBy('id');
        $may = $events->map(fn (Event $e): bool => $this->seen->may($e, $reader));
        $dates = [];
        foreach ($about as $id => [, $event, $day]) {
            $dates[$id] = ($may[$event] ?? false) ? $this->calendar->date($events[$event], $day, $this->reader->zone) : null;
        }
        $this->numbers = $this->crowd->numbers(array_values(array_filter($dates)));
        $this->wrote = $this->read(array_values(array_filter(array_column($about, 4))));
        $out = [];
        foreach ($about as $id => [$t, $event, $day, $what, $more]) {
            $line = ($may[$event] ?? false) ? $this->say($t, $events[$event], $dates[$id], $day, $what, $more) : null;
            if ($line !== null) {
                $out[$id] = $line;
            }
        }

        return $out;
    }

    /**
     * @param  list<string>  $rows
     * @return array<int, string>
     */
    protected function read(array $rows): array
    {
        return [];
    }

    /** "Tomorrow at 7 PM", "Thursday, March 11 at 4 PM", "Saturday, March 20", for a sentence that begins with it. */
    protected function when(Occurrence $o): string
    {
        $day = $this->words->near($o->first) ?? $this->words->long($o->first);

        return $o->isWhole() ? $day : __('calendar::tell.at', ['day' => $day, 'time' => $this->words->clock((int) $o->from)]);
    }

    /** The whole when and where, for an email. */
    protected function facts(Occurrence $o): string
    {
        $where = $o->get('place') !== null ? ($o->get('place_hidden') ? __('calendar::tell.address_there') : $o->get('place')) : ($o->isOnline() ? __('calendar::tell.link_there') : ($o->placeComes(now()->getTimestamp()) ? __('calendar::messages.place_later') : null));

        return $this->words->when($o).'. '.($where === null ? '' : rtrim((string) $where, '.').'.');
    }
}
