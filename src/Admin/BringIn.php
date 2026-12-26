<?php

namespace Forumwright\Calendar\Admin;

use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Forumwright\Admin\Hero;
use Forumwright\Calendar\Bring\Bringing;
use Forumwright\Calendar\Bring\Reading;
use Forumwright\Calendar\Bring\Unreadable;
use Forumwright\Calendar\Category;
use Forumwright\Calendar\Event;
use Forumwright\Calendar\Look\Color;
use Forumwright\Calendar\Reader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/** Extensions › Calendar › Bring in: a file from another calendar. First what's in it, then on the calendar. */
final class BringIn extends Page
{
    use InAdmin;
    use WithFileUploads;

    private const TAB = 'Bring in';

    private const ALONE = 'Bring events in';

    public const MOST = 5000;

    private const MB = 5;

    protected string $view = 'calendar::admin.bring-in';

    protected static ?string $title = 'Calendar';

    protected static ?string $slug = 'calendar/bring-in';

    protected static ?int $navigationSort = 68;

    /** @var TemporaryUploadedFile|null */
    public $upload = null;

    /** @var array{name: string, kb: int, new: int, changed: int, same: int, private: int, unread: list<array{title: string, why: string}>, missed: int}|null what's in the file */
    #[Locked]
    public ?array $found = null;

    /** A category's number, or "new" */
    public string $category = '';

    public string $name = '';

    /** How far it is; null: not begun */
    #[Locked]
    public ?int $at = null;

    #[Locked]
    public int $file = 0;

    public function mount(): void
    {
        $this->category = (string) (Category::query()->orderBy('position')->orderBy('id')->value('id') ?? 'new');
    }

    public function updatedUpload(Bringing $bringing): void
    {
        [$this->found, $this->at] = [null, null];
        $this->validate(['upload' => ['required', 'file', 'max:'.self::MB * 1024, 'extensions:ics,ical,icalendar']], ['upload.max' => self::tooBig(), 'upload.*' => Unreadable::WHY['file']]);
        try {
            $read = $this->read();
        } catch (Unreadable $no) {
            $this->addError('upload', $no->getMessage());
            $this->upload = null;

            return;
        }
        $n = count($read->events);
        if ($n > self::MOST) {
            $this->addError('upload', number_format($n).' events are too many for one file. '.number_format(self::MOST).' go at a time.');
            $this->upload = null;

            return;
        }
        $what = array_count_values($bringing->look($read->events)) + [Bringing::NEW => 0, Bringing::CHANGED => 0, Bringing::SAME => 0];
        $this->found = [
            'name' => mb_substr($this->upload->getClientOriginalName(), 0, 190), 'kb' => (int) ceil($this->upload->getSize() / 1024), 'new' => $what[Bringing::NEW], 'changed' => $what[Bringing::CHANGED], 'same' => $what[Bringing::SAME],
            'private' => $read->private, 'unread' => array_slice($read->unread, 0, 20), 'missed' => count($read->unread),
        ];
        if ($this->name === '' && $read->name !== '') {
            $this->name = mb_substr($read->name, 0, 60);
        }
    }

    public function begin(): void
    {
        if ($this->found === null || $this->at !== null) {
            return;
        }
        if ($this->found['new'] > 0 && $this->category === 'new') {
            $this->name = trim((string) preg_replace('/\s+/u', ' ', $this->name));
            $this->validate(['name' => ['required', 'string', 'max:60']], ['name.required' => 'Give the new category a name.']);
            $used = Category::query()->pluck('color')->all();
            $this->category = (string) (Category::query()->firstOrCreate(['name' => $this->name], [
                'color' => array_values(array_diff(Color::PICKS, $used))[0] ?? Color::PICKS[0], 'art' => 'field', 'signup' => false, 'position' => 1 + (int) Category::query()->max('position'),
            ]))->id;
        }
        DB::table('forumwright_calendar_files')->upsert([['name' => $this->found['name'], 'user_id' => self::who()?->id, 'at' => now()]], ['name'], ['user_id', 'at']);
        $this->file = (int) DB::table('forumwright_calendar_files')->where('name', $this->found['name'])->value('id');
        $this->at = 0;
    }

    /** The page asks for the next few by itself, so a small host is never busy for long. Whoever closes it can begin again: what's there stays. */
    public function step(Bringing $bringing): void
    {
        $me = self::who();
        if ($this->found === null || $this->at === null || $me === null) {
            return;
        }
        $events = $this->read()->events;
        $this->at = $bringing->some($events, $this->at, $this->file, Category::query()->find((int) $this->category), $me->id);
        if ($this->at < count($events)) {
            return;
        }
        $n = $this->found['new'] + $this->found['changed'];
        $this->upload->delete();
        [$this->upload, $this->found, $this->at] = [null, null, null];
        Notification::make()->title($n === 1 ? 'One event is on the calendar.' : number_format($n).' events are on the calendar.')->success()->send();
    }

    public function again(): void
    {
        [$this->upload, $this->found, $this->at] = [null, null, null];
        $this->resetErrorBag();
    }

    public function takeOut(int $file): void
    {
        $n = Bringing::takeOut($file);
        Notification::make()->title($n === 1 ? 'One event is off the calendar.' : number_format($n).' events are off the calendar.')->success()->send();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $files = DB::table('forumwright_calendar_files as f')->leftJoin('users as u', 'u.id', '=', 'f.user_id')->orderByDesc('f.at')->orderByDesc('f.id')->limit(50)->get(['f.id', 'f.name', 'f.at', 'u.display_name']);
        $of = fn (): Collection => Event::query()->whereIn('file_id', $files->pluck('id'))->groupBy('file_id')->selectRaw('file_id, count(*) as n')->toBase()->pluck('n', 'file_id');
        $events = $files->isEmpty() ? new Collection : $of();
        $said = $files->isEmpty() ? new Collection : DB::table('forumwright_calendar_answers as a')->join('forumwright_calendar_events as e', 'e.id', '=', 'a.event_id')->whereIn('e.file_id', $files->pluck('id'))->groupBy('e.file_id')->select('e.file_id')->selectRaw('count(distinct '.DB::getQueryGrammar()->wrap('a.user_id').') as n')->pluck('n', 'file_id');

        return ['bytes' => self::bytes(), 'tooBig' => self::tooBig(), 'files' => $files, 'events' => $events, 'said' => $said, 'categories' => Category::query()->orderBy('position')->orderBy('id')->get(), 'hero' => $this->hero($files->count(), (int) $events->sum())];
    }

    private function hero(int $files, int $events): Hero
    {
        if ($this->found !== null) {
            $all = $this->found['new'] + $this->found['changed'] + $this->found['same'];
            $part = $all === 0 ? 100 : (int) floor(($this->at ?? 0) / $all * 100);

            return $this->band($this->found['name'], $this->at === null ? 'Have a look at what’s in it. Nothing is on the calendar yet.' : 'You can leave this page open and wait. Whoever closes it can begin again.', ['wait', $this->at === null ? 'Not yet' : 'Coming in'],
                $this->at === null ? [['v' => Hero::short($all), 't' => $all === 1 ? 'event in it' : 'events in it']] : [['v' => $part.'%', 'p' => $part, 't' => 'are there', 'c' => 'wait']]);
        }

        return $this->band('Events from another calendar', 'Holidays, a club’s plan, or the calendar you had before.', $files === 0 ? ['off', 'Nothing yet'] : ['ok', $files === 1 ? 'One file' : number_format($files).' files'],
            $files === 0 ? [] : [['v' => Hero::short($events), 't' => $events === 1 ? 'event from files' : 'events from files', 'c' => 'ok']]);
    }

    /** What this server takes, and many small ones only take two. */
    private static function bytes(): int
    {
        return (int) min(self::MB * 1048576, UploadedFile::getMaxFilesize());
    }

    private static function tooBig(): string
    {
        return number_format(self::bytes() / 1048576).' MB at most. A part of it goes too: nothing is there twice.';
    }

    private function read(): Reading
    {
        return new Reading((string) $this->upload?->get(), Reader::site());
    }
}
