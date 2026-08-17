@extends('layouts.base-ui-layout')
@php
    $user = auth()->user();
    $avatar = $user->avatarUrl();
@endphp
@section('body')
    <form class="w-full bg-slate-100" method="POST" action="{{ route('profile.update') }}"
          enctype="multipart/form-data">
        @csrf
        @include('partials.form-errors')

        {{-- 未驗證時直接把 callout 顯示在表單頂部，動作走 POST verification.send --}}
        @if(! $user->hasVerifiedEmail())
            @include('partials.notify.notification', [
                'payload' => \App\Support\Notify::callout(
                    __('auth.verification.notice', ['email' => $user->email]),
                    fn ($c) => $c
                        ->warning()
                        ->title(__('auth.verification.title'))
                        ->stay(false)
                        ->action('resend', fn ($a) => $a
                            ->label(__('auth.registered.resend'))
                            ->url(route('verification.send')))
                ),
            ])
        @endif

        <div class="form-input-grid">
            <label>@lang('view.components.avatar')</label>
            <div class="profile-avatar">
                @if($avatar)
                    <img src="{{ $avatar }}" alt="{{ $user->name }}" class="profile-avatar-image">
                @else
                    <span class="profile-avatar-empty">{{ Str::upper(Str::substr($user->name, 0, 1)) }}</span>
                @endif
            </div>
        </div>

        <x-forms.input-file name="avatar" accept="image/jpeg,image/png,image/webp">
            @lang('view.components.avatar_upload')
        </x-forms.input-file>

        @if($avatar)
            <x-forms.input-checkbox name="remove_avatar">
                @lang('view.components.avatar_remove')
            </x-forms.input-checkbox>
        @endif

        <x-forms.input-text name="name" :value="old('name', $user->name)">
            @lang('view.components.name')
        </x-forms.input-text>

        {{-- username 與 email 不在這頁改：前者是登入識別、後者要重新驗證 --}}
        <x-forms.input-text name="username" :value="$user->username" disabled readonly>
            @lang('view.components.username')
        </x-forms.input-text>

        <x-forms.input-text name="email" :value="$user->email" disabled readonly>
            @lang('view.components.email')
        </x-forms.input-text>

        <div class="form-input-grid">
            <x-forms.submit type="full" submit>@lang('profile.save')</x-forms.submit>
            <x-forms.submit type="full-link" href="{{ route('demo.email.invite') }}" target="_blank">
                @lang('profile.preview_invite')
            </x-forms.submit>
        </div>
    </form>
@endsection
