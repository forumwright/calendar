<?php

namespace Forumwright\Calendar\Talk;

use Forumwright\Calendar\Calendar;
use Forumwright\Calendar\Dates\Clock;
use Forumwright\Calendar\Event;
use Forumwright\Calendar\Going\Cards;
use Forumwright\Calendar\Look\Art;
use Forumwright\Calendar\Look\Categories;
use Forumwright\Calendar\Reader;
use Forumwright\Calendar\Seen;
use Forumwright\Calendar\Words;
use Forumwright\Models\Post;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

/** The event, where people meet its discussion: its date in the lists, and all of it above the replies. */
final class Around
{
    /** Discussions of more events than that don't show a date: it's one question for a whole page of them. */
    private const MOST = 500;

    /** @var array<int, \stdClass>|null by the discussion's number */
    private ?array $ahead = null;

    public function __construct(private readonly Seen $seen, private readonly Reader $reader, private readonly Words $words, private readonly Categories $categories, private readonly Calendar $calendar, private readonly Cards $cards, private readonly Art $art) {}

    /** In front of its title, in a list of discussions: when it is. */
    public function chip(Post $post): Htmlable
    {
        $event = $this->ahead()[$post->id] ?? null;

        return new HtmlString($event === null ? '' : view('calendar::talk.chip', ['when' => $this->date(strtotime($event->next_at), strtotime($event->next_until)), 'color' => $this->categories->get((int) $event->category_id)->color ?? 'var(--fw-accent)'])->render());
    }

    public function top(Post $post): Htmlable
    {
        $event = Event::query()->with(['times', 'dates', 'group', 'hosts'])->where('post_id', $post->id)->first();
        if ($event === null || ! $this->seen->may($event, $this->reader->user)) {
            return new HtmlString('');
        }
        $o = $this->calendar->coming($event, $this->reader->now, 1, $this->reader->zone)[0] ?? $this->calendar->last($event, $this->reader->zone);

        return new HtmlString($o === null ? '' : view('calendar::talk.top', ['o' => $o, 'card' => $this->cards->of($o, $this->reader->user), 'reader' => $this->reader, 'words' => $this->words, 'categories' => $this->categories, 'art' => $this->art])->render());
    }

    /**
     * Only events for everybody: one that has moved into a group since keeps its discussion, and what the group plans isn't told there.
     *
     * @return array<int, \stdClass>
     */
    private function ahead(): array
    {
        return $this->ahead ??= ! $this->seen->open($this->reader->user) ? [] : Event::query()->whereNotNull('post_id')->whereNull('group_id')->where('draft', false)
            ->where('next_until', '>', date('Y-m-d H:i:s', $this->reader->now))->orderBy('next_at')->limit(self::MOST)->toBase()->get(['post_id', 'category_id', 'next_at', 'next_until'])->keyBy('post_id')->all();
    }

    /** From its two moments alone. A whole day has them where the first person on earth sees it begin and the last one sees it end, see Upcoming. */
    private function date(int $from, int $until): string
    {
        $first = $from + 14 * 3600;
        if ($first % 86400 === 0 && ($until - $from - 26 * 3600) % 86400 === 0) {
            return $this->words->day(intdiv($first, 86400), 'MMMd').', '.mb_strtolower(__('calendar::messages.all_day'));
        }
        if ($from <= $this->reader->now) {
            return __('calendar::messages.now');
        }
        [$day, $minute] = Clock::local($from, $this->reader->zone);

        return $this->words->day($day, 'MMMd').', '.$this->words->clock($minute);
    }
}
