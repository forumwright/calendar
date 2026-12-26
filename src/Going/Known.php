<?php

namespace Forumwright\Calendar\Going;

use Forumwright\Members\Connections;
use Forumwright\Members\Mutes;
use Forumwright\Models\User;
use Illuminate\Support\Facades\DB;

/** Who a reader knows: the ones they follow, and their connections. Never somebody they muted, or where one blocked the other. */
final class Known
{
    /** Of more than that, the ones they followed last. */
    private const MOST = 2000;

    /** @var array<int, array<int, true>> */
    private array $ids = [];

    public function __construct(private readonly Connections $connections, private readonly Mutes $mutes) {}

    /** @return array<int, true> */
    public function ids(?User $reader): array
    {
        return $reader === null ? [] : $this->ids[$reader->id] ??= $this->find($reader);
    }

    /** @return array<int, true> */
    private function find(User $reader): array
    {
        $follows = DB::table('follows')->where('follower_id', $reader->id)->whereNotNull('accepted_at')->orderByDesc('id')->limit(self::MOST)->pluck('followee_id');
        $known = array_fill_keys(array_map(intval(...), [...$this->connections->connectedIds($reader), ...$follows]), true);
        if ($known === []) {
            return [];
        }
        $not = DB::table('user_blocks')->where('blocker_id', $reader->id)->pluck('blocked_id')->concat(DB::table('user_blocks')->where('blocked_id', $reader->id)->pluck('blocker_id'))
            ->concat($this->mutes->of($reader)['person'] ?? []);

        return array_diff_key($known, array_fill_keys(array_map(intval(...), $not->all()), true));
    }
}
