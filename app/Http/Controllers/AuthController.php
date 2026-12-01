<?php

namespace App\Http\Controllers;

use App\Http\Requests\AuthenticateRequest;
use App\Http\Requests\RegisterRequest;
use App\Models\User;
use Cg\ComponentFramework\Component\Button\Button;
use Cg\ComponentFramework\Component\Card\Card;
use Cg\ComponentFramework\Component\Checkbox\Checkbox;
use Cg\ComponentFramework\Component\Link\Link;
use Cg\ComponentFramework\Component\TextInput\TextInput;
use Cg\ComponentFramework\Page\Page;
use Cg\ComponentFramework\Schema\Form;
use Cg\ComponentFramework\Schema\Schema;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;

class AuthController extends Controller
{

    public function login()
    {
        return view('pages.auth.login', [
            'page' => Page::make('登入')
                ->key('login')
                ->renderObject('login', ['render', 'state:read', 'state:write'])
                ->schemas([
                    Form::make([
                        TextInput::make('email', 'Email')->required()->value(old('email')),
                        TextInput::make('password', 'Password')->type('password')->required(),
                        Checkbox::make('remember', '記住登入(請勿在公用電腦開啟)')->checked((bool) old('remember', false)),
                        Button::make('登入')->type('submit')->variant('outline')
                    ])->method('POST')->action('/authenticate'),
                    Schema::make([
                        Card::make('其他選項')->body(
                            Link::make('註冊', route('register'))
                        ),
                    ]),
                ])
        ]);
    }

    public function register()
    {
        return view('pages.auth.register', [
            'page' => Page::make('註冊')
                ->key('register')
                ->renderObject('login', ['render', 'state:read', 'state:write'])
                ->schemas([
                    Form::make([
                        TextInput::make('name', 'Name')->required()->value(old('name')),
                        TextInput::make('email', 'Email')->required()->value(old('email')),
                        TextInput::make('password', 'Password')->type('password')->required(),
                        TextInput::make('password_confirmation', 'Password Confirmed')->type('password')->required(),
                        Button::make('註冊')->type('submit')->variant('outline')
                    ])->method('POST')->action('/register'),

                    Schema::make([
                        Card::make('其他選項')->body(
                            Link::make('登入', route('login'))
                        ),
                    ]),
                ])
        ]);
    }

    public function authenticate(AuthenticateRequest $request)
    {
        // 只拿帳密查詢；remember 是 attempt 的第二個參數，不是查詢條件
        $credentials = $request->safe()->only(['email', 'password']);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()
                ->withErrors(['email' => __('auth.failed')])
                ->onlyInput('email', 'remember');
        }

        $request->session()->regenerate();   // 防 session fixation

        return redirect()->intended(config('auth.login_after_route'));
    }

    public function registered(RegisterRequest $request)
    {
        $credentials = $request->validated();

        $u = User::create($credentials);
        Auth::login($u);

        $u->sendEmailVerificationNotification();

        $request->session()->put('first_user', $u);
        return redirect()->intended(config('auth.login_after_route'));
    }

    public function verification(Request $request)
    {
        // 走到這裡代表 signed middleware 已經確認：網址沒被改、也還沒過期
        $user = User::findOrFail($request->query('id'));

        // hash 要和「現在」的 email 對得上：寄信後改過 email 的話舊連結作廢
        if (! hash_equals(sha1($user->getEmailForVerification()), (string) $request->query('hash'))) {
            abort(403);
        }

        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        return redirect(config('auth.login_after_route'))->with('status', 'email-verified');
    }
}
