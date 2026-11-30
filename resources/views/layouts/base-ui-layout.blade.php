<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"@if(config('app.render_blade')) data-cg-endpoints="{{ \App\Support\SiteEndpoints::metaName() }}"@endif>
<head>
    <meta charset="utf-8" />

    <meta name="application-name" content="{{ config('app.name') }}" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />

    {{-- 前端錯誤回報的詳細程度對齊後端 APP_DEBUG --}}
    <meta name="app-debug" content="{{ config('app.debug') ? '1' : '0' }}" />

    @if(config('app.render_blade'))
        {{-- renderBlade 的一次性 token；成功渲染後由 JS 就地更新 --}}
        <meta name="render-token" content="{{ \App\Http\Controllers\RenderBladeController::renderBefore() }}" />
        {{-- 端點（render / render token / linker）合併成單一 JSON，meta 名稱為網站專屬。
             讀取入口：resources/js/endpoints.js，用 <html data-cg-endpoints> 找到這個名稱 --}}
        <meta name="{{ \App\Support\SiteEndpoints::metaName() }}" content="{{ \App\Support\SiteEndpoints::metaPayload() }}" />
    @endif

    <title>{{ config('app.name') }}</title>

    <style>
        [x-cloak] {
            display: none !important;
        }
    </style>
    @vite('resources/css/app.css')
</head>

<body class="antialiased">

@if($menuEnable && ! ($hideApplicationMenu ?? false))
    @include('components.layout.menu-bar')
@endif

@yield('body')

{{--
    JS 端用 window.__() 取用的語言群組都要列在這裡。
    漏掉的話 __('file.delete') 會原樣回傳 key，畫面上就看到 "file.delete"。
--}}
@include('partials.translations', ['groups' => ['view', 'validation', 'auth', 'customer', 'file', 'note', 'budget', 'linker']])
@include('partials.notifications')
@include('partials.offline-banner')

@vite('resources/js/app.js')

{{-- OpenObserve RUM（前端監測）。RUM_ENABLED=false 時整段不輸出 --}}
@if(config('rum.enabled'))
    @include('observability.rum')
@endif
</body>
</html>
