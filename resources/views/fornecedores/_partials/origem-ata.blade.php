{{-- Selo "ata" numa participação lida de documento pela IA (Fase 3). Uso: @include(..., ['p' => $participacao]) --}}
@if (($p->origem ?? null) === 'ata_ia')
    @if (! empty($p->documento_id))
        <a href="{{ route('forn.atas.show', $p->documento_id) }}" class="fx-badge fx-badge--neutral fx-badge--plain text-decoration-none" title="Lida da ata pela IA{{ $p->revisado_por ? ' · revisada' : '' }}">ata{{ $p->revisado_por ? ' ✓' : '' }}</a>
    @else
        <span class="fx-badge fx-badge--neutral fx-badge--plain" title="Lida da ata pela IA">ata</span>
    @endif
@endif
