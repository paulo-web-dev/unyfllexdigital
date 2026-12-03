<?php

// Schema das baterias no SQLite (equivalente aos SQL de database/fornecedores, adaptado ao SQLite).
// No banco isolado a bateria usa os SQL REAIS (ver _bootstrap.php::forn_teste_schema).

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

function forn_schema_sqlite(int $fase): void
{
    $s = Schema::connection('sqlite');

    // ---- Fases 0 e 1 (001 + 002 + 003)
    $s->create('forn_usuarios', function (Blueprint $t) {
        $t->id(); $t->string('nome'); $t->string('email')->unique(); $t->string('password'); $t->string('papel')->default('vendedor');
        $t->string('telefone')->nullable(); $t->string('ramal')->nullable(); $t->unsignedSmallInteger('meta_ligacoes_dia')->nullable();
        $t->boolean('ativo')->default(true); $t->rememberToken(); $t->timestamp('ultimo_login_em')->nullable(); $t->timestamps();
    });
    $s->create('forn_password_resets', function (Blueprint $t) {
        $t->string('email')->primary(); $t->string('token'); $t->timestamp('created_at')->nullable();
    });
    $s->create('forn_buscas', function (Blueprint $t) {
        $t->id(); $t->unsignedBigInteger('usuario_id')->nullable(); $t->string('fonte')->default('pncp'); $t->string('uf', 2);
        $t->string('codigo_ibge', 7)->nullable(); $t->string('municipio_nome')->nullable(); $t->date('data_inicial'); $t->date('data_final');
        $t->unsignedSmallInteger('modalidade')->nullable(); $t->json('modalidades')->nullable(); $t->json('progresso')->nullable();
        $t->string('status')->default('pendente'); $t->text('erro_mensagem')->nullable();
        foreach (['ultima_pagina_processada', 'total_paginas', 'total_contratacoes', 'total_empresas_novas'] as $c) {
            $t->unsignedInteger($c)->default(0);
        }
        $t->timestamp('iniciada_em')->nullable(); $t->timestamp('ultimo_lote_em')->nullable(); $t->timestamp('concluida_em')->nullable(); $t->timestamps();
    });
    $s->create('forn_contratacoes', function (Blueprint $t) {
        $t->id(); $t->string('numero_controle_pncp', 60)->unique(); $t->unsignedBigInteger('busca_id')->nullable(); $t->string('orgao_cnpj', 14)->nullable();
        $t->string('orgao_nome')->nullable(); $t->unsignedSmallInteger('ano_compra')->nullable(); $t->unsignedInteger('sequencial_compra')->nullable();
        $t->string('uf', 2)->nullable(); $t->string('municipio')->nullable(); $t->string('codigo_ibge', 7)->nullable(); $t->unsignedSmallInteger('modalidade')->nullable();
        $t->string('modalidade_nome')->nullable(); $t->text('objeto')->nullable(); $t->decimal('valor_estimado', 18, 2)->nullable(); $t->decimal('valor_homologado', 18, 2)->nullable();
        $t->dateTime('data_publicacao')->nullable(); $t->string('situacao')->nullable(); $t->boolean('atas_processadas')->default(false); $t->json('payload')->nullable(); $t->timestamps();
    });
    $s->create('forn_contratacao_itens', function (Blueprint $t) {
        $t->id(); $t->unsignedBigInteger('contratacao_id'); $t->unsignedInteger('numero_item'); $t->text('descricao')->nullable(); $t->decimal('quantidade', 18, 4)->nullable();
        $t->string('unidade_medida')->nullable(); $t->decimal('valor_unitario_estimado', 18, 4)->nullable(); $t->decimal('valor_total', 18, 2)->nullable();
        $t->string('situacao')->nullable(); $t->boolean('tem_resultado')->default(false); $t->timestamps(); $t->unique(['contratacao_id', 'numero_item']);
    });
    $s->create('forn_empresas', function (Blueprint $t) {
        $t->id(); $t->string('cnpj', 14)->unique();
        foreach (['razao_social', 'nome_fantasia', 'cnae_principal', 'porte', 'uf', 'municipio', 'telefone', 'email'] as $c) {
            $t->string($c)->nullable();
        }
        $t->date('data_abertura')->nullable(); $t->boolean('is_mei')->default(false); $t->timestamp('enriquecida_em')->nullable(); $t->timestamps();
    });
    $s->create('forn_participacoes', function (Blueprint $t) {
        $t->id(); $t->unsignedBigInteger('empresa_id'); $t->unsignedBigInteger('contratacao_id'); $t->unsignedInteger('numero_item')->default(0);
        $t->string('situacao')->default('participante'); $t->text('motivo')->nullable(); $t->unsignedSmallInteger('ordem_classificacao')->nullable();
        $t->decimal('valor_proposta', 18, 2)->nullable(); $t->decimal('valor_homologado', 18, 2)->nullable(); $t->string('origem')->default('api_pncp');
        $t->unsignedBigInteger('revisado_por')->nullable(); $t->timestamps(); $t->unique(['empresa_id', 'contratacao_id', 'numero_item']);
    });
    $s->create('forn_execucoes', function (Blueprint $t) {
        $t->id(); $t->string('tipo'); $t->string('referencia_tipo')->nullable(); $t->unsignedBigInteger('referencia_id')->nullable(); $t->string('workflow')->nullable();
        $t->string('status')->default('rodando'); $t->timestamp('iniciada_em')->nullable(); $t->timestamp('finalizada_em')->nullable(); $t->unsignedInteger('duracao_ms')->nullable();
        $t->string('modelo_ia')->nullable(); $t->unsignedInteger('tokens_entrada')->nullable(); $t->unsignedInteger('tokens_saida')->nullable();
        $t->decimal('custo_estimado', 12, 6)->nullable(); $t->mediumText('resumo')->nullable(); $t->text('erro')->nullable(); $t->timestamps();
    });
    $s->create('forn_busca_contratacoes', function (Blueprint $t) {
        $t->id(); $t->unsignedBigInteger('busca_id'); $t->unsignedBigInteger('contratacao_id'); $t->timestamp('created_at')->nullable(); $t->unique(['busca_id', 'contratacao_id']);
    });

    if ($fase < 2) {
        return;
    }

    // ---- Fase 2 (004)
    $s->table('forn_empresas', function (Blueprint $t) {
        $t->string('telefone2')->nullable(); $t->boolean('telefone_invalido')->default(false); $t->boolean('telefone2_invalido')->default(false);
        $t->string('situacao_cadastral')->nullable(); $t->string('cnae_descricao')->nullable(); $t->string('natureza_juridica')->nullable(); $t->string('codigo_ibge', 7)->nullable();
        $t->string('enriquecimento_status')->default('pendente'); $t->unsignedTinyInteger('enriquecimento_tentativas')->default(0); $t->string('fonte_enriquecimento')->nullable();
        $t->string('enriquecimento_erro', 500)->nullable(); $t->timestamp('enriquecimento_solicitado_em')->nullable(); $t->timestamp('enriquecimento_reservado_em')->nullable();
    });
    $s->create('forn_leads', function (Blueprint $t) {
        $t->id(); $t->unsignedBigInteger('empresa_id')->unique(); $t->string('etapa')->default('novo'); $t->unsignedTinyInteger('score')->default(0);
        $t->string('motivo_score', 600)->nullable(); $t->unsignedBigInteger('responsavel_id')->nullable(); $t->timestamp('proxima_acao_em')->nullable();
        $t->string('motivo_perda')->nullable(); $t->decimal('valor_potencial', 12, 2)->nullable(); $t->timestamp('ultimo_contato_em')->nullable();
        $t->timestamp('primeiro_atendimento_em')->nullable(); $t->timestamp('etapa_alterada_em')->nullable(); $t->timestamps();
    });
    $s->create('forn_lead_atividades', function (Blueprint $t) {
        $t->id(); $t->unsignedBigInteger('lead_id'); $t->unsignedBigInteger('usuario_id')->nullable(); $t->string('tipo'); $t->string('resultado')->nullable();
        $t->text('descricao')->nullable(); $t->timestamp('agendado_para')->nullable(); $t->timestamp('concluido_em')->nullable(); $t->timestamps();
    });
    $s->create('forn_rotas', function (Blueprint $t) {
        $t->id(); $t->unsignedBigInteger('vendedor_id'); $t->date('data'); $t->string('status')->default('rascunho'); $t->unsignedSmallInteger('meta_ligacoes')->default(0);
        $t->unsignedBigInteger('gerada_por')->nullable(); $t->timestamp('liberada_em')->nullable(); $t->timestamps(); $t->unique(['vendedor_id', 'data']);
    });
    $s->create('forn_rota_itens', function (Blueprint $t) {
        $t->id(); $t->unsignedBigInteger('rota_id'); $t->unsignedBigInteger('lead_id'); $t->unsignedSmallInteger('ordem')->default(0); $t->string('status')->default('pendente');
        $t->string('motivo_inclusao')->nullable(); $t->unsignedBigInteger('atividade_id')->nullable(); $t->timestamps(); $t->unique(['rota_id', 'lead_id']);
    });
    $s->create('forn_config', function (Blueprint $t) {
        $t->id(); $t->string('chave')->unique(); $t->json('valor')->nullable(); $t->unsignedBigInteger('atualizado_por')->nullable(); $t->timestamps();
    });

    if ($fase < 3) {
        return;
    }

    // ---- Fase 3 (005)
    $s->create('forn_documentos', function (Blueprint $t) {
        $t->id(); $t->unsignedBigInteger('contratacao_id'); $t->unsignedInteger('sequencial_documento'); $t->unsignedSmallInteger('tipo_documento_id')->nullable();
        $t->string('tipo', 80)->nullable(); $t->string('titulo')->nullable(); $t->string('url_origem', 500); $t->string('caminho')->nullable();
        $t->unsignedInteger('tamanho_bytes')->nullable(); $t->char('hash_sha256', 64)->nullable()->unique(); $t->unsignedBigInteger('duplicado_de')->nullable();
        $t->boolean('tem_texto')->nullable(); $t->boolean('ocr_usado')->nullable(); $t->string('status_extracao')->default('aguardando');
        $t->unsignedTinyInteger('tentativas')->default(0); $t->string('erro', 1000)->nullable(); $t->string('tipo_identificado', 40)->nullable();
        $t->json('json_extraido')->nullable(); $t->json('alteracoes')->nullable(); $t->json('totais')->nullable(); $t->unsignedBigInteger('execucao_ia_id')->nullable();
        $t->string('revisao_status')->default('nao_requer'); $t->string('revisao_motivo', 500)->nullable(); $t->unsignedBigInteger('revisado_por')->nullable();
        $t->timestamp('revisado_em')->nullable(); $t->timestamp('extraido_em')->nullable(); $t->timestamps(); $t->unique(['contratacao_id', 'sequencial_documento']);
    });
    $s->table('forn_contratacoes', function (Blueprint $t) {
        $t->string('atas_status')->default('pendente'); $t->unsignedTinyInteger('atas_tentativas')->default(0); $t->string('atas_erro', 500)->nullable();
        $t->timestamp('atas_solicitado_em')->nullable(); $t->timestamp('atas_reservado_em')->nullable(); $t->timestamp('atas_processadas_em')->nullable();
    });
    $s->table('forn_participacoes', function (Blueprint $t) {
        $t->unsignedBigInteger('documento_id')->nullable();
    });

    if ($fase < 4) {
        return;
    }

    // ---- Fase 3B (006)
    $s->create('forn_alvos', function (Blueprint $t) {
        $t->id(); $t->string('nome', 120)->unique(); $t->string('uf', 2); $t->string('codigo_ibge', 7)->nullable(); $t->string('municipio_nome', 120)->nullable();
        $t->json('modalidades'); $t->unsignedTinyInteger('dias')->default(2); $t->boolean('ativo')->default(false); $t->timestamp('ultima_rodada_em')->nullable(); $t->timestamps();
    });
    \Illuminate\Support\Facades\DB::table('forn_alvos')->insert([
        ['nome' => 'PR inteiro — pregão e concorrência eletrônicos', 'uf' => 'PR', 'modalidades' => '[6,4]', 'dias' => 2, 'ativo' => false, 'created_at' => now(), 'updated_at' => now()],
        ['nome' => 'SC inteiro — pregão e concorrência eletrônicos', 'uf' => 'SC', 'modalidades' => '[6,4]', 'dias' => 2, 'ativo' => false, 'created_at' => now(), 'updated_at' => now()],
    ]);
    $s->table('forn_buscas', function (Blueprint $t) {
        $t->unsignedBigInteger('alvo_id')->nullable(); $t->string('endpoint')->default('publicacao'); $t->unique(['alvo_id', 'data_inicial', 'data_final']);
    });
    $s->table('forn_documentos', function (Blueprint $t) {
        $t->decimal('custo_usd', 12, 6)->nullable(); $t->unsignedInteger('tokens_entrada')->nullable(); $t->unsignedInteger('tokens_saida')->nullable(); $t->unsignedSmallInteger('perdedores')->default(0);
    });
    $s->table('forn_empresas', function (Blueprint $t) {
        $t->date('ultima_perda_ata_em')->nullable();
    });
    $s->table('forn_leads', function (Blueprint $t) {
        $t->unsignedBigInteger('origem_documento_id')->nullable();
    });

    if ($fase < 5) {
        return;
    }

    // ---- LP "Seja Fornecedor" (007): lead sem empresa, etiquetas, pré-inscrições.
    // SQLite não altera coluna para NULL: a tabela (vazia neste ponto) é recriada com as colunas novas.
    $s->drop('forn_leads');
    $s->create('forn_leads', function (Blueprint $t) {
        $t->id(); $t->unsignedBigInteger('empresa_id')->nullable()->unique(); $t->unsignedBigInteger('origem_documento_id')->nullable();
        $t->string('origem')->default('pncp'); $t->string('contato_nome', 150)->nullable(); $t->string('contato_email', 190)->nullable();
        $t->string('contato_whatsapp', 11)->nullable(); $t->boolean('contato_whatsapp_invalido')->default(false);
        $t->string('empresa_nome_informada', 190)->nullable(); $t->string('cidade_informada', 120)->nullable(); $t->string('segmento_informado', 190)->nullable();
        $t->string('plano_interesse', 20)->nullable(); $t->timestamp('lp_inscrito_em')->nullable();
        $t->string('etapa')->default('novo'); $t->unsignedTinyInteger('score')->default(0);
        $t->string('motivo_score', 600)->nullable(); $t->unsignedBigInteger('responsavel_id')->nullable(); $t->timestamp('proxima_acao_em')->nullable();
        $t->string('motivo_perda')->nullable(); $t->decimal('valor_potencial', 12, 2)->nullable(); $t->timestamp('ultimo_contato_em')->nullable();
        $t->timestamp('primeiro_atendimento_em')->nullable(); $t->timestamp('etapa_alterada_em')->nullable(); $t->timestamps();
    });
    $s->table('forn_empresas', function (Blueprint $t) {
        $t->boolean('razao_social_provisoria')->default(false);
    });
    $s->create('forn_lead_etiquetas', function (Blueprint $t) {
        $t->id(); $t->unsignedBigInteger('lead_id'); $t->string('etiqueta', 40); $t->unsignedBigInteger('criado_por')->nullable(); $t->timestamps();
        $t->unique(['lead_id', 'etiqueta']);
    });
    $s->create('forn_lp_inscricoes', function (Blueprint $t) {
        $t->id(); $t->string('form_id', 40); $t->string('nome', 150); $t->string('email', 190); $t->string('whatsapp', 11); $t->string('empresa', 190);
        $t->string('cidade', 120); $t->char('cnpj', 14)->nullable(); $t->string('plano'); $t->string('segmento', 190)->nullable();
        foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_id', 'utm_term', 'utm_content'] as $u) {
            $t->string($u)->nullable();
        }
        $t->string('fbclid', 500)->nullable(); $t->string('ip', 45)->nullable(); $t->string('user_agent', 500)->nullable();
        $t->text('consentimento_texto')->nullable(); $t->timestamp('consentimento_em')->nullable();
        $t->string('status')->default('recebida'); $t->string('erro', 500)->nullable(); $t->unsignedBigInteger('lead_id')->nullable();
        $t->unsignedBigInteger('empresa_id')->nullable(); $t->boolean('lead_novo')->default(false); $t->timestamps();
    });

    if ($fase < 6) {
        return;
    }

    // ---- Propostas (008)
    $s->table('forn_leads', function (Blueprint $t) {
        $t->unsignedSmallInteger('inscricoes_vendidas')->default(0); $t->decimal('valor_vendido', 12, 2)->nullable();
    });
    $s->create('forn_propostas', function (Blueprint $t) {
        $t->id(); $t->string('numero', 20)->nullable()->unique(); $t->char('token', 48)->nullable()->unique();
        $t->unsignedBigInteger('lead_id'); $t->unsignedBigInteger('consultor_id'); $t->unsignedBigInteger('criado_por')->nullable();
        $t->string('status')->default('rascunho'); $t->string('contato_ac', 150)->nullable(); $t->unsignedSmallInteger('participantes');
        $t->text('participantes_nomes')->nullable();
        $t->decimal('valor_tabela', 12, 2); $t->decimal('desconto_percentual', 5, 2)->default(0); $t->decimal('desconto_valor', 12, 2)->default(0);
        $t->decimal('valor_final', 12, 2); $t->decimal('valor_pix', 12, 2); $t->unsignedTinyInteger('parcelas')->default(10); $t->decimal('valor_parcela', 12, 2);
        $t->date('validade'); $t->string('observacao', 300)->nullable(); $t->json('snapshot')->nullable();
        $t->string('aprovacao_status')->default('nao_requer'); $t->string('aprovacao_obs', 500)->nullable(); $t->unsignedBigInteger('aprovado_por')->nullable();
        $t->timestamp('aprovado_em')->nullable(); $t->string('pdf_caminho')->nullable(); $t->unsignedInteger('pdf_bytes')->nullable(); $t->timestamp('pdf_gerado_em')->nullable();
        foreach (['emitida_em', 'enviada_em', 'aceita_em', 'paga_em'] as $c) {
            $t->timestamp($c)->nullable();
        }
        $t->decimal('valor_pago', 12, 2)->nullable(); $t->string('forma_pagamento', 20)->nullable(); $t->timestamp('recusada_em')->nullable();
        $t->string('motivo_recusa', 500)->nullable(); $t->timestamp('cancelada_em')->nullable(); $t->timestamp('expirada_em')->nullable();
        $t->unsignedInteger('visualizacoes')->default(0); $t->timestamp('primeira_visualizacao_em')->nullable(); $t->timestamp('ultima_visualizacao_em')->nullable();
        $t->timestamps();
    });
    $s->create('forn_proposta_visualizacoes', function (Blueprint $t) {
        $t->id(); $t->unsignedBigInteger('proposta_id'); $t->string('ip', 45)->nullable(); $t->string('user_agent', 500)->nullable();
        $t->boolean('robo')->default(false); $t->timestamp('created_at')->nullable();
    });
    $s->create('forn_proposta_sequencias', function (Blueprint $t) {
        $t->unsignedSmallInteger('ano')->primary(); $t->unsignedInteger('ultimo')->default(0); $t->timestamp('updated_at')->nullable();
    });
    if ($fase < 7) {
        return;
    }

    // ---- Pagamentos pelo Asaas (009)
    $s->table('forn_leads', function (Blueprint $t) {
        $t->string('asaas_customer_id', 40)->nullable();
    });
    $s->table('forn_empresas', function (Blueprint $t) {
        $t->string('asaas_customer_id', 40)->nullable();
    });
    $s->create('forn_pagamentos', function (Blueprint $t) {
        $t->id(); $t->unsignedBigInteger('proposta_id'); $t->unsignedBigInteger('lead_id'); $t->string('forma', 10); $t->unsignedTinyInteger('parcelas')->default(1);
        $t->unsignedInteger('valor_centavos'); $t->string('asaas_customer_id', 40)->nullable(); $t->string('asaas_payment_id', 40)->nullable()->unique();
        $t->string('asaas_installment_id', 40)->nullable(); $t->string('invoice_url')->nullable(); $t->string('external_reference', 60)->unique();
        $t->string('status_asaas', 40)->nullable(); $t->string('status', 20)->default('pendente'); $t->date('vencimento')->nullable();
        $t->timestamp('pago_em')->nullable(); $t->unsignedInteger('valor_pago_centavos')->nullable(); $t->timestamp('cancelado_em')->nullable();
        $t->unsignedBigInteger('cancelado_por')->nullable(); $t->string('motivo_cancelamento', 300)->nullable();
        $t->string('pagador_nome', 150); $t->string('pagador_cpf_cnpj', 14); $t->string('pagador_email', 150)->nullable(); $t->string('pagador_telefone', 20)->nullable();
        $t->string('alerta', 40)->nullable(); $t->timestamp('alerta_em')->nullable(); $t->timestamp('alerta_resolvido_em')->nullable();
        $t->unsignedBigInteger('alerta_resolvido_por')->nullable(); $t->string('erro', 500)->nullable(); $t->timestamps();
    });
    $s->create('forn_asaas_eventos', function (Blueprint $t) {
        $t->id(); $t->string('event_id', 60)->unique(); $t->string('tipo', 60); $t->string('payment_id', 40)->nullable(); $t->unsignedBigInteger('pagamento_id')->nullable();
        $t->json('payload')->nullable(); $t->string('resultado', 300)->nullable(); $t->timestamp('processado_em')->nullable(); $t->timestamp('created_at')->nullable();
    });
    if ($fase < 8) {
        return;
    }

    // ---- Vários contatos por lead (010). principal_lead: no SQLite um índice UNIQUE parcial faz o papel da coluna gerada.
    $s->create('forn_lead_contatos', function (Blueprint $t) {
        $t->id(); $t->unsignedBigInteger('lead_id'); $t->string('nome', 150); $t->string('cargo', 80)->nullable(); $t->string('telefone', 11)->nullable();
        $t->boolean('tem_whatsapp')->default(false); $t->string('email', 190)->nullable(); $t->string('observacao', 255)->nullable();
        $t->boolean('principal')->default(false); $t->boolean('telefone_invalido')->default(false); $t->unsignedBigInteger('criado_por')->nullable();
        $t->timestamps(); $t->index(['lead_id', 'principal']); $t->index('telefone');
    });
    \Illuminate\Support\Facades\DB::statement('CREATE UNIQUE INDEX forn_lead_contatos_principal_unique ON forn_lead_contatos (lead_id) WHERE principal = 1');
    $s->table('forn_lead_atividades', function (Blueprint $t) {
        $t->unsignedBigInteger('contato_id')->nullable(); $t->string('telefone', 11)->nullable(); $t->string('contato_rotulo', 240)->nullable();
    });
    $s->table('forn_propostas', function (Blueprint $t) {
        $t->unsignedBigInteger('contato_id')->nullable();
    });
    forn_sqlite_migrar_contatos();
}

/** Migração dos contatos da pré-inscrição (mesma regra do INSERT do 010_contatos.sql), idempotente. */
function forn_sqlite_migrar_contatos(): void
{
    \Illuminate\Support\Facades\DB::statement("INSERT INTO forn_lead_contatos (lead_id, nome, telefone, tem_whatsapp, email, observacao, principal, telefone_invalido, created_at, updated_at)
        SELECT l.id, COALESCE(NULLIF(TRIM(l.contato_nome), ''), 'Contato da pré-inscrição'), NULLIF(l.contato_whatsapp, ''),
               CASE WHEN NULLIF(l.contato_whatsapp, '') IS NULL THEN 0 ELSE 1 END, NULLIF(LOWER(TRIM(l.contato_email)), ''),
               CASE WHEN l.origem = 'lp' THEN 'Informado na pré-inscrição da LP' END, 1,
               CASE WHEN NULLIF(l.contato_whatsapp, '') IS NULL THEN 0 ELSE l.contato_whatsapp_invalido END, datetime('now'), datetime('now')
        FROM forn_leads l
        WHERE (NULLIF(l.contato_whatsapp, '') IS NOT NULL OR NULLIF(TRIM(l.contato_email), '') IS NOT NULL)
          AND NOT EXISTS (SELECT 1 FROM forn_lead_contatos c WHERE c.lead_id = l.id)");
}
