<?php

namespace App\Http\Controllers\Ava;

use App\Http\Controllers\Controller;
use App\Services\CertificadosAlunoService;

/**
 * "Meus certificados" do aluno matriculado (AVA, layouts.app). Mesma lista da área do
 * assinante (CertificadosAlunoService); o assinante vigente é mandado para a dele.
 */
class CertificadosAvaController extends Controller
{
    public function index(CertificadosAlunoService $service)
    {
        $user = auth()->user();
        if ($user->assinaturaVigente()) {
            return redirect()->route('assinante.certificados');
        }

        $certificados = $service->listar($user->student_id);

        return view('pages.ava.certificados', compact('certificados'));
    }
}
