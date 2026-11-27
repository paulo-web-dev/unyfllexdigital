<?php

namespace App\Http\Controllers\Fornecedores;

use App\Http\Controllers\Controller;
use App\Models\Fornecedores\Usuario;
use App\Services\Fornecedores\UsuarioService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/** CRUD de usuários (só admin). Não há exclusão: desativar preserva o histórico. */
class UsuarioController extends Controller
{
    public function __construct(private UsuarioService $service) {}

    public function index(Request $request)
    {
        $busca = trim((string) $request->query('busca', ''));
        $papel = $request->query('papel');
        $ativo = $request->query('ativo');

        $usuarios = Usuario::query()
            ->when($busca !== '', fn ($q) => $q->where(fn ($w) => $w->where('nome', 'like', "%{$busca}%")->orWhere('email', 'like', "%{$busca}%")))
            ->when(in_array($papel, Usuario::PAPEIS, true), fn ($q) => $q->where('papel', $papel))
            ->when($ativo === '1' || $ativo === '0', fn ($q) => $q->where('ativo', $ativo === '1'))
            ->orderByDesc('ativo')->orderBy('nome')
            ->paginate(25)->withQueryString();

        return view('fornecedores.usuarios.index', compact('usuarios', 'busca', 'papel', 'ativo'));
    }

    public function create()
    {
        return view('fornecedores.usuarios.form', ['usuario' => new Usuario(['papel' => 'vendedor', 'ativo' => true])]);
    }

    public function store(Request $request)
    {
        $dados = $this->validar($request, null);
        $usuario = $this->service->criar($dados);

        return redirect()->route('forn.usuarios.index')->with('success', "Usuário {$usuario->nome} criado.");
    }

    public function edit(Usuario $usuario)
    {
        return view('fornecedores.usuarios.form', compact('usuario'));
    }

    public function update(Request $request, Usuario $usuario)
    {
        $dados = $this->validar($request, $usuario);

        try {
            $this->service->atualizar($usuario, $dados, Usuario::atual());
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('forn.usuarios.index')->with('success', "Usuário {$usuario->nome} atualizado.");
    }

    private function validar(Request $request, ?Usuario $usuario): array
    {
        $request->merge(['ativo' => $request->boolean('ativo')]);

        return $request->validate([
            'nome' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('forn_usuarios', 'email')->ignore($usuario?->id)],
            'papel' => ['required', Rule::in(Usuario::PAPEIS)],
            'telefone' => ['nullable', 'string', 'max:20'],
            'ramal' => ['nullable', 'string', 'max:10'],
            'meta_ligacoes_dia' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'ativo' => ['boolean'],
            'password' => [$usuario ? 'nullable' : 'required', 'string', 'min:8', 'confirmed'],
        ], [
            'nome.required' => 'Informe o nome.',
            'email.required' => 'Informe o e-mail.',
            'email.email' => 'E-mail inválido.',
            'email.unique' => 'Já existe um usuário com este e-mail.',
            'papel.in' => 'Papel inválido.',
            'meta_ligacoes_dia.integer' => 'A meta deve ser um número inteiro.',
            'password.required' => 'Defina uma senha inicial.',
            'password.min' => 'A senha deve ter no mínimo 8 caracteres.',
            'password.confirmed' => 'As senhas não conferem.',
        ]);
    }
}
