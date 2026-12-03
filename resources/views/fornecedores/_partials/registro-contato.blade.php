{{--
    Registro rápido de ligação. Usado na ficha do lead e na "Minha rota".
    Parâmetros: $action (URL do POST), $lead, $botao (texto), $extra (HTML de campos ocultos, opcional),
    $compacto (bool: layout da rota no celular).
--}}
@php
    use App\Services\Fornecedores\Formatador as F;
    use App\Services\Fornecedores\Tempo;
    $resultadosUi = [
        'atendeu' => ['phone-incoming', 'Atendeu', 'success'],
        'interessado' => ['star', 'Interessado', 'gold'],
        'retornar' => ['calendar-clock', 'Retornar', 'info'],
        'nao_atendeu' => ['phone-missed', 'Não atendeu', 'neutral'],
        'caixa_postal' => ['voicemail', 'Caixa postal', 'neutral'],
        'numero_invalido' => ['phone-off', 'Nº inválido', 'warning'],
        'sem_interesse' => ['thumbs-down', 'Sem interesse', 'danger'],
    ];
    // WhatsApp informado na LP primeiro, depois os telefones da empresa (Lead::telefonesDeContato()).
    $telefones = $lead->telefonesDeContato();
    // Com o 010: "Com quem falou?" = contatos (o principal já selecionado) + telefones da empresa.
    $comContatos = \App\Services\Fornecedores\Instalacao::contatos();
    $pessoas = $comContatos ? $lead->listaContatos()->filter(fn ($c) => $c->telefone) : collect();
    $telEmpresa = $comContatos ? array_values(array_diff($lead->telefonesDaEmpresa(), $pessoas->pluck('telefone')->all())) : [];
    $uid = 'rc'.substr(md5($action), 0, 6);
@endphp
<form method="POST" action="{{ $action }}" class="fx-contato {{ ! empty($compacto) ? 'fx-contato--compacto' : '' }}" data-fx-contato novalidate>
    @csrf
    <input type="hidden" name="tipo" value="ligacao">
    {!! $extra ?? '' !!}

    @if ($comContatos && ($pessoas->count() + count($telEmpresa)) > 1)
        <div class="mb-2">
            <label class="form-label small" for="{{ $uid }}-tel">Com quem falou?</label>
            <select id="{{ $uid }}-tel" name="telefone" class="form-select form-select-sm">
                @foreach ($pessoas as $pc)
                    <option value="c:{{ $pc->id }}" @selected($pc->principal)>{{ $pc->rotulo() }} · {{ F::telefone($pc->telefone) }}{{ $pc->telefone_invalido ? ' (inválido)' : '' }}</option>
                @endforeach
                @foreach ($telEmpresa as $t)
                    <option value="e:{{ $t }}" @selected($pessoas->isEmpty() && $loop->first)>Telefone da empresa · {{ F::telefone($t) }}</option>
                @endforeach
            </select>
        </div>
    @elseif ($comContatos && $pessoas->count() === 1)
        <input type="hidden" name="telefone" value="c:{{ $pessoas->first()->id }}">
    @elseif ($comContatos && count($telEmpresa) === 1)
        <input type="hidden" name="telefone" value="e:{{ $telEmpresa[0] }}">
    @elseif (! $comContatos && count($telefones) > 1)
        <div class="mb-2">
            <label class="form-label small" for="{{ $uid }}-tel">Número discado</label>
            <select id="{{ $uid }}-tel" name="telefone" class="form-select form-select-sm">
                @foreach ($telefones as $t)<option value="{{ $t }}">{{ F::telefone($t) }}{{ $lead->contato_whatsapp ? " · ".$lead->origemTelefone($t) : "" }}</option>@endforeach
            </select>
        </div>
    @elseif (! $comContatos && count($telefones) === 1)
        <input type="hidden" name="telefone" value="{{ $telefones[0] }}">
    @endif

    <div class="fx-resultados" role="radiogroup" aria-label="Resultado da ligação">
        @foreach ($resultadosUi as $valor => [$icone, $rotulo, $cor])
            <input type="radio" class="btn-check" name="resultado" id="{{ $uid }}-{{ $valor }}" value="{{ $valor }}" autocomplete="off" @checked(old('resultado') === $valor) required>
            <label class="fx-resultado fx-resultado--{{ $cor }}" for="{{ $uid }}-{{ $valor }}"><i data-lucide="{{ $icone }}"></i><span>{{ $rotulo }}</span></label>
        @endforeach
    </div>

    <div class="row g-2 mt-1">
        <div class="col-12">
            <label class="form-label small" for="{{ $uid }}-obs">Observação</label>
            <textarea id="{{ $uid }}-obs" name="observacao" rows="2" class="form-control" maxlength="5000" placeholder="O que foi conversado, com quem falou…">{{ old('observacao') }}</textarea>
        </div>
        <div class="col-12">
            <label class="form-label small" for="{{ $uid }}-ret">Agendar retorno <span class="fx-muted" data-fx-retorno-obrig hidden>(obrigatório)</span></label>
            <div class="d-flex gap-2 flex-wrap align-items-center">
                <input type="datetime-local" id="{{ $uid }}-ret" name="retorno" class="form-control" style="max-width:230px" value="{{ old('retorno') }}" data-fx-retorno>
                <button type="button" class="btn btn-sm btn-ghost" data-fx-quando="+2h" data-fx-agora="{{ Tempo::agora()->format('Y-m-d\TH:i') }}">+2 h</button>
                <button type="button" class="btn btn-sm btn-ghost" data-fx-quando="amanha9" data-fx-agora="{{ Tempo::agora()->format('Y-m-d\TH:i') }}">Amanhã 9h</button>
                <button type="button" class="btn btn-sm btn-ghost" data-fx-quando="limpar">Limpar</button>
            </div>
            <div class="form-text">Horário de Brasília.</div>
        </div>
    </div>
    <button type="submit" class="btn btn-gold w-100 mt-3"><i data-lucide="check"></i> {{ $botao ?? 'Registrar ligação' }}</button>
</form>
