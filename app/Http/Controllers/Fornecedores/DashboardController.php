<?php

namespace App\Http\Controllers\Fornecedores;

use App\Http\Controllers\Controller;
use App\Models\Fornecedores\Usuario;
use App\Services\Fornecedores\DashboardService;

class DashboardController extends Controller
{
    public function index(DashboardService $service)
    {
        $usuario = Usuario::atual();

        return view('fornecedores.dashboard', $service->montar($usuario) + ['usuario' => $usuario]);
    }
}
