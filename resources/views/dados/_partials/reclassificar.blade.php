{{-- Menu "reclassificar" (admin/gestor). Uso: @include('dados._partials.reclassificar', ['rota' => route(...), 'atual' => $categoria, 'manual' => bool]) --}}
@if ($dgUsuario && $dgUsuario->podeEditar())
    <div class="dropdown d-inline-block">
        <button class="btn btn-xs btn-outline-green dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">Reclassificar</button>
        <ul class="dropdown-menu dropdown-menu-end shadow-sm">
            @foreach (config('dados_gerenciais.categorias') as $k => $v)
                <li>
                    <form method="POST" action="{{ $rota }}" class="m-0">
                        @csrf
                        <input type="hidden" name="categoria" value="{{ $k }}">
                        <button type="submit" class="dropdown-item {{ $atual === $k ? 'active' : '' }}" @disabled($atual === $k && ($manual ?? false))>{{ $v }} <span class="small opacity-75">(manual)</span></button>
                    </form>
                </li>
            @endforeach
            @if ($manual ?? false)
                <li><hr class="dropdown-divider"></li>
                <li>
                    <form method="POST" action="{{ $rota }}" class="m-0">
                        @csrf
                        <input type="hidden" name="categoria" value="automatica">
                        <button type="submit" class="dropdown-item">Voltar para automática</button>
                    </form>
                </li>
            @endif
        </ul>
    </div>
@endif
