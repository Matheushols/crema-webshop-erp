@props(['title'])
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }} · Control Desk</title>
<link rel="icon" href="/icon.svg"><link rel="stylesheet" href="/app.css?v={{ filemtime(public_path('app.css')) }}"><script src="/app.js?v={{ filemtime(public_path('app.js')) }}" defer></script>
</head>
<body class="desk">
<header class="top"><a class="brand" href="/control"><img src="/icon.svg" alt="" width="34" height="34">Control Desk</a>
@auth
<nav aria-label="Control Desk">
@foreach (['control.incidents' => 'Incidents', 'control.prompts' => 'Prompts', 'control.costs' => 'Costs', 'control.products' => 'Products'] as $name => $label)
<a href="{{ route($name) }}" @if (request()->routeIs($name)) aria-current="page" @endif>{{ $label }}</a>
@endforeach
</nav>
<form class="line" method="post" action="{{ route('logout') }}">@csrf<span>{{ auth()->user()->name }}, {{ auth()->user()->role->label() }}</span><button>Sign out</button></form>
@endauth
</header>
<main class="wrap"><x-messages /><h1>{{ $title }}</h1>{{ $slot }}</main>
</body>
</html>
