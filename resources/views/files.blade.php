@push('head')
    <link rel="stylesheet" href="{{ \Forumwright\Calendar\Pages\FilesController::url('look') }}">
    <script src="{{ \Forumwright\Calendar\Pages\FilesController::url('times') }}"></script>
    <script type="module" src="{{ \Forumwright\Calendar\Pages\FilesController::url('script') }}"></script>
@endpush
