<?php

namespace Forumwright\Calendar\Going;

use Forumwright\Calendar\May;
use Forumwright\Calendar\Occurrence;
use Forumwright\Models\User;

final class Cards
{
    public function __construct(private readonly Crowd $crowd, private readonly Signing $signing, private readonly May $may) {}

    /**
     * For a list of dates: what the reader said about each, how many come, and who.
     *
     * @param  list<Occurrence>  $rows
     * @param  list<Occurrence>|null  $said  others whose answers are shown on the page, instead of the rows'
     * @param  list<Occurrence>  $counted  and others that only need the number
     * @return array{said: array<string, Place>, numbers: array<string, Numbers>, faces: array<string, list<Person>>}
     */
    public function around(array $rows, ?User $reader, ?array $said = null, array $counted = []): array
    {
        $said = $this->crowd->said($said ?? $rows, $reader);
        $rows = array_values(array_filter($rows, fn (Occurrence $o) => $o->event->signup && ! $o->isCanceled()));
        $numbers = $this->crowd->numbers([...$rows, ...$counted]);
        $named = array_values(array_filter($rows, fn (Occurrence $o) => $numbers[Crowd::key($o)]->going > 0 && $this->may->names($o->event, $reader, ($said[Crowd::key($o)] ?? null)?->isIn() ?? false)));

        return ['said' => $said, 'numbers' => $numbers, 'faces' => $this->crowd->faces($named, $reader)];
    }

    /** @param  bool  $line  the first ones on the waiting list, too */
    public function of(Occurrence $o, ?User $reader, bool $line = false, ?string $error = null): Card
    {
        $key = Crowd::key($o);
        $said = $this->crowd->said([$o], $reader)[$key] ?? null;
        $numbers = $this->crowd->numbers([$o])[$key];
        $names = $this->may->names($o->event, $reader, $said?->isIn() ?? false);
        $asked = $line && $names && $this->may->change($o->event, $reader); // whom the hosts added is for the hosts
        $now = now()->getTimestamp();
        $closes = $this->signing->closes($o);

        return new Card(
            $said, $said !== null && ($said->regular || $this->crowd->comesEveryTime($o, $reader)), $said?->isWaiting() ? $this->crowd->line($o)->where('turn', '<', $said->turn)->count() + 1 : 0,
            $numbers, $names, $names && $numbers->going > 0 ? $this->crowd->faces([$o], $reader, asked: $asked)[$key] : [], $names && $line && $numbers->waiting > 0 ? $this->crowd->waiting($o, 5, $reader, $asked) : [],
            $this->may->sign($o->event, $reader), $closes, $now < $closes && ! $o->isCanceled(), $o->end <= $now, $error,
            $said?->isAsked() ? User::query()->active()->find($said->by, ['id', 'display_name'])?->display_name : null,
            $asked && $now < $o->end && ! $o->isCanceled() ? $this->crowd->unanswered($o) : 0,
        );
    }
}
