{{--
    Selos de um LEAD: selos da empresa (MEI, situação, perdeu recentemente) + etiquetas (ex.: "LP")
    + "Sem CNPJ" quando o lead não tem empresa. Uso: @include('fornecedores._partials.etiquetas', ['lead' => $l])
    Carregue 'etiquetas' com with() nas listas para não fazer uma consulta por lead.
--}}
@if ($lead->empresa)
    @include('fornecedores._partials.selos', ['empresa' => $lead->empresa])
@elseif (! $lead->empresa_id)
    <span class="fx-badge fx-badge--neutral fx-badge--plain fx-selo" title="Pré-inscrição sem CNPJ: informe o CNPJ na ficha para vincular a empresa">Sem CNPJ</span>
@endif
@if (\App\Services\Fornecedores\Instalacao::lp())
    @foreach ($lead->etiquetas as $et)
        <span class="fx-badge fx-badge--gold fx-badge--plain fx-selo" title="Etiqueta">{{ $et->etiqueta }}</span>
    @endforeach
@endif
