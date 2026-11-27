@extends('layouts.fornecedores')
@section('title', $empresa->nomeExibicao())
@php use App\Services\Fornecedores\Formatador as F; @endphp

@section('content')
    <div class="fx-page-head">
        <div>
            <div class="fx-eyebrow"><a href="{{ route('forn.empresas.index') }}" class="text-decoration-none">Empresas</a> · <span class="fx-mono">{{ $empresa->cnpjFormatado() }}</span></div>
            <h1>{{ $empresa->nomeExibicao() }}</h1>
            <p>{{ $empresa->razao_social }}@if ($empresa->porte) · {{ $empresa->porte }}@endif @include('fornecedores._partials.selos', ['empresa' => $empresa])</p>
        </div>
        <div class="fx-actions">
            @if ($fase2 && $usuario?->vePorTodos())
                <form method="POST" action="{{ route('forn.empresas.enriquecer', $empresa) }}">
                    @csrf
                    <button class="btn btn-outline-gold" @disabled($empresa->enriquecimento_status === 'processando')><i data-lucide="sparkles"></i> {{ $empresa->enriquecida_em ? 'Enriquecer de novo' : 'Enriquecer' }}</button>
                </form>
            @endif
            @if ($fase2 && $lead && Route::has('forn.leads.show'))
                <a href="{{ route('forn.leads.show', $lead) }}" class="btn btn-gold"><i data-lucide="kanban-square"></i> Abrir lead · {{ $lead->etapaLabel() }}</a>
            @elseif ($fase2 && $usuario?->vePorTodos())
                <form method="POST" action="{{ route('forn.empresas.gerar-leads') }}">
                    @csrf
                    <input type="hidden" name="ids[]" value="{{ $empresa->id }}">
                    <button class="btn btn-gold"><i data-lucide="plus"></i> Criar lead</button>
                </form>
            @endif
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3">
            <div class="fx-card fx-kpi fx-kpi--dark">
                <div class="fx-kpi__icon"><i data-lucide="gavel"></i></div>
                <div class="fx-kpi__label">Participações</div>
                <div class="fx-kpi__value">{{ F::numero($totalParticipacoes) }}</div>
                <div class="fx-kpi__hint">em {{ F::numero($orgaosDistintos) }} órgão(s)</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="fx-card fx-kpi">
                <div class="fx-kpi__icon"><i data-lucide="trophy"></i></div>
                <div class="fx-kpi__label">Vitórias</div>
                <div class="fx-kpi__value">{{ F::numero($resumo['vencedor']->total ?? 0) }}</div>
                <div class="fx-kpi__hint">{{ F::moeda($resumo['vencedor']->valor ?? 0) }} homologados</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="fx-card fx-kpi">
                <div class="fx-kpi__icon"><i data-lucide="list-ordered"></i></div>
                <div class="fx-kpi__label">Classificada (SRP)</div>
                <div class="fx-kpi__value">{{ F::numero($resumo['classificado']->total ?? 0) }}</div>
                <div class="fx-kpi__hint">2º lugar em diante</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="fx-card fx-kpi">
                <div class="fx-kpi__icon"><i data-lucide="x-circle"></i></div>
                <div class="fx-kpi__label">Inabilitada / desclass.</div>
                <div class="fx-kpi__value">{{ F::numero(($resumo['inabilitado']->total ?? 0) + ($resumo['desclassificado']->total ?? 0)) }}</div>
                <div class="fx-kpi__hint">via atas (Fase 3)</div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-4">
            <div class="fx-card">
                <div class="fx-card__head">
                    <h2>Cadastro e contato</h2>
                    @if ($fase2)@include('fornecedores._partials.enriquecimento', ['empresa' => $empresa])@endif
                </div>
                <div class="fx-card__body">
                    <dl class="fx-dl">
                        <dt>CNPJ</dt><dd class="fx-mono">{{ $empresa->cnpjFormatado() }}</dd>
                        <dt>Razão social</dt><dd>{{ $empresa->razao_social ?: '—' }}</dd>
                        <dt>Fantasia</dt><dd>{{ $empresa->nome_fantasia ?: '—' }}</dd>
                        @if ($fase2)
                            <dt>Situação</dt><dd>
                                @if ($empresa->situacao_cadastral)
                                    <span class="fx-badge fx-badge--{{ $empresa->estaAtiva() ? 'success' : 'danger' }}">{{ $empresa->situacao_cadastral }}</span>
                                @else — @endif
                            </dd>
                        @endif
                        <dt>Porte</dt><dd>{{ $empresa->porte ?: '—' }}</dd>
                        <dt>CNAE</dt><dd>{{ $empresa->cnae_principal ?: '—' }}@if ($fase2 && $empresa->cnae_descricao)<div class="small fx-muted">{{ $empresa->cnae_descricao }}</div>@endif</dd>
                        @if ($fase2)<dt>Natureza</dt><dd>{{ $empresa->natureza_juridica ?: '—' }}</dd>@endif
                        <dt>Local</dt><dd>{{ $empresa->municipio ? $empresa->municipio.'/'.$empresa->uf : ($empresa->uf ?: '—') }}</dd>
                        <dt>Abertura</dt><dd>{{ F::data($empresa->data_abertura) }}</dd>
                        <dt>Telefone</dt>
                        <dd>
                            @forelse (array_filter([$empresa->telefone => $fase2 && $empresa->telefone_invalido, ($fase2 ? $empresa->telefone2 : null) => $fase2 && $empresa->telefone2_invalido], fn ($v, $k) => $k !== '', ARRAY_FILTER_USE_BOTH) as $tel => $invalido)
                                <div>
                                    @if ($invalido)
                                        <s class="fx-muted">{{ F::telefone($tel) }}</s> <span class="fx-badge fx-badge--danger fx-badge--plain fx-selo">inválido</span>
                                    @else
                                        <a href="tel:+55{{ $tel }}">{{ F::telefone($tel) }}</a>
                                    @endif
                                </div>
                            @empty — @endforelse
                        </dd>
                        <dt>E-mail</dt><dd>@if ($empresa->email)<a href="mailto:{{ $empresa->email }}">{{ $empresa->email }}</a>@else — @endif</dd>
                        <dt>Na base desde</dt><dd>{{ F::dia($empresa->created_at) }}</dd>
                        @if ($fase2 && $empresa->enriquecida_em)
                            <dt>Enriquecida</dt><dd>{{ F::dataHora($empresa->enriquecida_em) }} <span class="fx-muted small">via {{ $empresa->fonte_enriquecimento }}</span></dd>
                        @endif
                        @if ($fase2 && $empresa->enriquecimento_erro)
                            <dt>Último erro</dt><dd class="small text-danger">{{ $empresa->enriquecimento_erro }}</dd>
                        @endif
                    </dl>
                    @if ($empresa->is_mei)
                        <p class="small fx-muted mt-3 mb-0">MEI: dado de pessoa física. Tratar apenas no contexto B2B (LGPD).</p>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="fx-card">
                <div class="fx-card__head"><h2>Histórico de participações</h2></div>
                @if ($historico->isEmpty())
                    <div class="fx-empty"><strong>Sem participações registradas</strong></div>
                @else
                    <div class="table-responsive">
                        <table class="table fx-table align-middle">
                            <thead><tr><th>Publicação</th><th>Contratação</th><th>Item</th><th>Situação</th><th class="text-end">Homologado</th></tr></thead>
                            <tbody>
                            @foreach ($historico as $p)
                                <tr>
                                    <td class="small text-nowrap">{{ F::data($p->contratacao?->data_publicacao) }}</td>
                                    <td>
                                        <a class="fx-row-link" href="{{ route('forn.contratacoes.show', $p->contratacao_id) }}"><span class="fx-clamp">{{ $p->contratacao?->objeto ?: $p->contratacao?->numero_controle_pncp }}</span></a>
                                        <div class="small fx-muted">{{ $p->contratacao?->orgao_nome }} · {{ $p->contratacao?->municipio }}{{ $p->contratacao?->uf ? '/'.$p->contratacao->uf : '' }}</div>
                                    </td>
                                    <td class="fx-mono small">{{ $p->numero_item ?: '—' }}</td>
                                    <td>@include('fornecedores._partials.status', ['status' => $p->situacao])
                                        @if ($p->motivo)<div class="small fx-muted">{{ $p->motivo }}</div>@endif</td>
                                    <td class="text-end small text-nowrap">{{ F::moeda($p->valor_homologado) }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                @include('fornecedores._partials.paginacao', ['paginator' => $historico])
            </div>
        </div>
    </div>
@endsection
