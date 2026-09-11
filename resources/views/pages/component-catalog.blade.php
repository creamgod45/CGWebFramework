@extends('layouts.base-ui-layout')

@section('body')
    <div class="cg-catalog-showcase">
        {!! $cluster->toHtml() !!}
    </div>
@endsection
