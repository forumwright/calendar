{{-- Everything that changes when somebody turns a page. The script asks for this part alone (?part=1). --}}
@foreach (['some_wait' => $waiting, 'some_changed' => $changed] as $says => $some)@if ($some->isNotEmpty())<p class="cal-hint cal-waits"><x-fw::icon name="help" size="20" /><span><b>{{ trans_choice('calendar::make.'.$says, $some->count(), ['count' => $words->number($some->count())]) }}</b> @foreach ($some->take(5) as $w)<a href="{{ $w->url() }}"><bdi>{{ $w->title }}</bdi></a>@if (! $loop->last), @endif @endforeach @if ($some->count() > 5)…@endif</span></p>@endif @endforeach

@include('calendar::parts.hero')
@if ($spot->view === 'list')
    <section class="fw-card cal-card is-list">@include('calendar::parts.tools')
        <form class="cal-search" role="search" action="{{ route('calendar.view', ['view' => 'list']) }}" data-cal-search><x-fw::icon name="search" size="19" />
            <input type="search" name="q" value="{{ $spot->search }}" maxlength="80" placeholder="{{ __('calendar::messages.search') }}" aria-label="{{ __('calendar::messages.search') }}">
            @if ($spot->only !== '')<input type="hidden" name="only" value="{{ $spot->only }}">@endif
            @if ($spot->off !== [])<input type="hidden" name="off" value="{{ implode('.', $spot->off) }}">@endif
        </form>
    </section>
    @include('calendar::views.list')
@else
    <section class="fw-card cal-card">@include('calendar::parts.tools')
        @include('calendar::views.'.($spot->view === 'week' || $spot->view === 'day' ? 'days' : $spot->view))
    </section>
    @if ($spot->view === 'month')
        <section class="cal-picked cal-phone" id="cal-picked" aria-labelledby="cal-picked-day">
            <h2 class="cal-h3" id="cal-picked-day">@if ($near = $words->near($picked)){{ $near }}, @endif{{ $words->long($picked) }}</h2>
            @forelse ($onPicked as $o)
                @include('calendar::parts.row')
            @empty
                <p class="fw-card cal-none">{{ __('calendar::messages.nothing_day') }}</p>
            @endforelse
            @if ($left > 0)<p><a class="cal-go" {{ $road->link($spot->to('day', $picked)) }} data-cal>{{ __('calendar::messages.more', ['count' => $words->number($left)]) }}</a></p>@endif
        </section>
    @endif
    @if ($spot->view !== 'year')<div class="cal-phone">@include('calendar::parts.zone')</div>@endif
@endif
{{ $art->all() }}
