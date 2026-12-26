{{-- What people say in its discussion. $talk, $event, $reader --}}
@php use Forumwright\Content\RichText; @endphp
<section class="fw-card cal-talk" aria-labelledby="cal-talk-title">
    <div class="cal-coming-top"><h2 class="cal-h3" id="cal-talk-title"><x-fw::icon name="chat" size="19" />{{ __('calendar::talk.title') }}@if ($talk->post->replies_count > 0) <span>{{ $words->number($talk->post->replies_count) }}</span>@endif</h2>
        <a class="cal-tl" href="{{ $talk->post->url() }}"><span class="cal-long">{{ __('calendar::talk.go') }}</span><span class="cal-brief">{{ __('calendar::going.see_all') }}</span></a></div>
    @if ($talk->last === [])<p class="cal-muted">{{ __('calendar::talk.nobody') }}</p>
    @else<ul>@foreach ($talk->last as $r)<li>@if ($r->author)<x-fw::avatar :member="$r->author" size="38" alt="" />@endif<div>
            <p class="cal-by">@if ($r->author)<a href="{{ $r->author->profileUrl() }}"><b>{{ $r->author->display_name }}</b></a>@else<b>{{ __('forumwright::members.deleted_member') }}</b>@endif @if ($event->hosts->contains($r->user_id))<span class="cal-chip">{{ __('calendar::talk.host') }}</span>@endif <a class="cal-muted" href="{{ $talk->post->url() }}#r{{ $r->id }}"><time datetime="{{ $r->created_at?->toIso8601String() }}">{{ $r->created_at?->diffForHumans() }}</time></a></p>
            @php $text = RichText::plain((string) $r->body); @endphp<p dir="auto">{{ $text === '' ? __('calendar::talk.only_picture') : \Illuminate\Support\Str::limit($text, 280, '…') }}</p></div></li>@endforeach</ul>@endif
    @if ($talk->mayReply)<a class="cal-write" href="{{ $talk->post->url() }}#reply-body"><x-fw::avatar :member="$reader->user" size="36" alt="" /><span>{{ __('calendar::talk.write') }}</span></a>
    @elseif ($reader->user === null)<p class="cal-muted"><a class="cal-tl" href="{{ route('register') }}">{{ __('calendar::going.join') }}</a> {{ __('calendar::talk.join_to_write') }}</p>@endif
</section>
