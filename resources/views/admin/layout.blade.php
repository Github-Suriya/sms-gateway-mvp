<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}"><title>@yield('title', 'Overview') · Relay SMS</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body><div class="shell">
<aside><a class="brand" href="{{ route('dashboard') }}"><span class="brand-icon">↗</span> Relay <small>SMS GATEWAY</small></a>
<p class="nav-label">WORKSPACE</p><nav aria-label="Main navigation">
@foreach(['dashboard'=>'Overview','messages'=>'Messages','devices'=>'Gateway device','suppressions'=>'Opt-out list','audit'=>'Audit log','settings'=>'Settings'] as $route=>$label)
<a class="{{ request()->routeIs($route, $route.'.*') ? 'active' : '' }}" href="{{ route($route) }}">{{ $label }}</a>
@endforeach</nav><div class="sidebar-note">One device. One SIM.<br>Consent comes first.</div>
@auth<form method="post" action="{{ route('logout') }}">@csrf<button class="quiet">Sign out</button></form>@endauth</aside>
<main><header><span>YOUR MESSAGING WORKSPACE</span><span class="badge">Single-device installation</span></header>
@if(session('status'))<div role="status" class="notice">{{ session('status') }}</div>@endif
@if($errors->any())<div role="alert" class="notice error"><strong>Please check your input.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
@yield('content')<footer>Relay SMS · All timestamps UTC · Sent means carrier acceptance, not handset delivery.</footer></main></div></body></html>
