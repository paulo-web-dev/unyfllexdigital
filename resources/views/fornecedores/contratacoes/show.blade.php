@extends('layouts.fornecedores')
@section('title', 'Contratação')
@php use App\Services\Fornecedores\Formatador as F; @endphp

@section('content')
    <div class="fx-page-head">
        <div style="max-width:900px">
            <div class="fx-eyebrow"><a href="{{ route('forn.contratacoes.index') }}" class="text-decoration-none">Contratações</a> · <span class="fx-mono">{{ $c->numero_controle_pncp }}</span></div>
            <h1 style="font-size:24px">{{ \Illuminate\Support\Str::limit($c->objeto ?: 'Contratação sem objeto informado', 220) }}</h1>
            <p>{{ $c->orgao_nome }} · {{ $c->municipio }}{{ $c->uf ? '/'.$c->uf : '' }}</p>
        </div>
        <div class="fx-actions">
            @if ($fase3 && $c->atas_status !== 'processando' && $c->orgao_cnpj && $c->sequencial_compra)
                @php $jaProcessada = in_array($c->atas_status, ['ok', 'sem_ata'], true); @endphp
                <form method="POST" action="{{ route('forn.contratacoes.atas', $c) }}">
                    @csrf
                    <button class="btn btn-gold" @if ($jaProcessada) data-fx-confirm="As atas desta contratação já foram processadas. Procurar anexos novos no PNCP? Documentos já lidos não são lidos de novo." @endif>
                        <i data-lucide="file-search"></i> {{ $jaProcessada ? 'Procurar atas novas' : 'Processar atas' }}
                    </button>
                </form>
            @endif
            @if ($c->urlPncp())
                <a href="{{ $c->urlPncp() }}" target="_blank" rel="noopener" class="btn btn-outline-gold"><i data-lucide="external-link"></i> Ver no PNCP</a>
            @endif
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-4">
            <div class="fx-card h-100">
                <div class="fx-card__head"><h2>Dados</h2></div>
                <div class="fx-card__body">
                    <dl class="fx-dl">
                        <dt>Publicação</dt><dd>{{ F::dataHoraLocal($c->data_publicacao) }}</dd>
                        <dt>Modalidade</dt><dd>{{ $c->modalidadeLabel() }}</dd>
                        <dt>Situação</dt><dd>{{ $c->situacao ?: '—' }}</dd>
                        <dt>Estimado</dt><dd>{{ F::moeda($c->valor_estimado) }}</dd>
                        <dt>Homologado</dt><dd class="fw-bold">{{ F::moeda($c->valor_homologado) }}</dd>
                        <dt>Órgão</dt><dd>{{ $c->orgao_nome ?: '—' }}<div class="small fx-muted">{{ F::cnpj($c->orgao_cnpj) }}</div></dd>
                        <dt>Compra</dt><dd>{{ $c->sequencial_compra ?: '—' }}/{{ $c->ano_compra ?: '—' }}</dd>
                        <dt>Atas</dt>
                        <dd>
                            @if ($fase3)
                                @include('fornecedores._partials.status-atas', ['c' => $c])
                                @if ($c->atas_erro)<div class="small text-danger">{{ $c->atas_erro }}</div>@endif
                                @if ($c->atas_processadas_em)<div class="small fx-muted">{{ F::dataHora($c->atas_processadas_em) }}</div>@endif
                            @else
                                {{ $c->atas_processadas ? 'Processadas' : 'Não processadas' }}
                            @endif
                        </dd>
                        @if ($c->busca)
                            <dt>1ª busca</dt><dd><a href="{{ route('forn.buscas.show', $c->busca) }}">#{{ $c->busca->id }} · {{ $c->busca->localLabel() }}</a></dd>
                        @endif
                        @if ($c->buscas->count() > 1)
                            <dt>Também em</dt>
                            <dd>
                                @foreach ($c->buscas->where('id', '!=', $c->busca_id) as $outra)
                                    <a href="{{ route('forn.buscas.show', $outra) }}">#{{ $outra->id }}</a>@if (! $loop->last), @endif
                                @endforeach
                            </dd>
                        @endif
                    </dl>
                </div>
            </div>
        </div>
        <div class="col-lg-8">
            <div class="fx-card h-100">
                <div class="fx-card__head"><h2>Objeto</h2></div>
                <div class="fx-card__body"><p class="mb-0" style="white-space:pre-line">{{ $c->objeto ?: '—' }}</p></div>
            </div>
        </div>
    </div>

    <div class="fx-card">
        <div class="fx-card__head">
            <h2>Itens e fornecedores</h2>
            <small>{{ F::numero($c->itensEmOrdem->count()) }} item(ns) · {{ F::numero($c->participacoes->count()) }} participação(ões)</small>
        </div>
        @if ($c->itensEmOrdem->isEmpty() && $c->participacoes->isEmpty())
            <div class="fx-empty"><div class="fx-empty__icon"><i data-lucide="list"></i></div><strong>Sem itens registrados</strong>O PNCP não retornou itens para esta contratação.</div>
        @else
            <div class="table-responsive">
                <table class="table fx-table align-middle">
                    <thead><tr><th>Item</th><th>Descrição</th><th class="text-end">Qtd.</th><th class="text-end">Estimado</th><th>Situação</th><th>Fornecedor(es)</th></tr></thead>
                    <tbody>
                    @foreach ($c->itensEmOrdem as $item)
                        @php $parts = $participacoesPorItem->get($item->numero_item, collect()); @endphp
                        <tr>
                            <td class="fx-mono">{{ $item->numero_item }}</td>
                            <td style="min-width:260px"><span class="fx-clamp">{{ $item->descricao ?: '—' }}</span></td>
                            <td class="text-end small">{{ $item->quantidade !== null ? F::numero($item->quantidade, 0) : '—' }} <span class="fx-muted">{{ $item->unidade_medida }}</span></td>
                            <td class="text-end small text-nowrap">{{ F::moeda($item->valor_total) }}</td>
                            <td class="small">{{ $item->situacao ?: '—' }}</td>
                            <td style="min-width:240px">
                                @forelse ($parts as $p)
                                    <div class="mb-1">
                                        <a class="fw-semibold text-decoration-none" href="{{ route('forn.empresas.show', $p->empresa_id) }}">{{ $p->empresa?->nomeExibicao() }}</a>
                                        @include('fornecedores._partials.status', ['status' => $p->situacao])
                                        @include('fornecedores._partials.origem-ata', ['p' => $p])
                                        <div class="small fx-muted">{{ F::moeda($p->valor_homologado ?? $p->valor_proposta) }}@if ($p->ordem_classificacao) · {{ $p->ordem_classificacao }}º lugar @endif</div>
                                        @if ($p->motivo && $p->origem === 'ata_ia')<div class="small fx-muted">{{ \Illuminate\Support\Str::limit($p->motivo, 160) }}</div>@endif
                                    </div>
                                @empty
                                    <span class="small fx-muted">—</span>
                                @endforelse
                            </td>
                        </tr>
                    @endforeach
                    @foreach ($participacoesPorItem->get(0, collect()) as $p)
                        <tr>
                            <td class="fx-mono">—</td>
                            <td class="small fx-muted" colspan="4">Participação na contratação inteira</td>
                            <td><a class="fw-semibold text-decoration-none" href="{{ route('forn.empresas.show', $p->empresa_id) }}">{{ $p->empresa?->nomeExibicao() }}</a>
                                @include('fornecedores._partials.status', ['status' => $p->situacao])
                                @include('fornecedores._partials.origem-ata', ['p' => $p])
                                @if ($p->motivo && $p->origem === 'ata_ia')<div class="small fx-muted">{{ \Illuminate\Support\Str::limit($p->motivo, 160) }}</div>@endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    @if ($fase3)
        <div class="fx-card mt-3">
            <div class="fx-card__head"><h2>Atas e documentos</h2><small>anexos do PNCP lidos pela IA</small></div>
            @if ($documentos->isEmpty())
                <div class="fx-empty"><div class="fx-empty__icon"><i data-lucide="file-search"></i></div><strong>Nenhum documento lido</strong>
                    {{ $c->atas_status === 'sem_ata' ? 'O PNCP não tem anexo com cara de ata para esta contratação.' : 'Use "Processar atas" para procurar a ata no PNCP.' }}</div>
            @else
                <div class="table-responsive">
                    <table class="table fx-table align-middle">
                        <thead><tr><th>Documento</th><th>Extração</th><th class="text-end">Criadas / atualizadas</th><th>Revisão</th></tr></thead>
                        <tbody>
                        @foreach ($documentos as $d)
                            <tr>
                                <td><a class="fx-row-link" href="{{ route('forn.atas.show', $d) }}">{{ $d->tituloExibicao() }}</a><div class="small fx-muted">{{ $d->tipo ?: 'Anexo' }} · nº {{ $d->sequencial_documento }}</div></td>
                                <td>@include('fornecedores._partials.status-documento', ['status' => $d->status_extracao])</td>
                                <td class="text-end small">{{ (int) ($d->totais['criadas'] ?? 0) }} / {{ (int) ($d->totais['atualizadas'] ?? 0) }}</td>
                                <td>@include('fornecedores._partials.status-revisao', ['status' => $d->revisao_status])</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @endif
@endsection
