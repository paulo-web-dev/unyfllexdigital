<?php

namespace App\Services;

use App\Models\ClassCertificate;
use App\Models\Classes;
use App\Models\Panel;
use App\Models\PanelCertificate;
use Illuminate\Support\Collection;

/**
 * Lista "Meus certificados" de um aluno — usada pela área do assinante
 * (/assinante/certificados) e pelo AVA do aluno matriculado (/dashboard/certificados).
 */
class CertificadosAlunoService
{
    /**
     * Certificados por painel (panel_certificates: minissérie e Curso Modular, 12h) e por
     * turma (class_certificates: Curso Livre Aprofundado, 20h), cada um abrindo a página
     * de impressão do player (que revalida os critérios). Sem alguma das tabelas, aquela
     * parte da lista fica vazia — sem erro. Mais recentes primeiro.
     */
    public function listar(?int $studentId): Collection
    {
        try {
            $certs = PanelCertificate::where('student_id', $studentId)->get();
        } catch (\Illuminate\Database\QueryException $e) {
            $certs = collect();
        }
        try {
            $certsTurma = ClassCertificate::where('student_id', $studentId)->get();
        } catch (\Illuminate\Database\QueryException $e) {
            $certsTurma = collect();
        }

        $paineis = $certs->isEmpty()
            ? collect()
            : Panel::whereIn('id', $certs->pluck('panel_id'))->get()->keyBy('id');
        $idsTurmas = $paineis->pluck('classes_id')->merge($certsTurma->pluck('classes_id'))->unique()->filter();
        $turmas = $idsTurmas->isEmpty()
            ? collect()
            : Classes::whereIn('id', $idsTurmas)->get()->keyBy('id');

        $porPainel = $certs->map(function (PanelCertificate $c) use ($paineis, $turmas) {
            $painel = $paineis[$c->panel_id] ?? null;
            $turma = $painel ? ($turmas[$painel->classes_id] ?? null) : null;

            return (object) [
                'id' => $c->id,
                'numero' => str_pad((string) $c->id, 6, '0', STR_PAD_LEFT),
                'titulo' => $c->titulo,
                'horas' => (int) $c->horas,
                'concluidoEm' => $c->concluido_em,
                'emitidoEm' => $c->created_at,
                'token' => $c->token,
                'tipo' => $turma ? ((string) $turma->express === '1' ? 'minisserie' : 'gravado') : null,
                'url' => $turma ? route('player.certificado', [$turma->slug, $painel->id]) : null,
                'urlValidar' => route('certificado.validar.token', $c->token),
            ];
        });

        $porTurma = $certsTurma->map(function (ClassCertificate $c) use ($turmas) {
            $turma = $turmas[$c->classes_id] ?? null;

            return (object) [
                'id' => $c->id,
                'numero' => 'T'.str_pad((string) $c->id, 5, '0', STR_PAD_LEFT),
                'titulo' => $c->titulo,
                'horas' => (int) $c->horas,
                'concluidoEm' => $c->concluido_em,
                'emitidoEm' => $c->created_at,
                'token' => $c->token,
                'tipo' => 'livre',
                'url' => $turma ? route('player.certificado.turma', $turma->slug) : null,
                'urlValidar' => route('certificado.validar.token', $c->token),
            ];
        });

        return $porPainel->concat($porTurma)
            ->sortByDesc(fn ($c) => [$c->concluidoEm?->timestamp ?? 0, $c->emitidoEm?->timestamp ?? 0])
            ->values();
    }
}
