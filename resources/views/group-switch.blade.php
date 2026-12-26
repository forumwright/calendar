{{-- On a group's Manage page, for whoever runs it. --}}
@if ($group->course_id === null)<livewire:forumwright-calendar-everybody :group="$group->id" :key="'calendar-everybody-'.$group->id" />@endif
