@extends('layouts.base-ui-layout')
@section('body')
    <form class="w-full bg-slate-100" method="POST" action="{{ route('logging') }}" data-register-action="{{ route('register') }}">
        @csrf
        @include('partials.form-errors')
        <x-forms.input-text name="username">@lang('view.components.name')</x-forms.input-text>
        <x-forms.input-text name="email">@lang('view.components.email')</x-forms.input-text>
        <x-forms.input-password name="password" :maskable="true">@lang('view.components.password')</x-forms.input-password>
        <x-forms.input-checkbox name="remember" >@lang('view.components.remember')</x-forms.input-checkbox>
        <div class="form-input-grid">
            <x-forms.submit type="full" event="login">@lang('view.components.login.button')</x-forms.submit>
            <x-forms.submit type="full-link" href="{{ route('register') }}">@lang('view.components.register.button')</x-forms.submit>
        </div>
    </form>
@endsection
