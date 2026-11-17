@php
    /**
     * 個人資料頁的 body 內容。兩個入口共用：
     *   1. pages/profile.blade.php                —— 正常導頁
     *   2. ProfileController::renderCallSafely()  —— render-blade 的 page 模式
     *
     * page 模式會整個換掉 document.body，所以 standalone 時要自帶選單，
     * 否則換完之後導覽列就消失了。正常導頁時 layout 已經渲染過，不能重複。
     */
    // 選單是可關閉的（session menu_enable，登入頁就是 false）。
    // 這裡不能讀 $menuEnable —— 那是 MenuViewComposer 給 layout 的變數，
    // 片段被 render-blade 單獨渲染時不存在，會 undefined。
    $standalone = $standalone ?? false;
    $withMenu = $standalone && session('menu_enable', true);
    $user = auth()->user();
    $avatar = $user->avatarUrl();
@endphp
@if($withMenu)
    @include('components.layout.menu-bar')
@endif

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

        {{--
            FileDrop：分塊上傳、可中斷、可重試、前端切縮圖。
            完成後會在容器內產生 <input type="hidden" name="avatar_file">，
            送出表單時由 ProfileController 取用。

            guard('strict') 會擋住「還在上傳 / 失敗 / 已取消」時的表單送出。
        --}}
        <div class="form-input-grid">
            <label>@lang('view.components.avatar_upload')</label>
            <div>
                @fileDrop('avatar_file', fn ($d) => $d
                    ->single()
                    ->accept('image/jpeg', 'image/png', 'image/webp')
                    ->maxSize('10MB')
                    ->chunk('1MB')
                    ->manual()
                    ->dropzone(false)
                    ->layout(\App\Enums\FileDropLayout::TAG)
                    ->thumbnail(160, 160, 'cover')
                    ->preview(image: true, video: false, audio: false)
                    // 現有頭像。id 給 null —— 它存在 users.avatar，
                    // 沒有 file 資料列可刪，移除時只做本地移除
                    ->existing($avatar ? [[
                        'id' => null,
                        'name' => basename($user->avatar),
                        'size' => 0,
                        'mime' => 'image/*',
                        'url' => $avatar,
                    ]] : [])
                    // 移除現有頭像時送出的旗標，取代原本的 checkbox
                    ->removedField('remove_avatar')
                    ->guard('strict'))
            </div>
        </div>

        {{-- 無 JS 的退路：原生上傳仍然可用 --}}
        <noscript>
            <x-forms.input-file name="avatar" accept="image/jpeg,image/png,image/webp">
                @lang('view.components.avatar_upload')
            </x-forms.input-file>
        </noscript>

        {{--
            原本這裡有「移除頭像」checkbox。現在現有頭像會以 chip 出現在
            FileDrop 裡，移除走 chip 上的按鈕，由 removedField('remove_avatar')
            產生同名的 hidden input，後端邏輯完全不用改。

            無 JS 時 FileDrop 不會啟動，所以 noscript 裡保留 checkbox。
        --}}
        @if($avatar)
            <noscript>
                <x-forms.input-checkbox name="remove_avatar">
                    @lang('view.components.avatar_remove')
                </x-forms.input-checkbox>
            </noscript>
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
            <x-forms.submit type="full" submit="1">@lang('profile.save')</x-forms.submit>
        </div>
    </form>
