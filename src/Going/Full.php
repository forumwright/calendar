<?php

namespace Forumwright\Calendar\Going;

use RuntimeException;

/** It isn't possible: there's no room, and nobody can wait for it. Or somebody has said no already. */
final class Full extends RuntimeException
{
    /**
     * @param  string  $what  full: for them. guests: for one more they'd bring. fewer: a host wants fewer places than are taken.
     *                        taken_off: a host took them off. said_no: a host adds somebody who can't come
     * @param  int|null  $day  on which date, when it isn't on all of them
     */
    public function __construct(public readonly string $what, public readonly ?int $day = null, public readonly int $taken = 0)
    {
        parent::__construct('Not possible: '.$what);
    }
}
