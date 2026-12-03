<?php

namespace App\Services\Fornecedores;

use App\Models\Fornecedores\Lead;
use App\Models\Fornecedores\LeadContato;
use App\Services\Fornecedores\Provedores\Normalizador;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Contatos (pessoas) do lead (010). Regras:
 *   - nome obrigatório; telefone OU e-mail obrigatório; telefone com DDD (10 ou 11 dígitos), guardado só com dígitos;
 *   - o mesmo telefone não se repete entre os contatos do lead;
 *   - no máximo 1 principal (UNIQUE no banco); o 1º contato do lead vira principal; remover o principal
 *     promove o mais antigo;
 *   - "número inválido" marca o número em TODO o lead (contatos e empresa): é a mesma linha.
 * Permissão (vendedor: só os próprios leads; gestor/admin: todos) fica no controller (LeadController::acesso).
 */
class LeadContatoService
{
    public function __construct(private ScoreService $score) {}

    /**
     * Cria ($contato null) ou edita. $dados: nome, cargo, telefone, tem_whatsapp, email, observacao, principal.
     */
    public function salvar(Lead $lead, array $dados, ?int $autorId = null, ?LeadContato $contato = null): LeadContato
    {
        if ($contato && (int) $contato->lead_id !== (int) $lead->id) {
            throw new InvalidArgumentException('Contato de outro lead.');
        }
        $nome = mb_substr(trim(preg_replace('/\s+/', ' ', (string) ($dados['nome'] ?? ''))), 0, 150);
        if ($nome === '') {
            throw new InvalidArgumentException('Informe o nome do contato.');
        }
        $telBruto = trim((string) ($dados['telefone'] ?? ''));
        $telefone = $telBruto === '' ? null : Normalizador::telefone($telBruto);
        if ($telBruto !== '' && ! $telefone) {
            throw new InvalidArgumentException('Telefone inválido: use DDD + número (10 ou 11 dígitos).');
        }
        $emailBruto = trim((string) ($dados['email'] ?? ''));
        $email = $emailBruto === '' ? null : Normalizador::email($emailBruto);
        if ($emailBruto !== '' && ! $email) {
            throw new InvalidArgumentException('E-mail do contato inválido.');
        }
        if (! $telefone && ! $email) {
            throw new InvalidArgumentException('Informe o telefone ou o e-mail do contato.');
        }
        $cargo = mb_substr(trim((string) ($dados['cargo'] ?? '')), 0, 80) ?: null;
        $obs = mb_substr(trim((string) ($dados['observacao'] ?? '')), 0, 255) ?: null;

        $salvo = DB::transaction(function () use ($lead, $contato, $nome, $cargo, $telefone, $email, $obs, $dados, $autorId) {
            Lead::whereKey($lead->id)->lockForUpdate()->first(); // serializa as mudanças de contato do lead
            if ($telefone) {
                $dono = LeadContato::where('lead_id', $lead->id)->where('telefone', $telefone)
                    ->when($contato, fn ($q) => $q->where('id', '<>', $contato->id))->first();
                if ($dono) {
                    throw new InvalidArgumentException('Esse telefone já está no contato '.$dono->rotulo().'.');
                }
            }
            $c = $contato ?? new LeadContato(['lead_id' => $lead->id, 'criado_por' => $autorId, 'principal' => false]);
            $trocouTelefone = $c->exists && $c->telefone !== $telefone;
            $c->fill([
                'nome' => $nome, 'cargo' => $cargo, 'telefone' => $telefone, 'email' => $email, 'observacao' => $obs,
                'tem_whatsapp' => $telefone ? ! empty($dados['tem_whatsapp']) : false,
            ]);
            if ($trocouTelefone || ! $c->exists) {
                $c->telefone_invalido = false; // número novo: começa válido
            }
            $semPrincipal = ! LeadContato::where('lead_id', $lead->id)->where('principal', true)
                ->when($c->exists, fn ($q) => $q->where('id', '<>', $c->id))->exists();
            $c->save();
            if ($semPrincipal || ! empty($dados['principal'])) {
                $this->definirPrincipal($c);
            }

            return $c->fresh();
        }, 3);
        $this->depois($lead);

        return $salvo;
    }

    /** "Tornar principal": tira o principal atual e marca este (na mesma transação). */
    public function tornarPrincipal(LeadContato $c): void
    {
        DB::transaction(function () use ($c) {
            Lead::whereKey($c->lead_id)->lockForUpdate()->first();
            $this->definirPrincipal($c);
        }, 3);
        $this->depois($c->lead);
    }

    /** Remove; se era o principal, o mais antigo que sobrou assume. */
    public function remover(LeadContato $c): void
    {
        $lead = $c->lead;
        DB::transaction(function () use ($c) {
            Lead::whereKey($c->lead_id)->lockForUpdate()->first();
            $eraPrincipal = $c->principal;
            $c->delete();
            if ($eraPrincipal && ($proximo = LeadContato::where('lead_id', $c->lead_id)->orderBy('id')->first())) {
                $this->definirPrincipal($proximo);
            }
        }, 3);
        $this->depois($lead);
    }

    /**
     * Marca um número como inválido em todo o lead: contatos com esse número e telefone 1/2 da empresa.
     * Sem o 010, o WhatsApp informado na LP (forn_leads.contato_whatsapp_invalido). Recalcula o score.
     */
    public function marcarTelefoneInvalido(Lead $lead, ?string $telefone): void
    {
        $t = preg_replace('/\D/', '', (string) $telefone) ?: $lead->telefonePrincipalDeContato();
        if (! $t) {
            return;
        }
        if (Instalacao::contatos()) {
            LeadContato::where('lead_id', $lead->id)->where('telefone', $t)->update(['telefone_invalido' => true, 'updated_at' => now()]);
            $lead->esquecerContatos();
        } elseif ($lead->contato_whatsapp && $t === $lead->contato_whatsapp && ! $lead->contato_whatsapp_invalido) {
            $lead->forceFill(['contato_whatsapp_invalido' => true])->save();
        }
        $empresa = $lead->empresa_id ? $lead->empresa : null;
        if ($empresa) {
            if ($t === $empresa->telefone) {
                $empresa->telefone_invalido = true;
            }
            if ($t === $empresa->telefone2) {
                $empresa->telefone2_invalido = true;
            }
            $empresa->save();
        }
        $this->score->recalcular($lead);
    }

    /**
     * Seleção da tela ("Com quem falou?" / "Enviar para"): "c:{id}" = contato do lead, "e:{tel}" ou só dígitos =
     * telefone. Devolve [contato|null, telefone|null]; o telefone precisa estar em telefonesDeContato()
     * (salvo para "número inválido", que aceita o número discado mesmo já marcado).
     */
    public function resolver(Lead $lead, ?string $valor, bool $exigirValido = true): array
    {
        $valor = trim((string) $valor);
        if (Instalacao::contatos() && preg_match('/^c:(\d+)$/', $valor, $m)) {
            $c = LeadContato::where('lead_id', $lead->id)->find((int) $m[1]);
            if (! $c) {
                throw new InvalidArgumentException('Contato não encontrado neste lead.');
            }
            $tel = $c->telefoneValido() ?? ($exigirValido ? null : $c->telefone);

            return [$c, $tel];
        }
        $tel = preg_replace('/\D/', '', preg_replace('/^e:/', '', $valor));
        if ($tel === '') {
            $tel = $lead->telefonePrincipalDeContato();
        }
        if ($tel && $exigirValido && ! in_array($tel, $lead->telefonesDeContato(), true)) {
            $tel = null;
        }

        return [$tel ? $lead->contatoDoTelefone($tel) : null, $tel];
    }

    /**
     * Destinos do WhatsApp (proposta, link de pagamento): contatos com WhatsApp → demais contatos com telefone →
     * telefones da empresa. Cada item: valor ("c:{id}" | "e:{tel}" | tel sem o 010), rótulo e se vem marcado
     * (o contato $preferidoId, se tiver telefone válido; senão o primeiro).
     */
    public function destinosWhatsapp(Lead $lead, ?int $preferidoId = null): array
    {
        if (! Instalacao::contatos()) {
            $tels = $lead->telefonesDeContato();

            return array_map(fn ($t, $i) => ['valor' => $t, 'rotulo' => Formatador::telefone($t), 'selecionado' => $i === 0], $tels, array_keys($tels));
        }
        $lista = [];
        $usados = [];
        $contatos = $lead->listaContatos()->filter(fn (LeadContato $c) => $c->telefoneValido());
        foreach ([$contatos->where('tem_whatsapp', true), $contatos->where('tem_whatsapp', false)] as $grupo) {
            foreach ($grupo as $c) {
                $usados[] = $c->telefone;
                $lista[] = ['valor' => 'c:'.$c->id, 'id' => $c->id, 'rotulo' => $c->rotulo().' · '.Formatador::telefone($c->telefone).($c->tem_whatsapp ? '' : ' (sem WhatsApp marcado)'), 'selecionado' => false];
            }
        }
        foreach ($lead->telefonesDaEmpresa() as $t) {
            if (! in_array($t, $usados, true)) {
                $lista[] = ['valor' => 'e:'.$t, 'rotulo' => 'Telefone da empresa · '.Formatador::telefone($t), 'selecionado' => false];
            }
        }
        $alvo = 0;
        foreach ($lista as $i => $d) {
            if ($preferidoId && ($d['id'] ?? null) === $preferidoId) {
                $alvo = $i;
                break;
            }
        }
        if (isset($lista[$alvo])) {
            $lista[$alvo]['selecionado'] = true;
        }

        return $lista;
    }

    /** "Copiar todos": uma pessoa por linha. */
    public function textoTodos(Lead $lead): string
    {
        return $lead->listaContatos()->map(fn (LeadContato $c) => $c->textoCopia())->implode("\n");
    }

    /** "Hellen (RH) (44) 3333-3333; Dailton (Diretor) dailton@…" — exportação ("Outros contatos"). */
    public static function resumo(iterable $contatos): string
    {
        $partes = [];
        foreach ($contatos as $c) {
            $partes[] = trim($c->rotuloCurto().' '.($c->telefone ? Formatador::telefone($c->telefone) : (string) $c->email));
        }

        return implode('; ', $partes);
    }

    /**
     * Pré-inscrição da LP: garante um contato com esse WhatsApp/e-mail. Lead sem contato → principal.
     * Já existe (mesmo WhatsApp ou e-mail) → completa só o que estiver vazio. Devolve o contato.
     */
    public function daPreInscricao(Lead $lead, ?string $nome, ?string $whatsapp, ?string $email): ?LeadContato
    {
        if (! Instalacao::contatos()) {
            return null;
        }
        $whatsapp = Normalizador::telefone($whatsapp);
        $email = Normalizador::email($email);
        if (! $whatsapp && ! $email) {
            return null;
        }
        $existente = LeadContato::where('lead_id', $lead->id)
            ->where(fn ($q) => $q->when($whatsapp, fn ($x) => $x->orWhere('telefone', $whatsapp))->when($email, fn ($x) => $x->orWhere('email', $email)))
            ->orderBy('id')->first();
        if ($existente) {
            $existente->fill(array_filter([
                'telefone' => $existente->telefone ? null : $whatsapp,
                'email' => $existente->email ? null : $email,
            ]));
            if ($whatsapp && $existente->telefone === $whatsapp) {
                $existente->tem_whatsapp = true;
            }
            $existente->save();
            $lead->esquecerContatos();

            return $existente;
        }

        return $this->salvar($lead, [
            'nome' => trim((string) $nome) ?: 'Contato da pré-inscrição', 'telefone' => $whatsapp, 'tem_whatsapp' => (bool) $whatsapp,
            'email' => $email, 'observacao' => 'Informado na pré-inscrição da LP',
        ]);
    }

    /**
     * Mesclagem: os contatos de $origem vão para $destino. Telefone já existente no destino não entra:
     * o contato do destino só recebe cargo, e-mail e observação que estiverem vazios. Fica um só principal
     * (o do destino; sem ele, o da origem). Devolve o snapshot dos contatos da origem.
     */
    public function mesclar(Lead $origem, Lead $destino): array
    {
        if (! Instalacao::contatos()) {
            return [];
        }
        $snapshot = [];
        $destinoTemPrincipal = LeadContato::where('lead_id', $destino->id)->where('principal', true)->exists();
        foreach (LeadContato::where('lead_id', $origem->id)->orderByDesc('principal')->orderBy('id')->get() as $c) {
            $snapshot[] = $c->only(['id', 'nome', 'cargo', 'telefone', 'tem_whatsapp', 'email', 'observacao', 'principal', 'telefone_invalido', 'criado_por']);
            $igual = LeadContato::where('lead_id', $destino->id)
                ->where(fn ($q) => $q->when($c->telefone, fn ($x) => $x->where('telefone', $c->telefone), fn ($x) => $x->whereNull('telefone')->where('email', $c->email)))
                ->first();
            if ($igual) {
                $igual->fill(array_filter([
                    'cargo' => $igual->cargo ? null : $c->cargo,
                    'email' => $igual->email ? null : $c->email,
                    'observacao' => $igual->observacao ? null : $c->observacao,
                ]));
                $igual->tem_whatsapp = $igual->tem_whatsapp || $c->tem_whatsapp;
                $igual->save();
                $c->delete();

                continue;
            }
            $principal = $c->principal && ! $destinoTemPrincipal;
            if ($c->principal) {
                $c->forceFill(['principal' => false])->save(); // libera a UNIQUE antes de mudar de lead
            }
            $c->forceFill(['lead_id' => $destino->id, 'principal' => $principal])->save();
            $destinoTemPrincipal = $destinoTemPrincipal || $principal;
        }
        if (! $destinoTemPrincipal && ($primeiro = LeadContato::where('lead_id', $destino->id)->orderBy('id')->first())) {
            $this->definirPrincipal($primeiro);
        }
        $origem->esquecerContatos();
        $destino->esquecerContatos();

        return $snapshot;
    }

    /** Snapshot (exclusão do lead) e remoção dos contatos. */
    public function snapshotEApagar(Lead $lead): array
    {
        if (! Instalacao::contatos()) {
            return [];
        }
        $lista = LeadContato::where('lead_id', $lead->id)->orderByDesc('principal')->orderBy('id')->get()
            ->map(fn (LeadContato $c) => $c->only(['id', 'nome', 'cargo', 'telefone', 'tem_whatsapp', 'email', 'observacao', 'principal', 'telefone_invalido', 'criado_por', 'created_at']))
            ->all();
        LeadContato::where('lead_id', $lead->id)->delete();

        return $lista;
    }

    // ------------------------------------------------------------------ internos

    private function definirPrincipal(LeadContato $c): void
    {
        LeadContato::where('lead_id', $c->lead_id)->where('id', '<>', $c->id)->where('principal', true)->update(['principal' => false, 'updated_at' => now()]);
        if (! $c->principal) {
            $c->forceFill(['principal' => true])->save();
        }
    }

    private function depois(Lead $lead): void
    {
        $lead->esquecerContatos();
        $this->score->recalcular($lead);
    }
}
