@extends('layouts.base-ui-layout')
@section('body')
    <div class="cg-demo">
        @include('partials.notify.notification', [
            'payload' => \App\Support\Notify::callout(
                __('auth.verification.notice', ['email' => auth()->user()->email]),
                fn ($c) => $c
                    ->warning()
                    ->title(__('auth.verification.title'))
                    ->stay(false)
                    ->action('resend', fn ($a) => $a
                        ->label(__('auth.registered.resend'))
                        ->url(route('verification.send')))
            ),
        ])
    </div>
@endsection
