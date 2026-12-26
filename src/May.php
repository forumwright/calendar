<?php

namespace Forumwright\Calendar;

use Forumwright\Access\AccessResolver;
use Forumwright\Groups\GroupAccess;
use Forumwright\Models\Group;
use Forumwright\Models\GroupMember;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/** Who may add and change events. Asked for every button, and again when it's pressed. */
final class May
{
    public const ADD = 'calendar.add';

    /** Add one that waits until somebody of the team has looked at it. */
    public const SUGGEST = 'calendar.suggest';

    public const MANAGE = 'calendar.manage';

    /** Categories, settings, and bringing in a file. */
    public const SETUP = 'calendar.setup';

    /** A club's whole season fits in, a machine's nonsense doesn't. */
    public const AN_HOUR = 60;

    /** @var array<int, Collection<int, Group>> */
    private array $groups = [];

    /** @var array<int, bool> */
    private array $everyone = [];

    public function __construct(private readonly AccessResolver $access, private readonly GroupAccess $members, private readonly Seen $seen, private readonly Settings $settings) {}

    /** Add an event: for everybody, or for this group. One for everybody may have to wait for a yes, see freely(). */
    public function add(?User $user, ?Group $group = null): bool
    {
        if ($user === null || ! $user->hasVerifiedEmail() || ! $this->seen->open($user)) {
            return false;
        }
        if ($group !== null) {
            return $group->course_id === null && ($this->inGroup($user, $group) || ($this->manages($user) && $this->members->canView($user, $group)));
        }

        return $this->access->can($user, self::SUGGEST) || $this->freely($user);
    }

    /** Is it on the calendar at once, without anybody looking at it first? In a group that's up to whoever runs it. */
    public function freely(User $user, ?Group $group = null): bool
    {
        return $group !== null ? $this->add($user, $group) : $this->access->can($user, self::ADD) || $this->manages($user);
    }

    /** Whoever runs it, and everybody who may post in it once they let them. */
    private function inGroup(User $user, Group $group): bool
    {
        return $this->members->canModerate($user, $group) || ($this->members->canPost($user, $group) && $this->everyone($group));
    }

    /** Do those who run the group let everybody in it add events? */
    public function everyone(Group $group): bool
    {
        return $this->everyone[$group->id] ??= DB::table('forumwright_calendar_groups')->where('group_id', $group->id)->exists();
    }

    public function letEverybody(Group $group, bool $may): void
    {
        $table = DB::table('forumwright_calendar_groups');
        $may ? $table->insertOrIgnore(['group_id' => $group->id]) : $table->where('group_id', $group->id)->delete();
        $this->everyone[$group->id] = $may;
        $this->groups = [];
    }

    /** Add one anywhere at all: is there a button? */
    public function addAnywhere(?User $user): bool
    {
        return $user !== null && ($this->add($user) || ($user->hasVerifiedEmail() && $this->seen->open($user) && $this->groups($user)->isNotEmpty()));
    }

    /**
     * The groups this member may add events to: those they run, and those that let everybody in them.
     *
     * @return Collection<int, Group>
     */
    public function groups(User $user): Collection
    {
        if (! isset($this->groups[$user->id])) {
            $theirs = GroupMember::query()->select('group_id')->where('user_id', $user->id)->where('state', 'active')
                ->where(fn ($q) => $q->whereIn('role', [GroupMember::OWNER, GroupMember::MODERATOR])->orWhereIn('group_id', DB::table('forumwright_calendar_groups')->select('group_id')));
            $found = Group::query()->whereNull('course_id')->whereIn('id', $theirs)->orderBy('name')->limit(200)->get();
            $this->members->preload($user, $found);
            // Somebody who doesn't run it is only among them when it lets everybody
            $this->groups[$user->id] = $found->filter(fn (Group $g) => $this->members->canModerate($user, $g) || $this->members->canPost($user, $g))->values();
        }

        return $this->groups[$user->id];
    }

    /** Change it, cancel it, bring it back: its hosts, whoever runs its group, and the team. Nobody who can't even see it. */
    public function change(Event $event, ?User $user): bool
    {
        if ($user === null || ! $user->hasVerifiedEmail() || ! $this->seen->may($event, $user)) {
            return false;
        }

        return $this->seen->runs($event, $user) || $this->manages($user) || ($event->group !== null && $this->members->canModerate($user, $event->group));
    }

    /** Say whether they come. Whoever runs it always can. */
    public function sign(Event $event, ?User $user): bool
    {
        if ($user === null || ! $user->hasVerifiedEmail() || ! $event->signup || $event->draft || ! $this->seen->may($event, $user)) {
            return false;
        }

        return $this->seen->runs($event, $user) || match ($event->signup_for) {
            'group' => $event->signup_group_id !== null && GroupMember::query()->where('group_id', $event->signup_group_id)->where('user_id', $user->id)->where('state', 'active')->exists(),
            'hosts' => false, // they're added
            default => true,
        };
    }

    /** Read who's coming, and not only how many. The owner's choice; members when they made none. */
    public function names(Event $event, ?User $user, bool $going): bool
    {
        return match ($this->settings->get('forumwright-calendar.people', 'members')) {
            'everybody' => true,
            'going' => $going || $this->change($event, $user),
            'hosts' => $this->change($event, $user),
            default => $user !== null,
        };
    }

    /** Counts one more that's being added. False when that's too many in an hour; the team adds as many as it likes. */
    public function count(User $user): bool
    {
        return $this->manages($user) || RateLimiter::attempt('calendar-add:'.$user->id, self::AN_HOUR, fn () => true, 3600) !== false;
    }

    public function manages(?User $user): bool
    {
        return $user !== null && $this->access->can($user, self::MANAGE);
    }

    public function setsUp(?User $user): bool
    {
        return $user !== null && $this->access->can($user, self::SETUP);
    }
}
