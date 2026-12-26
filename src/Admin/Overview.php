<?php

namespace Forumwright\Calendar\Admin;

use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Forumwright\Admin\Hero;
use Forumwright\Admin\Pages\Roles;
use Forumwright\Calendar\Calendar;
use Forumwright\Calendar\Category;
use Forumwright\Calendar\Dates\Day;
use Forumwright\Calendar\Event;
use Forumwright\Calendar\Going\Crowd;
use Forumwright\Calendar\Look\Art;
use Forumwright\Calendar\Look\Categories;
use Forumwright\Calendar\Look\Color;
use Forumwright\Calendar\Making\Waiting;
use Forumwright\Calendar\May;
use Forumwright\Calendar\Occurrence;
use Forumwright\Calendar\Reader;
use Forumwright\Calendar\Sources\Sources;
use Forumwright\Calendar\Words;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Extensions › Calendar: what's coming, what waits for a yes, and the categories. The first time, two questions. */
final class Overview extends Page
{
    use InAdmin;

    private const TAB = 'Overview';

    private const ALONE = 'Calendar';

    /** To begin with. Each can be renamed, and has a drawing that fits any community. */
    public const KINDS = [
        'lessons' => ['Lessons', '#6b3fd4', 'lamp'], 'meetups' => ['Meetups', '#0a746c', 'table'], 'shows' => ['Shows', '#ad4f08', 'stage'],
        'markets' => ['Markets', '#bd2458', 'stall'], 'challenges' => ['Challenges', '#2b59c3', 'trophy'], 'hours' => ['Office hours', '#596818', 'mug'],
    ];

    private const AHEAD = 30;

    protected string $view = 'calendar::admin.overview';

    protected static ?string $title = 'Calendar';

    protected static ?string $slug = 'calendar';

    protected static ?int $navigationSort = 67;

    /** @var list<string> the first visit: which of the six */
    public array $picks = ['lessons', 'meetups', 'shows', 'markets', 'challenges'];

    public string $add = 'team';

    /** The category that's being changed; 0: a new one */
    public ?int $editing = null;

    /** @var array{name: string, color: string, art: string, signup: bool} */
    public array $form = ['name' => '', 'color' => '', 'art' => '', 'signup' => true];

    public static function canAccess(): bool
    {
        return app(May::class)->setsUp(self::who()) || app(May::class)->manages(self::who());
    }

    public static function getNavigationBadge(): ?string
    {
        $n = app(May::class)->manages(self::who()) ? Waiting::count() : 0;

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeTooltip(): string
    {
        return 'Suggested, or changed since your yes';
    }

    public function mount(): void
    {
        $this->add = WhoAdds::now();
    }

    // ---- the first visit --------------------------------------------------------------------------------------------------------------

    public function pick(string $kind): void
    {
        $this->picks = in_array($kind, $this->picks, true) ? array_values(array_diff($this->picks, [$kind])) : [...$this->picks, $kind];
    }

    public function start(): void
    {
        $this->mayChange();
        if (! $this->isFirst()) {
            return;
        }
        if (! $this->saysWhoAdds($this->add)) {
            return;
        }
        foreach (array_values(array_intersect(array_keys(self::KINDS), $this->picks)) as $i => $kind) {
            [$name, $color, $art] = self::KINDS[$kind];
            Category::query()->create(['name' => $name, 'color' => $color, 'art' => $art, 'position' => $i]);
        }
        $this->redirect(route('calendar.index'));
    }

    // ---- what waits ---------------------------------------------------------------------------------------------------------------------

    public function putUp(int $id, Waiting $waiting): void
    {
        $me = self::who();
        abort_unless($me !== null && app(May::class)->manages($me), 403);
        $event = Waiting::all()->with('group')->find($id);
        if ($event !== null) { // otherwise somebody else was faster
            Notification::make()->title($event->title)->body($waiting->publish($event, $me))->success()->send();
        }
    }

    public function fine(int $id, Waiting $waiting): void
    {
        abort_unless(app(May::class)->manages(self::who()), 403);
        $event = Waiting::changed()->find($id);
        if ($event !== null) {
            $waiting->fine($event);
            Notification::make()->title($event->title)->body('It stays as it is.')->success()->send();
        }
    }

    // ---- categories -----------------------------------------------------------------------------------------------------------------------

    public function edit(int $id): void
    {
        $this->mayChange();
        $category = Category::query()->find($id);
        $used = Category::query()->pluck('color')->all();
        $this->editing = $category->id ?? 0;
        $this->form = $category?->only(['name', 'color', 'art', 'signup']) ?? ['name' => '', 'color' => array_values(array_diff(Color::PICKS, $used))[0] ?? Color::PICKS[0], 'art' => Art::NAMES[count($used) % count(Art::NAMES)], 'signup' => true];
        $this->resetErrorBag();
    }

    public function close(): void
    {
        $this->editing = null;
    }

    public function save(): void
    {
        $this->mayChange();
        $this->form['name'] = trim((string) preg_replace('/\s+/u', ' ', $this->form['name']));
        $said = $this->validate([
            'form.name' => ['required', 'string', 'max:60', Rule::unique('forumwright_calendar_categories', 'name')->ignore($this->editing)],
            'form.color' => ['required', 'regex:/^#[0-9a-f]{6}$/i'], 'form.art' => ['required', Rule::in(Art::NAMES)], 'form.signup' => ['boolean'],
        ], ['form.name.required' => 'Give it a name.', 'form.name.unique' => 'There’s a category of that name already.', 'form.name.max' => 'Sixty letters at most.'])['form'];
        $said['color'] = Color::readable($said['color']);
        $category = Category::query()->findOrNew($this->editing);
        $category->fill($said + ($category->exists ? [] : ['position' => 1 + (int) Category::query()->max('position')]))->save();
        $this->editing = null;
        Notification::make()->title('Saved.')->success()->send();
    }

    public function up(int $id): void
    {
        $this->mayChange();
        $order = Category::query()->orderBy('position')->orderBy('id')->get()->all();
        $at = array_search($id, array_column($order, 'id'), true);
        if ($at > 0) {
            [$order[$at - 1], $order[$at]] = [$order[$at], $order[$at - 1]];
            foreach ($order as $i => $category) {
                $category->update(['position' => $i]);
            }
        }
    }

    public function delete(int $id): void
    {
        $this->mayChange();
        $category = Category::query()->find($id);
        $category?->delete();
        $this->editing = null;
        Notification::make()->title(($category->name ?? 'The category').' is gone.')->success()->send();
    }

    // ---- what the page shows ----------------------------------------------------------------------------------------------------------------

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $may = app(May::class);
        $shared = ['art' => app(Art::class), 'mayChange' => $may->setsUp(self::who())];
        if ($shared['mayChange'] && $this->isFirst()) {
            return $shared + ['first' => true, 'hero' => $this->band('Your calendar is nearly there', 'Everything can be changed later.', ['off', 'Two questions'], [
                ['v' => count($this->picks), 't' => count($this->picks) === 1 ? 'category' : 'categories', 'c' => 'wait', 'p' => (int) round(count($this->picks) / count(self::KINDS) * 100)], ['v' => 0, 't' => 'events', 'c' => 'off'],
            ])];
        }
        $reader = app(Reader::class);
        [$year, $month] = Day::parts($reader->today);
        [$one, $last] = [$one = Day::make($year, $month, 1), $one + Day::inMonth($year, $month) - 1];
        $dates = array_values(array_filter(app(Calendar::class)->between(Event::query()->where('draft', false), $one, max($last, $reader->today + self::AHEAD), $reader->zone), fn (Occurrence $o) => ! $o->isCanceled()));
        $here = array_filter([...$dates, ...app(Sources::class)->between($one, $last, $reader)], fn (Occurrence $o) => $o->first <= $last && $o->last >= $one);
        $waiting = $may->manages(self::who()) ? Waiting::all()->with(['user', 'times', 'dates'])->limit(50)->get() : new Collection;
        $changed = $may->manages(self::who()) ? Waiting::changed()->with('changer')->limit(50)->get() : new Collection;

        return $shared + [
            'first' => false, 'hero' => $this->hero($dates, $reader, $waiting->count() + $changed->count()), 'waiting' => $waiting, 'changed' => $changed,
            'when' => fn (Event $e): string => ($o = app(Calendar::class)->coming($e, $reader->now, 1, $reader->zone)[0] ?? app(Calendar::class)->last($e, $reader->zone)) === null ? '' : app(Words::class)->when($o),
            'categories' => app(Categories::class), 'counts' => array_count_values(array_map(fn (Occurrence $o) => (int) $o->event->category_id, $here)), 'month' => app(Words::class)->day($reader->today, 'LLLL'),
            'events' => DB::table('forumwright_calendar_events')->whereNotNull('category_id')->groupBy('category_id')->selectRaw('category_id, count(*) as n')->pluck('n', 'category_id'),
            'files' => DB::table('forumwright_calendar_events')->whereNotNull('file_id')->distinct()->pluck('category_id')->flip(), 'owners' => app(Sources::class)->owners(), 'colors' => Color::PICKS, 'roles' => Roles::canAccess() ? Roles::getUrl() : null,
        ];
    }

    /** @param  list<Occurrence>  $dates  not canceled, from the first of the month on */
    private function hero(array $dates, Reader $reader, int $waiting): Hero
    {
        $ahead = array_values(array_filter($dates, fn (Occurrence $o) => $o->end > $reader->now && $o->first <= $reader->today + self::AHEAD));
        $words = app(Words::class);
        $limited = array_values(array_filter($ahead, fn (Occurrence $o) => $o->event->signup && $o->event->places !== null));
        $next = $ahead[0] ?? null;
        $numbers = Hero::number(fn () => app(Crowd::class)->numbers([...$limited, ...array_filter([$next])])) ?? [];
        $places = array_sum(array_map(fn (Occurrence $o) => (int) $o->event->places, $limited));
        $taken = $places === 0 || $numbers === [] ? null : (int) floor(array_sum(array_map(fn (Occurrence $o) => min($numbers[Crowd::key($o)]->going, (int) $o->event->places), $limited)) / $places * 100);
        $signed = Hero::count('forumwright-calendar-signed', DB::table('forumwright_calendar_answers')->where('answer', 'going')->where('regular', false)->where('at', '>=', now()->subDays(30))->select('id'));
        $line = 'Nothing is planned for the next weeks.';
        if ($next !== null) {
            $going = ($numbers[Crowd::key($next)] ?? null)->going ?? 0;
            $day = lcfirst($words->near($next->first) ?? 'on '.$words->day($next->first, 'EEEE, MMMM d'));
            $line = ($next->isOn($reader->now) ? 'One is on right now' : 'The next one is '.$day.($next->isWhole() ? '' : ' at '.$words->clock((int) $next->from)))
                .($going > 0 ? ', with '.($going === 1 ? 'one person' : $words->number($going).' people') : '').'.';
        }

        return $this->band(
            match (count($ahead)) {
                0 => 'Nothing in the next 30 days', 1 => 'One event in the next 30 days', default => $words->number(count($ahead)).' events in the next 30 days'
            },
            $line, $waiting > 0 ? ['wait', $waiting === 1 ? 'One waits for you' : $words->number($waiting).' wait for you'] : ['ok', 'On'],
            [['v' => $taken === null ? null : $taken.'%', 'p' => $taken ?? 0, 't' => 'of places taken', 'c' => 'ok'], ['v' => Hero::short($signed), 't' => 'sign-ups in 30 days'], ...($waiting > 0 ? [['v' => $waiting, 't' => 'to look at', 'c' => 'wait', 'p' => 100]] : [])],
        );
    }

    private function isFirst(): bool
    {
        return ! Category::query()->exists() && ! Event::query()->exists();
    }

    /** False when they may not, and then they've been told why. */
    private function saysWhoAdds(string $way): bool
    {
        $me = self::who();
        try {
            $me !== null && WhoAdds::set($me, $way);

            return true;
        } catch (AuthorizationException|ValidationException $e) {
            Notification::make()->title('Who adds events couldn’t be changed')->body($e->getMessage())->danger()->send();

            return false;
        }
    }

    private function mayChange(): void
    {
        abort_unless(app(May::class)->setsUp(self::who()), 403);
    }
}
