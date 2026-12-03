{{--
    Para quem vai o WhatsApp (proposta e link de pagamento). Com o 010: contatos (nome · cargo) e telefones da
    empresa; padrão = o contato do A/C ($preferido), senão o principal. Sem o 010: os telefones, como antes.
--}}
@php
    $destinos = app(\App\Services\Fornecedores\LeadContatoService::class)->destinosWhatsapp($lead, $preferido ?? null);
@endphp
@if (count($destinos) > 1)
    <select name="telefone" class="form-select form-select-sm" style="width:auto;max-width:100%" aria-label="Enviar para">
        @foreach ($destinos as $d)<option value="{{ $d['valor'] }}" @selected($d['selecionado'])>{{ $d['rotulo'] }}</option>@endforeach
    </select>
@elseif (count($destinos) === 1)
    <input type="hidden" name="telefone" value="{{ $destinos[0]['valor'] }}">
    <span class="small">{{ $destinos[0]['rotulo'] }}</span>
@endif
