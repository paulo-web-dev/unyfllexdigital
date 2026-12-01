<?php

/*
|--------------------------------------------------------------------------
| LP "Seja Fornecedor para o Poder Público" (digital.unyflex.com.br/sejafornecedor)
|--------------------------------------------------------------------------
| Preços, datas e textos de pagamento da página. Troque aqui, sem mexer na view.
| Depois de alterar em produção: php artisan config:cache.
| env() só neste arquivo (o config:cache congela os valores).
*/

return [

    // Identificador do formulário (vai no POST e em forn_lp_inscricoes.form_id).
    'form_id' => 'lp-sejafornecedor',

    // Meta Pixel. Base (init + PageView) em todas as páginas; Lead SÓ na página de obrigado.
    'pixel_id' => '1168799437651546',

    // Etiqueta aplicada aos leads que chegam pela LP.
    'etiqueta' => 'LP',

    // Vendedor que recebe as pré-inscrições (forn_usuarios.email, precisa estar ativo).
    'responsavel_email' => env('LP_SEJAFORNECEDOR_RESPONSAVEL_EMAIL'),

    // Envios por minuto por IP no POST da pré-inscrição.
    'limite_por_minuto' => 5,

    // Texto exibido abaixo do botão; é o consentimento gravado em cada inscrição.
    'consentimento' => 'Um consultor entra em contato pelo WhatsApp para tirar suas dúvidas e concluir a inscrição. Seus dados são usados só para esse contato, conforme a LGPD.',

    'evento' => [
        'datas' => '20 e 21 de janeiro',             // "20 e 21 de janeiro"
        'turma' => 'turma de janeiro',
        'cidade' => 'Curitiba',
        'dias_semana' => 'quarta e quinta-feira',    // "16 horas presenciais, quarta e quinta-feira"
        'dia1' => ['rotulo' => 'Dia 1 · Quarta-feira', 'data' => '20 de janeiro'],
        'dia2' => ['rotulo' => 'Dia 2 · Quinta-feira', 'data' => '21 de janeiro'],
        // FAQ "Quais são os dias da imersão?"
        'faq_dias' => 'Quarta-feira, 20 de janeiro, e quinta-feira, 21 de janeiro',
        // Contagem regressiva (horário de Brasília).
        'inicio' => '2027-01-20T08:00:00-03:00',
    ],

    'pagamento' => [
        'parcelado' => '10x de R$ 149',              // destaque do formulário, CTA final e barra fixa
        'pix' => 'R$ 1.341,00',                       // "ou R$ 1.341,00 no Pix"
        'pix_desconto' => '10% de desconto',
        'nota' => 'Vagas limitadas. Pagamento pelo CNPJ da empresa, com nota fiscal. Um consultor confirma as condições de pagamento pelo WhatsApp.',
    ],

    // Chave = valor enviado no formulário (validado no servidor).
    'planos' => [
        'individual' => [
            'rotulo' => 'Individual',
            'opcao' => 'Individual · R$ 1.490',
            'preco' => '1.490',
            'cond' => '10x de R$ 149 no cartão',
            'per' => 'ou R$ 1.341,00 no Pix (10% de desconto)',
        ],
        'dupla' => [
            'rotulo' => '2 participantes',
            'opcao' => '2 participantes · R$ 2.190',
            'preco' => '2.190',
            'cond' => 'R$ 1.095 por participante',
            'per' => 'Economia de R$ 790 em relação a duas inscrições individuais',
        ],
        'equipe5' => [
            'rotulo' => 'Equipe completa (5)',
            'opcao' => 'Equipe · 5 participantes · R$ 3.990',
            'preco' => '3.990',
            'cond' => 'R$ 798 por participante',
            'per' => 'Economia de R$ 3.460 em relação a cinco inscrições individuais',
        ],
    ],
];
