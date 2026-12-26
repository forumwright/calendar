<?php

namespace Forumwright\Calendar;

/** "Which dates should change?" */
enum Scope: string
{
    /** Only this one. */
    case One = 'one';

    /** This one and all later ones. */
    case Following = 'following';

    /** All of them. What's already been keeps the time it really had. */
    case All = 'all';
}
