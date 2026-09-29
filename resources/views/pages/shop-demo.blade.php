@extends('layouts.base-ui-layout')

@section('body')
    <div class="cg-shop-demo">
        {!! $cluster->toHtml() !!}
    </div>
@endsection
