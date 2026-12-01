{{--
    Lead sem empresa (ou da LP com CNPJ inativo): campo para vincular o CNPJ. Se já existir lead da
    empresa ($conflito), mostra o outro lead e o botão de mesclar (quem pode: ver LeadVinculoService::podeMesclar).
--}}
@php
    use App\Services\Fornecedores\Formatador as F;
    $vinculo = app(\App\Services\Fornecedores\LeadVinculoService::class);
@endphp
<div class="fx-card mb-3" data-fx-vincular>
    <div class="fx-card__head">
        <h2>{{ $empresa ? 'Trocar o CNPJ' : 'Sem CNPJ informado' }}</h2>
        <small>{{ $empresa ? 'o CNPJ informado está inativo' : 'vincule a empresa para ver participações e dados da Receita' }}</small>
    </div>
    <div class="fx-card__body">
        <form method="POST" action="{{ route('forn.leads.vincular', $lead) }}" class="d-flex gap-2 flex-wrap align-items-end">
            @csrf
            <div>
                <label class="form-label small" for="v-cnpj">CNPJ da empresa</label>
                <input id="v-cnpj" name="cnpj" class="form-control form-control-sm fx-mono" inputmode="numeric" placeholder="00.000.000/0000-00" value="{{ old('cnpj') }}" style="min-width:220px" required>
                @error('cnpj')<div class="small text-danger mt-1">{{ $message }}</div>@enderror
            </div>
            <button class="btn btn-sm btn-gold"><i data-lucide="link"></i> Vincular CNPJ</button>
        </form>

        @if ($conflito)
            <div class="fx-alert fx-alert--warning mt-3 mb-0" data-fx-conflito>
                <i data-lucide="git-merge"></i>
                <div>
                    Já existe o lead <a href="{{ route('forn.leads.show', $conflito) }}" target="_blank">#{{ $conflito->id }} · {{ $conflito->nome_exibido }}</a>
                    ({{ $conflito->etapaLabel() }}, responsável: {{ $conflito->responsavel->nome ?? 'sem responsável' }}).
                    @if ($vinculo->podeMesclar($lead, $conflito, $usuario))
                        <form method="POST" action="{{ route('forn.leads.mesclar', [$lead, $conflito]) }}" class="mt-2" onsubmit="return confirm(this.querySelector('button').dataset.msg)">
                            @csrf
                            <button class="btn btn-sm btn-ink" data-msg="Mesclar este lead no #{{ $conflito->id }}? Atividades, pré-inscrições, etiquetas e rota vão para o lead da empresa e este lead é apagado (um snapshot fica guardado no histórico).">
                                <i data-lucide="git-merge"></i> Mesclar neste lead
                            </button>
                        </form>
                    @else
                        <div class="mt-1">O lead é de outro vendedor: peça a um gestor para mesclar.</div>
                    @endif
                </div>
            </div>
        @endif
    </div>
</div>
