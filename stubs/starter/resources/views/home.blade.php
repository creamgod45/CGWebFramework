@extends('layouts.app')

@section('body')
    {{-- 每個節點都實作 Htmlable，直接輸出即可 --}}
    {{ $page }}
@endsection
