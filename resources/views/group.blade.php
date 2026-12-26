{{-- The tab in a group. Core gives $group and $reader, who is a member and not the calendar's own. --}}
@include('calendar::files')
@include('calendar::in-group', app(\Forumwright\Calendar\Pages\InGroup::class)->page($group))
