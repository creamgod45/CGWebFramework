<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /** 同一組帳號 + IP 允許的連續失敗次數 */
    protected const MAX_ATTEMPTS = 5;

    public function login()
    {
        return view('pages.login');
    }

    public function logging(LoginRequest $request)
    {
        $validated = $request->validated();
        $throttleKey = $this->throttleKey($request, $validated);

        $this->ensureIsNotRateLimited($request, $throttleKey);

        $credentials = filled($validated['username'] ?? null)
            ? ['username' => $validated['username']]
            : ['email' => $validated['email']];

        $credentials['password'] = $validated['password'];

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::hit($throttleKey);

            // 帳號不存在與密碼錯誤回同一則訊息，避免被拿來枚舉帳號
            return back()
                ->withInput($request->except('password'))
                ->withErrors(['username' => __('auth.failed')]);
        }

        RateLimiter::clear($throttleKey);

        // 換 session id，擋 session fixation
        $request->session()->regenerate();

        // 範例：最簡單的 toast，Closure 設定型別與停留時間
        toast(__('auth.welcome', ['name' => Auth::user()->username ?? Auth::user()->name]), fn ($t) => $t
            ->success()
            ->timeout(4000));

        return redirect()->intended(route(config('app.auth_route_name')));
    }

    public function register()
    {
        return view('pages.register');
    }

    public function registering(RegisterRequest $request)
    {
        $user = User::create([
            'name' => $request->validated('username'),
            'username' => $request->validated('username'),
            // password 欄位有 hashed cast，這裡不要再 Hash::make
            'password' => $request->validated('password'),
            'email' => $request->validated('email'),
        ]);

        // Registered 才是事件；SendEmailVerificationNotification 是它的 listener
        event(new Registered($user));

        Auth::login($user);
        $request->session()->regenerate();

        // 範例：帶動作的 callout。stay(false) = 不自動關、也不給關閉鈕，
        // 使用者只能從動作離開；delay 讓它晚一點出現，不跟頁面轉場打架
        callout(__('auth.registered.message', ['email' => $user->email]), fn ($c) => $c
            ->success()
            ->title(__('auth.registered.title'))
            ->delay(600)
            ->stay(false)
            ->confirm(fn ($a) => $a->label(__('auth.registered.start')))
            ->action('resend', fn ($a) => $a
                ->label(__('auth.registered.resend'))
                ->url(route('verification.send'))
                ->params(['email' => $user->email])));

        return redirect()->intended(route(config('app.auth_route_name')));
    }

    /** 未驗證時的提示頁 */
    public function verifyNotice(Request $request)
    {
        return $request->user()->hasVerifiedEmail()
            ? redirect()->intended(route(config('app.auth_route_name')))
            : view('pages.verify-email');
    }

    /** 信件連結的目標；簽章由 signed 中介層驗過才會進來 */
    public function verify(EmailVerificationRequest $request)
    {
        // fulfill() 會標記已驗證並派送 Verified 事件
        $request->fulfill();

        toast(__('auth.verification.done'), fn ($t) => $t->success());

        return redirect()->intended(route(config('app.auth_route_name')));
    }

    /** callout 動作示範：帶 url 的按鈕會以 POST 打到這裡，再用 toast 回報結果 */
    public function resendVerification(Request $request)
    {
        $user = $request->user();

        if (! $user instanceof MustVerifyEmail) {
            // User 目前沒有 implement MustVerifyEmail，如實回報而不是假裝寄出
            toast(__('auth.verification.disabled'), fn ($t) => $t->warning());

            return back();
        }

        if ($user->hasVerifiedEmail()) {
            toast(__('auth.verification.already'), fn ($t) => $t->info());

            return back();
        }

        $user->sendEmailVerificationNotification();

        toast(__('auth.verification.sent', ['email' => $user->email]), fn ($t) => $t->success());

        return back();
    }

    public function logout(Request $request)
    {
        Auth::logout();

        // 只呼叫 logout() 的話 session 內容與 CSRF token 會留著
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    /** 節流鍵：帳號 + IP，避免單一 IP 對多帳號、或多 IP 對單一帳號硬闖 */
    protected function throttleKey(Request $request, array $validated): string
    {
        $account = $validated['username'] ?? $validated['email'] ?? '';

        return Str::transliterate(Str::lower($account).'|'.$request->ip());
    }

    protected function ensureIsNotRateLimited(Request $request, string $key): void
    {
        if (! RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            return;
        }

        event(new Lockout($request));

        $seconds = RateLimiter::availableIn($key);

        throw ValidationException::withMessages([
            'username' => __('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }
}
