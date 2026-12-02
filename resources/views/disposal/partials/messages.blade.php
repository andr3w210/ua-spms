@if (session('status'))<p class="rounded bg-green-100 p-3" role="status">{{ session('status') }}</p>@endif
@if ($errors->any())<div class="rounded bg-red-100 p-3" role="alert">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
