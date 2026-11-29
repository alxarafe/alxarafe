<!DOCTYPE html>
<html lang="{!! \Alxarafe\Infrastructure\Auth\PreferenceResolver::language(\Alxarafe\Infrastructure\Auth\Auth::$user) !!}">
<head>
    <title>{!! $me->title !!}</title>
    @include('partial.head')
</head>
<body>
    <!-- Header handled by Top Bar -->
    <!-- Header handled by Body Templates -->
    @if ($empty ?? false)
        @include('partial.body_empty')
    @else
        @include('partial.body_standard')
    @endif
    @include('partial.footer')
</body>
</html>
