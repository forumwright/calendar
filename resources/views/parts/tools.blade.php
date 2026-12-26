@php $steps = ['back' => $spot->step(-1), 'forward' => $spot->step(1)]; @endphp
<div class="cal-bar">
    <div class="cal-turn">
        @foreach ($steps as $way => $to)
            @if ($to && $road->leads($to))<a class="cal-round" {{ $road->link($to) }} data-cal data-cal-way="{{ $way }}" aria-label="{{ __('calendar::messages.'.$way) }}"><x-fw::icon :name="$way === 'back' ? 'chevron-left' : 'chevron-right'" size="20" /></a>
            @else<span class="cal-round is-end" aria-hidden="true"><x-fw::icon :name="$way === 'back' ? 'chevron-left' : 'chevron-right'" size="20" /></span>@endif
        @endforeach
        <h2 class="cal-title" id="cal-title" tabindex="-1" data-cal-label="{{ $label }}" data-cal-view="{{ $spot->view }}" data-cal-here="{{ $spot->url() }}">@isset($small)<span class="cal-wide">{{ $label }}</span><span class="cal-phone">{{ $small }}</span>@else{{ $label }}@endisset</h2>
        <a class="fw-btn fw-btn-ghost cal-today" {{ $road->link($spot->to($spot->view, $reader->today)) }} data-cal>{{ __('calendar::messages.today') }}</a>
    </div>
    <nav class="cal-seg" aria-label="{{ __('calendar::messages.view') }}">
        @foreach (\Forumwright\Calendar\Look\Spot::VIEWS as $view)
            {{-- From a month to a week: the chosen day's, or today's when it's in it. --}}
            <a {{ $road->link($spot->to($view, $on = $view === 'list' ? $reader->today : ($picked ?? $spot->day))) }} data-cal @if ($view === 'week') data-cal-day="{{ \Forumwright\Calendar\Dates\Day::text($on) }}" @endif @if ($spot->view === $view) aria-current="page" @endif>{{ __('calendar::messages.views.'.$view) }}</a>
        @endforeach
    </nav>
</div>
@if ($categories->shown()->isNotEmpty() || $reader->user)
    <div class="cal-filter">
        @if ($reader->user)
            <div class="cal-seg is-soft" role="group" aria-label="{{ __('calendar::messages.which') }}">
                @foreach (['' => 'messages.everything', 'mine' => 'going.im_going'] + ($groups->isEmpty() ? [] : ['groups' => 'messages.my_groups']) as $which => $name)<a role="button" href="{{ $spot->only($which)->url() }}" rel="nofollow" data-cal data-cal-only="{{ $which }}" aria-pressed="{{ $spot->only === $which ? 'true' : 'false' }}">{{ __('calendar::'.$name) }}</a>@endforeach
            </div>
        @endif
        @if ($categories->shown()->isNotEmpty())
            {{-- Buttons, and not links: with six of them there would be 64 addresses for every page, and somebody who follows them all. --}}
            <form class="cal-cats" role="group" action="{{ strtok($spot->url(), '?') }}" aria-label="{{ __('calendar::messages.categories') }}">
                @foreach (['day' => $spot->picked === null ? '' : \Forumwright\Calendar\Dates\Day::text($spot->picked), 'only' => $spot->only, 'q' => $spot->search] as $name => $value)@if ($value !== '')<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endif @endforeach
                @foreach ($categories->shown() as $c)<button class="cal-cat" style="--c: {{ $c->color }}" name="off" value="{{ implode('.', $spot->without($c->id)->off) }}" data-cal data-cal-cat="{{ $c->id }}" aria-pressed="{{ in_array($c->id, $spot->off, true) ? 'false' : 'true' }}"><i></i>{{ $c->name }}</button>@endforeach
            </form>
        @endif
        @if ($hears !== null)<form class="cal-hear" method="post" action="{{ route('calendar.hear') }}">@csrf<input type="hidden" name="on" value="{{ $hears ? 0 : 1 }}"><button type="submit" class="cal-round" aria-pressed="{{ $hears ? 'true' : 'false' }}" aria-label="{{ __('calendar::tell.hear') }}" title="{{ __('calendar::tell.hear') }}"><x-fw::icon name="bell" size="19" /></button></form>@endif
    </div>
@endif
