@extends('layouts.base-ui-layout')

@section('body')
    <main class="mx-auto grid max-w-7xl gap-6 px-4 py-8">
        {!! $content->toHtml() !!}

        @include('pages.table-demo._linker')
    </main>
@endsection
