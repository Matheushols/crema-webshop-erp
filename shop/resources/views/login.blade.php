<x-control title="Sign in">
<form class="stack" method="post" action="/control/login">@csrf
<label>Email<input type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus>@error('email')<span class="error" role="alert">{{ $message }}</span>@enderror</label>
<label>Password<input type="password" name="password" autocomplete="current-password" required></label>
<div><button>Sign in</button></div></form>
</x-control>
