<?php

namespace Forumwright\Calendar;

use Forumwright\Models\Group;
use Forumwright\Models\GroupMember;
use Forumwright\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** Finds members by their name, for whoever adds a host or somebody who's coming. */
final class People
{
    /**
     * As in core's own search: nobody from another server, and nobody where one blocked the other.
     *
     * @param  Group|null  $group  only its members
     * @param  array<int>  $without
     * @return Collection<int, User>
     */
    public static function find(string $words, User $me, ?Group $group = null, array $without = []): Collection
    {
        $words = addcslashes(ltrim(trim($words), '@'), '%_\\');

        return mb_strlen($words) < 2 ? new Collection : User::query()->active()->fromHere()->whereNotNull('email_verified_at')->whereKeyNot($without)
            ->whereNotIn('id', DB::table('user_blocks')->select('blocked_id')->where('blocker_id', $me->id))->whereNotIn('id', DB::table('user_blocks')->select('blocker_id')->where('blocked_id', $me->id))
            ->where(fn ($q) => $q->whereLike('display_name', $words.'%')->orWhereLike('handle', $words.'%'))
            ->when($group !== null, fn ($q) => $q->whereIn('id', GroupMember::query()->select('user_id')->where('group_id', $group?->id)->where('state', 'active')))
            ->orderBy('display_name')->limit(6)->get();
    }
}
