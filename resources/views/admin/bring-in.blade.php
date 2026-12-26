@php use Forumwright\View\Icons; @endphp
<x-filament-panels::page>
<div class="cala">
    <x-forumwright::admin.hero :hero="$hero" />
    @include('calendar::admin.style')
    <section class="cala-card"><h3 class="cala-head">From another calendar</h3><div class="cala-form">
        @if ($found === null)
            <div x-data="{ over: false, big: false }"><label class="cala-drop" x-bind:class="over && 'is-over'" x-on:change.capture="big = $refs.file.files[0]?.size > {{ $bytes }}; if (big) $event.stopPropagation()" x-on:dragover.prevent="over = true" x-on:dragleave="over = false" x-on:drop.prevent="over = false; $refs.file.files = $event.dataTransfer.files; $refs.file.dispatchEvent(new Event('change'))">
                <input type="file" x-ref="file" wire:model="upload" accept=".ics,.ical,text/calendar">{{ Icons::svg('upload', 30) }}<b wire:loading.remove wire:target="upload">Choose a file, or drop it here</b><b wire:loading wire:target="upload">Reading it…</b><span class="cala-mu">Every calendar can save one. Its name ends in .ics.</span></label>
                <p class="cala-err" role="alert" x-show="big" x-cloak>{{ $tooBig }}</p>
                @error('upload')<p class="cala-err" role="alert" x-show="! big">{{ $message }}</p>@enderror</div>
            <p>What’s marked private in it stays out, and so does who was invited.</p>
        @elseif ($at !== null)
            @php $all = $found['new'] + $found['changed'] + $found['same']; @endphp
            <div class="cala-bar" role="progressbar" aria-label="Bringing in" aria-valuemin="0" aria-valuemax="{{ $all }}" aria-valuenow="{{ $at }}"><i style="inline-size: {{ $all === 0 ? 100 : round($at / $all * 100) }}%"></i></div>
            <p wire:key="at-{{ $at }}" x-init="$wire.step()">{{ number_format($at) }} of {{ number_format($all) }}</p>
        @else
            <div class="cala-drop is-here">{{ Icons::svg('calendar', 30) }}<b dir="auto">{{ $found['name'] }}</b><span class="cala-mu">{{ number_format($n = $found['new'] + $found['changed'] + $found['same']) }} {{ $n === 1 ? 'event' : 'events' }} · {{ number_format($found['kb']) }} KB</span></div>
            <div class="cala-found">@foreach ([['new', 'New', $found['new']], ['', 'Here already, will be updated', $found['changed']], ['bad', 'Can’t be read', $found['missed']]] as [$kind, $says, $n])<div @class(['is-'.$kind => $kind !== '' && $n > 0])><b>{{ number_format($n) }}</b><span>{{ $says }}</span></div>@endforeach</div>
            @if ($found['same'] > 0 || $found['private'] > 0)<p>@if ($found['same'] > 0){{ $found['same'] === 1 ? 'One is' : number_format($found['same']).' are' }} here already and the same as last time. @endif @if ($found['private'] > 0){{ $found['private'] === 1 ? 'One is' : number_format($found['private']).' are' }} marked private in the file, and {{ $found['private'] === 1 ? 'stays' : 'stay' }} out.@endif</p>@endif
            @if ($found['unread'] !== [])<details class="cala-unread"><summary>What can’t be read, and why</summary><ul>@foreach ($found['unread'] as $u)<li><b><bdi>{{ $u['title'] }}</bdi></b> {{ $u['why'] }}</li>@endforeach @if ($found['missed'] > count($found['unread']))<li>And {{ number_format($found['missed'] - count($found['unread'])) }} more.</li>@endif</ul></details>@endif
            @if ($found['new'] > 0)
                <div><span class="cala-lab" id="cala-into">Put {{ $found['changed'] + $found['same'] > 0 ? 'the new ones' : 'them' }} in</span><div class="cala-chips" role="radiogroup" aria-labelledby="cala-into">
                    @foreach ($categories as $c)<button type="button" role="radio" wire:key="into-{{ $c->id }}" style="--c: {{ $c->color }}" aria-checked="{{ $category === (string) $c->id ? 'true' : 'false' }}" wire:click="$set('category', '{{ $c->id }}')"><i class="cala-dot"></i><bdi>{{ $c->name }}</bdi></button>@endforeach
                    <button type="button" role="radio" aria-checked="{{ $category === 'new' ? 'true' : 'false' }}" wire:click="$set('category', 'new')">{{ Icons::svg('plus', 16) }}A new one</button></div>
                    @if ($category === 'new')<input class="cala-in cala-newname" type="text" wire:model="name" maxlength="60" aria-label="The new category’s name" placeholder="Holidays">@error('name')<p class="cala-err" role="alert">{{ $message }}</p>@enderror @endif</div>
            @endif
            <p class="cala-note">{{ Icons::svg('info', 18) }}<span>Bring the same file in again next year, and nothing is there twice. Every event has a mark of its own that we remember. What you change here stays, unless the file changes it too.</span></p>
            @php $n = $found['new'] + $found['changed']; @endphp
            <div class="cala-acts is-wide">@if ($n > 0)<button type="button" class="cala-btn is-main" wire:click="begin" wire:loading.attr="disabled">{{ $n === 1 ? 'Bring in one event' : 'Bring in '.number_format($n).' events' }}</button>@endif<button type="button" class="cala-btn is-quiet" wire:click="again">Choose another file</button></div>
        @endif
    </div></section>
    @if ($files->isNotEmpty() && $found === null)
        <section class="cala-card" aria-labelledby="cala-files"><h3 class="cala-head" id="cala-files">Brought in before</h3>
            @foreach ($files as $f)@php [$n, $people] = [(int) ($events[$f->id] ?? 0), (int) ($said[$f->id] ?? 0)]; @endphp
                <div class="cala-row" wire:key="f-{{ $f->id }}"><div class="cala-say"><p><b><bdi>{{ $f->name }}</bdi></b></p><p class="cala-mu cala-sm">{{ number_format($n) }} {{ $n === 1 ? 'event' : 'events' }} · {{ ($at0 = \Illuminate\Support\Carbon::parse($f->at))->diffInSeconds(now()) < 60 ? 'just now' : $at0->diffForHumans() }}@if ($f->display_name), by <bdi>{{ $f->display_name }}</bdi>@endif</p></div>
                    <button type="button" class="cala-btn" wire:click="takeOut({{ $f->id }})" wire:confirm="{{ 'Take '.($n === 1 ? 'the event' : 'all '.number_format($n).' events').' from '.$f->name.' off the calendar?'.($people > 0 ? ' '.($people === 1 ? 'One person has' : number_format($people).' people have').' said whether they come.' : '').' This can’t be undone, but the file can be brought in again.' }}">Take them out</button></div>@endforeach
        </section>
    @endif
</div>
</x-filament-panels::page>
