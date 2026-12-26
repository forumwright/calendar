<?php

namespace Forumwright\Calendar\Sources;

use Carbon\CarbonImmutable;
use Forumwright\Calendar\Category;
use Forumwright\Calendar\Dates\Clock;
use Forumwright\Calendar\Dates\Day;
use Forumwright\Calendar\Dates\When;
use Forumwright\Calendar\Event;
use Forumwright\Calendar\Look\Art;
use Forumwright\Calendar\Occurrence;
use Forumwright\Calendar\Reader;
use Forumwright\Calendar\Time;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Everybody who gives the calendar dates of their own. For the pages a source is a category, and each of its dates an event that's in
 * no table: so they stand in every view, and the filter has them.
 *
 * One that fails, or takes too long, is left out. The calendar is there without it, and the log says whose it was.
 */
final class Sources
{
    public const MOST = 500;

    /** Seconds one may take for a page. After a slower one it isn't asked for a while. */
    private const SLOW = 2.0;

    private const REST = 300;

    /** @var array<string, array{label: string, color: string, art: string|null, source: class-string<Source>, owner: string}> */
    private array $all = [];

    private int $last = 0;

    public function __construct(private readonly Container $app, private readonly LoggerInterface $log) {}

    /** @param  class-string<Source>  $source */
    public function add(string $name, string $label, string $color, ?string $art, string $source, string $owner): void
    {
        $this->all[$name] = ['label' => $label, 'color' => preg_match('/^#[0-9a-f]{6}$/i', $color) === 1 ? $color : Art::COLOR, 'art' => $art, 'source' => $source, 'owner' => $owner];
    }

    /** @return list<Category> with numbers below zero that stay the same: they stand in addresses */
    public function categories(): array
    {
        return array_map(fn (string $name) => (new Category)->forceFill(['id' => self::number($name), 'name' => __($this->all[$name]['label']), 'color' => $this->all[$name]['color'], 'art' => $this->all[$name]['art'] ?? '']), array_keys($this->all));
    }

    public function any(): bool
    {
        return $this->all !== [];
    }

    /** @return array<int, string> the extension each of them is from, by its category's number */
    public function owners(): array
    {
        $out = [];
        foreach ($this->all as $name => $about) {
            $out[self::number($name)] = $about['owner'];
        }

        return $out;
    }

    /**
     * @param  list<int>  $off  numbers of those that are switched off
     * @param  bool  $yours  only the reader's own plans
     * @return list<Occurrence> in no order
     */
    public function between(int $from, int $to, Reader $reader, array $off = [], bool $yours = false, string $search = ''): array
    {
        $out = [];
        foreach ($this->all as $name => $about) {
            if (in_array(self::number($name), $off, true)) {
                continue;
            }
            foreach ($this->ask($name, $about['source'], $from, $to, $reader) as $o) {
                if ($o->first <= $to && $o->shownUntil() >= $from && (! $yours || $o->event->yours) && ($search === '' || mb_stripos($o->title().' '.$o->get('place'), $search) !== false)) {
                    $out[] = $o;
                }
            }
        }

        return $out;
    }

    /**
     * @param  class-string<Source>  $source
     * @return list<Occurrence>
     */
    private function ask(string $name, string $source, int $from, int $to, Reader $reader): array
    {
        $rest = 'forumwright-calendar-rest:'.$name;
        if (Cache::has($rest)) {
            return [];
        }
        $began = microtime(true);
        try {
            $found = [];
            foreach ($this->app->make($source)->dates($this->midnight($from, $reader->zone), $this->midnight($to + 1, $reader->zone), $reader->user) as $entry) {
                if (count($found) === self::MOST) {
                    break;
                }
                $found[] = $this->date($entry, self::number($name), $reader->zone);
            }
        } catch (Throwable $e) {
            $this->log->error("Dates of \"{$name}\" from {$this->all[$name]['owner']} aren't on the calendar: ".$e->getMessage(), ['exception' => $e]);

            return [];
        }
        $took = microtime(true) - $began;
        if ($took > self::SLOW) {
            Cache::put($rest, true, self::REST);
            $this->log->warning(sprintf('Dates of "%s" from %s took %.1f seconds. The calendar goes without them for %d minutes.', $name, $this->all[$name]['owner'], $took, self::REST / 60));
        }

        return $found;
    }

    private function date(Entry $entry, int $category, string $zone): Occurrence
    {
        if ($entry->start === null || $entry->end === null) {
            $when = When::whole($on = Day::of((string) $entry->day), $entry->days);
        } else {
            [$on, $minute] = Clock::local($entry->start->getTimestamp(), $zone);
            [$until, $end] = Clock::local($entry->end->getTimestamp(), $zone);
            $when = When::timed($on, $minute, max($minute + 1, ($until - $on) * 1440 + $end), $zone); // less than a minute is one
        }
        $event = (new Event)->forceFill(['id' => --$this->last, 'title' => $entry->title, 'category_id' => $category, 'signup' => false, 'draft' => false, 'canceled_at' => $entry->canceled ? now() : null]);
        [$event->address, $event->yours] = [$entry->url, $entry->yours];
        $time = (new Time)->setWhen($when)->forceFill(['place' => $entry->place, 'online' => $entry->online]);
        $event->setRelation('times', new Collection([$time]))->setRelation('dates', new Collection)->setRelation('hosts', new Collection)->setRelation('group', null);

        return new Occurrence($event, $time, null, $on, false, $when, $on, $zone);
    }

    private function midnight(int $day, string $zone): CarbonImmutable
    {
        return CarbonImmutable::createFromTimestamp(Clock::at($day, 0, $zone), $zone);
    }

    private static function number(string $name): int
    {
        return -1 - (crc32($name) & 0x3FFFFFFF);
    }
}
