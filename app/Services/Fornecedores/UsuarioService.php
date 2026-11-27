<?php

namespace App\Services\Fornecedores;

use App\Models\Fornecedores\Usuario;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** Regras de cadastro de usuários do ambiente Fornecedores. */
class UsuarioService
{
    public function criar(array $dados): Usuario
    {
        return Usuario::create($this->normalizar($dados) + ['password' => $dados['password']]);
    }

    /**
     * Atualiza. Impede que o admin se tranque fora (remover o próprio papel admin
     * ou se desativar) e que o sistema fique sem nenhum admin ativo.
     */
    public function atualizar(Usuario $alvo, array $dados, Usuario $autor): Usuario
    {
        $novos = $this->normalizar($dados);

        $perdeAdmin = $alvo->isAdmin() && ($novos['papel'] !== Usuario::PAPEL_ADMIN || ! $novos['ativo']);
        if ($perdeAdmin) {
            if ($alvo->id === $autor->id) {
                throw new InvalidArgumentException('Você não pode remover o próprio acesso de administrador nem se desativar.');
            }
            $outrosAdmins = Usuario::where('papel', Usuario::PAPEL_ADMIN)->where('ativo', true)->where('id', '<>', $alvo->id)->count();
            if ($outrosAdmins === 0) {
                throw new InvalidArgumentException('É preciso manter pelo menos um administrador ativo.');
            }
        }

        $alvo->fill($novos);
        if (! empty($dados['password'])) {
            $alvo->password = $dados['password']; // cast "hashed"
            $alvo->remember_token = Str::random(60);
        }
        $alvo->save();

        return $alvo;
    }

    private function normalizar(array $d): array
    {
        return [
            'nome' => trim($d['nome']),
            'email' => Str::lower(trim($d['email'])),
            'papel' => $d['papel'],
            'telefone' => isset($d['telefone']) && $d['telefone'] !== '' ? preg_replace('/\D/', '', $d['telefone']) : null,
            'ramal' => isset($d['ramal']) && $d['ramal'] !== '' ? trim($d['ramal']) : null,
            'meta_ligacoes_dia' => isset($d['meta_ligacoes_dia']) && $d['meta_ligacoes_dia'] !== '' ? (int) $d['meta_ligacoes_dia'] : null,
            'ativo' => (bool) ($d['ativo'] ?? false),
        ];
    }
}
