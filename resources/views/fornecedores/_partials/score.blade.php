{{-- Selo do score (0–100). Uso: @include(..., ['score' => $lead->score, 'motivo' => $lead->motivo_score]) --}}
@php $nivel = $score >= 60 ? 'alto' : ($score >= 30 ? 'medio' : 'baixo'); @endphp
<span class="fx-score fx-score--{{ $nivel }}" title="{{ $motivo ?? '' }}" style="--fx-score: {{ (int) $score }}"><span>{{ (int) $score }}</span></span>
