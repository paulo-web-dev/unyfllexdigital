@extends('layouts.fornecedores')
@section('title', 'Rotas de ligação')
@php use App\Services\Fornecedores\Formatador as F; @endphp

@section('content')
    <div class="fx-page-head">
        <div>
            <div class="fx-eyebrow">Comercial · {{ $instalado ? ($ehHoje ? 'hoje, ' : '').F::data($data) : '' }}</div>
            <h1>Rotas de ligação</h1>
            <p>Gere a rota do dia de cada vendedor, revise e libere. Ordem: retornos agendados → maior score → sem contato há mais tempo.</p>
        </div>
        @if ($instalado)
            <div class="fx-actions">
                <form method="GET" class="d-flex gap-2"><input type="date" name="data" value="{{ $data }}" class="form-control" aria-label="Data" data-fx-autosubmit onchange="this.form.submit()"></form>
                <a href="{{ route('forn.rotas.minha') }}" class="btn btn-outline-gold"><i data-lucide="smartphone"></i> Minha rota</a>
                <form method="POST" action="{{ route('forn.rotas.gerar') }}">
                    @csrf <input type="hidden" name="data" value="{{ $data }}">
                    <button class="btn btn-gold"><i data-lucide="wand-2"></i> Gerar rotas do dia</button>
                </form>
                @if ($linhas->contains(fn ($l) => $l['rota']?->status === 'rascunho'))
                    <form method="POST" action="{{ route('forn.rotas.liberar-todas') }}">
                        @csrf <input type="hidden" name="data" value="{{ $data }}">
                        <button class="btn btn-ink"><i data-lucide="send"></i> Liberar todas</button>
                    </form>
                @endif
            </div>
        @endif
    </div>

    @unless ($instalado)
        @include('fornecedores._partials.nao-instalado', ['arquivo' => '004_fase2.sql'])
    @else
        @if ($linhas->isEmpty())
            <div class="fx-card"><div class="fx-empty"><div class="fx-empty__icon"><i data-lucide="users"></i></div><strong>Nenhum vendedor ativo</strong>Cadastre vendedores em <a href="{{ route('forn.usuarios.index') }}">Usuários</a>.</div></div>
        @else
            <div class="row g-3">
                @foreach ($linhas as $l)
                    @php $p = $l['progresso']; $rota = $l['rota']; $meta = $rota?->meta_ligacoes ?: ($l['vendedor']->meta_ligacoes_dia ?: 0); @endphp
                    <div class="col-md-6 col-xl-4">
                        <div class="fx-card h-100">
                            <div class="fx-card__head">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="fx-user__avatar" style="width:34px;height:34px;font-size:12px;box-shadow:none">{{ $l['vendedor']->iniciais }}</span>
                                    <div><h3 class="mb-0">{{ $l['vendedor']->nome }}</h3><small>{{ F::numero($l['carteira']) }} lead(s) ligáveis na carteira</small></div>
                                </div>
                                @if ($rota)
                                    <span class="fx-badge fx-badge--{{ ['rascunho' => 'warning', 'aberta' => 'info', 'concluida' => 'success'][$rota->status] }}">{{ $rota->statusLabel() }}</span>
                                @else
                                    <span class="fx-badge fx-badge--neutral">Sem rota</span>
                                @endif
                            </div>
                            <div class="fx-card__body">
                                <div class="d-flex justify-content-between small mb-1">
                                    <span><strong>{{ $p['feitos'] ?? 0 }}</strong> feitas de <strong>{{ $meta }}</strong> (meta)</span>
                                    <span class="fx-muted">{{ $p['pct'] ?? 0 }}%</span>
                                </div>
                                <div class="fx-progress {{ ($p['pct'] ?? 0) >= 100 ? 'fx-progress--done' : '' }}"><span style="width: {{ $p['pct'] ?? 0 }}%"></span></div>
                                <div class="d-flex gap-3 small fx-muted mt-2 flex-wrap">
                                    <span>{{ $p['total'] ?? 0 }} na rota</span>
                                    <span>{{ $p['pendentes'] ?? 0 }} pendente(s)</span>
                                    <span>{{ $p['pulados'] ?? 0 }} pulado(s)</span>
                                </div>
                                <div class="d-flex gap-3 small mt-2">
                                    <span><i data-lucide="phone" style="width:13px;height:13px"></i> {{ $l['ligacoes'] }} ligação(ões) no dia</span>
                                    <span>{{ $l['ligacoes'] ? round(100 * $l['atendidas'] / $l['ligacoes']) : 0 }}% atendidas</span>
                                </div>
                            </div>
                            <div class="px-3 pb-3 d-flex gap-2 flex-wrap">
                                @if ($rota)
                                    <a href="{{ route('forn.rotas.show', $rota) }}" class="btn btn-sm btn-outline-gold"><i data-lucide="list-ordered"></i> {{ $rota->status === 'rascunho' ? 'Revisar' : 'Ver rota' }}</a>
                                    @if ($rota->status === 'rascunho')
                                        <form method="POST" action="{{ route('forn.rotas.liberar', $rota) }}">@csrf<button class="btn btn-sm btn-gold"><i data-lucide="send"></i> Liberar</button></form>
                                    @endif
                                @endif
                                @if (! $rota || $rota->status === 'rascunho')
                                    <form method="POST" action="{{ route('forn.rotas.gerar') }}">
                                        @csrf <input type="hidden" name="data" value="{{ $data }}"><input type="hidden" name="vendedor_id" value="{{ $l['vendedor']->id }}">
                                        <button class="btn btn-sm btn-ghost"><i data-lucide="wand-2"></i> {{ $rota ? 'Regerar' : 'Gerar' }}</button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    @endunless
@endsection
