@extends('layouts.fornecedores')
@php
    use App\Services\Fornecedores\Formatador as F;
    use App\Services\Fornecedores\PropostaService as PS;
    $editando = $p->exists;
    $descontoTipo = old('desconto_tipo', $p->desconto_valor > 0 && fmod((float) $p->desconto_percentual, 1) != 0 ? 'valor' : 'percentual');
    $descontoValor = old('desconto', $editando && $p->desconto_valor > 0 ? ($descontoTipo === 'valor' ? number_format((float) $p->desconto_valor, 2, ',', '.') : rtrim(rtrim(number_format((float) $p->desconto_percentual, 2, ',', ''), '0'), ',')) : '');
    $calc = [
        'tabela' => $tabela, 'extra' => (int) round((float) $regras['pessoa_extra'] * 100), 'pixPct' => (float) $regras['pix_percentual'],
        'pixAcumula' => (bool) $regras['pix_acumula_desconto'], 'parcelas' => (int) $regras['parcelas'], 'limite' => $limite,
    ];
@endphp
@section('title', $editando ? 'Editar proposta' : 'Nova proposta')

@section('content')
    <div class="fx-page-head">
        <div>
            <div class="fx-eyebrow"><a href="{{ route('forn.propostas.index') }}" class="text-decoration-none">Propostas</a>@if ($editando && $p->numero) · <span class="fx-mono">{{ $p->numero }}</span>@endif</div>
            <h1>{{ $editando ? 'Editar proposta' : 'Nova proposta' }}</h1>
            <p>{{ config('imersao_sejafornecedor.nome') }} · {{ config('imersao_sejafornecedor.evento.datas_curtas') }} · {{ config('imersao_sejafornecedor.evento.cidade') }}</p>
        </div>
    </div>

    @if ($editando && $p->aprovacao_status === 'recusada' && $p->aprovacao_obs)
        <div class="fx-alert fx-alert--warning"><i data-lucide="message-square-warning"></i><div><strong>Desconto recusado pelo administrador:</strong> {{ $p->aprovacao_obs }}</div></div>
    @endif

    <form method="POST" action="{{ $editando ? route('forn.propostas.update', $p) : route('forn.propostas.store') }}" id="form-proposta" data-calc='@json($calc)'>
        @csrf
        @if ($editando) @method('PUT') @endif
        <div class="row g-3">
            <div class="col-lg-7">
                <div class="fx-card mb-3">
                    <div class="fx-card__head"><h2><i data-lucide="building-2" style="width:17px;height:17px"></i> Para quem</h2></div>
                    <div class="fx-card__body">
                        <input type="hidden" name="lead_id" id="lead_id" value="{{ old('lead_id', $lead?->id) }}">
                        <div id="lead-escolhido" class="fx-contato mb-2" @unless ($lead) hidden @endunless>
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <div>
                                    <strong id="lead-nome">{{ $lead?->nome_exibido }}</strong>
                                    <div class="small fx-muted" id="lead-info">{{ $lead ? implode(' · ', array_filter([$lead->empresa?->cnpjFormatado(), $lead->cidade_exibida, $lead->etapaLabel()])) : '' }}</div>
                                </div>
                                @unless ($editando)<button type="button" class="btn btn-sm btn-ghost" id="lead-trocar">Trocar</button>@endunless
                            </div>
                        </div>
                        @unless ($editando)
                            <div id="lead-busca" @if ($lead) hidden @endif>
                                <label class="form-label" for="lead-q">Lead <span class="fx-muted">(nome, CNPJ ou contato{{ $usuario->vePorTodos() ? '' : '; só os seus leads' }})</span></label>
                                <input type="search" id="lead-q" class="form-control" autocomplete="off" placeholder="Digite ao menos 2 letras" data-url="{{ route('forn.propostas.leads') }}">
                                <div id="lead-resultados" class="list-group mt-1" role="listbox"></div>
                            </div>
                        @endunless
                        <div class="row g-3 mt-1">
                            <div class="col-md-7">
                                @if ($contatosInstalados)
                                    @php $acSel = (string) old('contato_id', $p->contato_id ?? ''); @endphp
                                    <label class="form-label" for="contato_id">A/C (contato)</label>
                                    <select id="contato_id" name="contato_id" class="form-select" data-fx-ac>
                                        @foreach ($contatosLead as $ct)<option value="{{ $ct->id }}" @selected($acSel === (string) $ct->id)>{{ $ct->rotulo() }}{{ $ct->principal ? ' (principal)' : '' }}</option>@endforeach
                                        <option value="" @selected($acSel === '')>Outro… (digitar)</option>
                                    </select>
                                    <input id="contato_ac" name="contato_ac" class="form-control mt-2" maxlength="150" placeholder="Nome de quem recebe a proposta" value="{{ old('contato_ac', $acSel === '' ? $p->contato_ac : '') }}" @if ($acSel !== '') hidden @endif>
                                @else
                                    <label class="form-label" for="contato_ac">A/C (contato)</label>
                                    <input id="contato_ac" name="contato_ac" class="form-control" maxlength="150" value="{{ old('contato_ac', $p->contato_ac) }}">
                                @endif
                            </div>
                            @if ($usuario->vePorTodos())
                                <div class="col-md-5">
                                    <label class="form-label" for="consultor_id">Consultor</label>
                                    <select id="consultor_id" name="consultor_id" class="form-select">
                                        @foreach ($consultores as $c)<option value="{{ $c->id }}" @selected((int) old('consultor_id', $p->consultor_id ?: $usuario->id) === $c->id)>{{ $c->nome }}</option>@endforeach
                                    </select>
                                </div>
                            @else
                                <div class="col-md-5"><label class="form-label">Consultor</label><div class="form-control-plaintext">{{ $editando ? ($p->consultor->nome ?? $usuario->nome) : $usuario->nome }}</div></div>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="fx-card mb-3">
                    <div class="fx-card__head"><h2><i data-lucide="users" style="width:17px;height:17px"></i> Participantes e condição</h2></div>
                    <div class="fx-card__body">
                        <div class="row g-3">
                            <div class="col-sm-4">
                                <label class="form-label" for="participantes">Participantes</label>
                                <input type="number" id="participantes" name="participantes" class="form-control" min="1" max="500" required value="{{ old('participantes', $p->participantes ?: 1) }}">
                            </div>
                            <div class="col-sm-8">
                                <label class="form-label">Desconto <span class="fx-muted">(até {{ $limite === null ? 'sem limite' : PS::pct($limite).' sem aprovação' }})</span></label>
                                <div class="input-group">
                                    <input type="radio" class="btn-check" name="desconto_tipo" id="dt-pct" value="percentual" @checked($descontoTipo !== 'valor')>
                                    <label class="btn btn-outline-gold" for="dt-pct">%</label>
                                    <input type="radio" class="btn-check" name="desconto_tipo" id="dt-valor" value="valor" @checked($descontoTipo === 'valor')>
                                    <label class="btn btn-outline-gold" for="dt-valor">R$</label>
                                    <input id="desconto" name="desconto" class="form-control" inputmode="decimal" placeholder="0" value="{{ $descontoValor }}">
                                </div>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="participantes_nomes">Nomes dos participantes <span class="fx-muted">(opcional, um por linha)</span></label>
                                <textarea id="participantes_nomes" name="participantes_nomes" class="form-control" rows="3">{{ old('participantes_nomes', implode("\n", $p->nomes())) }}</textarea>
                            </div>
                            <div class="col-sm-5">
                                <label class="form-label" for="validade">Válida até</label>
                                <input type="date" id="validade" name="validade" class="form-control" required min="{{ $hoje }}" max="{{ $regras['ultima_data_venda'] }}"
                                       value="{{ old('validade', $p->validade ? $p->validade->toDateString() : '') }}">
                                <div class="form-text">Até {{ \Carbon\Carbon::parse($regras['ultima_data_venda'])->format('d/m/Y') }}, a última data de venda.</div>
                            </div>
                            <div class="col-sm-7">
                                <label class="form-label" for="observacao">Condição especial <span class="fx-muted">(aparece no investimento)</span></label>
                                <input id="observacao" name="observacao" class="form-control" maxlength="300" value="{{ old('observacao', $p->observacao) }}" placeholder="Ex.: condição válida para fechamento até sexta">
                                <div class="form-text"><span id="obs-cont">0</span>/300</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="fx-card fx-resumo-proposta" style="position:sticky;top:84px">
                    <div class="fx-card__head"><h2><i data-lucide="calculator" style="width:17px;height:17px"></i> Resumo</h2><small id="r-part"></small></div>
                    <div class="fx-card__body">
                        <dl class="fx-dl mb-2">
                            <dt>Valor de tabela</dt><dd id="r-tabela" class="text-end fw-semibold">—</dd>
                            <dt>Desconto</dt><dd id="r-desconto" class="text-end">—</dd>
                            <dt>Valor final</dt><dd id="r-final" class="text-end fw-bold" style="font-size:20px">—</dd>
                            <dt>Por participante</dt><dd id="r-pessoa" class="text-end">—</dd>
                            <dt>Pix</dt><dd id="r-pix" class="text-end">—</dd>
                            <dt>Cartão</dt><dd id="r-parcela" class="text-end">—</dd>
                        </dl>
                        <div id="r-alerta" class="fx-alert fx-alert--warning mb-2" hidden><i data-lucide="shield-alert"></i><div id="r-alerta-txt"></div></div>
                        <div id="r-erro" class="fx-alert fx-alert--danger mb-2" hidden><i data-lucide="alert-octagon"></i><div id="r-erro-txt"></div></div>
                        <div class="d-grid gap-2">
                            <button class="btn btn-gold" name="acao" value="gerar"><i data-lucide="file-check-2"></i> {{ $editando && $p->numero ? 'Salvar e gerar de novo' : 'Gerar proposta' }}</button>
                            @if (! $editando || $p->status === 'rascunho')
                                <button class="btn btn-ghost" name="acao" value="rascunho" formnovalidate><i data-lucide="save"></i> Salvar rascunho</button>
                            @endif
                        </div>
                        <p class="small fx-muted mt-3 mb-0">Pix com {{ PS::pct($regras['pix_percentual']) }} de desconto{{ $regras['pix_acumula_desconto'] ? ' sobre o valor final' : ' só quando não há desconto do vendedor' }} · cartão em até {{ $regras['parcelas'] }}x sem juros · boleto ou depósito · nota fiscal no CNPJ.</p>
                    </div>
                </div>
            </div>
        </div>
    </form>
@endsection

@push('scripts')
<script src="{{ asset('js/fornecedores/propostas.js') }}?v={{ @filemtime(public_path('js/fornecedores/propostas.js')) }}"></script>
@endpush
