<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * 內建 VerifyEmail 的排隊版本 + 自訂版面。
 *
 * ShouldQueue：內建那個是同步寄送，註冊的回應時間會被 SMTP 綁住。
 * 簽章網址仍沿用父類別的 verificationUrl()，過期時間吃 config('auth.verification.expire')。
 *
 * 需要有 worker 在跑：php artisan queue:work
 */
class QueuedVerifyEmail extends VerifyEmail implements ShouldQueue
{
    use Queueable;

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('emails.verify.subject', ['app' => config('app.name')]))
            ->view('emails.verify', [
                'user' => $notifiable,
                'url' => $this->verificationUrl($notifiable),
                'expire' => config('auth.verification.expire', 60),
            ]);
    }
}
