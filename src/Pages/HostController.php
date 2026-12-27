<?php

namespace Forumwright\Calendar\Pages;

use Forumwright\Calendar\Calendar;
use Forumwright\Calendar\Event;
use Forumwright\Calendar\Look\Spot;
use Forumwright\Calendar\Making\Pictures;
use Forumwright\Calendar\Making\Unread;
use Forumwright\Calendar\Making\Waiting;
use Forumwright\Calendar\May;
use Forumwright\Calendar\Planning;
use Forumwright\Calendar\Reader;
use Forumwright\Calendar\Scope;
use Forumwright\Calendar\Seen;
use Forumwright\Calendar\Talk\Discussion;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/** What whoever runs an event does with it, besides the form: cancel, bring back, publish, delete. */
final class HostController
{
    public function create(Request $request, May $may): View
    {
        abort_unless($may->addAnywhere($request->user()), 403);

        $said = fn (string $what): string => is_string($request->query($what)) ? $request->query($what) : '';

        return view('calendar::make.page', ['event' => null, 'date' => null, 'group' => $said('group'), 'like' => $said('like')]);
    }

    public function edit(Request $request, May $may, string $event, string $day): View|RedirectResponse
    {
        $event = $this->find($request, $may, $event);
        if ($this->isOn($event, $day) === null) {
            return redirect($event->url());
        }

        return view('calendar::make.page', ['event' => $event, 'date' => $day, 'group' => '', 'like' => '']);
    }

    public function cancel(Request $request, May $may, Planning $planning, Waiting $waiting, string $event, string $day): RedirectResponse
    {
        $event = $this->find($request, $may, $event);
        $said = $request->validate(['why' => ['nullable', 'string', 'max:500'], 'scope' => ['nullable', 'in:one,following,all']]);
        $on = $this->isOn($event, $day);
        if ($on === null || $event->draft) {
            return redirect($event->url());
        }
        $me = $request->user();
        try { // the reason is read by everybody, too
            $waiting->changing($event, $me, $this->mark($request), fn () => $planning->cancel($event, $on, Scope::from($said['scope'] ?? 'all'), trim((string) ($said['why'] ?? '')), $me->id));
        } catch (InvalidArgumentException) {
            return redirect($event->url()); // another host was faster, and this date is gone
        }

        return redirect($event->url($on))->with('status', __('calendar::make.is_canceled'));
    }

    public function bringBack(Request $request, May $may, Planning $planning, string $event, string $day): RedirectResponse
    {
        $event = $this->find($request, $may, $event);
        $on = $this->isOn($event, $day);
        if ($on !== null) {
            $planning->bringBack($event, $on, $request->user()?->id);
        }

        return redirect($event->refresh()->url($on))->with('status', __('calendar::make.is_back'));
    }

    /** For an event that has none: it was made without one, or it couldn't be opened then. */
    public function discuss(Request $request, May $may, Discussion $discussion, string $event): RedirectResponse
    {
        $event = $this->find($request, $may, $event);
        abort_if($event->draft || $event->canceled_at !== null, 409);

        return redirect($event->url().'#cal-talk-title')->with('status', $discussion->open($event, $request->user()) ?? __('calendar::talk.opened'));
    }

    /** Puts it on the calendar, asks for that, or says yes to somebody else's: whichever they may. */
    public function publish(Request $request, May $may, Waiting $waiting, string $event): RedirectResponse
    {
        $event = $this->find($request, $may, $event);
        // Somebody may have kept a draft and lost the right to add events since
        abort_unless($may->add($request->user(), $event->group), 403);
        abort_unless($event->draft, 409);

        try {
            $said = $waiting->publish($event, $request->user(), $this->mark($request));
        } catch (Unread) {
            $said = __('calendar::make.unread');
        }

        return redirect($event->url())->with('status', $said);
    }

    /** Not this one, or not like this: it goes back to whoever suggested it. */
    public function refuse(Request $request, May $may, Waiting $waiting, string $event): RedirectResponse
    {
        $event = $this->find($request, $may, $event);
        abort_unless($may->manages($request->user()), 403);
        abort_if($event->asked_at === null, 409);
        $sent = $waiting->refuse($event, (string) ($request->validate(['why' => ['nullable', 'string', 'max:500']])['why'] ?? ''), $request->user());

        return $sent ? redirect(route('calendar.index'))->with('status', __('calendar::make.is_refused')) : redirect($event->url());
    }

    /** The team has looked at what somebody changed since its yes. */
    public function fine(Request $request, May $may, Waiting $waiting, string $event): RedirectResponse
    {
        $event = $this->find($request, $may, $event);
        abort_unless($may->manages($request->user()), 403);
        try {
            $waiting->fine($event, $this->mark($request));
        } catch (Unread) {
            return redirect($event->url())->with('status', __('calendar::make.unread'));
        }

        return redirect($event->url())->with('status', __('calendar::make.is_fine'));
    }

    /** For good. Only what nobody waits for anymore: a draft, or an event that's been canceled. */
    public function delete(Request $request, May $may, string $event): RedirectResponse
    {
        $event = $this->find($request, $may, $event);
        abort_unless($event->draft || $event->canceled_at !== null, 409);
        $picture = $event->picture;
        $event->delete();
        Pictures::drop($picture);

        return redirect(route('calendar.index'))->with('status', __('calendar::make.is_deleted'));
    }

    /** An event's own picture, for whoever may see the event. */
    public function picture(Request $request, Seen $seen, string $event, string $mark, ?string $size = null): Response
    {
        $event = Event::query()->with(['group', 'hosts'])->findOrFail((int) $event);
        abort_unless($event->picture !== null && strstr($event->picture, '.', true) === $mark && $seen->may($event, $request->user()), 404);
        $bytes = Storage::disk('local')->get(Pictures::path($event->picture, $size !== null)) ?? abort(404);

        return response($bytes, 200, [
            'Content-Type' => str_ends_with($event->picture, '.webp') ? 'image/webp' : 'image/png', 'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=31536000, immutable', // a new picture has a new address
        ]);
    }

    /** Which event was on their screen, see Waiting::mark() */
    private function mark(Request $request): ?string
    {
        $mark = $request->input('mark');

        return is_string($mark) ? $mark : null;
    }

    private function find(Request $request, May $may, string $id): Event
    {
        $event = Event::query()->with(['times', 'dates', 'group', 'hosts'])->findOrFail((int) $id);
        abort_unless($may->change($event, $request->user()), 404);

        return $event;
    }

    private function isOn(Event $event, string $day): ?int
    {
        $on = Spot::read($day);

        return $on === null || (new Calendar)->date($event, $on, app(Reader::class)->zone) === null ? null : $on;
    }
}
