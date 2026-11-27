<?php
// Cenário para inspeção visual (não é teste): rota de hoje liberada para a Vera com leads realistas.
use App\Models\Fornecedores\{Empresa, Lead, LeadAtividade, Participacao, Rota, RotaItem};
use App\Services\Fornecedores\{LeadService, RotaService};

secao('Cenário visual');
$nomes = [
    ['MAXI LIMPEZA E CONSERVAÇÃO LTDA', 'Maxi Limpeza', '4130224455', '41998761234', 'ME', 'CURITIBA', '4106902'],
    ['PAPELARIA CENTRAL DO PARANÁ LTDA', 'Papelaria Central', '4132321010', null, 'EPP', 'CURITIBA', '4106902'],
    ['TECNOSUL INFORMÁTICA EIRELI', 'TecnoSul', '4733445566', null, 'ME', 'JOINVILLE', '4209102'],
    ['ALFA SERVIÇOS GERAIS LTDA', null, '4130307070', '41991112222', 'DEMAIS', 'PONTA GROSSA', '4119905'],
];
$ls = app(LeadService::class);
Lead::query()->update(['responsavel_id' => null]);
foreach ($nomes as $i => [$razao, $fantasia, $t1, $t2, $porte, $mun, $ibge]) {
    $e = Empresa::create(['cnpj' => cnpjValido(40000000 + $i * 913), 'razao_social' => $razao, 'nome_fantasia' => $fantasia, 'telefone' => $t1, 'telefone2' => $t2,
        'porte' => $porte, 'municipio' => $mun, 'uf' => substr($ibge, 0, 2) === '42' ? 'SC' : 'PR', 'codigo_ibge' => $ibge, 'situacao_cadastral' => 'ATIVA',
        'cnae_principal' => '8121400', 'cnae_descricao' => 'Limpeza em prédios e em domicílios', 'enriquecimento_status' => 'ok', 'enriquecida_em' => now(), 'fonte_enriquecimento' => 'brasilapi', 'is_mei' => $i === 2]);
    Participacao::create(['empresa_id' => $e->id, 'contratacao_id' => $contr[0]->id, 'numero_item' => 1, 'situacao' => $i % 2 ? 'vencedor' : 'classificado', 'origem' => 'api_pncp']);
    $l = $ls->criarParaEmpresa($e, false);
    $l->forceFill(['responsavel_id' => $vend1->id])->save();
}
$primeiro = Lead::where('responsavel_id', $vend1->id)->orderByDesc('score')->first();
LeadAtividade::create(['lead_id' => $primeiro->id, 'usuario_id' => $vend1->id, 'tipo' => 'ligacao', 'resultado' => 'retornar', 'descricao' => 'Falei com a Joana do setor de compras. Pediu para ligar depois do almoço, quer saber datas da próxima turma.', 'concluido_em' => now()->subDay(), 'created_at' => now()->subDay()]);
Rota::query()->delete(); RotaItem::query()->delete();
app(RotaService::class)->gerar($gestor);
$rota = Rota::where('vendedor_id', $vend1->id)->first();
app(RotaService::class)->liberar($rota);
echo "  rota {$rota->id} liberada com ".$rota->itens()->count()." itens para vera@t.local\n";
