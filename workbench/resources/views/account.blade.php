<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>AlDente Studio</title>
<style>
*{box-sizing:border-box}body{margin:0;background:radial-gradient(circle,#223549 1px,transparent 1.2px) 0 0/22px 22px,#10161e;color:#e2ebf5;display:grid;place-items:center;min-height:100dvh;font:15px/1.5 system-ui}
main{width:min(410px,92vw);padding:32px;background:#19232e;border:1px solid #334557;border-radius:12px;box-shadow:0 12px 34px #0004}
b{font:600 20px monospace;color:#5dcffa;letter-spacing:1px}h1{font-size:22px;font-weight:500;margin:24px 0 10px}
label,p{color:#aec1d2;display:block;margin:14px 0}input,button,a{display:block;width:100%;font:inherit;background:#0e151d;color:inherit;border:1px solid #425363;padding:10px;border-radius:6px;margin-top:6px}button,a{background:#5dcffa;color:#10161e;text-align:center;text-decoration:none;font-weight:600;border:none;cursor:pointer;margin-top:22px}button.secondary{background:#243749;color:#e2ebf5;margin-top:8px}
[role=alert]{color:#ffb88e}
</style></head><body><main>
<b>ALDENTE</b> Studio
@auth
<h1>Workspace</h1><p>{{ auth()->user()->email }}</p>
<a href="{{ route('aldente.studio') }}">Open Studio</a>
<form method="post" action="{{ route('account.sign-out') }}">@csrf<button class="secondary">Sign out</button></form>
@else
<h1>{{ $setup ? 'Create your Studio account' : 'Sign in' }}</h1>
@if($setup)<p>This account owns your workflows on this server. Use at least 12 characters for your password.</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<form action="{{ route('account.sign-in') }}" method="post">
@csrf
<label>Email<input type="email" name="email" autocomplete="username" required value="{{ old('email') }}"></label>
<label>Password<input type="password" name="password" required autocomplete="{{ $setup ? 'new-password' : 'current-password' }}"></label>
@if($setup)<label>Confirm password<input type="password" name="password_confirmation" required autocomplete="new-password"></label>@endif
<button>{{ $setup ? 'Create account' : 'Sign in' }}</button>
</form>
@endauth
</main></body></html>
