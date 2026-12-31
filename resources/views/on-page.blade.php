{{-- What's next, on a page of the page builder. One drawing for everybody who may see the same: what's the reader's own (their clock) is times.js' job. --}}
@php
    use Forumwright\Calendar\Going\Crowd;
    use Forumwright\Calendar\Going\Signing;
    use Forumwright\Calendar\OnPage;
    use Forumwright\Calendar\Pages\FilesController;
    $list = $layout === 'compact';
@endphp
@if ($dates !== [] || $d->editing)
<div class="pb-w">
    @include('forumwright::pages.head', ['more' => $c['all'] && $dates !== [] ? $more : null, 'words' => __('calendar::block.all')])
    @if ($dates === [])
        <div class="pb-card pb-none">{{ __('calendar::block.empty.'.$nothing) }} @if ($nothing === 'none')<a href="{{ route('calendar.new') }}" target="_blank" rel="noopener">{{ __('calendar::make.new') }}</a>@endif</div>
    @else
        <style>{!! OnPage::style() !!}</style><script src="{{ FilesController::url('times') }}"></script>
        <div @class(['clb', 'pb-card pb-rows' => $list, 'pb-g3' => ! $list, 'is-one' => ! $list && count($dates) === 1, 'is-two' => ! $list && in_array(count($dates), [2, 4], true)])>
            @foreach ($dates as $o)
                @php
                    [$category, $group] = [$categories->get($o->event->category_id), $c['which'] === 'group' ? null : $groups->get($o->event->group_id)];
                    $going = $numbers[Crowd::key($o)]->going ?? 0;
                    $left = $o->event->signup && $o->event->places !== null && $o->event->signup_for === 'all' && app(Signing::class)->closes($o) > $reader->now ? max(0, $o->event->places - $going) : null;
                    $people = implode(' · ', array_filter([$going > 0 ? trans_choice('calendar::going.going_label', $going, ['count' => $words->number($going)]) : null, $left === null ? null : ($left === 0 ? __('calendar::going.its_full') : trans_choice('calendar::going.left', $left, ['count' => $words->number($left)]))]));
                @endphp
                <a href="{{ $o->url() }}" @class(['pb-row' => $list, 'pb-card pb-tc' => ! $list, 'is-small' => ! $list && count($dates) > 1]) style="{{ $categories->color($o->event) }}">
                    @if ($list)@include('calendar::parts.tile', ['day' => $o->first, 'occurs' => $o])@else<span class="pb-tc-pic">{{ $art->of($o->event, $categories, count($dates) > 1) }}<span class="clb-tags">@if ($category)<span class="pb-chip"><i style="background: {{ $category->color }}"></i><bdi>{{ $category->name }}</bdi></span>@endif @if ($o->isOn($reader->now))<span class="pb-chip clb-live"><i></i><span>{{ __('calendar::messages.now') }}</span></span>@endif</span>@include('calendar::parts.tile', ['day' => $o->first, 'big' => true, 'occurs' => $o])</span>@endif
                    <span class="{{ $list ? 'pb-row-in' : 'pb-tc-in' }}">
                        <span class="{{ $list ? 'pb-row-t' : 'pb-tc-t' }}"><bdi>{{ $o->title() }}</bdi></span>
                        @include('calendar::parts.when', ['lines' => true, 'near' => true])
                        <span class="{{ $list ? 'pb-row-m' : 'clb-more' }}">
                            @if ($list && $o->isOn($reader->now))<span class="clb-live"><i></i>{{ __('calendar::messages.now') }}</span>@endif
                            @if ($list && $category)<span class="pb-dot"><i style="background: {{ $category->color }}"></i><bdi>{{ $category->name }}</bdi></span>@endif
                            @if (! $c['repeats'] && ($rule = $o->time->when()->rule) !== null)<span class="clb-line"><x-fw::icon name="calendar:repeat" :size="17" /><span>{{ $words->rule($rule, $o->time->first_on) }}</span></span>@endif
                            @if ($o->get('place') !== null || $o->isOnline() || $o->placeComes($reader->now))<span class="clb-line">@include('calendar::parts.place', ['size' => 17])</span>@endif
                            @if ($group)<span class="clb-line"><x-fw::icon name="users" :size="17" /><bdi>{{ $group->name }}</bdi></span>@endif
                            @if ($people !== '')<span class="clb-line"><x-fw::icon name="check" :size="17" /><span>{{ $people }}</span></span>@endif
                        </span>
                    </span>
                </a>
            @endforeach
        </div>
        {{ $art->all() }}
    @endif
</div>
@endif
