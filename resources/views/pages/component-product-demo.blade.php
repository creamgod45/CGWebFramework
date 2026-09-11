@extends('layouts.base-ui-layout')

@section('body')
    <div class="cg-product-demo">
        {!! $cluster->toHtml() !!}
    </div>
@endsection
