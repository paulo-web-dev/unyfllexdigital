@extends('layouts.fornecedores')
@section('title', 'Configurações')
@php use App\Services\Fornecedores\Formatador as F; @endphp

@section('content')
    <div class="fx-page-head">
        <div>
            <div class="fx-eyebrow">Administração</div>
            <h1>Configurações do CRM</h1>
            <p>Score, funil, distribuição, rotas e enriquecimento.</p>
        </div>
        @if ($instalado)
            <div class="fx-actions">
                <form method="POST" action="{{ route('forn.leads.recalcular-score') }}">
                    @csrf
                    <button class="btn btn-outline-gold" data-fx-confirm="Recalcular o score de todos os leads com os pesos e a sede atuais?"><i data-lucide="refresh-cw"></i> Recalcular score de todos</button>
                </form>
            </div>
        @endif
    </div>

    @unless ($instalado)
        @include('fornecedores._partials.nao-instalado', ['arquivo' => '004_fase2.sql'])
    @else
        <form method="POST" action="{{ route('forn.configuracoes.update') }}" novalidate>
            @csrf @method('PUT')
            <div class="row g-3">
                <div class="col-lg-7">
                    <div class="fx-card mb-3">
                        <div class="fx-card__head"><h2>Pesos do score</h2><small>soma limitada a 100</small></div>
                        <div class="fx-card__body">
                            <div class="row g-2">
                                @foreach ($rotulosPesos as $k => $rotulo)
                                    <div class="col-md-6">
                                        <label class="form-label small" for="p-{{ $k }}">{{ $rotulo }}</label>
                                        <input type="number" id="p-{{ $k }}" name="pesos[{{ $k }}]" min="0" max="100" value="{{ old('pesos.'.$k, $pesos[$k]) }}" class="form-control form-control-sm @error('pesos.'.$k) is-invalid @enderror">
                                    </div>
                                @endforeach
                            </div>
                            <p class="small fx-muted mt-3 mb-0">CNPJ com situação diferente de ATIVA tem score 0. A soma máxima possível com estes pesos é
                                <strong>{{ $pesos['perdeu'] + $pesos['venceu'] + $pesos['participacao_12m_max'] + $pesos['porte_me_epp'] + max($pesos['sede_municipio'], $pesos['sede_uf']) + $pesos['telefone'] + $pesos['recente_60d'] }}</strong>; o score final é limitado a 100.</p>
                        </div>
                    </div>

                    <div class="fx-card mb-3">
                        <div class="fx-card__head"><h2>Sede (proximidade)</h2></div>
                        <div class="fx-card__body">
                            <div class="row g-2">
                                <div class="col-4 col-md-3">
                                    <label class="form-label small" for="sede_uf">UF</label>
                                    <select id="sede_uf" name="sede_uf" class="form-select form-select-sm">
                                        @foreach ($ufs as $uf)<option value="{{ $uf }}" @selected(old('sede_uf', $c['sede_uf']) === $uf)>{{ $uf }}</option>@endforeach
                                    </select>
                                </div>
                                <div class="col-8 col-md-5">
                                    <label class="form-label small" for="sede_codigo_ibge">Código IBGE do município</label>
                                    <input id="sede_codigo_ibge" name="sede_codigo_ibge" value="{{ old('sede_codigo_ibge', $c['sede_codigo_ibge']) }}" maxlength="7" inputmode="numeric" class="form-control form-control-sm fx-mono @error('sede_codigo_ibge') is-invalid @enderror">
                                    @error('sede_codigo_ibge')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                            </div>
                            <p class="small fx-muted mt-2 mb-0">Usa a cidade da empresa vinda do enriquecimento; sem enriquecimento, a localidade do fornecedor informada pelo PNCP.</p>
                        </div>
                    </div>

                    <div class="fx-card">
                        <div class="fx-card__head"><h2>Motivos de perda</h2><small>um por linha</small></div>
                        <div class="fx-card__body">
                            <textarea name="motivos_perda" rows="7" class="form-control @error('motivos_perda') is-invalid @enderror">{{ old('motivos_perda', implode("\n", (array) $c['motivos_perda'])) }}</textarea>
                            <div class="form-text">"CNPJ inativo" é mantido sempre: o enriquecimento usa esse motivo automaticamente.</div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-5">
                    <div class="fx-card mb-3">
                        <div class="fx-card__head"><h2>Leads e rotas</h2></div>
                        <div class="fx-card__body">
                            <div class="mb-3">
                                <label class="form-label small" for="dias_sem_contato">Dias para "sem contato"</label>
                                <input type="number" id="dias_sem_contato" name="dias_sem_contato" min="1" max="365" value="{{ old('dias_sem_contato', $c['dias_sem_contato']) }}" class="form-control form-control-sm">
                            </div>
                            <div class="mb-3">
                                <label class="form-label small" for="limite_por_vendedor">Limite de leads abertos por vendedor (distribuição)</label>
                                <input type="number" id="limite_por_vendedor" name="limite_por_vendedor" min="1" value="{{ old('limite_por_vendedor', $c['limite_por_vendedor']) }}" class="form-control form-control-sm">
                            </div>
                            <div class="mb-3">
                                <label class="form-label small" for="meta_ligacoes_padrao">Meta padrão de ligações/dia</label>
                                <input type="number" id="meta_ligacoes_padrao" name="meta_ligacoes_padrao" min="1" max="500" value="{{ old('meta_ligacoes_padrao', $c['meta_ligacoes_padrao']) }}" class="form-control form-control-sm">
                                <div class="form-text">Vale para vendedores sem meta própria no cadastro.</div>
                            </div>
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" role="switch" id="leads_automaticos" name="leads_automaticos" value="1" @checked(old('leads_automaticos', $c['leads_automaticos']))>
                                <label class="form-check-label" for="leads_automaticos"><strong>Gerar lead automaticamente</strong><br><span class="small fx-muted">Para toda empresa PJ nova que a coleta do PNCP trouxer.</span></label>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="leads_incluir_mei" name="leads_incluir_mei" value="1" @checked(old('leads_incluir_mei', $c['leads_incluir_mei']))>
                                <label class="form-check-label" for="leads_incluir_mei"><strong>Incluir MEI na geração de leads</strong><br><span class="small fx-muted">MEI nunca exporta dados além de razão social, CNPJ, telefone e e-mail.</span></label>
                            </div>
                        </div>
                    </div>

                    <div class="fx-card mb-3">
                        <div class="fx-card__head"><h2>Enriquecimento de CNPJ</h2></div>
                        <div class="fx-card__body">
                            <dl class="fx-dl mb-3">
                                <dt>Provedor</dt><dd>{{ $provedor === 'cnpja' ? 'CNPJá (aberta)' : 'BrasilAPI' }}</dd>
                                <dt>Intervalo</dt><dd>{{ F::numero($intervalo) }} ms entre consultas</dd>
                                <dt>Botão "Enriquecer"</dt><dd>{{ $webhookEnriq ? 'webhook configurado' : 'sem webhook: só pela rodada agendada' }}</dd>
                            </dl>
                            <div class="form-text mb-2">Provedor e intervalo vêm do <code>.env</code> (FORNECEDORES_CNPJ_*).</div>
                            <label class="form-label small">UFs para enriquecer <span class="fx-muted">(nenhuma marcada = todas)</span></label>
                            <div class="fx-ufs">
                                @php $marcadas = old('enriquecer_ufs', (array) $c['enriquecer_ufs']); @endphp
                                @foreach ($ufs as $uf)
                                    <input type="checkbox" class="btn-check" id="uf-{{ $uf }}" name="enriquecer_ufs[]" value="{{ $uf }}" @checked(in_array($uf, $marcadas, true))>
                                    <label class="fx-uf" for="uf-{{ $uf }}">{{ $uf }}</label>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    @if ($fase3)
                        <div class="fx-card mb-3">
                            <div class="fx-card__head"><h2>Atas com IA</h2></div>
                            <div class="fx-card__body">
                                <div class="form-check form-switch mb-3">
                                    <input class="form-check-input" type="checkbox" role="switch" id="atas_automatico" name="atas_automatico" value="1" @checked(old('atas_automatico', $c['atas_automatico']))>
                                    <label class="form-check-label" for="atas_automatico"><strong>Processar atas automaticamente</strong><br><span class="small fx-muted">Desligado: só as contratações pedidas pelo botão "Processar atas". Ligado: entram também todas as contratações com resultado. Cada documento custa uma chamada à IA.</span></label>
                                </div>
                                <div class="row g-2">
                                    <div class="col-6">
                                        <label class="form-label small" for="atas_amostra_percentual">Amostra para revisão (%)</label>
                                        <input type="number" id="atas_amostra_percentual" name="atas_amostra_percentual" min="0" max="100" value="{{ old('atas_amostra_percentual', $c['atas_amostra_percentual']) }}" class="form-control form-control-sm @error('atas_amostra_percentual') is-invalid @enderror">
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label small" for="atas_confianca_minima">Confiança mínima (%)</label>
                                        <input type="number" id="atas_confianca_minima" name="atas_confianca_minima" min="0" max="100" value="{{ old('atas_confianca_minima', $c['atas_confianca_minima']) }}" class="form-control form-control-sm @error('atas_confianca_minima') is-invalid @enderror">
                                    </div>
                                </div>
                                <div class="form-text">Vão sempre para revisão: CNPJ inválido, linha abaixo da confiança mínima e ata que contradiz a API (vencedor × inabilitado). Além desses, a amostra sorteia o percentual acima.</div>
                            </div>
                        </div>
                    @endif

                    <button class="btn btn-gold w-100"><i data-lucide="save"></i> Salvar configurações</button>
                </div>
            </div>
        </form>
    @endunless
@endsection
