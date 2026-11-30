@extends('layouts.app')

{{-- 通用頁面 view：傳入一個 Page（或任何元件節點）就會套上版型輸出 --}}
@section('title', method_exists($page, 'getTitle') ? $page->getTitle().' · '.config('app.name') : config('app.name'))

@section('body')
    {{ $page }}
@endsection
