{{-- What people posted in the discussion since it began. $talk, $card --}}
@php use Illuminate\Support\Str; @endphp
<section class="fw-card cal-went" aria-labelledby="cal-went-title">
    <div class="cal-coming-top"><h2 class="cal-h2" id="cal-went-title">{{ __('calendar::talk.'.($card->isOver ? 'went' : 'pictures')) }}</h2>
        @if ($talk->mayReply)<x-fw::button look="ghost" icon="image" :href="$talk->post->url().'#reply-body'">{{ __('calendar::talk.add_yours') }}</x-fw::button>@endif</div>
    <ul class="cal-gallery is-{{ count($talk->pictures) }}">@foreach ($talk->pictures as $p)<li><a href="{{ $p->url }}"><img src="{{ $p->src }}" alt="{{ $p->alt !== '' ? $p->alt : __('calendar::talk.picture_by', ['name' => $p->by->display_name ?? __('forumwright::members.deleted_member')]) }}" loading="lazy" decoding="async"><span>@if ($p->by)<x-fw::avatar :member="$p->by" size="26" alt="" />@endif<bdi>{{ $p->words !== '' ? Str::limit($p->words, 60, '…') : ($p->by->display_name ?? '') }}</bdi></span></a></li>@endforeach</ul>
    <p class="cal-muted">{{ __('calendar::talk.pictures_help') }} @if ($talk->all > count($talk->pictures))<a class="cal-tl" href="{{ $talk->post->url() }}">{{ __('calendar::talk.see_all', ['count' => $words->number($talk->all)]) }}</a>@endif</p>
</section>
