<?php

namespace Forumwright\Calendar\Pages;

use Forumwright\Calendar\Calendar;
use Forumwright\Calendar\Dates\Day;
use Forumwright\Calendar\Event;
use Forumwright\Calendar\Going\Crowd;
use Forumwright\Calendar\Look\Spot;
use Forumwright\Calendar\Making\Links;
use Forumwright\Calendar\May;
use Forumwright\Calendar\Occurrence;
use Forumwright\Calendar\Reader;
use Forumwright\Calendar\Seen;
use Forumwright\Calendar\Telling\News;
use Forumwright\Calendar\Telling\Reminders;
use Forumwright\Calendar\Telling\ToHosts;
use Forumwright\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/** When somebody wants to be reminded, who hears about new events, a host's words to everybody, and thanking them. Ordinary forms. */
final class TellingController
{
    /** How often a host can write to everybody who's going to one event, in a day. */
    private const A_DAY = 5;

    public function __construct(private readonly Seen $seen, private readonly Reader $reader, private readonly May $may) {}

    /** For all events: the card in the settings. */
    public function usual(Request $request): RedirectResponse
    {
        Reminders::choose($this->me($request), (array) $request->input('leads', []));
        $this->hearing($request, $request->boolean('new'));

        return redirect()->route('forumwright.settings.notifications')->with('status', __('calendar::tell.saved'));
    }

    /** For one event. */
    public function remind(Request $request, string $event, string $day): RedirectResponse
    {
        $o = $this->find($event, $day);
        Reminders::chooseOnly($o->event->id, $this->me($request), $request->boolean('usual') ? null : (array) $request->input('leads', []));

        return redirect($o->url().'#cal-signup');
    }

    /** New events, or not anymore. */
    public function hear(Request $request): RedirectResponse
    {
        abort_unless($this->seen->open($this->me($request)), 404);
        $on = $request->boolean('on');
        $this->hearing($request, $on);

        return redirect()->back(fallback: route('calendar.index'))->with('status', __('calendar::tell.hear_'.($on ? 'on' : 'off')));
    }

    public function write(Request $request, string $event, string $day): RedirectResponse
    {
        $o = $this->find($event, $day);
        $me = $this->me($request);
        abort_unless($this->may->change($o->event, $me), 404);
        abort_if($o->event->draft || $o->isCanceled() || $o->end <= $this->reader->now, 409);
        $words = trim((string) $request->validate(['words' => ['required', 'string', 'max:500']])['words']);
        if (! $me->can('post.links') && Links::added(e($words))) {
            return redirect($o->url())->withErrors(['words' => __('calendar::make.no_links')]);
        }
        if (! RateLimiter::attempt('calendar-write:'.$o->event->id, self::A_DAY, fn () => true, 86400)) {
            return redirect($o->url())->withErrors(['words' => __('calendar::tell.write_enough')]);
        }
        News::note($o->event->id, News::WROTE, $o->day, $o->day, $me->id, text: $words);

        return redirect($o->url())->with('status', __('calendar::tell.written'));
    }

    /** From somebody who was there, once for each date. */
    public function thank(Request $request, string $event, string $day): RedirectResponse
    {
        $o = $this->find($event, $day);
        $me = $this->me($request);
        $said = app(Crowd::class)->said([$o], $me)[Crowd::key($o)] ?? null;
        abort_unless($said?->comes() && $o->end <= $this->reader->now && ! $o->isCanceled(), 409);
        if (DB::table('forumwright_calendar_thanks')->insertOrIgnore(['event_id' => $o->event->id, 'day' => Day::text($o->day), 'user_id' => $me->id]) > 0) {
            ToHosts::tell($o->event, $o->day, ToHosts::THANKS, $me);
        }

        return redirect($o->url().'#cal-signup');
    }

    private function hearing(Request $request, bool $on): void
    {
        DB::table('forumwright_calendar_members')->upsert([['user_id' => $this->me($request)->id, 'new_events' => $on]], ['user_id'], ['new_events']);
    }

    private function me(Request $request): User
    {
        return $request->user() ?? abort(403);
    }

    private function find(string $event, string $day): Occurrence
    {
        $event = Event::query()->with(['times', 'dates', 'group', 'hosts'])->findOrFail((int) $event);
        abort_unless($this->seen->may($event, $this->reader->user), 404);

        return (new Calendar)->date($event, Spot::read($day) ?? abort(404), $this->reader->zone) ?? abort(404);
    }
}
