@php
    use Forumwright\Calendar\Admin\Overview;
    use Forumwright\Calendar\Look\Art;
    use Forumwright\View\Icons;
@endphp
<x-filament-panels::page>
<div class="cala">
    @if ($first)
        <x-forumwright::admin.hero :hero="$hero"><button type="button" class="fh-do" wire:click="start" wire:loading.attr="disabled">Open the calendar</button></x-forumwright::admin.hero>
        @include('calendar::admin.style')
        <section class="cala-card" aria-labelledby="cala-kinds"><h3 class="cala-head" id="cala-kinds">What do you do together?</h3>
            <div class="cala-six">@foreach (Overview::KINDS as $kind => [$name, $color, $drawing])@php $on = in_array($kind, $picks, true); @endphp
                <button type="button" wire:key="k-{{ $kind }}" wire:click="pick('{{ $kind }}')" aria-pressed="{{ $on ? 'true' : 'false' }}" style="--c: {{ $color }}"><span>{{ $art->draw($drawing, $color) }}</span><b>{{ $name }}</b><span class="cala-tick">@if ($on){{ Icons::svg('check', 16) }}@endif</span></button>
            @endforeach</div></section>
        <section class="cala-card"><h3 class="cala-head" id="cala-who">Who adds events?</h3><div class="cala-form"><div>@include('calendar::admin.who', ['value' => $add, 'to' => 'add', 'roles' => null])</div></div></section>
    @else
        <x-forumwright::admin.hero :hero="$hero"><a class="fh-do" href="{{ route('calendar.new') }}">{{ Icons::svg('plus', 18) }} New event</a></x-forumwright::admin.hero>
        @include('calendar::admin.style')
        @if ($waiting->isNotEmpty())
            <section class="cala-card" aria-labelledby="cala-waiting"><h3 class="cala-head" id="cala-waiting">Waiting for your yes</h3>
                @foreach ($waiting as $w)<div class="cala-row is-waiting" wire:key="w-{{ $w->id }}"><span class="cala-pic">{{ $art->of($w, $categories) }}</span>
                    <div class="cala-say"><p><b><bdi>{{ $w->title }}</bdi></b></p><p class="cala-mu cala-sm">@if ($w->user)From <bdi>{{ $w->user->display_name }}</bdi>, a member for {{ $w->user->created_at?->diffForHumans(null, true) }} · @endif{{ $when($w) }}</p></div>
                    <div class="cala-acts"><a class="cala-btn" href="{{ $w->url() }}">Look at it</a><button type="button" class="cala-btn is-main" wire:click="putUp({{ $w->id }})" wire:loading.attr="disabled">Put it up</button></div></div>@endforeach
            </section>
        @endif
        @if ($changed->isNotEmpty())
            <section class="cala-card" aria-labelledby="cala-changed"><h3 class="cala-head" id="cala-changed">Changed since your yes</h3>
                @foreach ($changed as $w)<div class="cala-row is-waiting" wire:key="y-{{ $w->id }}"><span class="cala-pic">{{ $art->of($w, $categories) }}</span>
                    <div class="cala-say"><p><b><bdi>{{ $w->title }}</bdi></b></p><p class="cala-mu cala-sm"><bdi>{{ $w->changer?->display_name ?? 'Somebody' }}</bdi> changed {{ \Forumwright\Calendar\Making\Waiting::says($w) }} · {{ $w->changed_at->diffForHumans() }}</p></div>
                    <div class="cala-acts"><a class="cala-btn" href="{{ $w->url() }}">Look at it</a><button type="button" class="cala-btn is-main" wire:click="fine({{ $w->id }})" wire:loading.attr="disabled">It’s fine</button></div></div>@endforeach
            </section>
        @endif
        <section class="cala-card" aria-labelledby="cala-cats"><div class="cala-head"><h3 id="cala-cats">Categories</h3>@if ($mayChange)<button type="button" class="cala-btn" wire:click="edit(0)">{{ Icons::svg('plus', 17) }}Category</button>@endif</div>
            @if ($editing === 0)@include('calendar::admin.category')@endif
            @forelse ($categories->shown() as $c)
                <div class="cala-row" wire:key="c-{{ $c->id }}" style="--c: {{ $c->color }}"><span class="cala-pic">{{ $art->draw(in_array($c->art, Art::NAMES, true) ? $c->art : 'table', $c->color) }}</span>
                    <div class="cala-say"><p><i class="cala-dot"></i><b><bdi>{{ $c->name }}</bdi></b></p><p class="cala-mu cala-sm">{{ $c->id < 0 ? 'No sign-ups · by themselves, from '.($owners[$c->id] ?? 'another extension') : ($c->signup ? 'With sign-ups' : 'No sign-ups').(isset($files[$c->id]) ? ' · from a file' : '') }}</p></div>
                    <span class="cala-n"><b>{{ number_format($counts[$c->id] ?? 0) }}</b><small>in {{ $month }}</small></span>
                    @if ($mayChange && $c->id > 0)
                        @php $n = (int) ($events[$c->id] ?? 0); @endphp
                        <div class="cala-menu" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape="open = false"><button type="button" class="cala-dots" aria-label="More about {{ $c->name }}" x-bind:aria-expanded="open" x-on:click="open = ! open">{{ Icons::svg('more', 20) }}</button>
                            <div x-show="open" x-cloak><button type="button" wire:click="edit({{ $c->id }})" x-on:click="open = false">{{ Icons::svg('edit', 18) }}Change it</button>
                                @if (! $loop->first)<button type="button" wire:click="up({{ $c->id }})" x-on:click="open = false">{{ Icons::svg('arrow-up', 18) }}Move up</button>@endif
                                <button type="button" class="is-bad" wire:click="delete({{ $c->id }})" x-on:click="open = false" wire:confirm="{{ 'Delete '.$c->name.'? '.($n === 0 ? 'Nothing is in it.' : ($n === 1 ? 'The event in it stays' : 'The '.number_format($n).' events in it stay').' on the calendar, without a category and its color.') }}">{{ Icons::svg('trash', 18) }}Delete</button></div></div>
                    @endif</div>
                @if ($editing === $c->id)@include('calendar::admin.category')@endif
            @empty<p class="cala-form cala-mu">There’s none yet. A category gives its events a color and a drawing, and people can switch it off in their view.</p>@endforelse
        </section>
    @endif
    {{ $art->all() }}
</div>
</x-filament-panels::page>
