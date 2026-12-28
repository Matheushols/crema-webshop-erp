@props(['title', 'bleed' => false])
@php($count = array_sum(session('cart', [])))
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#143d2d">
<title>{{ $title }} · Crema</title>
<link rel="icon" href="/icon.svg"><link rel="stylesheet" href="/app.css?v={{ filemtime(public_path('app.css')) }}"><script src="/app.js?v={{ filemtime(public_path('app.js')) }}" defer></script>
</head>
<body class="store">
<a class="skip" href="#content">Skip to content</a>
<header class="top">
<a class="brand" href="{{ route('shop') }}"><img src="/icon.svg" alt="" width="44" height="44">Crema</a>
<nav aria-label="Shop"><a href="{{ route('shop') }}#coffee" @if (request()->routeIs('shop', 'product')) aria-current="true" @endif>Coffee</a><a href="{{ route('shop') }}#brew">How to brew</a><a href="{{ route('shop') }}#roast">Our roast</a></nav>
<a class="pill dark cart-link" href="{{ route('cart') }}"><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M5 8h14l1 13H4zM8.5 10V7a3.5 3.5 0 0 1 7 0v3" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/></svg>Cart ({{ $count }})</a>
</header>
<main id="content" @class(['wrap' => ! $bleed])><x-messages />{{ $slot }}</main>
@if ($count > 0 && request()->routeIs('shop', 'product'))
<aside class="bagbar" aria-label="Your cart"><span>{{ $count }} {{ $count === 1 ? 'bag' : 'bags' }} in your cart</span><a class="pill light" href="{{ route('cart') }}">View cart</a></aside>
@endif
<footer class="foot"><div class="foot-columns">
<div><p class="foot-brand">Crema</p><p>Two coffees, roasted in small batches.</p></div>
<div><h2>Shop</h2><a href="{{ route('shop') }}#coffee">Coffee</a><a href="{{ route('cart') }}">Your cart</a></div>
<div><h2>Learn</h2><a href="{{ route('shop') }}#brew">How to brew</a><a href="{{ route('shop') }}#roast">Our roast</a></div>
<div><h2>Team</h2><a href="{{ route('control') }}">Control Desk</a></div>
</div><p class="foot-note">Crema is a fictional roaster. No real payment is taken and nothing is shipped.</p></footer>
</body>
</html>
