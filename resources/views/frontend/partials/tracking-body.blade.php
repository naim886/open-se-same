@php
    $customBodyScripts = trim((string) \App\Models\Setting::effective('tracking.body_scripts', ''));

    $alreadyInHead = array_map(
        static fn ($value) => sha1(trim((string) $value)),
        [
            \App\Models\Setting::effective('analytics.meta.pixel_code', ''),
            \App\Models\Setting::effective('analytics.google.tag_code', ''),
            \App\Models\Setting::effective('tracking.header_scripts', ''),
        ]
    );
@endphp

@if($customBodyScripts !== '' && ! in_array(sha1($customBodyScripts), $alreadyInHead, true))
    {!! $customBodyScripts !!}
@endif
