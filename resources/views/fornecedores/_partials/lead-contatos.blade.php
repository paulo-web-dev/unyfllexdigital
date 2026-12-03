{{--
    Bloco "Contatos" da ficha do lead (010): uma linha por pessoa + "Telefones da empresa (Receita)".
    Parâmetros: $lead (com contatosOrdenados carregado), $empresa (null = lead sem CNPJ).
    Quem vê a ficha pode editar (vendedor: só os próprios leads; gestor/admin: todos).
--}}
@php
    use App\Models\Fornecedores\LeadContato;
    use App\Services\Fornecedores\Formatador as F;
    $contatos = $lead->listaContatos();
    $podeWhats = $lead->podeWhatsapp();
    $telEmpresa = $lead->telefonesDaEmpresa();
    $invEmpresa = array_values(array_filter([
        $empresa?->telefone_invalido ? $empresa->telefone : null,
        $empresa?->telefone2_invalido ? $empresa->telefone2 : null,
    ]));
    $formAberto = (string) session('contato_form', '');
    $todos = $contatos->map(fn (LeadContato $c) => $c->textoCopia())->implode("\n");
@endphp
<datalist id="fx-cargos">@foreach (LeadContato::CARGOS as $cg)<option value="{{ $cg }}">@endforeach</datalist>

<div class="fx-card mb-3" id="contatos">
    <div class="fx-card__head">
        <h2>Contatos</h2>
        @if ($contatos->count() > 1)
            <button type="button" class="btn btn-sm btn-ghost" data-fx-copiar="{{ $todos }}"><i data-lucide="copy"></i> Copiar todos</button>
        @endif
    </div>
    <div class="fx-card__body">
        @if ($contatos->isEmpty())
            <p class="fx-muted small mb-2">Nenhuma pessoa cadastrada. Adicione quem atende no comercial, nas licitações, no financeiro…</p>
        @else
            <ul class="fx-pessoas">
                @foreach ($contatos as $c)
                    @php $tel = $c->telefoneValido(); @endphp
                    <li class="fx-pessoa" data-contato="{{ $c->id }}">
                        <div class="fx-pessoa__linha">
                            <span class="fx-pessoa__nome">{{ $c->nome }}</span>
                            @if ($c->cargo)<span class="fx-pessoa__cargo">· {{ $c->cargo }}</span>@endif
                            @if ($c->telefone)
                                <span>·</span>
                                @if ($tel)
                                    <a class="fx-pessoa__tel" href="tel:+55{{ $tel }}">{{ F::telefone($c->telefone) }}</a>
                                @else
                                    <s class="fx-muted" title="Marcado como inválido">{{ F::telefone($c->telefone) }}</s>
                                @endif
                            @endif
                            @if ($c->tem_whatsapp && $c->telefone)<i data-lucide="message-circle" class="fx-ico-whats" aria-label="Tem WhatsApp"></i>@endif
                            @if ($c->principal)<span class="fx-selo-principal">principal</span>@endif
                        </div>
                        @if ($c->email)<div class="small"><a href="mailto:{{ $c->email }}">{{ $c->email }}</a></div>@endif
                        @if ($c->telefone && ! $tel)<div class="fx-pessoa__obs">Número marcado como inválido. Edite o contato para trocar.</div>@endif
                        @if ($c->observacao)<div class="fx-pessoa__obs">{{ $c->observacao }}</div>@endif
                        <div class="fx-pessoa__acoes">
                            <button type="button" class="btn btn-ghost" data-fx-copiar="{{ $c->textoCopia() }}" aria-label="Copiar {{ $c->nome }}"><i data-lucide="copy"></i> Copiar</button>
                            @if ($tel)<a class="btn btn-ghost" href="tel:+55{{ $tel }}"><i data-lucide="phone"></i> Ligar</a>@endif
                            @if ($tel && $c->tem_whatsapp && $podeWhats)
                                <form method="POST" action="{{ route('forn.leads.whatsapp', $lead) }}" target="_blank">
                                    @csrf <input type="hidden" name="contato_id" value="{{ $c->id }}">
                                    <button class="btn btn-whats"><i data-lucide="message-circle"></i> WhatsApp</button>
                                </form>
                            @endif
                            @if ($c->email)<a class="btn btn-ghost" href="mailto:{{ $c->email }}"><i data-lucide="mail"></i> E-mail</a>@endif
                        </div>
                        <details class="mt-1" @if ($formAberto === (string) $c->id) open @endif>
                            <summary class="small fx-muted" style="cursor:pointer">Editar</summary>
                            <div class="fx-pessoa-form">
                                @include('fornecedores._partials.lead-contato-form', ['lead' => $lead, 'c' => $c, 'usarOld' => $formAberto === (string) $c->id])
                                <div class="d-flex gap-2 flex-wrap mt-2">
                                    @unless ($c->principal)
                                        <form method="POST" action="{{ route('forn.leads.contatos.principal', [$lead, $c]) }}">@csrf<button class="btn btn-sm btn-outline-gold"><i data-lucide="star"></i> Tornar principal</button></form>
                                    @endunless
                                    <form method="POST" action="{{ route('forn.leads.contatos.destroy', [$lead, $c]) }}" data-fx-confirmar="Remover o contato {{ $c->rotulo() }}?">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-ghost text-danger"><i data-lucide="trash-2"></i> Remover</button>
                                    </form>
                                </div>
                            </div>
                        </details>
                    </li>
                @endforeach
            </ul>
        @endif

        <details class="mt-2" @if ($formAberto === 'novo') open @endif>
            <summary class="btn btn-sm btn-outline-gold"><i data-lucide="user-plus"></i> Adicionar contato</summary>
            <div class="fx-pessoa-form">
                @include('fornecedores._partials.lead-contato-form', ['lead' => $lead, 'c' => null, 'usarOld' => $formAberto === 'novo'])
            </div>
        </details>

        @if ($contatos->isNotEmpty() && ! $podeWhats && $lead->etapa !== 'opt_out')
            <p class="small fx-muted mt-2 mb-0"><i data-lucide="info" style="width:14px;height:14px"></i> Registre uma tentativa de ligação antes de abrir o WhatsApp (regra de opt-in da Meta).</p>
        @endif

        @if ($empresa)
            <div class="fx-subtitulo">Telefones da empresa (Receita)</div>
            @forelse ($telEmpresa as $t)
                <div class="fx-contato-linha">
                    <a class="fx-tel" href="tel:+55{{ $t }}"><i data-lucide="phone" style="width:16px;height:16px"></i> {{ F::telefone($t) }}</a>
                    <div class="d-flex gap-1">
                        <button type="button" class="btn btn-sm btn-ghost" data-fx-copiar="{{ F::telefone($t) }}" aria-label="Copiar telefone"><i data-lucide="copy"></i></button>
                        @if ($podeWhats)
                            <form method="POST" action="{{ route('forn.leads.whatsapp', $lead) }}" target="_blank">
                                @csrf <input type="hidden" name="telefone" value="{{ $t }}">
                                <button class="btn btn-sm btn-whats"><i data-lucide="message-circle"></i> WhatsApp</button>
                            </form>
                        @endif
                    </div>
                </div>
            @empty
                <p class="fx-muted small mb-1">Sem telefone válido da empresa.@if ($empresa->enriquecimento_status !== 'ok') O enriquecimento ainda não trouxe contato.@endif</p>
            @endforelse
            @foreach ($invEmpresa as $inv)
                <div class="small fx-muted"><s>{{ F::telefone($inv) }}</s> marcado como inválido</div>
            @endforeach
            @if ($empresa->email)<div class="mt-2 small"><i data-lucide="mail" style="width:14px;height:14px"></i> <a href="mailto:{{ $empresa->email }}">{{ $empresa->email }}</a> <span class="fx-muted">(empresa)</span></div>@endif
        @endif

        <details class="mt-3">
            <summary class="small fw-semibold" style="cursor:pointer">{{ $empresa ? 'Editar telefones da empresa e valor potencial' : 'Editar valor potencial' }}</summary>
            <form method="POST" action="{{ route('forn.leads.contato', $lead) }}" class="mt-2">
                @csrf @method('PUT')
                @if ($empresa)
                    <div class="mb-2"><label class="form-label small" for="c-t1">Telefone</label><input id="c-t1" name="telefone" class="form-control form-control-sm" value="{{ old('telefone', $empresa->telefone) }}" placeholder="(41) 3333-4444"></div>
                    <div class="mb-2"><label class="form-label small" for="c-t2">Telefone 2</label><input id="c-t2" name="telefone2" class="form-control form-control-sm" value="{{ old('telefone2', $empresa->telefone2) }}"></div>
                    <div class="mb-2"><label class="form-label small" for="c-em">E-mail</label><input id="c-em" type="email" name="email" class="form-control form-control-sm" value="{{ old('email', $empresa->email) }}"></div>
                @endif
                <div class="mb-2"><label class="form-label small" for="c-vp">Valor potencial (R$)</label><input id="c-vp" type="number" step="0.01" min="0" name="valor_potencial" class="form-control form-control-sm" value="{{ old('valor_potencial', $lead->valor_potencial) }}"></div>
                <button class="btn btn-sm btn-ink">Salvar</button>
            </form>
        </details>
    </div>
</div>

@if ($lead->contato_nome || $lead->contato_whatsapp || $lead->contato_email)
    <div class="fx-card mb-3">
        <div class="fx-card__head"><h2>Pré-inscrição LP</h2><small>como a pessoa informou</small></div>
        <div class="fx-card__body">
            <dl class="fx-dl mb-0">
                @if ($lead->contato_nome)<dt>Nome</dt><dd>{{ $lead->contato_nome }}</dd>@endif
                @if ($lead->contato_whatsapp)<dt>WhatsApp</dt><dd>{!! $lead->contato_whatsapp_invalido ? '<s>'.e(F::telefone($lead->contato_whatsapp)).'</s> (inválido)' : e(F::telefone($lead->contato_whatsapp)) !!}</dd>@endif
                @if ($lead->contato_email)<dt>E-mail</dt><dd>{{ $lead->contato_email }}</dd>@endif
                @if ($lead->lp_inscrito_em)<dt>Inscrição</dt><dd>{{ F::dataHora($lead->lp_inscrito_em) }}</dd>@endif
            </dl>
        </div>
    </div>
@endif
