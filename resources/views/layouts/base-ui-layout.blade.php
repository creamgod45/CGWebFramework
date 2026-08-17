<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8" />

    <meta name="application-name" content="{{ config('app.name') }}" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />

    @if(config('app.render_blade'))
        {{-- renderBlade 的一次性 token 與端點；成功渲染後由 JS 就地更新 --}}
        <meta name="render-token" content="{{ \App\Http\Controllers\RenderBladeController::renderBefore() }}" />
        <meta name="render-url" content="{{ route('renderBlade') }}" />
    @endif

    <title>{{ config('app.name') }}</title>

    <style>
        [x-cloak] {
            display: none !important;
        }
    </style>
    @filamentStyles
    @vite('resources/css/app.css')
</head>

<body class="antialiased">

@if($menuEnable)
    @include('components.layout.menu-bar')
@endif

@yield('body')

@include('partials.translations', ['groups' => ['view', 'validation', 'auth']])
@include('partials.notifications')

@filamentScripts
@vite('resources/js/app.js')
</body>
</html>
