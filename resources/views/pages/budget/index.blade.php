@extends('layouts.base-ui-layout')
@section('body')
    <div class="budget-page">
        @include('partials.budget.dashboard.realtime')
        @include('partials.budget.form')
    </div>
@endsection
