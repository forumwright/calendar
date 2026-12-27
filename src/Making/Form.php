<?php

namespace Forumwright\Calendar\Making;

use Forumwright\Calendar\Calendar;
use Forumwright\Calendar\Dates\Clock;
use Forumwright\Calendar\Dates\Day;
use Forumwright\Calendar\Dates\When;
use Forumwright\Calendar\Event;
use Forumwright\Calendar\Going\Crowd;
use Forumwright\Calendar\Going\Full;
use Forumwright\Calendar\Going\Signing;
use Forumwright\Calendar\Look\Art;
use Forumwright\Calendar\Look\Categories;
use Forumwright\Calendar\Look\Spot;
use Forumwright\Calendar\May;
use Forumwright\Calendar\Occurrence;
use Forumwright\Calendar\People;
use Forumwright\Calendar\Planning;
use Forumwright\Calendar\Reader;
use Forumwright\Calendar\Scope;
use Forumwright\Calendar\Talk\Discussion;
use Forumwright\Calendar\TooEarly;
use Forumwright\Calendar\Words;
use Forumwright\Models\Group;
use Forumwright\Models\GroupMember;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/** A new event with every choice, or an old one to change. Every step asks again whether they may. */
final class Form extends Component
{
    use Fields;
    use SignupFields;
    use TalkFields;
    use WithFileUploads;

    public const HOSTS = 10;

    /** The event that's being changed, and which of its dates. */
    #[Locked]
    public ?int $event = null;

    #[Locked]
    public ?string $date = null;

    /** What it was when the form was opened, see Waiting::mark() */
    #[Locked]
    public ?string $mark = null;

    public string $title = '';

    public string $line = '';

    public string $body = '';

    public ?int $category = null;

    public string $art = '';

    /** @var TemporaryUploadedFile|null */
    public $upload = null;

    public bool $picture = false;

    /** place, online, both, later */
    public string $where = 'online';

    public string $place = '';

    public bool $placeHidden = false;

    public string $area = '';

    public string $link = '';

    /** Always from the start: a meeting's link that everybody can read gets uninvited guests. */
    public bool $linkHidden = true;

    /** all, or a group's number */
    public string $for = 'all';

    /** @var list<int> */
    #[Locked]
    public array $hosts = [];

    public string $who = '';

    /** Which dates should change? It's asked once, when there's something to choose. */
    public bool $asking = false;

    public string $scope = 'following';

    /** Which of the two buttons it was asked for: the draft stays one. */
    public bool $keep = false;

    public function boot(May $may): void
    {
        abort_unless($this->event === null ? $may->addAnywhere($this->me()) : $may->change($this->found(), $this->me()), $this->event === null ? 403 : 404);
    }

    public function mount(May $may, Reader $reader, Categories $categories, ?int $event = null, ?string $date = null, string $group = '', string $like = ''): void
    {
        $this->event = $event;
        $this->date = $date;
        $this->zone = $reader->zone;
        $this->startsOn = Day::text($reader->today + 1);
        $this->endsOn = '';
        if ($event !== null) {
            abort_unless($may->change($this->found(), $this->me()), 404);
            $this->fill0($this->at());
            $this->mark = Waiting::mark($this->found());

            return;
        }
        abort_unless($may->addAnywhere($this->me()), 403);
        $this->category = $categories->all()->first()?->id;
        $this->signupOf($this->category);
        $this->hosts = [$this->me()->id];
        $picked = $may->groups($this->me())->firstWhere('slug', $group) ?? ($may->add($this->me()) ? null : $may->groups($this->me())->first());
        $this->for = $picked === null ? 'all' : (string) $picked->id;
        $this->begun();
        $this->suggest();
        match ($like) {
            'week' => $this->again('week'),
            'meetup' => [$this->where, $this->placeHidden, $this->places, $this->guests] = ['place', true, '20', 1],
            'days' => [$this->whole, $this->endsOn] = [true, $this->near(6)],
            default => null,
        };
    }

    // ---- what happens while somebody fills it in ------------------------------------------------------------------------------------

    /** Whoever moves the beginning means the whole event: the end goes along, and it lasts as long as before. */
    public function updating(string $field, mixed $value): void
    {
        if (! is_string($value) || ($field !== 'startsOn' && $field !== 'startsAt')) {
            return;
        }
        try {
            if ($field === 'startsOn') {
                $this->endsOn = $this->endsOn === '' ? '' : Day::text($this->toDay($this->endsOn) + $this->toDay($value) - $this->toDay($this->startsOn));

                return;
            }
            $end = $this->toMinute($this->endsAt) + $this->toMinute($value) - $this->toMinute($this->startsAt);
            $this->endsAt = $this->clock(($end + 1440) % 1440);
            if ($this->endsOn !== '') {
                $this->endsOn = Day::text($this->toDay($this->endsOn) + (int) floor($end / 1440));
            }
        } catch (InvalidArgumentException) {
            // half a date or a time, while it's being typed
        }
    }

    public function updated(string $field): void
    {
        $this->resetErrorBag($field);
        if ($field === 'whole' && $this->whole && $this->endsOn === '') {
            $this->endsOn = $this->startsOn;
        }
        if ($field === 'whole' && ! $this->whole) {
            $this->endsOn = '';
        }
        if ($field === 'startsOn') {
            $this->follow();
        }
        if ($field === 'until' && $this->until === 'on' && $this->untilOn === '') {
            $this->untilOn = $this->near(90);
        }
        if ($field === 'placeHidden' && $this->placeHidden && $this->area === '') {
            $this->area = self::town($this->place);
        }
        if ($field === 'where' && $this->event === null && $this->guests === 0 && in_array($this->where, ['place', 'both'], true)) {
            $this->guests = 1; // somewhere real, people bring somebody
        }
        if ($field === 'upload') {
            $this->validateOnly('upload', $this->rulesForUpload());
        }
    }

    /** The weekday moves along with the beginning. */
    private function follow(): void
    {
        try {
            $day = $this->toDay($this->startsOn);
            if ($this->repeat === 'week' && count($this->weekdays) <= 1) {
                $this->weekdays = [Day::weekday($day)];
            }
            if ($this->endsOn !== '' && $this->toDay($this->endsOn) < $day) {
                $this->endsOn = $this->startsOn;
            }
        } catch (InvalidArgumentException) {
            // half a date, while it's being typed
        }
    }

    public function again(string $unit): void
    {
        $this->repeat = in_array($unit, ['never', 'day', 'week', 'month', 'year'], true) ? $unit : 'never';
        $this->every = 1;
        $this->by = 'date';
        $this->follow();
    }

    public function step(string $what, int $by): void
    {
        [$least, $most] = ['every' => [1, ['day' => 366, 'week' => 52, 'month' => 24, 'year' => 10][$this->repeat] ?? 1], 'times' => [1, 500], 'guests' => [0, 20]][$what] ?? [0, 0];
        if ($most > 0) {
            $this->{$what} = max($least, min($most, $this->{$what} + max(-10, min(10, $by))));
        }
    }

    /** Fives, as people count places. The first step from "no limit" is ten. */
    public function room(int $by): void
    {
        $now = (int) $this->places;
        $next = $now === 0 ? ($by > 0 ? 10 : 0) : $now + 5 * ($by <=> 0);
        $this->places = $next < 1 ? '' : (string) min(50000, $next);
    }

    public function weekday(int $day): void
    {
        $now = array_map(intval(...), $this->weekdays);
        $next = in_array($day, $now, true) ? array_diff($now, [$day]) : [...$now, $day];
        if ($next !== [] && $day >= 0 && $day <= 6) { // one has to stay
            sort($next);
            $this->weekdays = $next;
        }
    }

    public function draw(string $art): void
    {
        $this->art = in_array($art, Art::NAMES, true) ? $art : '';
        $this->upload = null;
        $this->picture = false;
    }

    public function add(int $id): void
    {
        if (count($this->hosts) < self::HOSTS && ! in_array($id, $this->hosts, true) && $this->people()->contains('id', $id)) {
            $this->hosts[] = $id;
        }
        $this->who = '';
    }

    public function drop(int $id): void
    {
        if (count($this->hosts) > 1) { // somebody has to run it
            $this->hosts = array_values(array_diff($this->hosts, [$id]));
        }
    }

    // ---- saving ---------------------------------------------------------------------------------------------------------------------

    public function save(Planning $planning, May $may, bool $draft = false): void
    {
        $when = $this->checked($may);
        if ($this->event === null) {
            $this->make($planning, $may, $when, $draft);

            return;
        }
        $at = $this->at();
        if (! $this->asking && $this->repeats() && $this->changesDates($at, $when)) {
            $this->scope = $this->changesRule($at, $when) ? 'following' : 'one';
            $this->asking = true; // everything else is the same for all dates and needs no question
            $this->keep = $draft;

            return;
        }
        if ($at->event->draft && ! $draft && ! $may->add($this->me(), $this->group())) { // as with the button on its page
            throw ValidationException::withMessages(['title' => __('calendar::make.may_not_publish')]);
        }
        $this->change($planning, $may, $at, $when, $draft);
    }

    public function back(): void
    {
        $this->asking = false;
    }

    private function make(Planning $planning, May $may, When $when, bool $draft): void
    {
        $me = $this->me();
        if (! $may->count($me)) {
            throw ValidationException::withMessages(['title' => __('calendar::make.slow_down')]);
        }
        $picture = $this->upload instanceof TemporaryUploadedFile ? Pictures::store($this->upload, 'upload') : null;
        $asks = ! $draft && ! $may->freely($me, $this->group());
        try {
            $event = $planning->make($this->about() + $this->own() + $this->signupRules() + $this->talkRules($draft || $asks) + ['picture' => $picture, 'draft' => $draft || $asks, 'asked_at' => $asks ? now() : null, 'user_id' => $me->id], $when, $this->hosts, $this->until === 'times' && $when->rule !== null ? $this->times : null);
        } catch (\Throwable $e) {
            Pictures::drop($picture);
            throw $e;
        }
        session()->forget('calendar.begun');
        session()->flash('status', trim(__('calendar::make.'.($asks ? 'asked' : ($draft ? 'kept' : 'made'))).' '.$this->talkAbout($event)));
        $this->redirect($event->url());
    }

    private function change(Planning $planning, May $may, Occurrence $at, When $when, bool $draft): void
    {
        [$event, $waiting] = [$at->event, app(Waiting::class)];
        $scope = $this->repeats() ? (Scope::tryFrom($this->scope) ?? Scope::One) : Scope::All;
        $own = $this->own();
        $all = $scope === Scope::All;
        $title = trim($this->title);
        $renamed = $title !== $at->title();
        // Of one date, or of the later ones, the title is their own. Otherwise it's the event's.
        $own['title'] = $all || $title === $event->title ? null : $title;
        if (! $renamed && ! $all) {
            unset($own['title']);
        }
        $old = $event->picture;
        $picture = $this->upload instanceof TemporaryUploadedFile ? Pictures::store($this->upload, 'upload') : ($this->picture ? $old : null);
        $day = $this->day($at);
        $private = $event->group_id !== $this->group()?->id && $this->group()?->isPrivate();
        $publishes = $event->draft && ! $draft; // a draft first gets its changes, and then goes the way of the button on its page
        $yes = $publishes && $may->freely($this->me(), $this->group());
        try {
            [$lost, $mark] = $waiting->changing($event, $this->me(), $this->mark, function (Event $now) use ($planning, $event, $at, $scope, $when, $own, $all, $picture, $private, $yes): array { // all of it, or nothing
                // It's been put up since they pressed the button. Or somebody else changed what they're about to say yes to
                if ($now->draft !== $event->draft || ($yes && $now->asked_at !== null && $this->mark !== Waiting::mark($now))) {
                    throw new Unread;
                }
                $signing = app(Signing::class);
                $signing->rules($event, $this->signupRules());
                $changed = ! $this->repeats() || $this->changesDates($at, $when)
                    ? $planning->change($event, $at->day, $scope, $this->sameTime($at, $when) ? null : $when, $own, $this->until === 'times' && $when->rule !== null ? $this->times : null, $this->me()->id) : null;
                $planning->describe($event, $this->about($all ? [] : ['title']) + $this->talkRules($event->draft) + ['picture' => $picture], $this->hosts);
                if ($private) {
                    $signing->only($event->refresh());
                }

                return [$changed->lost ?? 0, $yes ? Waiting::mark($event->fresh() ?? $event) : null];
            });
        } catch (Full $e) {
            $this->asking = false;
            Pictures::drop($picture === $old ? null : $picture);
            throw ValidationException::withMessages(['places' => trans_choice('calendar::going.too_few'.($e->day === null ? '' : '_on'), $e->taken, ['count' => $e->taken, 'day' => $e->day === null ? '' : app(Words::class)->long($e->day)])]);
        } catch (TooEarly $e) {
            $this->asking = false;
            Pictures::drop($picture === $old ? null : $picture);
            throw ValidationException::withMessages(['startsOn' => __('calendar::make.too_early', ['day' => app(Words::class)->long($e->before)])]);
        } catch (InvalidArgumentException) {
            $this->asking = false;
            Pictures::drop($picture === $old ? null : $picture);
            throw ValidationException::withMessages(['startsOn' => __('calendar::make.changed_meanwhile')]);
        }
        if ($old !== null && $old !== $picture) {
            Pictures::drop($old);
        }
        try {
            $said = $publishes ? $waiting->publish($event, $this->me(), $mark) : __($event->draft ? 'calendar::make.saved' : 'calendar::make.changed');
        } catch (Unread) { // in the moment since: what they changed is saved, and it still waits
            $said = __('calendar::make.unread');
        }
        $status = $said.($lost > 0 ? ' '.trans_choice('calendar::going.lost', $lost, ['count' => $lost]) : '');
        session()->flash('status', trim($status.' '.($publishes ? '' : $this->talkAbout($event))));
        $this->redirect($event->url($day));
    }

    /** Everything a browser sent, looked at. */
    private function checked(May $may): When
    {
        $this->title = trim((string) preg_replace('/\s+/u', ' ', $this->title));
        $this->link = trim($this->link);
        $online = in_array($this->where, ['online', 'both'], true);
        $place = in_array($this->where, ['place', 'both'], true);
        $this->validate([
            'title' => ['required', 'string', 'max:120'],
            'line' => ['nullable', 'string', 'max:200'],
            'body' => ['nullable', 'string', 'max:20000'],
            'where' => ['required', 'in:place,online,both,later'],
            'place' => $place ? ['required', 'string', 'max:200'] : ['nullable'],
            'area' => $place && $this->placeHidden ? ['required', 'string', 'max:120'] : ['nullable'],
            'link' => $online && $this->link !== '' ? ['string', 'max:1000', 'url:http,https'] : ['nullable'],
            'every' => ['integer', 'min:1', 'max:366'],
        ] + $this->rulesForUpload(), [
            'title.required' => __('calendar::make.needs_title'), 'place.required' => __('calendar::make.needs_place'), 'area.required' => __('calendar::make.needs_area'), 'link.url' => __('calendar::make.needs_link'),
        ]);
        $me = $this->me();
        $wrong = [];
        if ($online && $this->link !== '' && ! $me->can('post.links') && ($this->event === null || $this->link !== (string) $this->at()->get('link'))) { // one that's there already may stay
            $wrong['link'] = __('calendar::make.no_links');
        }
        if (! $me->can('post.links')) {
            $was = $this->event === null ? null : $this->found();
            $at = $this->event === null ? null : $this->at(); // where it is can be a date's own
            $own = $this->own(); // a place somebody typed before they chose "online" isn't kept, so it's no matter
            foreach (['title' => [$this->title, $was?->title], 'line' => [$this->line, $was?->line], 'place' => [$own['place'], $at?->get('place')], 'area' => [$own['area'], $at?->get('area')]] as $field => [$new, $old]) {
                if (Links::added(e((string) $new), e((string) $old))) {
                    $wrong[$field] = __('calendar::make.no_links');
                }
            }
            if (Links::added($this->body, (string) $was?->body)) {
                $wrong['body'] = __('calendar::make.no_links');
            }
        }
        if ($this->category !== null && app(Categories::class)->get($this->category) === null) {
            $this->category = null;
        }
        $group = $this->group();
        $same = $this->event !== null && $this->found()->group_id === $group?->id; // where it is already, whoever may change it leaves it
        if ($this->for !== 'all' && $group === null || (! $same && ! $may->add($me, $group))) {
            $wrong['for'] = __('calendar::make.not_there');
        } elseif (! $same && $this->event !== null && ! $this->found()->draft && ! $may->freely($me, $group)) {
            $wrong['for'] = __('calendar::make.not_for_all'); // or a group's event would get past the look at it
        }
        if ($group !== null && $group->isPrivate() && ($out = array_diff($this->hosts, $this->members($group, $this->hosts))) !== []) {
            $names = User::query()->whereKey($out)->pluck('display_name')->implode(', ');
            $wrong['who'] = __('calendar::make.host_not_in_group', ['names' => $names]);
        }
        $wrong += $this->wrongSignup($me);
        try {
            $when = $this->toWhen();
        } catch (InvalidArgumentException) {
            $wrong['startsOn'] = __('calendar::make.no_such_time');
        }
        if ($wrong !== [] || ! isset($when)) {
            throw ValidationException::withMessages($wrong);
        }

        return $when;
    }

    /** @return array<string, mixed> */
    private function rulesForUpload(): array
    {
        return ['upload' => $this->me()->can('upload.create') ? ['nullable', 'image', 'mimes:jpeg,jpg,png,gif,webp', 'max:'.min(10240, 1024 * (int) app(Settings::class)->get('uploads.max_mb', 10))] : ['prohibited']];
    }

    /**
     * What's the same for all dates.
     *
     * @param  list<string>  $without
     * @return array<string, mixed>
     */
    private function about(array $without = []): array
    {
        return array_diff_key([
            'title' => $this->title, 'line' => trim($this->line) === '' ? null : trim($this->line), 'body' => $this->body, 'category_id' => $this->category,
            'art' => in_array($this->art, Art::NAMES, true) ? $this->art : null, 'group_id' => $this->group()?->id,
        ], array_flip($without));
    }

    /** @return array<string, mixed> what one date can have of its own, but for the title */
    private function own(): array
    {
        $online = in_array($this->where, ['online', 'both'], true);
        $place = in_array($this->where, ['place', 'both'], true);

        return [
            'place' => $place ? trim($this->place) : null, 'place_hidden' => $place && $this->placeHidden, 'area' => $place && $this->placeHidden ? trim($this->area) : null,
            'online' => $online, 'link' => $online && $this->link !== '' ? $this->link : null, 'link_hidden' => $this->linkHidden,
        ];
    }

    // ---- what's there -----------------------------------------------------------------------------------------------------------------

    /** Somebody began it in one sentence and wanted more choices. */
    private function begun(): void
    {
        $begun = session()->get('calendar.begun');
        if (! is_array($begun)) {
            return;
        }
        session()->forget('calendar.begun');
        $heard = app(Sentence::class)->read((string) $begun['text'], (array) $begun['answers'], $begun['day'], $begun['from'], $begun['to']);
        $this->title = $heard->title;
        $this->category = $begun['category'] ?? $this->category;
        $this->zone = is_string($begun['zone'] ?? null) && Clock::knows($begun['zone']) ? $begun['zone'] : $this->zone;
        [$this->place, $this->link] = [(string) $heard->place, (string) $heard->link];
        [$this->places, $this->guests] = [(string) $heard->places, $heard->place === null ? 0 : 1];
        $this->where = $heard->place !== null ? ($heard->online ? 'both' : 'place') : 'online';
        try {
            $when = $heard->when($this->zone);
            if ($when !== null) {
                $this->fromWhen($when, $when->first);
            }
        } catch (InvalidArgumentException) {
            // then it begins as an empty form does
        }
        if ($heard->times !== null) {
            [$this->until, $this->times] = ['times', $heard->times];
        }
    }

    private function fill0(Occurrence $at): void
    {
        $event = $at->event;
        [$this->title, $this->line, $this->body] = [$at->title(), (string) $event->line, (string) $event->body];
        [$this->category, $this->art, $this->picture] = [$event->category_id, (string) $event->art, $event->picture !== null];
        $this->for = $event->group_id === null ? 'all' : (string) $event->group_id;
        $this->hosts = $event->hosts->modelKeys();
        [$this->place, $this->area, $this->link] = [(string) $at->get('place'), (string) $at->get('area'), (string) $at->get('link')];
        [$this->placeHidden, $this->linkHidden] = [(bool) $at->get('place_hidden'), (bool) ($at->get('link_hidden') ?? true)];
        $this->fromSignup($event);
        $this->fromTalk($event);
        $online = $this->link !== '' || $at->get('online');
        $this->where = $this->place !== '' ? ($online ? 'both' : 'place') : ($online ? 'online' : 'later');
        // A date that was moved has a time of its own, and repeats as the others do
        $rule = $at->time->when();
        $this->fromWhen($at->when->rule === null && $rule->rule !== null ? $at->when : $rule, $at->moved ? $at->when->first : $at->day);
        if ($at->moved && $rule->rule !== null) {
            $this->fromRule($rule->rule, $at->day);
            if ($rule->last !== Day::FOREVER) {
                [$this->until, $this->untilOn] = ['on', Day::text($rule->last)];
            }
        }
    }

    private function repeats(): bool
    {
        $event = $this->found();

        return $event->times->count() > 1 || $event->times->first()?->unit !== null;
    }

    /** Is anything different that a date can have of its own? */
    private function changesDates(Occurrence $at, When $when): bool
    {
        if (! $this->sameTime($at, $when) || trim($this->title) !== $at->title()) {
            return true;
        }
        foreach ($this->own() as $what => $value) {
            $was = $at->get($what);
            if (match ($what) {
                'place_hidden', 'online' => (bool) $was !== (bool) $value && ! ($what === 'online' && $at->get('link') !== null && $value),
                'link_hidden' => $this->link !== '' && (bool) ($was ?? true) !== $value,
                default => (string) $was !== (string) $value,
            }) {
                return true;
            }
        }

        return false;
    }

    /** The same time and the same repeating, as this date has them now. */
    private function sameTime(Occurrence $at, When $when): bool
    {
        $now = $at->when;
        $first = $at->moved ? $now->first : $at->day;

        return [$when->first, $when->from, $when->to, $when->days, $when->zone] === [$first, $now->from, $now->to, $now->days, $now->zone] && ! $this->changesRule($at, $when);
    }

    private function changesRule(Occurrence $at, When $when): bool
    {
        $was = $at->time->when();

        return $when->rule != $was->rule || ($when->rule !== null && $when->last !== $was->last && ! ($this->until === 'on' && $this->untilOn === Day::text($was->last)));
    }

    /** Where the changed date is afterward, for the page that comes next. */
    private function day(Occurrence $at): ?int
    {
        if (! $this->repeats() && $this->repeat === 'never') {
            return null;
        }
        try {
            return $this->scope === 'one' && $this->repeats() ? $at->day : $this->toDay($this->startsOn);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    private function found(): Event
    {
        return once(fn (): Event => Event::query()->with(['times', 'dates', 'group', 'hosts'])->findOrFail($this->event));
    }

    private function at(): Occurrence
    {
        $event = $this->found();
        $reader = app(Reader::class);
        $calendar = new Calendar;
        $day = $this->date === null ? null : Spot::read($this->date);

        return ($day === null ? ($calendar->coming($event, $reader->now, 1, $reader->zone)[0] ?? $calendar->last($event, $reader->zone)) : $calendar->date($event, $day, $reader->zone)) ?? abort(404);
    }

    private function group(): ?Group
    {
        $group = $this->for === 'all' ? null : Group::query()->whereNull('course_id')->find((int) $this->for);

        // The number comes from a browser. Nobody reads a group's name or finds its members by guessing one.
        return $group !== null && (($this->event !== null && $this->found()->group_id === $group->id) || app(May::class)->add($this->me(), $group)) ? $group : null;
    }

    /**
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function members(Group $group, array $ids): array
    {
        return array_values(GroupMember::query()->where('group_id', $group->id)->where('state', 'active')->whereIn('user_id', $ids)->pluck('user_id')->map(intval(...))->all());
    }

    /** @return Collection<int, User> whoever the search finds, and for a group only its members */
    private function people(): Collection
    {
        $group = $this->group();

        return $this->for !== 'all' && $group === null ? new Collection : People::find($this->who, $this->me(), $group, $this->hosts);
    }

    /** "Hudson, New York" of "Harbor Street Bakery, 14 Harbor Street, Hudson, New York": what comes after the street. */
    public static function town(string $place): string
    {
        $parts = array_values(array_filter(array_map(trim(...), explode(',', $place)), fn (string $p) => $p !== ''));
        $street = array_key_last(array_filter($parts, fn (string $p) => preg_match('/\d/', $p) === 1));

        return implode(', ', array_slice($parts, max(1, $street === null ? count($parts) - 1 : $street + 1)));
    }

    private function near(int $days): string
    {
        try {
            return Day::text($this->toDay($this->startsOn) + $days);
        } catch (InvalidArgumentException) {
            return Day::text(app(Reader::class)->today + $days);
        }
    }

    private function weekStart(): int
    {
        return $this->event !== null && ($rule = $this->at()->time->when()->rule) !== null ? $rule->weekStart : app(Reader::class)->weekStart();
    }

    private function me(): User
    {
        $me = auth()->user();
        abort_unless($me instanceof User, 403);

        return $me;
    }

    public function render(May $may, Reader $reader, Words $words, Categories $categories, Art $art): View
    {
        try {
            $when = $this->toWhen();
        } catch (InvalidArgumentException) {
            $when = null;
        }
        $clash = $when === null || $when->isWhole() ? null : Quick::clash($when, $this->event);
        $groups = $may->groups($this->me());
        $now = $this->group();

        return view('calendar::make.form', [
            'when' => $when, 'clash' => $clash, 'reader' => $reader, 'words' => $words, 'categories' => $categories, 'art0' => $art,
            'groups' => $now === null || $groups->contains($now) ? $groups : $groups->concat([$now]), 'forAll' => $may->add($this->me()) || ($this->event !== null && $this->found()->group_id === null),
            'people' => $this->people(), 'run' => User::query()->whereKey($this->hosts)->get()->sortBy(fn (User $u) => array_search($u->id, $this->hosts, true)),
            'draft' => $this->event !== null && $this->found()->draft, 'mayPublish' => $this->event === null || $may->add($this->me(), $now), 'freely' => $may->freely($this->me(), $now), 'old' => $this->event === null ? null : $this->at(), 'uploads' => $this->me()->can('upload.create'),
            'post' => $this->event === null ? null : $this->found()->post_id, 'mayTalk' => app(Discussion::class)->can($this->me(), $now), 'tags' => $this->talk && $now === null ? $this->tagNames() : [],
            'elsewhere' => $this->event !== null && ($this->found()->asked_at ?? $this->found()->changed_at) !== null && $may->manages($this->me()) ? Waiting::elsewhere($this->at(), $reader->zone) : [],
            'dates' => $when?->rule === null ? [] : $this->first($when, 6), 'editor' => self::editor(),
            'signupGroups' => $this->signup && $this->signupFor === 'group' && $this->for === 'all' ? $this->signupGroups($this->me()) : new Collection, 'going' => $this->asking ? app(Crowd::class)->numbers([$this->at()])[Crowd::key($this->at())]->going : 0,
        ]);
    }

    /**
     * Core's editor, without its button for pictures in the text: core only keeps those for posts and articles. In an event nobody
     * else would see one, and it would be gone the next day.
     */
    private static function editor(): string
    {
        // Should a later version call it something else, it's a plain field and still a form
        return (string) preg_replace('/\sdata-upload-url="[^"]*"/', '', (string) rescue(fn (): string => view('forumwright::partials.editor-attrs')->render(), ''));
    }

    /** @return list<int> its first dates, to look at before it's saved */
    private function first(When $when, int $count): array
    {
        $out = [];
        foreach ($when->on($when->first, Day::FOREVER) as $day) {
            $out[] = $day;
            if (count($out) === $count) {
                break;
            }
        }

        return $out;
    }
}
