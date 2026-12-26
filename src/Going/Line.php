<?php

namespace Forumwright\Calendar\Going;

/**
 * Everybody who said something about one date, and the places there are. First come, first served: whoever waits moves up in the
 * order in which they came. Nobody loses a place somebody gave them.
 */
final class Line
{
    /**
     * @param  int|null  $places  null: as many as want to
     * @param  array<int, Place>  $people  by member
     */
    public function __construct(public readonly ?int $places, public array $people = []) {}

    public function taken(): int
    {
        return array_sum(array_map(fn (Place $p) => $p->isIn() ? $p->size() : 0, $this->people));
    }

    /** @return list<Place> */
    public function waiting(): array
    {
        $line = array_filter($this->people, fn (Place $p) => $p->isWaiting());
        usort($line, fn (Place $a, Place $b) => $a->turn <=> $b->turn);

        return $line;
    }

    /** For this many more. A free place isn't free while somebody waits for it, for example two who come together. */
    public function hasRoom(int $more): bool
    {
        return $this->places === null || ($this->waiting() === [] && $this->taken() + $more <= $this->places);
    }

    /** Gives free places to whoever waits, in their order. When two who come together are next and one place is free, it waits for them. */
    public function settle(string $now): void
    {
        $taken = $this->taken();
        foreach ($this->waiting() as $place) {
            if ($this->places !== null && $taken + $place->size() > $this->places) {
                return;
            }
            [$place->waiting, $place->upAt] = [false, $now];
            $taken += $place->size();
        }
    }
}
