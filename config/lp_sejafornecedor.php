<?php

/*
|--------------------------------------------------------------------------
| LP "Seja Fornecedor para o Poder Público" (digital.unyflex.com.br/sejafornecedor)
|--------------------------------------------------------------------------
| Só o que é da LP. Fatos do evento (datas, horário, local, professores, mentores, regras, prova)
| ficam em config/imersao_sejafornecedor.php; preços, Pix e parcelas são calculados da tabela do
| gerador de propostas (LpSejaFornecedorConteudo). Troque aqui, sem mexer na view.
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

    // Textos só da LP.
    'turma' => 'turma de janeiro',
    'faq_dias' => 'Quarta-feira, 20 de janeiro, e quinta-feira, 21 de janeiro',

    // Chave = valor enviado no formulário (validado no servidor). Preço vem da tabela (participantes).
    'planos' => [
        'individual' => ['rotulo' => 'Individual', 'rotulo_opcao' => 'Individual', 'participantes' => 1],
        'dupla' => ['rotulo' => '2 participantes', 'rotulo_opcao' => '2 participantes', 'participantes' => 2],
        'equipe5' => ['rotulo' => 'Equipe completa (5)', 'rotulo_opcao' => 'Equipe · 5 participantes', 'participantes' => 5],
    ],
];
