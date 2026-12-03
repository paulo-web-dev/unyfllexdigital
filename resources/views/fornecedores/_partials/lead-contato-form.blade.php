{{--
    Formulário inline de contato do lead (010). $c null = novo. $usarOld = este formulário voltou com erro.
--}}
@php
    use App\Services\Fornecedores\Formatador as F;
    $id = $c ? 'ct'.$c->id : 'ctnovo';
    $v = fn (string $campo, $atual) => $usarOld ? old($campo, $atual) : $atual;
@endphp
<form method="POST" action="{{ $c ? route('forn.leads.contatos.update', [$lead, $c]) : route('forn.leads.contatos.store', $lead) }}">
    @csrf @if ($c) @method('PUT') @endif
    <div class="row g-2">
        <div class="col-sm-6"><label class="form-label small" for="{{ $id }}-n">Nome</label>
            <input id="{{ $id }}-n" name="nome" class="form-control form-control-sm" maxlength="150" required value="{{ $v('nome', $c?->nome) }}"></div>
        <div class="col-sm-6"><label class="form-label small" for="{{ $id }}-c">Cargo/área</label>
            <input id="{{ $id }}-c" name="cargo" class="form-control form-control-sm" maxlength="80" list="fx-cargos" placeholder="Diretor, Licitações, RH…" value="{{ $v('cargo', $c?->cargo) }}"></div>
        <div class="col-sm-6"><label class="form-label small" for="{{ $id }}-t">Telefone</label>
            <input id="{{ $id }}-t" name="telefone" class="form-control form-control-sm" maxlength="20" inputmode="tel" placeholder="(44) 99999-9999" value="{{ $v('telefone', $c?->telefone ? F::telefone($c->telefone) : '') }}"></div>
        <div class="col-sm-6"><label class="form-label small" for="{{ $id }}-e">E-mail</label>
            <input id="{{ $id }}-e" name="email" type="email" class="form-control form-control-sm" maxlength="190" value="{{ $v('email', $c?->email) }}"></div>
        <div class="col-12"><label class="form-label small" for="{{ $id }}-o">Observação</label>
            <input id="{{ $id }}-o" name="observacao" class="form-control form-control-sm" maxlength="255" placeholder="Ex.: melhor horário à tarde" value="{{ $v('observacao', $c?->observacao) }}"></div>
        <div class="col-12 d-flex gap-3 flex-wrap">
            <input type="hidden" name="tem_whatsapp" value="0">
            <label class="form-check small mb-0"><input class="form-check-input" type="checkbox" name="tem_whatsapp" value="1" @checked($v('tem_whatsapp', $c ? $c->tem_whatsapp : false))> Tem WhatsApp</label>
            @unless ($c?->principal)
                <input type="hidden" name="principal" value="0">
                <label class="form-check small mb-0"><input class="form-check-input" type="checkbox" name="principal" value="1" @checked($v('principal', false))> Contato principal</label>
            @endunless
        </div>
    </div>
    <div class="form-text">Informe o telefone ou o e-mail.</div>
    <button class="btn btn-sm btn-ink mt-2">{{ $c ? 'Salvar contato' : 'Adicionar' }}</button>
</form>
