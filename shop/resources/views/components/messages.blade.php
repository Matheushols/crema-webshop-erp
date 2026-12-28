@if (session('done'))<p class="msg" role="status">{{ session('done') }}</p>@endif
@if (session('refused'))<p class="msg no" role="alert">{{ session('refused') }}</p>@endif
