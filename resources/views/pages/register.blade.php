@extends('layouts.base-ui-layout')
@section('body')
    <form class="w-full bg-slate-100" method="POST" action="{{ route('registering') }}" data-register-action="{{ route('registering') }}">
        @csrf
        @include('partials.form-errors')
        {{-- 遠端渲染的 callout 會插進這裡 --}}
        <div id="register-callout"></div>
        <x-forms.input-text name="username">@lang('view.components.name')</x-forms.input-text>
        <x-forms.input-text name="email">@lang('view.components.email')</x-forms.input-text>
        <x-forms.input-password name="password" :maskable="true">@lang('view.components.password')</x-forms.input-password>
        <x-forms.input-password name="password_confirmation" :maskable="true">@lang('view.components.password_confirmation')</x-forms.input-password>
        <div class="form-input-grid">
            <x-forms.submit type="full" event="register">@lang('view.components.register.button')</x-forms.submit>
            <x-forms.submit type="full-link" href="{{ route('login') }}">@lang('view.components.login.button')</x-forms.submit>
        </div>
    </form>
@endsection
