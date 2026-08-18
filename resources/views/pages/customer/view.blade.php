@extends('layouts.base-ui-layout')
@section('body')
    @include('partials.customer.page', ['customer' => $customer])
@endsection
