@if (session('success'))
    <div class="dg-alert dg-alert--success" role="status"><i data-lucide="check-circle-2"></i><div>{{ session('success') }}</div></div>
@endif
@if (session('error'))
    <div class="dg-alert dg-alert--danger" role="alert"><i data-lucide="alert-octagon"></i><div>{{ session('error') }}</div></div>
@endif
@if (session('warning'))
    <div class="dg-alert dg-alert--warning" role="alert"><i data-lucide="alert-triangle"></i><div>{{ session('warning') }}</div></div>
@endif
@if ($errors->any() && ! ($ocultarErros ?? false))
    <div class="dg-alert dg-alert--danger" role="alert">
        <i data-lucide="alert-octagon"></i>
        <div>
            @if ($errors->count() === 1)
                {{ $errors->first() }}
            @else
                <strong>Confira os campos:</strong>
                <ul class="mb-0 ps-3">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            @endif
        </div>
    </div>
@endif
