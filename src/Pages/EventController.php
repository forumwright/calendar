<?php

namespace Forumwright\Calendar\Pages;

use Forumwright\Calendar\Calendar;
use Forumwright\Calendar\Dates\Clock;
use Forumwright\Calendar\Event;
use Forumwright\Calendar\Going\Cards;
use Forumwright\Calendar\Going\Crowd;
use Forumwright\Calendar\Look\Art;
use Forumwright\Calendar\Look\Categories;
use Forumwright\Calendar\Look\Road;
use Forumwright\Calendar\Look\Spot;
use Forumwright\Calendar\Making\Waiting;
use Forumwright\Calendar\May;
use Forumwright\Calendar\Occurrence;
use Forumwright\Calendar\Reader;
use Forumwright\Calendar\Seen;
use Forumwright\Calendar\Talk\Discussion;
use Forumwright\Calendar\Talk\Saying;
use Forumwright\Calendar\Words;
use Forumwright\Models\Post;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/** One event, on one of its dates. */
final class EventController
{
    public function __construct(private readonly Calendar $calendar, private readonly Seen $seen, private readonly Reader $reader, private readonly Words $words, private readonly May $may, private readonly Cards $cards, private readonly Crowd $crowd, private readonly Saying $saying, private readonly Discussion $discussion) {}

    public function __invoke(Categories $categories, Art $art, string $event, ?string $day = null): View|RedirectResponse
    {
        if (! $this->seen->open($this->reader->user)) {
            return $this->reader->user === null ? redirect()->guest(route('login')) : abort(404); // whatever the address is
        }
        $event = Event::query()->with(['times', 'dates', 'group', 'hosts'])->findOrFail((int) $event);
        abort_unless($this->seen->may($event, $this->reader->user), 404); // as for one that doesn't exist: nothing hints at a draft or a private group's
        $zone = $this->reader->zone;
        $next = $this->calendar->coming($event, $this->reader->now, 5, $zone);
        if ($day === null) {
            $o = $next[0] ?? $this->calendar->last($event, $zone) ?? abort(404);
        } else {
            $o = $this->calendar->date($event, Spot::read($day) ?? abort(404), $zone);
            // Its days have changed since somebody passed this address on. Or a visitor's calendar doesn't show it: "every Tuesday" has no last one. The last list there is shows a little more than its month
            if ($o === null || ($o->time->unit !== null && $o->own === null && $o->day > Road::ahead($this->reader) + Spot::LISTED)) {
                return redirect($event->url());
            }
        }

        $error = session('calendar.signup');
        $me = $this->reader->user;
        $talk = $event->draft ? null : $this->saying->of($o, $me);
        $mayChange = $this->may->change($event, $me);
        $manages = $this->may->manages($me);
        [$looks, $since] = [$event->asked_at !== null && $manages, $event->changed_at !== null && $manages];

        return view('calendar::event', [
            'event' => $event, 'o' => $o, 'next' => count($next) > 1 || ($next !== [] && $next[0]->day !== $o->day) ? $next : [],
            'talk' => $talk, 'mayOpen' => $mayChange && $event->post_id === null && ! $event->draft && $event->canceled_at === null && $me !== null && $this->discussion->can($me, $event->group),
            'held' => $mayChange && $talk === null && $event->post_id !== null && Post::query()->whereKey($event->post_id)->whereNotNull('hidden_at')->whereNotNull('held_at')->exists(),
            'mayChange' => $mayChange, 'mayPublish' => $event->draft && $this->may->add($me, $event->group), 'freely' => $me !== null && $this->may->freely($me, $event->group), 'looks' => $looks, 'since' => $since,
            'elsewhere' => $looks || $since ? Waiting::elsewhere($o, $zone) : [], 'mark' => $mayChange ? Waiting::mark($event) : null,
            'runs' => $this->seen->runs($event, $this->reader->user), 'clocks' => $this->clocks($o),
            'card' => $this->cards->of($o, $this->reader->user, true, is_string($error) ? $error : null), 'said' => $this->crowd->said($next, $this->reader->user),
            'reader' => $this->reader, 'words' => $this->words, 'categories' => $categories, 'art' => $art,
            // All dates of one that repeats are the same page to a search engine, but not one that somebody has changed
            'canonical' => $event->url($day !== null && $o->time->unit !== null && $o->own !== null ? $o->day : null), 'far' => Road::ahead($this->reader),
        ]);
    }

    /**
     * Nobody moved it, and still it starts at another time for this reader than last time: a country has changed its clocks. Said
     * only then, with whose clocks it was.
     *
     * @return array{was: int, is: int, early: bool, who: string}|null who: here, there or both
     */
    private function clocks(Occurrence $o): ?array
    {
        $there = $o->when->zone;
        if ($o->isWhole() || $o->moved || ! $this->reader->own || $there === null || $there === $this->reader->zone) {
            return null;
        }
        $before = $this->calendar->before($o, $this->reader->zone);
        if ($before === null || $before->moved || $before->from === $o->from || $o->day - $before->day > 35) {
            return null;
        }
        $changed = fn (string $zone): bool => Clock::offset($o->start, $zone) !== Clock::offset($before->start, $zone);

        return ['was' => (int) $before->from, 'is' => (int) $o->from, 'early' => ((int) $o->from - (int) $before->from + 2160) % 1440 < 720,
            'who' => $changed($this->reader->zone) ? ($changed($there) ? 'both' : 'here') : 'there'];
    }
}
