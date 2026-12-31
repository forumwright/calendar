<?php

namespace Forumwright\Calendar\Bring;

use Forumwright\Calendar\Category;
use Forumwright\Calendar\Event;
use Forumwright\Calendar\OnPage;
use Forumwright\Calendar\Planning;
use Illuminate\Support\Facades\DB;

/**
 * Puts what a file has on the calendar, for everybody. Each event keeps the file's mark for it, so the same file again doubles nothing,
 * and what the file said the last time: what somebody has changed here since then stays, unless the file has changed it too.
 */
final class Bringing
{
    public const NEW = 'new';

    public const CHANGED = 'changed';

    public const SAME = 'same';

    public function __construct(private readonly Planning $planning) {}

    /**
     * What would happen to each of them.
     *
     * @param  list<Found>  $events
     * @return array<string, string> key => new, changed or same
     */
    public function look(array $events): array
    {
        $out = [];
        foreach (array_chunk($events, 500) as $some) {
            $here = Event::query()->whereIn('came', array_map(fn (Found $f) => $f->key(), $some))->pluck('came_print', 'came');
            foreach ($some as $f) {
                $out[$f->key()] = ! $here->has($f->key()) ? self::NEW : ($here[$f->key()] === $f->print() ? self::SAME : self::CHANGED);
            }
        }

        return $out;
    }

    /**
     * From one of them on, as many as fit in these seconds. Each is there by itself, so it can stop anywhere, and be begun again.
     *
     * @param  list<Found>  $events
     * @param  int  $file  the row of the file they're from
     * @return int where to go on; the number of events: that was all
     */
    public function some(array $events, int $from, int $file, ?Category $category, int $by, float $seconds = 4.0): int
    {
        $stop = microtime(true) + $seconds;
        $at = $from;
        foreach (array_chunk(array_slice($events, $from), 100) as $some) {
            $what = $this->look($some);
            foreach ($some as $f) {
                if ($at > $from && microtime(true) >= $stop) {
                    return $at;
                }
                if ($what[$f->key()] !== self::SAME) {
                    $this->one($f, $file, $category, $by);
                }
                $at++;
            }
        }

        return $at;
    }

    /** Takes back everything a file has brought. */
    public static function takeOut(int $file): int
    {
        return DB::transaction(function () use ($file): int {
            $n = Event::query()->where('file_id', $file)->toBase()->delete();
            DB::table('forumwright_calendar_files')->where('id', $file)->delete();
            OnPage::changed();

            return $n;
        });
    }

    private function one(Found $f, int $file, ?Category $category, int $by): void
    {
        $event = Event::query()->where('came', $f->key())->first();
        $signup = $event === null ? $category->signup ?? false : $event->signup;
        $about = ['title' => $f->title, 'line' => $f->line, 'body' => $f->body, 'came_print' => $f->print(), 'file_id' => $file];
        if ($event === null) {
            $about += ['came' => $f->key(), 'user_id' => $by, 'category_id' => $category?->id, 'signup' => $signup];
        }
        // A link that's in a file is for whoever has the file. Only where people sign up does it wait for that
        $own = ['place' => $f->place, 'online' => $f->link !== null, 'link' => $f->link, 'link_hidden' => $signup];
        $this->planning->bring($event, $about, $f->parts, $own, $f->dates, $f->canceled);
    }
}
