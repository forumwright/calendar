<?php

namespace Forumwright\Calendar\Going;

use Forumwright\Calendar\Calendar;
use Forumwright\Calendar\Event;
use Forumwright\Calendar\Look\Spot;
use Forumwright\Calendar\May;
use Forumwright\Calendar\Occurrence;
use Forumwright\Calendar\People;
use Forumwright\Calendar\Reader;
use Forumwright\Calendar\Seen;
use Forumwright\Calendar\Words;
use Forumwright\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Who's coming to one date, all of them. Its hosts add people here, and take them off. */
final class Box extends Component
{
    private const PAGE = 50;

    #[Locked]
    public int $event;

    #[Locked]
    public string $day;

    #[Locked]
    public int $pages = 1;

    public string $who = '';

    public string $error = '';

    public function mount(int $event, string $day): void
    {
        [$this->event, $this->day] = [$event, $day];
        abort_unless($this->mayRead(), 404);
    }

    /** Asked again every time: a group can be left while a box is open. */
    public function hydrate(): void
    {
        abort_unless($this->mayRead(), 404);
    }

    public function more(): void
    {
        $this->pages++;
    }

    /** Somebody a host adds has a place, when there's room. The limit is for everybody. */
    public function add(int $id, Signing $signing): void
    {
        $o = $this->date();
        $this->host($o);
        $this->error = '';
        $user = $this->found()->firstWhere('id', $id);
        if ($user === null || $o->end <= now()->getTimestamp()) {
            return;
        }
        if (! RateLimiter::attempt('calendar-people:'.auth()->id(), 100, fn () => true, 3600)) {
            $this->error = __('calendar::make.slow_down');

            return;
        }
        try {
            $signing->add($o->event, $o->day, $user->id, (int) auth()->id());
            $this->who = '';
        } catch (Full $e) {
            $this->error = __('calendar::going.'.($e->what === 'said_no' ? 'said_no' : 'full_add'));
        }
        $this->dispatch('calendar-people');
    }

    public function takeOff(int $id, Signing $signing): void
    {
        $o = $this->date();
        $this->host($o);
        if ($o->end > now()->getTimestamp()) {
            $signing->takeOff($o->event, $o->day, $id, (int) auth()->id());
            $this->dispatch('calendar-people');
        }
    }

    public function render(Crowd $crowd, Words $words): View
    {
        $o = $this->date();
        $places = $crowd->places($o, $this->me());
        $hosts = $this->isHost($o);
        // Whom a host added, and who hasn't answered yet, only the hosts and they themselves see. All others read how many that are.
        $seen = fn (Place $p): bool => $hosts || ! $p->isAsked() || $p->user === $this->me()?->id;
        $going = $places['going'] ?? collect();
        $asked = $going->reject($seen)->count();
        $places['going'] = $going->filter($seen)->values();
        $shown = array_map(fn (string $state) => ($places[$state] ?? collect())->take($this->pages * self::PAGE), ['going' => 'going', 'waiting' => 'waiting', 'maybe' => 'maybe'] + ($hosts ? ['no' => 'no'] : []));

        return view('calendar::people', [
            'o' => $o, 'words' => $words, 'places' => $shown, 'asked' => $asked, 'seen' => $seen, 'counts' => array_map(fn (string $state) => ($places[$state] ?? collect())->count(), array_combine(array_keys($shown), array_keys($shown))),
            'users' => User::query()->whereKey(collect($shown)->flatMap(fn ($some) => $some->pluck('user'))->all())->get(Crowd::WHO)->keyBy('id'),
            'guests' => $going->sum(fn (Place $p) => $p->guests), 'isHost' => $hosts && $o->end > now()->getTimestamp() && ! $o->isCanceled(), 'found' => $hosts ? $this->found() : collect(), 'cant' => ($places['no'] ?? collect())->filter(fn (Place $p) => $p->saidNo())->pluck('user')->all(),
        ]);
    }

    /** @return Collection<int, User> */
    private function found(): Collection
    {
        $me = $this->me();
        $event = $this->date()->event;
        // Whom they add has to be able to see it, and whoever has a place already isn't added again
        $there = array_map(fn (Place $p) => $p->user, array_filter(collect(app(Crowd::class)->places($this->date(), $me))->flatten(1)->all(), fn (Place $p) => $p->answer === Answer::Going));

        return $me === null || trim($this->who) === '' ? User::query()->getModel()->newCollection() : People::find($this->who, $me, $event->group?->isPrivate() ? $event->group : null, $there);
    }

    private function date(): Occurrence
    {
        return once(fn (): Occurrence => (new Calendar)->date(Event::query()->with(['times', 'dates', 'group', 'hosts'])->findOrFail($this->event), Spot::read($this->day) ?? abort(404), app(Reader::class)->zone) ?? abort(404));
    }

    private function mayRead(): bool
    {
        $o = $this->date();
        $said = app(Crowd::class)->said([$o], $this->me())[Crowd::key($o)] ?? null;

        return $o->event->signup && app(Seen::class)->may($o->event, $this->me()) && app(May::class)->names($o->event, $this->me(), $said?->isIn() ?? false);
    }

    private function isHost(Occurrence $o): bool
    {
        return app(May::class)->change($o->event, $this->me());
    }

    private function host(Occurrence $o): void
    {
        abort_unless($this->isHost($o), 403);
    }

    private function me(): ?User
    {
        $me = auth()->user();

        return $me instanceof User ? $me : null;
    }
}
