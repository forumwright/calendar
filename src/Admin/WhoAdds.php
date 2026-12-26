<?php

namespace Forumwright\Calendar\Admin;

use Forumwright\Access\Effect;
use Forumwright\Access\RoleEditor;
use Forumwright\Calendar\May;
use Forumwright\Models\Role;
use Forumwright\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * "Who adds events?", as the owner picks it. It's two rights of the Member role and nothing beside them: the page with the roles says
 * the same, and can say more, such as "new members suggest, regulars add".
 */
final class WhoAdds
{
    /** way => the right that goes with it */
    public const WAYS = ['team' => null, 'ask' => May::SUGGEST, 'all' => May::ADD];

    public static function now(): string
    {
        $has = DB::table('role_permissions')->where('role_id', self::members()->id ?? 0)->where('scope', '')->where('effect', Effect::Allow->value)->whereIn('permission', [May::SUGGEST, May::ADD])->pluck('permission')->all();

        return in_array(May::ADD, $has, true) ? 'all' : ($has === [] ? 'team' : 'ask');
    }

    /** Core's own way to change a role, with its checks and its entry under "Who did what". */
    public static function set(User $me, string $way): void
    {
        $role = self::members();
        if ($role === null || ! array_key_exists($way, self::WAYS) || $way === self::now()) {
            return;
        }
        DB::transaction(function () use ($me, $role, $way): void {
            foreach ([May::SUGGEST, May::ADD] as $right) {
                app(RoleEditor::class)->setEffect($me, $role, $right, self::WAYS[$way] === $right ? Effect::Allow : null);
            }
        });
    }

    private static function members(): ?Role
    {
        return Role::query()->where('key', 'member')->first();
    }
}
