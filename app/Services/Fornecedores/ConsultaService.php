<?php

namespace App\Services\Fornecedores;

use App\Models\Fornecedores\Busca;
use App\Models\Fornecedores\Contratacao;
use App\Models\Fornecedores\Empresa;
use App\Models\Fornecedores\Execucao;
use App\Models\Fornecedores\Participacao;
use App\Models\Fornecedores\Usuario;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

/**
 * Consultas (filtros + paginação) das telas da Fase 1.
 * Escopo por usuário: Empresas e Contratações são base comum (leitura para todos os papéis
 * que as acessam). O escopo "só o que é do vendedor" se aplica a leads/rotas (Fase 2) — ver escopoVendedor().
 */
class ConsultaService
{
    public const UFS = [
        'AC' => '12', 'AL' => '27', 'AP' => '16', 'AM' => '13', 'BA' => '29', 'CE' => '23', 'DF' => '53',
        'ES' => '32', 'GO' => '52', 'MA' => '21', 'MT' => '51', 'MS' => '50', 'MG' => '31', 'PA' => '15',
        'PB' => '25', 'PR' => '41', 'PE' => '26', 'PI' => '22', 'RJ' => '33', 'RN' => '24', 'RS' => '43',
        'RO' => '11', 'RR' => '14', 'SC' => '42', 'SP' => '35', 'SE' => '28', 'TO' => '17',
    ];

    public function buscas(Request $r): LengthAwarePaginator
    {
        $status = $r->query('status');

        return Busca::query()->with('usuario:id,nome')
            ->when($status === 'travada', fn ($q) => $q->travadas())
            ->when(in_array($status, [Busca::PENDENTE, Busca::EM_ANDAMENTO, Busca::CONCLUIDA, Busca::ERRO], true), fn ($q) => $q->where('status', $status))
            ->when($r->filled('uf'), fn ($q) => $q->where('uf', strtoupper($r->query('uf'))))
            ->latest('id')
            ->paginate(20)->withQueryString();
    }

    public function contratacoes(Request $r): LengthAwarePaginator
    {
        $texto = trim((string) $r->query('q', ''));
        $orgao = trim((string) $r->query('orgao', ''));
        $municipio = trim((string) $r->query('municipio', ''));

        return Contratacao::query()
            ->withCount('participacoes')
            ->when($texto !== '', fn ($q) => $q->where(fn ($w) => $w->where('objeto', 'like', '%'.$this->like($texto).'%')->orWhere('numero_controle_pncp', 'like', '%'.$this->like($texto).'%')))
            ->when($orgao !== '', function ($q) use ($orgao) {
                $cnpj = preg_replace('/\D/', '', $orgao);
                $q->where(fn ($w) => $w->where('orgao_nome', 'like', '%'.$this->like($orgao).'%')
                    ->when(strlen($cnpj) >= 8, fn ($x) => $x->orWhere('orgao_cnpj', 'like', $cnpj.'%')));
            })
            ->when($municipio !== '', fn ($q) => $q->where(fn ($w) => $w->where('municipio', 'like', '%'.$this->like($municipio).'%')->orWhere('codigo_ibge', $municipio)))
            ->when($r->filled('uf'), fn ($q) => $q->where('uf', strtoupper($r->query('uf'))))
            ->when($r->filled('modalidade'), fn ($q) => $q->where('modalidade', (int) $r->query('modalidade')))
            ->when($r->filled('busca'), fn ($q) => $q->daBusca((int) $r->query('busca')))
            ->when($r->filled('de'), fn ($q) => $q->whereDate('data_publicacao', '>=', $r->query('de')))
            ->when($r->filled('ate'), fn ($q) => $q->whereDate('data_publicacao', '<=', $r->query('ate')))
            ->orderByDesc('data_publicacao')->orderByDesc('id')
            ->paginate(25)->withQueryString();
    }

    public function empresas(Request $r): LengthAwarePaginator
    {
        $texto = trim((string) $r->query('q', ''));
        $situacao = $r->query('situacao');

        return Empresa::query()
            ->withCount([
                'participacoes',
                'participacoes as vitorias_count' => fn ($q) => $q->where('situacao', 'vencedor'),
            ])
            ->withMax('participacoes as ultima_participacao_em', 'created_at')
            ->when($texto !== '', function ($q) use ($texto) {
                $cnpj = preg_replace('/\D/', '', $texto);
                $q->where(fn ($w) => $w->where('razao_social', 'like', '%'.$this->like($texto).'%')
                    ->orWhere('nome_fantasia', 'like', '%'.$this->like($texto).'%')
                    ->when(strlen($cnpj) >= 8, fn ($x) => $x->orWhere('cnpj', 'like', $cnpj.'%')));
            })
            ->when($r->filled('porte'), fn ($q) => $q->where('porte', $r->query('porte')))
            ->when(in_array($situacao, Participacao::SITUACOES, true), fn ($q) => $q->whereHas('participacoes', fn ($p) => $p->where('situacao', $situacao)))
            ->when($r->filled('busca'), fn ($q) => $q->whereHas('participacoes.contratacao', fn ($c) => $c->daBusca((int) $r->query('busca'))))
            ->when($r->query('ordem') === 'participacoes', fn ($q) => $q->orderByDesc('participacoes_count'))
            ->when($r->query('ordem') === 'az', fn ($q) => $q->orderBy('razao_social'))
            ->when(! in_array($r->query('ordem'), ['participacoes', 'az'], true), fn ($q) => $q->latest('id'))
            ->paginate(25)->withQueryString();
    }

    public function portes(): array
    {
        return Empresa::query()->whereNotNull('porte')->distinct()->orderBy('porte')->pluck('porte')->all();
    }

    public function historicoEmpresa(Empresa $empresa): LengthAwarePaginator
    {
        return Participacao::query()
            ->where('empresa_id', $empresa->id)
            ->with('contratacao')
            ->join('forn_contratacoes as c', 'c.id', '=', 'forn_participacoes.contratacao_id')
            ->select('forn_participacoes.*')
            ->orderByDesc('c.data_publicacao')->orderBy('forn_participacoes.numero_item')
            ->paginate(30)->withQueryString();
    }

    public function execucoes(Request $r): LengthAwarePaginator
    {
        return Execucao::query()
            ->when(in_array($r->query('tipo'), Execucao::TIPOS, true), fn ($q) => $q->where('tipo', $r->query('tipo')))
            ->when(in_array($r->query('status'), [Execucao::RODANDO, Execucao::SUCESSO, Execucao::ERRO], true), fn ($q) => $q->where('status', $r->query('status')))
            ->when($r->filled('busca'), fn ($q) => $q->where('referencia_tipo', 'busca')->where('referencia_id', (int) $r->query('busca')))
            ->latest('id')
            ->paginate(25)->withQueryString();
    }

    /**
     * Escopo do vendedor para consultas de leads/rotas (Fase 2): vendedor só vê o que tem
     * responsavel_id = ele; admin/gestor veem tudo. Ponto único para aplicar a regra.
     */
    public static function escopoVendedor($query, Usuario $usuario, string $coluna = 'responsavel_id')
    {
        return $usuario->vePorTodos() ? $query : $query->where($coluna, $usuario->id);
    }

    private function like(string $s): string
    {
        return addcslashes($s, '%_\\');
    }
}
