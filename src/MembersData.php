<?php

namespace Forumwright\Calendar;

use Forumwright\Calendar\Dates\Day;
use Forumwright\Calendar\Going\Signing;
use Forumwright\Calendar\Telling\News;
use Forumwright\Calendar\Telling\Reminders;
use Forumwright\Content\RichText;
use Forumwright\Extend\BaseExtender;
use Forumwright\Extensions\Extension;
use Forumwright\Members\ExportingAccount;
use Forumwright\Models\User;
use Forumwright\Privacy\PersonalData as Data;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\DB;

/** What's kept about members: in their own download, and what erasing an account does with it. */
final class MembersData extends BaseExtender
{
    public static function declare(Data $data): Data
    {
        return $data
            ->notAbout('What kinds of events there are.', 'forumwright_calendar_categories')
            ->notAbout('Groups in which everybody may add events.', 'forumwright_calendar_groups')
            ->table('forumwright_calendar_events', ['user_id' => Data::CLEAR, 'canceled_by' => Data::CLEAR, 'changed_by' => Data::CLEAR])
            ->table('forumwright_calendar_hosts', ['user_id' => Data::DELETE])
            ->table('forumwright_calendar_times', ['canceled_by' => Data::CLEAR])
            ->table('forumwright_calendar_dates', ['canceled_by' => Data::CLEAR])
            ->table('forumwright_calendar_answers', ['user_id' => Data::DELETE, 'said_by' => 'Says that somebody was added or taken off by a host, and didn’t say it themselves. It points at the emptied account.'])
            ->table('forumwright_calendar_regulars', ['user_id' => Data::DELETE])
            ->table('forumwright_calendar_feeds', ['user_id' => Data::DELETE])
            ->table('forumwright_calendar_files', ['user_id' => Data::CLEAR])
            ->notInDownload('Files the team brought events in from: their names, and when. The events are the community’s.', 'forumwright_calendar_files')
            ->notInDownload('The secret address of their own calendar. Whoever has the file could read along with it.', 'forumwright_calendar_feeds')
            ->table('forumwright_calendar_members', ['user_id' => Data::DELETE])
            ->table('forumwright_calendar_reminds', ['user_id' => Data::DELETE])
            ->table('forumwright_calendar_thanks', ['user_id' => Data::DELETE])
            ->table('forumwright_calendar_news', ['by_id' => Data::CLEAR])
            ->table('forumwright_calendar_news_people', ['user_id' => Data::DELETE])
            ->notAbout('Which reminders are out.', 'forumwright_calendar_sent')
            ->notInDownload('Who still has to hear something about an event. It’s empty again minutes later.', 'forumwright_calendar_news_people')
            ->during(self::takeBackTheirWords(...))
            ->during(self::giveUpTheirPlaces(...))
            ->during(self::leaveTheirEvents(...))
            ->inDownload('calendar/events.json', 'forumwright_calendar_events', 'forumwright_calendar_hosts', 'forumwright_calendar_times', 'forumwright_calendar_dates')
            ->inDownload('calendar/going.json', 'forumwright_calendar_answers', 'forumwright_calendar_regulars')
            ->inDownload('calendar/reminders.json', 'forumwright_calendar_members', 'forumwright_calendar_reminds', 'forumwright_calendar_thanks', 'forumwright_calendar_news');
    }

    /**
     * Their events go on with the other hosts. Where there's no other, the event waits for somebody to look after it. It isn't
     * canceled: sixty people may be going, and that's for a person to decide.
     */
    public static function leaveTheirEvents(User $user): void
    {
        $theirs = DB::table('forumwright_calendar_hosts')->select('event_id')->where('user_id', $user->id);
        $others = DB::table('forumwright_calendar_hosts')->select('event_id')->where('user_id', '!=', $user->id);
        // A draft nobody else runs was never seen by anybody else
        Event::query()->where('draft', true)->whereIn('id', $theirs)->whereNotIn('id', $others)->delete();
        Event::query()->whereIn('id', $theirs)->whereNotIn('id', $others)->whereNotNull('next_until')->whereNull('needs_host_at')
            ->toBase()->update(['needs_host_at' => now()]);
    }

    /** What they wrote to everybody who was going. That an event was canceled still has to reach people, whoever did it. */
    public static function takeBackTheirWords(User $user): void
    {
        DB::table('forumwright_calendar_news')->where('by_id', $user->id)->where('what', News::WROTE)->delete();
    }

    /** Where there's a limit, somebody may be waiting for the place that's free now. */
    public static function giveUpTheirPlaces(User $user): void
    {
        $events = DB::table('forumwright_calendar_answers')->select('event_id')->where('user_id', $user->id)->union(DB::table('forumwright_calendar_regulars')->select('event_id')->where('user_id', $user->id));
        foreach (Event::query()->whereNotNull('places')->whereNotNull('next_until')->whereIn('id', $events)->get() as $event) {
            app(Signing::class)->leave($event, $user->id);
        }
    }

    public function boot(Application $app, Extension $extension): void
    {
        $app['events']->listen(ExportingAccount::class, function (ExportingAccount $export): void {
            $me = $export->user->id;
            $said = [];
            foreach (['answers' => 'day', 'regulars' => 'since'] as $table => $day) {
                foreach (DB::table('forumwright_calendar_'.$table.' as a')->join('forumwright_calendar_events as e', 'e.id', '=', 'a.event_id')->where('a.user_id', $me)->orderBy('a.id')->select('a.*', 'e.title')->lazy(500) as $row) {
                    $said[] = array_filter([
                        'event' => $row->title, 'date' => $table === 'answers' ? substr((string) $row->day, 0, 10) : null, 'every_date_from' => $table === 'regulars' ? substr((string) $row->since, 0, 10) : null,
                        'until' => $table === 'regulars' && ! str_starts_with((string) $row->until, '9999') ? substr((string) $row->until, 0, 10) : null,
                        'answer' => $row->answer ?? 'going', 'said_by' => isset($row->said_by) ? 'a host' : 'you', 'on_the_waiting_list' => (bool) $row->waiting, 'guests' => (int) $row->guests, 'said_at' => (string) $row->at,
                    ], fn (mixed $v) => $v !== null);
                }
            }
            if ($said !== []) {
                $export->zip->addFromString('calendar/going.json', (string) json_encode($said, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            }
            $title = fn (string $table) => DB::table($table.' as a')->join('forumwright_calendar_events as e', 'e.id', '=', 'a.event_id')->orderBy('a.id');
            $chose = DB::table('forumwright_calendar_members')->where('user_id', $me)->first();
            $told = array_filter([
                'minutes_before' => $chose === null || $chose->remind === null ? null : Reminders::read($chose->remind), 'about_new_events' => $chose === null ? null : (bool) $chose->new_events,
                'for_single_events' => $title('forumwright_calendar_reminds')->where('a.user_id', $me)->get(['e.title', 'a.remind'])->map(fn (object $r) => ['event' => $r->title, 'minutes_before' => Reminders::read($r->remind)])->all() ?: null,
                'thanked_the_hosts' => $title('forumwright_calendar_thanks')->where('a.user_id', $me)->get(['e.title', 'a.day'])->map(fn (object $r) => ['event' => $r->title, 'date' => substr((string) $r->day, 0, 10)])->all() ?: null,
                'wrote_to_everybody' => $title('forumwright_calendar_news')->where('a.by_id', $me)->where('a.what', News::WROTE)->get(['e.title', 'a.text', 'a.at'])->map(fn (object $r) => ['event' => $r->title, 'words' => $r->text, 'at' => (string) $r->at])->all() ?: null,
            ], fn (mixed $v) => $v !== null);
            if ($told !== []) {
                $export->zip->addFromString('calendar/reminders.json', (string) json_encode($told, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            }
            $events = [];
            $theirs = Event::query()->with('times')->where(fn ($q) => $q->where('user_id', $me)->orWhereIn('id', DB::table('forumwright_calendar_hosts')->select('event_id')->where('user_id', $me)));
            foreach ($theirs->lazyById(200) as $event) {
                $events[] = [
                    'title' => $event->title, 'text' => $event->user_id === $me ? trim($event->line."\n".RichText::plain((string) $event->body)) : null, 'made_by_you' => $event->user_id === $me, 'canceled' => $event->canceled_at?->toIso8601String(), 'waits_for_the_team' => $event->asked_at !== null, 'sent_back_because' => $event->refused,
                    'when' => $event->times->map(fn (Time $t) => array_filter([
                        'from' => Day::text($t->first_on), 'until' => $t->last_on === Day::FOREVER ? 'no end' : Day::text($t->over_on),
                        'starts' => $t->from_minute === null ? 'all day' : sprintf('%02d:%02d', intdiv($t->from_minute, 60), $t->from_minute % 60), 'time_zone' => $t->zone,
                        'repeats' => $t->when()->rule?->ical($t->first_on), 'place' => $t->place, 'link' => $t->link,
                    ], fn (mixed $v) => $v !== null))->all(),
                ];
            }
            if ($events !== []) {
                $export->zip->addFromString('calendar/events.json', (string) json_encode($events, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            }
        });
    }
}
