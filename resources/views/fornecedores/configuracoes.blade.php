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
                            <p class="small fx-muted mt-3 mb-0">CNPJ com situação diferente de ATIVA tem score 0 (exceto lead da LP, que mantém o score e mostra um alerta). A soma máxima possível com estes pesos é
                                <strong>{{ $pesos['perdeu'] + $pesos['venceu'] + $pesos['participacao_12m_max'] + $pesos['porte_me_epp'] + max($pesos['sede_municipio'], $pesos['sede_uf']) + $pesos['telefone'] + $pesos['recente_60d'] + ($pesos['perdeu_recente_ata'] ?? 0) + ($pesos['origem_lp'] ?? 0) }}</strong>; o score final é limitado a 100.</p>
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
                                <div class="col-12 col-md-4">
                                    <label class="form-label small" for="sede_municipio_nome">Nome do município</label>
                                    <input id="sede_municipio_nome" name="sede_municipio_nome" value="{{ old('sede_municipio_nome', $c['sede_municipio_nome'] ?? 'Curitiba') }}" maxlength="120" class="form-control form-control-sm">
                                </div>
                            </div>
                            <p class="small fx-muted mt-2 mb-0">Usa a cidade da empresa vinda do enriquecimento; sem enriquecimento, a localidade do fornecedor informada pelo PNCP. Lead da LP sem CNPJ: compara a cidade digitada com o nome do município.</p>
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

                                <hr>
                                <h3 class="h6">Quais documentos ler</h3>
                                <div class="form-check form-switch mb-2">
                                    <input class="form-check-input" type="checkbox" role="switch" id="atas_incluir_homologacao" name="atas_incluir_homologacao" value="1" @checked(old('atas_incluir_homologacao', $c['atas_incluir_homologacao']))>
                                    <label class="form-check-label" for="atas_incluir_homologacao"><strong>Incluir termo de homologação e adjudicação</strong><br><span class="small fx-muted">Na investigação, esses termos traziam só o vencedor (5 de 5). Desligado economiza leituras.</span></label>
                                </div>
                                <label class="form-label small" for="atas_sistemas_pular">Sistemas a pular <span class="fx-muted">(um por linha; parte do nome do sistema de origem no PNCP)</span></label>
                                <textarea id="atas_sistemas_pular" name="atas_sistemas_pular" rows="3" class="form-control form-control-sm @error('atas_sistemas_pular') is-invalid @enderror">{{ old('atas_sistemas_pular', implode("\n", (array) $c['atas_sistemas_pular'])) }}</textarea>
                                <div class="form-text mb-3">Contratações desses sistemas nem são lidas (ex.: "AZ INFORMATICA": a ata de sessão só traz o vencedor).</div>

                                <h3 class="h6">Modo automático e limites</h3>
                                <label class="form-label small">Modalidades do modo automático</label>
                                <div class="fx-ufs mb-2">
                                    @php $modsMarcadas = array_map('intval', (array) old('atas_modalidades_auto', $c['atas_modalidades_auto'])); @endphp
                                    @foreach ([6 => 'Pregão eletr.', 4 => 'Concorrência eletr.', 7 => 'Pregão pres.', 5 => 'Concorrência pres.', 8 => 'Dispensa'] as $cod => $nome)
                                        <input type="checkbox" class="btn-check" id="mod-{{ $cod }}" name="atas_modalidades_auto[]" value="{{ $cod }}" @checked(in_array($cod, $modsMarcadas, true))>
                                        <label class="fx-uf" for="mod-{{ $cod }}">{{ $nome }}</label>
                                    @endforeach
                                </div>
                                <div class="row g-2">
                                    <div class="col-6">
                                        <label class="form-label small" for="atas_limite_documentos_dia">Máximo de documentos por dia</label>
                                        <input type="number" id="atas_limite_documentos_dia" name="atas_limite_documentos_dia" min="0" max="1000" value="{{ old('atas_limite_documentos_dia', $c['atas_limite_documentos_dia']) }}" class="form-control form-control-sm @error('atas_limite_documentos_dia') is-invalid @enderror">
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label small" for="atas_limite_custo_dia_brl">Teto de custo por dia (R$)</label>
                                        <input type="number" step="0.01" id="atas_limite_custo_dia_brl" name="atas_limite_custo_dia_brl" min="0" max="10000" value="{{ old('atas_limite_custo_dia_brl', $c['atas_limite_custo_dia_brl']) }}" class="form-control form-control-sm @error('atas_limite_custo_dia_brl') is-invalid @enderror">
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label small" for="cotacao_dolar">Cotação do dólar (R$ por US$)</label>
                                        <input type="number" step="0.0001" id="cotacao_dolar" name="cotacao_dolar" min="0" max="100" value="{{ old('cotacao_dolar', $c['cotacao_dolar']) }}" placeholder="vazio = automático bloqueado" class="form-control form-control-sm @error('cotacao_dolar') is-invalid @enderror">
                                    </div>
                                </div>
                                <div class="form-text">Os limites valem para toda leitura (manual ou automática). Sem cotação, o teto em R$ não é calculado e o <strong>modo automático fica bloqueado</strong>.</div>

                                <hr>
                                <h3 class="h6">Perdedor recente</h3>
                                <div class="form-check form-switch mb-2">
                                    <input class="form-check-input" type="checkbox" role="switch" id="leads_perdedor_ata" name="leads_perdedor_ata" value="1" @checked(old('leads_perdedor_ata', $c['leads_perdedor_ata']))>
                                    <label class="form-check-label" for="leads_perdedor_ata"><strong>Criar lead para quem a ata der como inabilitado ou desclassificado</strong><br><span class="small fx-muted">Mesmo com "Gerar lead automaticamente" desligado. A regra de MEI continua valendo.</span></label>
                                </div>
                                <label class="form-label small" for="perdedor_recente_dias">"Perdeu recentemente" vale por (dias)</label>
                                <input type="number" id="perdedor_recente_dias" name="perdedor_recente_dias" min="1" max="365" value="{{ old('perdedor_recente_dias', $c['perdedor_recente_dias']) }}" class="form-control form-control-sm @error('perdedor_recente_dias') is-invalid @enderror" style="max-width:140px">
                                <div class="form-text">Contado da data da sessão (encerramento das propostas) ou, sem ela, da publicação.</div>
                            </div>
                        </div>
                    @endif

                    <button class="btn btn-gold w-100"><i data-lucide="save"></i> Salvar configurações</button>
                </div>
            </div>
        </form>

        @if ($propostas ?? false)
            @php($pc = $comercial)
            <form method="POST" action="{{ route('forn.configuracoes.propostas') }}" class="mt-4" id="config-propostas">
                @csrf @method('PUT')
                <div class="fx-card">
                    <div class="fx-card__head"><h2><i data-lucide="file-signature" style="width:17px;height:17px"></i> Propostas · Imersão Seja Fornecedor</h2>
                        <small>vale para as propostas novas; as já geradas guardam os valores do dia</small></div>
                    <div class="fx-card__body">
                        <div class="row g-3">
                            <div class="col-md-3"><label class="form-label small" for="pp-1">Individual (R$)</label><input id="pp-1" name="tabela_1" class="form-control form-control-sm" inputmode="decimal" value="{{ old('tabela_1', number_format((float) $pc['tabela'][1], 2, ',', '.')) }}"></div>
                            <div class="col-md-3"><label class="form-label small" for="pp-2">2 participantes (R$)</label><input id="pp-2" name="tabela_2" class="form-control form-control-sm" inputmode="decimal" value="{{ old('tabela_2', number_format((float) $pc['tabela'][2], 2, ',', '.')) }}"></div>
                            <div class="col-md-3"><label class="form-label small" for="pp-5">Equipe de 5 (R$)</label><input id="pp-5" name="tabela_5" class="form-control form-control-sm" inputmode="decimal" value="{{ old('tabela_5', number_format((float) $pc['tabela'][5], 2, ',', '.')) }}"></div>
                            <div class="col-md-3"><label class="form-label small" for="pp-extra">Por pessoa acima de 5 (R$)</label><input id="pp-extra" name="pessoa_extra" class="form-control form-control-sm" inputmode="decimal" value="{{ old('pessoa_extra', number_format((float) $pc['pessoa_extra'], 2, ',', '.')) }}"></div>
                            <div class="col-12 form-text mt-0">3 e 4 participantes: proporcional entre 2 e 5. O preço por pessoa não pode subir com mais participantes (a tela recusa).</div>
                            <div class="col-md-3"><label class="form-label small" for="pp-pix">Desconto do Pix (%)</label><input type="number" id="pp-pix" name="pix_percentual" min="0" max="50" step="0.5" class="form-control form-control-sm" value="{{ old('pix_percentual', $pc['pix_percentual']) }}"></div>
                            <div class="col-md-3"><label class="form-label small" for="pp-parc">Parcelas no cartão</label><input type="number" id="pp-parc" name="parcelas" min="1" max="24" class="form-control form-control-sm" value="{{ old('parcelas', $pc['parcelas']) }}"></div>
                            <div class="col-md-6 d-flex align-items-end">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" role="switch" id="pp-acumula" name="pix_acumula_desconto" value="1" @checked(old('pix_acumula_desconto', $pc['pix_acumula_desconto']))>
                                    <label class="form-check-label" for="pp-acumula"><strong>Pix acumula com desconto do vendedor</strong><br><span class="small fx-muted">Desligado: o Pix só vale quando não houver desconto do vendedor.</span></label>
                                </div>
                            </div>
                            <div class="col-md-3"><label class="form-label small" for="pp-dv">Desconto máx. do vendedor (%)</label><input type="number" id="pp-dv" name="desconto_max_vendedor" min="0" max="99" step="0.5" class="form-control form-control-sm" value="{{ old('desconto_max_vendedor', $pc['desconto_max_vendedor']) }}"></div>
                            <div class="col-md-3"><label class="form-label small" for="pp-dg">Desconto máx. do gestor (%)</label><input type="number" id="pp-dg" name="desconto_max_gestor" min="0" max="99" step="0.5" class="form-control form-control-sm" value="{{ old('desconto_max_gestor', $pc['desconto_max_gestor']) }}"></div>
                            <div class="col-md-3"><label class="form-label small" for="pp-val">Validade padrão (dias)</label><input type="number" id="pp-val" name="validade_dias" min="1" max="60" class="form-control form-control-sm" value="{{ old('validade_dias', $pc['validade_dias']) }}"></div>
                            <div class="col-md-3"><label class="form-label small" for="pp-ult">Última data de venda</label><input type="date" id="pp-ult" name="ultima_data_venda" class="form-control form-control-sm" value="{{ old('ultima_data_venda', $pc['ultima_data_venda']) }}"></div>
                            <div class="col-md-3"><label class="form-label small" for="pp-mt">Meta da turma (inscrições)</label><input type="number" id="pp-mt" name="meta_total" min="0" max="10000" class="form-control form-control-sm" value="{{ old('meta_total', $pc['meta_total']) }}"></div>
                            <div class="col-md-3"><label class="form-label small" for="pp-mv">Meta por vendedor</label><input type="number" id="pp-mv" name="meta_por_vendedor" min="0" max="10000" class="form-control form-control-sm" value="{{ old('meta_por_vendedor', $pc['meta_por_vendedor']) }}"></div>
                            <div class="col-md-3"><label class="form-label small" for="pp-vagas">Vagas da turma</label><input type="number" id="pp-vagas" name="vagas" min="0" max="10000" class="form-control form-control-sm" value="{{ old('vagas', $pc['vagas']) }}"></div>
                            <div class="col-md-3"><label class="form-label small" for="pp-com">Comissão (%)</label><input type="number" id="pp-com" name="comissao_percentual" min="0" max="50" step="0.5" class="form-control form-control-sm" value="{{ old('comissao_percentual', $pc['comissao_percentual']) }}"></div>
                            <div class="col-md-3"><label class="form-label small" for="pp-bv">Bônus (R$)</label><input id="pp-bv" name="bonus_valor" class="form-control form-control-sm" inputmode="decimal" value="{{ old('bonus_valor', number_format((float) $pc['bonus_valor'], 2, ',', '.')) }}"></div>
                            <div class="col-md-3"><label class="form-label small" for="pp-ba">Bônus para quem vender acima de (R$)</label><input id="pp-ba" name="bonus_acima_de" class="form-control form-control-sm" inputmode="decimal" value="{{ old('bonus_acima_de', number_format((float) $pc['bonus_acima_de'], 2, ',', '.')) }}"></div>
                        </div>
                        <button class="btn btn-gold mt-3"><i data-lucide="save"></i> Salvar regras das propostas</button>
                    </div>
                </div>
            </form>
        @endif
    @endunless
@endsection
