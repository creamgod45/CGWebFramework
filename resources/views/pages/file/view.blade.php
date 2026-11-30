@extends('layouts.base-ui-layout')
@section('body')
    @include('partials.file.page', ['file' => $file])
@endsection
