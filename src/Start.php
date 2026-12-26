<?php

namespace Forumwright\Calendar;

use Forumwright\Calendar\Going\Known;
use Forumwright\Calendar\Look\Art;
use Forumwright\Calendar\Look\Categories;
use Forumwright\Calendar\Look\Mailed;
use Forumwright\Calendar\Look\Robots;
use Forumwright\Calendar\Sources\Sources;
use Forumwright\Calendar\Talk\Around;
use Forumwright\Extend\BaseExtender;
use Forumwright\Extensions\Extension;
use Forumwright\Models\Group;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Http\Events\RequestHandled;

/** One of each for the whole page, so its parts don't ask for the same things again. */
final class Start extends BaseExtender
{
    public function register(Application $app, Extension $extension): void
    {
        $app->scoped(Reader::class, function (Application $app): Reader {
            $user = $app['auth']->user();

            return new Reader($user instanceof User ? $user : null, $app->make(Settings::class));
        });
        $app->scoped(Seen::class);
        $app->scoped(May::class);
        $app->scoped(Known::class);
        $app->scoped(Words::class);
        $app->scoped(Categories::class);
        $app->scoped(Art::class);
        $app->scoped(Around::class);
        $app->scoped(Sources::class);
    }

    public function boot(Application $app, Extension $extension): void
    {
        $app['events']->listen(RequestHandled::class, Robots::class);
        // A picture that not everybody may see anymore leaves the public disk at once, and not with the next day's sweep
        Event::updated(function (Event $event): void {
            if ($event->picture !== null && $event->wasChanged(['group_id', 'draft'])) {
                app(Mailed::class)->sweep();
            }
        });
        Group::updated(function (Group $group): void {
            if ($group->wasChanged('visibility')) {
                app(Mailed::class)->sweep();
            }
        });
    }
}
