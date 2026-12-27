<?php

namespace Forumwright\Calendar\Making;

use InvalidArgumentException;

/** A yes to something else than what was on the screen: the event has changed since the page was opened. */
final class Unread extends InvalidArgumentException {}
