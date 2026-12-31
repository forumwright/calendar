<?php

namespace Forumwright\Calendar;

use Forumwright\Calendar\Going\Crowd;
use Forumwright\Calendar\Look\Art;
use Forumwright\Calendar\Look\Categories;
use Forumwright\Calendar\Pages\InGroup;
use Forumwright\Calendar\Sources\Sources;
use Forumwright\Members\Zones;
use Forumwright\Models\User;
use Forumwright\Pages\Audience;
use Forumwright\Pages\Block;
use Forumwright\Pages\Field;
use Forumwright\Pages\Renderer;
use Forumwright\Settings\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/**
 * "Calendar" for the page builder: what's next. Forumwright keeps a drawing of it for a minute, for everybody who may see the same. So it knows
 * nobody's clock and nobody's plans: its times are on the site's clock, and the reader's browser puts theirs there (resources/times.js). The one a
 * member picked in their settings comes with the page around it: clock().
 */
final class OnPage extends Block
{
    public const TYPE = 'forumwright-calendar-next'; // it's in people's pages: never another one

    private const MOST = 12;

    /** Events looked at beside those that are shown: a whole day begins in the table as soon as it does anywhere on Earth, and a long one comes last. */
    private const SPARE = 20;

    /** So many days ahead other extensions are asked for theirs. Ours are found however far away they are. */
    private const AHEAD = 60;

    public function __construct(private readonly Calendar $calendar, private readonly Settings $settings) {}

    public function type(): string
    {
        return self::TYPE;
    }

    public function name(): string
    {
        return __('calendar::messages.title');
    }

    public function icon(): string
    {
        return 'cal';
    }

    public function view(): string
    {
        return 'calendar::on-page';
    }

    public function shelf(): string
    {
        return self::LIVE;
    }

    /** In people's pages like the type. By these names the editor draws the little pictures: three cards, and three lines. */
    public function layouts(): array
    {
        return ['cards' => __('calendar::block.layouts.cards'), 'compact' => __('calendar::block.layouts.compact')];
    }

    public function fields(): array
    {
        return [
            Field::text('heading', __('calendar::block.heading')),
            Field::lines('line', __('calendar::block.line')),
            Field::choice('which', __('calendar::block.which'), ['all' => __('calendar::block.whiches.all'), 'some' => __('calendar::block.whiches.some'), 'group' => __('calendar::block.whiches.group')]),
            // One that's gone leaves the others. When all of them are, nothing is shown, and never everything instead
            Field::several('categories', __('calendar::block.categories'), app(Categories::class)->shown()->pluck('name', 'id')->all())->when('which', 'some'),
            Field::one('group', __('calendar::block.group'), 'group')->when('which', 'group'),
            Field::slider('count', __('calendar::block.count'), 1, self::MOST),
            Field::toggle('repeats', __('calendar::block.repeats')),
            Field::toggle('all', __('calendar::block.link')),
        ];
    }

    public function starter(): array
    {
        return ['heading' => __('calendar::messages.coming_up'), 'line' => __('calendar::block.start_line'), 'which' => 'all', 'count' => 3, 'all' => true];
    }

    /** The clock a member picked, for the head of their page. */
    public static function clock(): HtmlString
    {
        $reader = auth()->user();
        $zone = $reader instanceof User ? Zones::known($reader->time_zone) : null;

        return new HtmlString($zone === null ? '' : '<meta name="calendar-zone" content="'.e($zone).'">');
    }

    public function keeps(array $content): int
    {
        return 60;
    }

    public function data(array $content, Audience $who): array
    {
        $reader = new Reader(null, $this->settings); // nobody in particular
        $open = app(Seen::class)->openTo($who);
        $dates = $open ? $this->dates($content, $who, $reader) : [];

        return [
            'dates' => $dates, 'reader' => $reader, 'words' => new Words($reader), 'categories' => app(Categories::class), 'art' => new Art, 'groups' => $who->groups(),
            'numbers' => app(Crowd::class)->numbers(array_values(array_filter($dates, fn (Occurrence $o): bool => $o->event->signup))),
            'more' => $this->more($content, $who),
            'nothing' => match (true) {
                ! $open => $who->is('guests') ? 'guests' : 'members',
                $content['which'] === 'some' && $content['categories'] === [] => 'pick',
                $content['which'] === 'group' && $content['group'] === null => 'pick_group',
                $content['which'] === 'group' && ! $who->groups()->has($content['group']) => 'group',
                default => 'none',
            },
        ];
    }

    /**
     * @param  array<string, mixed>  $content
     * @return list<Occurrence> in order, none of them canceled or over
     */
    private function dates(array $content, Audience $who, Reader $reader): array
    {
        [$count, $picked] = [(int) $content['count'], array_map(intval(...), $content['categories'])];
        $events = app(Seen::class)->forAll($who)->where('next_until', '>', date('Y-m-d H:i:s', $reader->now))
            ->when($content['which'] === 'some', fn (Builder $q) => $q->whereIn('category_id', $picked))
            ->when($content['which'] === 'group', fn (Builder $q) => $q->where('group_id', $content['group'] ?? 0))
            ->orderBy('next_at')->orderBy('id')->limit($count + self::SPARE)->get(Calendar::ENOUGH);
        $on = fn (Occurrence $o): bool => ! $o->isCanceled() && $o->end > $reader->now;
        $found = [];
        foreach ($events->load(['times', 'dates']) as $event) {
            // From its next date on: the ones before it are canceled
            array_push($found, ...$this->calendar->coming($event, max($reader->now, (int) $event->next_at?->getTimestamp()), $content['repeats'] ? 2 * $count + 8 : 8, $reader->zone));
        }
        $all = array_filter(Calendar::sorted([...$found, ...$this->others($content['which'], $picked, $reader)]), $on);
        if (! $content['repeats']) { // each once. Another extension's dates have no rule, only the same name again
            $all = collect($all)->unique(fn (Occurrence $o): string => $o->event->address === null ? (string) $o->event->id : $o->event->category_id.' '.$o->title())->all();
        }
        // What's been on for a week isn't news anymore, and leaves the front to what is
        $old = fn (Occurrence $o): bool => $o->first < $reader->today - 6;

        return array_slice([...array_filter($all, fn (Occurrence $o): bool => ! $old($o)), ...array_filter($all, $old)], 0, $count);
    }

    /**
     * What other extensions have, as a guest sees it: this is drawn for many at once, and they're asked for one reader at a time.
     *
     * @param  list<int>  $picked
     * @return list<Occurrence>
     */
    private function others(string $which, array $picked, Reader $reader): array
    {
        $sources = app(Sources::class);
        $theirs = array_map(fn (Category $c): int => $c->id, $sources->categories());
        $off = match ($which) {
            'group' => $theirs, 'some' => array_values(array_diff($theirs, $picked)), default => [],
        };

        return $sources->between($reader->today - 1, $reader->today + self::AHEAD, $reader, $off);
    }

    /** @param  array<string, mixed>  $content */
    private function more(array $content, Audience $who): ?string
    {
        if ($content['which'] === 'group') {
            $group = $who->groups()->get($content['group']);

            return $group === null ? null : InGroup::url($group);
        }
        $off = $content['which'] === 'some' ? array_diff(app(Categories::class)->shown()->modelKeys(), array_map(intval(...), $content['categories'])) : [];

        return route('calendar.index', $off === [] ? [] : ['off' => implode('.', $off)]);
    }

    /** An event is new, different or gone: built pages draw this again, and don't keep the last one for the rest of its minute. */
    public static function changed(): void
    {
        app(Renderer::class)->forget();
    }

    /** Its styles stand in the drawing itself: a built page has no place for an extension's files, and it's little. */
    public static function style(): string
    {
        return implode("\n", array_filter(array_map(fn (string $line): string => rtrim(explode('/*', $line, 2)[0]), file(dirname(__DIR__).'/resources/block.css', FILE_IGNORE_NEW_LINES) ?: []))); // each remark is the end of its line
    }
}
