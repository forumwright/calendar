{{-- One event as a row with its picture. $o, and $dated when no day stands above it --}}
@php $group = $o->event->group_id === null ? null : $groups->get($o->event->group_id); @endphp
<a @class(['fw-card cal-row', 'is-off' => $o->isCanceled()]) href="{{ $o->url() }}" @if ($look = $o->short()) data-cal-short="{{ $look }}" @endif style="{{ $categories->color($o->event) }}">
    <span class="cal-row-art">{{ $art->of($o->event, $categories) }}@if ($o->isOn($reader->now))<span class="cal-live"><i></i><span>{{ __('calendar::messages.now') }}</span></span>@endif</span>
    <span class="cal-row-in">
        <small class="cal-row-when">@if (($dated ?? false) && ! ($o->isLong() && $o->last > $o->first)){{ $words->near($o->first) ?? $words->short($o->first) }} · @endif @if ($o->isLong()){{ $o->last > $o->first ? ($o->isWhole() ? __('calendar::messages.all_day_from', ['days' => $words->days($o->first, $o->last)]) : $words->days($o->first, $o->last)) : __('calendar::messages.all_day') }}@else<time datetime="{{ gmdate('Y-m-d\TH:i\Z', $o->start) }}">{{ $words->span((int) $o->from, (int) $o->to) }}</time>@endif @if ($o->moved && ! $o->isCanceled())<em>{{ $words->movedFrom($o) }}</em>@endif</small>
        <b dir="auto">{{ $o->title() }}</b>
        @include('calendar::parts.yours')
        <small class="cal-row-where">@if ($o->isCanceled()){{ __('calendar::messages.canceled_short') }}@else @include('calendar::parts.place') @endif @if ($group)<span class="cal-group"><x-fw::icon name="users" size="13" />{{ $group->name }}</span>@endif</small>
    </span>
    @if ($o->event->draft)<span class="cal-row-end"><span class="cal-state is-draft"><x-fw::icon name="edit" size="14" />{{ __('calendar::make.draft') }}</span></span>@elseif ($o->isCanceled())<span class="cal-row-end"><span class="cal-state is-off"><x-fw::icon name="calendar:ban" size="14" />{{ __('calendar::messages.canceled') }}</span></span>@else
        @php $key = \Forumwright\Calendar\Going\Crowd::key($o); @endphp
        @if (isset($said[$key]) || ($faces[$key] ?? []) !== [])<span class="cal-row-end">@include('calendar::going.state', ['place' => $said[$key] ?? null])@include('calendar::going.faces', ['people' => $faces[$key] ?? [], 'going' => $numbers[$key]->going ?? 0])</span>@endif
    @endif
</a>
