<?php

namespace Forumwright\Calendar\Admin;

use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Forumwright\Admin\Hero;
use Forumwright\Admin\Pages\Roles;
use Forumwright\Calendar\Look\Mailed;
use Forumwright\Calendar\OnPage;
use Forumwright\Calendar\Reader;
use Forumwright\Settings\Settings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Extensions › Calendar › Settings. Few of them: a new one needs a reason that a better start can't take away. */
final class Setup extends Page
{
    use InAdmin;

    private const TAB = 'Settings';

    private const ALONE = 'Calendar settings';

    protected string $view = 'calendar::admin.setup';

    protected static ?string $title = 'Calendar';

    protected static ?string $slug = 'calendar/settings';

    protected static ?int $navigationSort = 69;

    /** @var array{week: int, menu: bool, guests: bool, people: string, add: string} */
    public array $set = ['week' => 1, 'menu' => true, 'guests' => true, 'people' => 'members', 'add' => 'team'];

    public function mount(Settings $settings, Reader $reader): void
    {
        $this->set = [
            'week' => $reader->weekStart(), 'menu' => (bool) $settings->get('forumwright-calendar.menu', true), 'guests' => (bool) $settings->get('forumwright-calendar.guests', true),
            'people' => (string) $settings->get('forumwright-calendar.people', 'members'), 'add' => WhoAdds::now(),
        ];
    }

    public function save(Settings $settings, Reader $reader): void
    {
        $me = self::who();
        abort_unless($me !== null && self::canAccess(), 403);
        if (in_array((int) $this->set['week'], [0, 1, 6], true) && (int) $this->set['week'] !== $reader->weekStart()) { // until somebody picks one it follows the language
            $settings->set('forumwright-calendar.week_start', (int) $this->set['week']);
        }
        $settings->set('forumwright-calendar.menu', (bool) $this->set['menu']);
        $settings->set('forumwright-calendar.guests', (bool) $this->set['guests']);
        app(Mailed::class)->sweep(); // without guests, no picture is for everybody
        OnPage::changed();
        if (in_array($this->set['people'], ['members', 'going', 'hosts'], true)) {
            $settings->set('forumwright-calendar.people', $this->set['people']);
        }
        try {
            WhoAdds::set($me, (string) $this->set['add']);
        } catch (AuthorizationException|ValidationException $e) {
            $this->set['add'] = WhoAdds::now();
            Notification::make()->title('Saved, but for who adds events')->body($e->getMessage())->warning()->send();

            return;
        }
        Notification::make()->title('Saved.')->success()->send();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $follow = Hero::count('forumwright-calendar-feeds', DB::table('forumwright_calendar_feeds')->where('asked_at', '>=', now()->subDays(8))->select('id'));
        $open = $this->set['guests'];

        return [
            'roles' => Roles::canAccess() ? Roles::getUrl() : null,
            'hero' => $this->band(
                $open ? 'Everybody can open your calendar' : 'Your calendar is for members',
                ['team' => 'The team adds events.', 'ask' => 'Members suggest events, and the team says yes.', 'all' => 'Members add events.'][$this->set['add']] ?? '',
                $open ? ['ok', 'Open'] : ['off', 'Members only'],
                [['v' => Hero::short($follow), 't' => $follow === 1 ? 'calendar follows along' : 'calendars follow along']],
            ),
        ];
    }
}
