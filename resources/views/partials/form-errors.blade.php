@php
    use App\Support\Notify;

    /**
     * 表單層的錯誤總結。沒有這個的話 back()->withErrors() 的訊息完全不會出現，
     * 使用者只會看到「跳回原頁、什麼都沒說」。
     *
     * @include('partials.form-errors')
     */
    $messages = $errors->all();
@endphp
@if($messages !== [])
    @include('partials.notify.notification', [
        'payload' => Notify::callout(implode("\n", $messages), fn ($c) => $c
            ->danger()
            ->title(__('view.notify.form_errors'))
            ->stay()),
    ])
@endif
