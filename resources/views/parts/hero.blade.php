@if ($empty)
    <section class="cal-hero is-empty">
        <div class="cal-say"><h1>{{ $canAdd ? __('calendar::messages.first_title') : __('calendar::messages.nothing_yet') }}</h1><p>{{ $canAdd ? __('calendar::messages.first_help') : __('calendar::messages.nothing_yet_help') }}</p>
            @if (! $canAdd && $hears !== null)<form class="cal-acts" method="post" action="{{ route('calendar.hear') }}">@csrf<input type="hidden" name="on" value="{{ $hears ? 0 : 1 }}"><button type="submit" class="cal-white" aria-pressed="{{ $hears ? 'true' : 'false' }}"><x-fw::icon :name="$hears ? 'check' : 'bell'" size="18" />{{ __('calendar::tell.hear') }}</button></form>@endif
            @if ($canAdd)<p class="cal-acts"><a class="cal-white" href="{{ route('calendar.new') }}" @if ($quick) data-cal-new @endif><x-fw::icon name="plus" size="18" />{{ __('calendar::make.new') }}</a>@if ($bringsIn)<a class="cal-white is-clear" href="{{ \Forumwright\Calendar\Admin\BringIn::getUrl(panel: 'admin') }}"><x-fw::icon name="upload" size="18" />{{ __('calendar::make.bring') }}</a>@endif</p>@endif</div>
        <div class="cal-pile" aria-hidden="true">@foreach ([['stage', '#6b3fd4'], ['table', '#0a746c'], ['trophy', '#2b59c3']] as [$name, $color])<span>{{ $art->draw($name, $color) }}</span>@endforeach</div>{{-- look: three drawings in colors of their own, there are no categories yet --}}
    </section>
    @if ($canAdd)
        <section aria-labelledby="cal-ideas"><h2 class="cal-h2" id="cal-ideas">{{ __('calendar::messages.first_from') }}</h2>
            <div class="cal-ideas">@foreach (['week' => ['mug', '#ad4f08'], 'meetup' => ['table', '#0a746c'], 'days' => ['trophy', '#2b59c3']] as $like => [$name, $color])<a class="fw-card" href="{{ route('calendar.new', ['like' => $like]) }}"><span>{{ $art->draw($name, $color) }}</span><b>{{ __('calendar::messages.first_ideas.'.$like)[0] }}</b><small>{{ __('calendar::messages.first_ideas.'.$like)[1] }}</small></a>@endforeach</div></section>{{-- look: the same three --}}
    @endif
@else
    <section class="cal-hero">
        <div class="cal-say"><h1>{{ __('calendar::messages.title') }}</h1><p>{{ __('calendar::messages.about') }}</p>
            <p class="cal-acts">@if ($canAdd)<a class="cal-white" href="{{ route('calendar.new') }}" @if ($quick) data-cal-new @endif><x-fw::icon name="plus" size="18" /><span>{{ __('calendar::make.new') }}</span></a>@endif<a class="cal-white is-clear" href="{{ route('calendar.subscribe') }}" rel="nofollow" data-cal-box><x-fw::icon name="calendar:follow" size="18" /><span>{{ __('calendar::feed.subscribe') }}</span></a></p></div>
        @if ($now)
            <a class="cal-now" href="{{ $now->url() }}" @if ($look = $now->short()) data-cal-short="{{ $look }}" @endif style="{{ $categories->color($now->event) }}">
                <span class="cal-now-art">{{ $art->of($now->event, $categories) }}<span class="cal-live"><i></i>{{ __('calendar::messages.now') }}</span></span>
                <span class="cal-now-in"><b dir="auto">{{ $now->title() }}</b><small>@include('calendar::parts.until', ['o' => $now])@if (($there = $numbers[\Forumwright\Calendar\Going\Crowd::key($now)]->going ?? 0) > 0) · {{ trans_choice('calendar::going.there_now', $there, ['count' => $words->number($there)]) }}@endif</small>
                    <span class="cal-line"><i style="inline-size: {{ round(($reader->now - $now->start) / max(1, $now->end - $now->start) * 100) }}%"></i></span></span>
            </a>
        @endif
        @if ($next)
            <a class="cal-now is-next" href="{{ $next->url() }}" @if ($look = $next->short()) data-cal-short="{{ $look }}" @endif style="{{ $categories->color($next->event) }}">
                <span class="cal-now-top">{{ $forYou ? __('calendar::going.for_you') : __('calendar::messages.coming_up') }}</span>
                @include('calendar::parts.tile', ['day' => $next->first, 'occurs' => $next])
                <span class="cal-now-in"><b dir="auto">{{ $next->title() }}</b><small @if (! $reader->own && ! $next->isWhole()) data-cal-next="{{ $next->start }},{{ $reader->now }}" data-cal-near="{{ json_encode([__('calendar::messages.today'), __('calendar::messages.tomorrow')]) }}" @endif>{{ $words->near($next->first) ?? $words->day($next->first, 'EEEE') }}, {{ $next->isWhole() ? __('calendar::messages.all_day') : $words->clock((int) $next->from) }}</small>
                    <small class="cal-count"><x-fw::icon name="calendar:hourglass" size="14" />{{ __('calendar::messages.in_time', ['time' => $words->until($next->start)]) }}</small></span>
            </a>
        @endif
    </section>
@endif
