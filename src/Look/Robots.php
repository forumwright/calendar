<?php

namespace Forumwright\Calendar\Look;

use Illuminate\Foundation\Http\Events\RequestHandled;

/**
 * Asks search engines and other crawlers to leave out the dated pages: a calendar has one for every day there is, and all they show stands on the
 * events' own pages. Those stay open, and so does /calendar itself. The feeds have to: calendar programs mind robots.txt as well.
 */
final class Robots
{
    private const OUT = ['/calendar/month', '/calendar/week', '/calendar/day', '/calendar/list', '/calendar/year', '/calendar/subscribe', '/calendar?', '/groups/*from='];

    public function __invoke(RequestHandled $done): void
    {
        $says = $done->request->routeIs('forumwright.robots') ? (string) $done->response->getContent() : '';
        // A site that search engines are asked to stay away from says so in one line, and needs no more
        if (str_starts_with($says, "User-agent: *\n") && ! str_contains($says, "\nDisallow: /\n")) {
            $done->response->setContent(substr_replace($says, 'Disallow: '.implode("\nDisallow: ", self::OUT)."\n", strlen("User-agent: *\n"), 0));
        }
    }
}
