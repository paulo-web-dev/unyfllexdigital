{{-- Histórico de mesclagens que tiveram este lead como destino (snapshot em forn_execucoes, tipo crm). --}}
@php use App\Services\Fornecedores\Formatador as F; @endphp
<div class="fx-card mt-3" data-fx-mesclagens>
    <div class="fx-card__head"><h2>Histórico de mesclagens</h2><small>leads que foram mesclados neste</small></div>
    <ul class="fx-tl">
        @foreach ($mesclagens as $ex)
            @php($r = $ex->resumoArray())
            @php($o = $r['origem'] ?? [])
            <li class="fx-tl__item">
                <span class="fx-tl__icon fx-tl__icon--nota"><i data-lucide="git-merge"></i></span>
                <div>
                    <strong>Lead #{{ $o['lead']['id'] ?? '?' }} · {{ $o['nome_exibido'] ?? '—' }}</strong>
                    <div class="fx-tl__texto">
                        Contato: {{ $o['contatos']['nome'] ?? '—' }} · {{ F::telefone($o['contatos']['whatsapp'] ?? '') ?: '—' }} · {{ $o['contatos']['email'] ?? '—' }}<br>
                        Etiquetas: {{ implode(', ', $o['etiquetas'] ?? []) ?: '—' }} ·
                        {{ count($o['atividades_movidas'] ?? []) }} atividade(s) movida(s) · {{ count($o['inscricoes_lp'] ?? []) }} pré-inscrição(ões)
                        · {{ count($o['rota_itens'] ?? []) }} item(ns) de rota
                    </div>
                    <div class="fx-tl__meta">{{ F::dataHora($ex->created_at) }} · {{ $r['por'] ?? 'Sistema' }} · @if ($usuario->vePorTodos())<a href="{{ route('forn.execucoes.show', $ex) }}">snapshot completo (execução #{{ $ex->id }})</a>@else execução #{{ $ex->id }}@endif</div>
                </div>
            </li>
        @endforeach
    </ul>
</div>
