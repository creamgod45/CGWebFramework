<!DOCTYPE html>
{{-- @cgEndpoints / @cgRuntime：renderBlade 與 Linker 的端點設定與一次性 token --}}
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @cgEndpoints>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    {{-- 前端錯誤回報的詳細程度對齊 APP_DEBUG --}}
    <meta name="app-debug" content="{{ config('app.debug') ? '1' : '0' }}">
    @cgRuntime

    <title>@yield('title', config('app.name'))</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased dark:bg-slate-950 dark:text-slate-100">
    <main class="mx-auto max-w-5xl px-4 py-10">
        @yield('body')
    </main>
</body>
</html>
