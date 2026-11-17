@php
    /**
     * 驗證信版面。
     *
     * 郵件客戶端的 CSS 支援度很差：不吃外部樣式表、多數會剝掉 <style>、
     * 也不支援 flex / grid。所以這裡一律用 table 排版 + inline style。
     *
     * 圖片用絕對網址（asset() 走 APP_URL），且多數客戶端預設封鎖遠端圖片，
     * 所以 logo 只是點綴，不承載任何必要資訊。
     */
    $appName = config('app.name');

    // 依序找第一個實際存在的檔案，favico.png 放進 public/ 後會自動優先採用
    $logoFile = collect(['favico.png', 'favicon.png', 'favicon.jpg', 'favicon.ico'])
        ->first(fn (string $file) => is_file(public_path($file)));

    $logo = $logoFile ? asset($logoFile) : null;

    $ink = '#1f2937';
    $muted = '#6b7280';
    $line = '#e5e7eb';
    $brand = '#0284c7';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>{{ __('emails.verify.subject', ['app' => $appName]) }}</title>
</head>
<body style="margin:0;padding:0;background-color:#f3f4f6;">

{{-- 預覽文字：收件匣列表顯示的摘要，本體隱藏 --}}
<div style="display:none;max-height:0;overflow:hidden;opacity:0;">
    {{ __('emails.verify.preview', ['app' => $appName]) }}
</div>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"
       style="background-color:#f3f4f6;padding:32px 12px;">
    <tr>
        <td align="center">

            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"
                   style="max-width:560px;background-color:#ffffff;border:1px solid {{ $line }};border-radius:12px;">

                {{-- 頁首：logo + 應用名稱 --}}
                <tr>
                    <td style="padding:24px 28px;border-bottom:1px solid {{ $line }};">
                        <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                            <tr>
                                @if($logo)
                                    <td style="padding-right:12px;" valign="middle">
                                        <img src="{{ $logo }}" width="32" height="32" alt=""
                                             style="display:block;width:32px;height:32px;border:0;border-radius:8px;">
                                    </td>
                                @endif
                                <td valign="middle"
                                    style="font-family:-apple-system,'Segoe UI',Roboto,'Helvetica Neue',Arial,'Noto Sans TC',sans-serif;font-size:17px;font-weight:600;color:{{ $ink }};">
                                    {{ $appName }}
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>

                {{-- 內文 --}}
                <tr>
                    <td style="padding:28px;font-family:-apple-system,'Segoe UI',Roboto,'Helvetica Neue',Arial,'Noto Sans TC',sans-serif;font-size:15px;line-height:1.65;color:{{ $ink }};">

                        <p style="margin:0 0 16px;font-size:19px;font-weight:600;">
                            {{ __('emails.verify.heading', ['app' => $appName]) }}
                        </p>

                        <p style="margin:0 0 8px;">
                            {{ __('emails.verify.greeting', ['name' => $user->name]) }}
                        </p>

                        <p style="margin:0 0 24px;color:{{ $muted }};">
                            {{ __('emails.verify.body', ['app' => $appName]) }}
                        </p>

                        {{-- 按鈕：table + inline style，Outlook 才吃得到 --}}
                        <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 24px;">
                            <tr>
                                <td align="center" bgcolor="{{ $brand }}" style="border-radius:8px;">
                                    <a href="{{ $url }}"
                                       style="display:inline-block;padding:12px 26px;font-family:-apple-system,'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;font-size:15px;font-weight:600;color:#ffffff;text-decoration:none;border-radius:8px;">
                                        {{ __('emails.verify.button') }}
                                    </a>
                                </td>
                            </tr>
                        </table>

                        <p style="margin:0 0 24px;color:{{ $muted }};font-size:13px;">
                            {{ __('emails.verify.expire', ['minutes' => $expire]) }}
                        </p>

                        {{-- 按鈕被封鎖或無法點擊時的退路 --}}
                        <p style="margin:0 0 6px;color:{{ $muted }};font-size:13px;">
                            {{ __('emails.verify.fallback') }}
                        </p>
                        <p style="margin:0;font-size:12px;line-height:1.5;word-break:break-all;">
                            <a href="{{ $url }}" style="color:{{ $brand }};">{{ $url }}</a>
                        </p>
                    </td>
                </tr>

                {{-- 頁尾 --}}
                <tr>
                    <td style="padding:18px 28px;border-top:1px solid {{ $line }};font-family:-apple-system,'Segoe UI',Roboto,'Helvetica Neue',Arial,'Noto Sans TC',sans-serif;font-size:12px;line-height:1.6;color:{{ $muted }};">
                        {{ __('emails.verify.ignore') }}<br>
                        &copy; {{ date('Y') }} {{ $appName }}
                    </td>
                </tr>
            </table>

        </td>
    </tr>
</table>
</body>
</html>
