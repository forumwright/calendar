@php
    use Forumwright\Calendar\Going\Crowd;
    use Forumwright\Calendar\Look\Road;
    use Forumwright\Calendar\Pages\InGroup;
    use Illuminate\Support\HtmlString;
    $add = route('calendar.new', ['group' => $group->slug]);
    $key = $lead === null ? '' : Crowd::key($lead);
@endphp
<div class="calendar" id="cal-events" data-cal-ours="{{ route('calendar.index') }}">
@if ($bare)
    <div class="fw-card cal-nothing"><x-fw::icon name="calendar" size="34" /><h2 class="cal-h2">{{ $canAdd ? __('calendar::group.first') : __('calendar::messages.nothing_yet') }}</h2><p>{{ $canAdd ? __('calendar::group.first_help') : __('calendar::messages.nothing_yet_help') }}</p>
        @if ($canAdd)<x-fw::button :href="$add"><x-fw::icon name="plus" size="18" />{{ __('calendar::make.new') }}</x-fw::button>@endif</div>
@else
    <div class="cal-ours">
        <div class="cal-col">
            @if ($lead)
                <section class="fw-card cal-lead-one" style="{{ $categories->color($lead->event) }}" aria-labelledby="cal-lead-one">
                    <div class="cal-look-art">{{ $art->of($lead->event, $categories, false) }}@include('calendar::parts.tile', ['day' => $lead->first, 'big' => true, 'occurs' => $lead])@if ($lead->isOn($reader->now))<span class="cal-live"><i></i>{{ __('calendar::messages.now') }}</span>@endif</div>
                    <div class="cal-look-in">
                        <div><p class="cal-muted">{{ __($lead->isOn($reader->now) ? 'calendar::group.now' : 'calendar::group.next') }}</p><h2 class="cal-h2" id="cal-lead-one" dir="auto">{{ $lead->title() }}</h2></div>
                        <p class="cal-fact"><x-fw::icon name="clock" size="18" />@include('calendar::parts.when', ['o' => $lead])</p>
                        @if ($lead->get('place') !== null || $lead->isOnline() || $lead->placeComes($reader->now))<p class="cal-fact">@include('calendar::parts.place', ['o' => $lead, 'size' => 18])</p>@endif
                        @php [$going, $people] = [$numbers[$key]->going ?? 0, $faces[$key] ?? []]; @endphp
                        @if ($lead->event->signup && ($going > 0 || $lead->event->places !== null))<p class="cal-fact">@if ($people !== [])@include('calendar::going.faces', ['size' => 30])@else<x-fw::icon name="users" size="18" />@endif<span>{{ $words->crowd($people, $going) }}@if ($lead->event->places !== null)<small>{{ __('calendar::going.places', ['going' => $words->number($going), 'places' => $words->number($lead->event->places)]) }}</small>@endif @if (($waiting = $numbers[$key]->waiting ?? 0) > 0)<small>{{ trans_choice('calendar::going.some_wait_in', $waiting, ['count' => $words->number($waiting)]) }}</small>@endif</span></p>@endif
                        <p class="cal-acts"><x-fw::button :href="$lead->url()">{{ __('calendar::messages.open') }}</x-fw::button>@include('calendar::going.state', ['place' => $said[$key] ?? null])</p>
                    </div>
                </section>
            @endif
            <section class="cal-col" aria-labelledby="cal-then">
                <div class="cal-then"><h2 class="cal-h3" id="cal-then">{{ $picked !== null ? __('calendar::group.from', ['day' => $words->long($picked)]) : __($lead ? 'calendar::group.after' : 'calendar::messages.coming_up') }}</h2>
                    @if ($picked !== null)<a class="cal-go" href="{{ InGroup::url($group) }}">{{ __('calendar::group.to_today') }}</a>@endif</div>
                @forelse ($rows as $o)
                    @include('calendar::parts.row', ['dated' => true])
                @empty
                    <p class="fw-card cal-none">{{ __($picked === null ? 'calendar::group.nothing_else' : 'calendar::group.nothing_from') }}</p>
                @endforelse
                @if ($further)<p class="cal-further"><a class="fw-btn fw-btn-ghost" {!! Road::href(InGroup::url($group, $further)) !!}>{{ __('calendar::messages.show_more') }}</a></p>@endif
                @include('calendar::parts.zone')
            </section>
        </div>
        <aside class="cal-col">
            @if ($canAdd)<x-fw::button :href="$add" class="cal-ours-new"><x-fw::icon name="plus" size="18" />{{ __('calendar::group.new') }}</x-fw::button>@endif
            <section class="fw-card cal-ours-box" aria-labelledby="cal-ours-month">
                <div class="cal-then"><h2 class="cal-h3" id="cal-ours-month">{{ $words->day($one, 'MMMMy') }}</h2><span class="cal-ours-turn">
                    @if ($before !== null)<a class="cal-round" {!! Road::href(InGroup::url($group, $before)) !!} aria-label="{{ __('calendar::group.month_before') }}"><x-fw::icon name="chevron-left" size="20" /></a>@else<span class="cal-round is-end" aria-hidden="true"><x-fw::icon name="chevron-left" size="20" /></span>@endif
                    @if ($after !== null)<a class="cal-round" {!! Road::href(InGroup::url($group, $after)) !!} aria-label="{{ __('calendar::group.month_after') }}"><x-fw::icon name="chevron-right" size="20" /></a>@else<span class="cal-round is-end" aria-hidden="true"><x-fw::icon name="chevron-right" size="20" /></span>@endif</span></div>
                @include('calendar::parts.mini', ['of' => $one, 'pick' => $picked ?? 0, 'leads' => fn (int $day): HtmlString => new HtmlString($road->has($day, $day) ? Road::href(InGroup::url($group, $day)) : '')])
            </section>
            @if ($runs || $staff !== [])
                <section class="fw-card cal-ours-box" aria-labelledby="cal-ours-who"><h2 class="cal-h3" id="cal-ours-who">{{ __('calendar::group.who') }}</h2>
                    <p class="cal-muted">{{ __($everyone ? 'calendar::group.who_all' : 'calendar::group.who_staff') }} @if ($staff !== []){{ __('calendar::group.who_changes', ['names' => \Forumwright\Calendar\Words::and($staff)]) }}@endif</p>
                    @if ($runs)<a class="cal-go" href="{{ $group->url() }}?tab=manage#cal-adding">{{ __('calendar::group.change') }}</a>@endif</section>
            @endif
        </aside>
    </div>
@endif
{{ $art->all() }}
</div>
