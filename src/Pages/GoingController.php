<?php

namespace Forumwright\Calendar\Pages;

use Forumwright\Calendar\Calendar;
use Forumwright\Calendar\Event;
use Forumwright\Calendar\Going\Answer;
use Forumwright\Calendar\Going\Cards;
use Forumwright\Calendar\Going\Crowd;
use Forumwright\Calendar\Going\Full;
use Forumwright\Calendar\Going\Place;
use Forumwright\Calendar\Going\Signing;
use Forumwright\Calendar\Look\Art;
use Forumwright\Calendar\Look\Categories;
use Forumwright\Calendar\Look\Spot;
use Forumwright\Calendar\May;
use Forumwright\Calendar\Occurrence;
use Forumwright\Calendar\Reader;
use Forumwright\Calendar\Seen;
use Forumwright\Calendar\Telling\ToHosts;
use Forumwright\Calendar\Words;
use Forumwright\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Will you be there? The buttons are ordinary forms: they work without a script, and the script only spares the reader a new page. */
final class GoingController
{
    public function __construct(private readonly Seen $seen, private readonly May $may, private readonly Reader $reader, private readonly Signing $signing, private readonly Crowd $crowd) {}

    public function answer(Request $request, Cards $cards, Words $words, Categories $categories, Art $art, string $event, string $day): RedirectResponse|Response
    {
        $o = $this->find($event, $day);
        $me = $request->user() ?? abort(403);
        $said = $this->crowd->said([$o], $me)[Crowd::key($o)] ?? null;
        abort_unless($said !== null || $this->may->sign($o->event, $me), 403);
        $data = $request->validate(['answer' => ['required_without:every', 'in:going,maybe,no'], 'guests' => ['nullable', 'integer', 'between:0,20'], 'every' => ['nullable', 'in:0,1']]);

        $error = $this->tooLate($o, $data, $said);
        if ($error === null) {
            try {
                $this->say($o, $me->id, $data, $said);
                $this->tellHosts($o, $me, $said);
            } catch (Full $e) {
                $error = __('calendar::going.'.$e->what.($e->day === null || $e->day === $o->day ? '' : '_on'), ['day' => $e->day === null ? '' : $words->long($e->day)]);
            }
        }
        if ($request->boolean('short')) {
            return response()->view('calendar::short', ['o' => $o, 'runs' => $this->seen->runs($o->event, $me), 'card' => $cards->of($o, $me, error: $error), 'reader' => $this->reader, 'words' => $words, 'categories' => $categories, 'art' => $art,
                'groups' => $this->seen->groups($me)])->header('X-Robots-Tag', 'noindex');
        }

        return redirect($o->url().'#cal-signup')->with('calendar.signup', $error);
    }

    /** Everybody who said something, on a page of its own. The event's page opens the same in a box. */
    public function people(string $event, string $day): View
    {
        return view('calendar::people-page', ['o' => $this->find($event, $day), 'day' => $day]); // whether they may read it, the box asks
    }

    /** @param  array<string, mixed>  $data */
    private function say(Occurrence $o, int $me, array $data, ?Place $said): void
    {
        $guests = (int) ($data['guests'] ?? $said->guests ?? 0);
        if (isset($data['every'])) {
            $this->signing->every($o->event, $o->day, $me, (bool) $data['every'], $guests);
        } elseif ($data['answer'] === 'going' && $said?->regular && $said->answer === Answer::Going) {
            $this->signing->every($o->event, $o->day, $me, true, $guests); // they come every time, so they bring somebody every time
        } else {
            $this->signing->answer($o->event, $o->day, $me, Answer::from($data['answer']), $guests);
        }
    }

    /** Whoever runs it hears who comes and who doesn't after all. A maybe is no news, and neither is one more guest. */
    private function tellHosts(Occurrence $o, User $me, ?Place $was): void
    {
        $is = $this->crowd->said([$o], $me)[Crowd::key($o)] ?? null;
        $before = $was?->answer === Answer::Going && ! $was->isAsked();
        $what = $is?->answer === Answer::Going ? ($before ? null : ($is->waiting ? ToHosts::LISTED : ToHosts::SIGNED)) : ($was?->answer === Answer::Going ? ToHosts::LEFT : null);
        if ($what !== null) {
            ToHosts::tell($o->event, $o->day, $what, $me);
        }
    }

    /**
     * Somebody who can't come can always say so. A place is free for the next one then.
     *
     * @param  array<string, mixed>  $data
     */
    private function tooLate(Occurrence $o, array $data, ?Place $said): ?string
    {
        $now = $this->reader->now;
        if ($o->isCanceled() || $o->end <= $now) {
            return __('calendar::going.over');
        }
        $less = ($data['answer'] ?? null) === 'no' || ($data['every'] ?? null) === '0' || (($data['answer'] ?? null) === 'going' && $said?->isIn() && (int) ($data['guests'] ?? 0) <= $said->guests);

        return $less || $now < $this->signing->closes($o) ? null : __('calendar::going.closed');
    }

    private function find(string $event, string $day): Occurrence
    {
        $event = Event::query()->with(['times', 'dates', 'group', 'hosts'])->findOrFail((int) $event);
        abort_unless($this->seen->may($event, $this->reader->user), 404);

        return (new Calendar)->date($event, Spot::read($day) ?? abort(404), $this->reader->zone) ?? abort(404);
    }
}
