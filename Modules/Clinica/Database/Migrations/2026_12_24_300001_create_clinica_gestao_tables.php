<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gestão da clínica: histórico da consulta, salas, unidades, horários, serviços, repasse, convênio,
 * espera, satisfação, material, teleconsulta e pedidos do titular. Tudo com business_id e FK (ADR 0093).
 * Nenhum dado existente muda: as colunas novas da agenda nascem vazias.
 *
 * Só inclusão no banco (trigger): `clinica_consulta_eventos`, `clinica_acessos`,
 * `clinica_material_movimentos` e `clinica_historicos`.
 */
return new class extends Migration
{
    private const SO_INCLUSAO = ['clinica_consulta_eventos', 'clinica_acessos', 'clinica_material_movimentos', 'clinica_historicos'];

    public function up(): void
    {
        $this->criar('clinica_unidades', function (Blueprint $t) {
            $t->string('nome', 120);
            $t->string('endereco', 191)->nullable();
            $t->boolean('ativa')->default(true);
            $t->timestamps();
        });
        $this->criar('clinica_salas', function (Blueprint $t) {
            $t->unsignedBigInteger('unidade_id')->nullable();
            $t->string('nome', 80);
            $t->boolean('ativa')->default(true);
            $t->timestamps();
        });
        $this->criar('clinica_servicos', function (Blueprint $t) {
            $t->string('nome', 120);
            $t->unsignedSmallInteger('duracao_min')->default(50);
            $t->decimal('valor', 12, 2)->default(0);
            $t->boolean('ativo')->default(true);
            $t->timestamps();
        });
        Schema::table('clinica_consultas', function (Blueprint $t) {
            foreach ([
                'sala_id' => fn () => $t->unsignedBigInteger('sala_id')->nullable(),
                'unidade_id' => fn () => $t->unsignedBigInteger('unidade_id')->nullable(),
                'servico_id' => fn () => $t->unsignedBigInteger('servico_id')->nullable(),
                'convenio_id' => fn () => $t->unsignedBigInteger('convenio_id')->nullable(),
                'serie' => fn () => $t->char('serie', 36)->nullable()->comment('consultas repetidas marcadas juntas'),
                'falta_avisada' => fn () => $t->boolean('falta_avisada')->nullable(),
                'desfecho_em' => fn () => $t->timestamp('desfecho_em')->nullable()->comment('quando foi atendida ou faltou'),
                'desfecho_por' => fn () => $t->unsignedInteger('desfecho_por')->nullable(),
            ] as $coluna => $criar) {
                if (! Schema::hasColumn('clinica_consultas', $coluna)) {
                    $criar();
                }
            }
        });
        if (! Schema::hasIndex('clinica_consultas', 'clinica_cons_biz_sala_idx')) {
            Schema::table('clinica_consultas', function (Blueprint $t) {
                $t->index(['business_id', 'sala_id', 'inicio'], 'clinica_cons_biz_sala_idx');
                $t->index(['business_id', 'contact_id', 'inicio'], 'clinica_cons_biz_pac_idx');
            });
        }
        $this->criar('clinica_consulta_eventos', function (Blueprint $t) {
            $t->unsignedBigInteger('consulta_id')->index();
            $t->string('tipo', 20)->comment('marcada|remarcada|cancelada|desfeita|atendida|faltou|...');
            $t->unsignedInteger('user_id')->nullable()->comment('null = paciente ou sistema');
            $t->string('motivo', 200)->nullable();
            $t->json('antes')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->foreign('consulta_id')->references('id')->on('clinica_consultas');
        });
        $this->criar('clinica_horarios', function (Blueprint $t) {
            $t->unsignedInteger('user_id');
            $t->unsignedBigInteger('unidade_id')->nullable();
            $t->unsignedTinyInteger('dia_semana')->comment('0 domingo a 6 sábado');
            $t->time('inicio');
            $t->time('fim');
            $t->timestamps();
            $t->index(['business_id', 'user_id', 'dia_semana'], 'clinica_hor_biz_user_idx');
        });
        $this->criar('clinica_bloqueios', function (Blueprint $t) {
            $t->unsignedInteger('user_id')->nullable()->comment('null = a clínica inteira');
            $t->dateTime('inicio');
            $t->dateTime('fim');
            $t->string('tipo', 12)->comment('feriado|ferias|intervalo|outro');
            $t->string('motivo', 120)->nullable();
            $t->unsignedInteger('created_by');
            $t->timestamps();
            $t->index(['business_id', 'inicio', 'fim'], 'clinica_bloq_biz_idx');
        });
        $this->criar('clinica_responsaveis', function (Blueprint $t) {
            $t->unsignedInteger('contact_id');
            $t->string('nome', 120);
            $t->string('parentesco', 40);
            $t->string('celular', 30)->nullable();
            $t->unsignedInteger('created_by');
            $t->timestamp('encerrado_em')->nullable();
            $t->timestamps();
            $t->index(['business_id', 'contact_id'], 'clinica_resp_biz_pac_idx');
            $t->foreign('contact_id')->references('id')->on('contacts');
        });
        $this->criar('clinica_repasse_regras', function (Blueprint $t) {
            $t->unsignedInteger('user_id');
            $t->unsignedBigInteger('servico_id')->nullable()->comment('null = todos os serviços');
            $t->string('tipo', 12)->comment('percentual|valor');
            $t->decimal('valor', 12, 2);
            $t->unsignedInteger('created_by');
            $t->timestamps();
            $t->index(['business_id', 'user_id'], 'clinica_rrep_biz_user_idx');
        });
        $this->criar('clinica_repasses', function (Blueprint $t) {
            $t->unsignedBigInteger('consulta_id');
            $t->unsignedInteger('user_id');
            $t->decimal('base', 12, 2);
            $t->string('regra', 60);
            $t->string('regra_tipo', 12)->comment('percentual|valor, como era no primeiro recebimento');
            $t->decimal('regra_valor', 12, 2);
            $t->decimal('valor', 12, 2);
            $t->decimal('valor_pago', 12, 2)->nullable()->comment('o que já foi pago; diferente de valor = há acerto');
            $t->string('meio', 20)->nullable();
            $t->date('recebido_em');
            $t->timestamp('conferido_em')->nullable();
            $t->unsignedInteger('conferido_por')->nullable();
            $t->timestamp('pago_em')->nullable();
            $t->unsignedInteger('pago_por')->nullable();
            $t->timestamps();
            $t->unique(['business_id', 'consulta_id'], 'clinica_rep_uq');
            $t->foreign('consulta_id')->references('id')->on('clinica_consultas');
        });
        $this->criar('clinica_convenios', function (Blueprint $t) {
            $t->string('nome', 120);
            $t->string('registro_ans', 6);
            $t->string('codigo_prestador', 14);
            $t->string('cnes', 7)->default('9999999');
            $t->unsignedSmallInteger('prazo_pagamento_dias')->default(30);
            $t->boolean('exige_autorizacao')->default(true);
            $t->boolean('ativo')->default(true);
            $t->timestamps();
            $t->unique(['business_id', 'registro_ans'], 'clinica_conv_ans_uq');
        });
        $this->criar('clinica_convenio_precos', function (Blueprint $t) {
            $t->unsignedBigInteger('convenio_id');
            $t->unsignedBigInteger('servico_id');
            $t->string('codigo_tuss', 10);
            $t->decimal('valor', 12, 2);
            $t->timestamps();
            $t->unique(['convenio_id', 'servico_id'], 'clinica_cprec_uq');
            $t->foreign('convenio_id')->references('id')->on('clinica_convenios');
            $t->foreign('servico_id')->references('id')->on('clinica_servicos');
        });
        $this->criar('clinica_lotes', function (Blueprint $t) {
            $t->unsignedBigInteger('convenio_id');
            $t->unsignedInteger('numero');
            $t->longText('xml');
            $t->char('hash', 32);
            $t->decimal('valor', 14, 2);
            $t->unsignedInteger('created_by');
            $t->timestamp('retorno_em')->nullable();
            $t->decimal('valor_pago', 14, 2)->nullable();
            $t->timestamps();
            $t->unique(['business_id', 'convenio_id', 'numero'], 'clinica_lote_uq');
            $t->foreign('convenio_id')->references('id')->on('clinica_convenios');
        });
        $this->criar('clinica_guias', function (Blueprint $t) {
            $t->unsignedBigInteger('consulta_id');
            $t->unsignedBigInteger('convenio_id');
            $t->unsignedInteger('numero')->comment('número da guia no prestador');
            $t->text('carteira')->comment('cifrada (cast encrypted)');
            $t->string('autorizacao', 20)->nullable();
            $t->date('autorizada_em')->nullable();
            $t->string('situacao', 12)->default('aberta')->comment('aberta|autorizada|enviada|paga|glosada|recurso|perdida');
            $t->string('codigo_tuss', 10);
            $t->decimal('valor', 12, 2);
            $t->decimal('valor_pago', 12, 2)->nullable();
            $t->decimal('valor_glosado', 12, 2)->nullable();
            $t->string('glosa_codigo', 10)->nullable();
            $t->string('glosa_motivo', 191)->nullable();
            $t->text('recurso')->nullable();
            $t->timestamp('recurso_em')->nullable();
            $t->unsignedInteger('recurso_por')->nullable();
            $t->decimal('valor_recuperado', 12, 2)->nullable();
            $t->unsignedBigInteger('lote_id')->nullable();
            $t->timestamps();
            $t->unique(['business_id', 'consulta_id'], 'clinica_guia_cons_uq');
            $t->unique(['business_id', 'convenio_id', 'numero'], 'clinica_guia_num_uq');
            $t->foreign('consulta_id')->references('id')->on('clinica_consultas');
            $t->foreign('convenio_id')->references('id')->on('clinica_convenios');
            $t->foreign('lote_id')->references('id')->on('clinica_lotes');
        });
        $this->criar('clinica_espera', function (Blueprint $t) {
            $t->unsignedInteger('contact_id');
            $t->unsignedInteger('user_id')->nullable()->comment('quem atende; null = qualquer um');
            $t->string('turno', 6)->default('todos')->comment('manha|tarde|noite|todos');
            $t->string('situacao', 10)->default('ativa')->comment('ativa|atendida|saiu');
            $t->unsignedInteger('created_by');
            $t->timestamps();
            $t->index(['business_id', 'situacao', 'created_at'], 'clinica_esp_biz_idx');
            $t->foreign('contact_id')->references('id')->on('contacts');
        });
        $this->criar('clinica_ofertas', function (Blueprint $t) {
            $t->unsignedBigInteger('consulta_id')->comment('a consulta cancelada que abriu a vaga');
            $t->unsignedBigInteger('espera_id');
            $t->char('token_hash', 64)->unique();
            $t->timestamp('expira_em')->nullable();
            $t->string('situacao', 10)->default('aberta')->comment('aberta|aceita|perdida');
            $t->unsignedBigInteger('nova_consulta_id')->nullable();
            $t->timestamps();
            $t->foreign('consulta_id')->references('id')->on('clinica_consultas');
            $t->foreign('espera_id')->references('id')->on('clinica_espera');
        });
        $this->criar('clinica_satisfacao', function (Blueprint $t) {
            $t->unsignedBigInteger('consulta_id');
            $t->char('token_hash', 64)->unique();
            $t->unsignedTinyInteger('nota')->nullable()->comment('0 a 10');
            $t->text('comentario')->nullable()->comment('cifrado (cast encrypted)');
            $t->timestamp('respondida_em')->nullable();
            $t->timestamps();
            $t->unique(['business_id', 'consulta_id'], 'clinica_sat_uq');
            $t->foreign('consulta_id')->references('id')->on('clinica_consultas');
        });
        $this->criar('clinica_materiais', function (Blueprint $t) {
            $t->string('nome', 120);
            $t->string('medida', 12)->default('un');
            $t->decimal('minimo', 12, 3)->default(0);
            $t->boolean('ativo')->default(true);
            $t->timestamps();
        });
        $this->criar('clinica_material_lotes', function (Blueprint $t) {
            $t->unsignedBigInteger('material_id');
            $t->string('lote', 40);
            $t->date('validade')->nullable();
            $t->timestamps();
            $t->unique(['business_id', 'material_id', 'lote'], 'clinica_mlote_uq');
            $t->foreign('material_id')->references('id')->on('clinica_materiais');
        });
        $this->criar('clinica_material_movimentos', function (Blueprint $t) {
            $t->unsignedBigInteger('lote_id');
            $t->unsignedBigInteger('consulta_id')->nullable();
            $t->decimal('quantidade', 12, 3)->comment('entrada positiva, uso negativo');
            $t->string('motivo', 120);
            $t->unsignedInteger('user_id');
            $t->timestamp('created_at')->useCurrent();
            $t->foreign('lote_id')->references('id')->on('clinica_material_lotes');
        });
        $this->criar('clinica_servico_materiais', function (Blueprint $t) {
            $t->unsignedBigInteger('servico_id');
            $t->unsignedBigInteger('material_id');
            $t->decimal('quantidade', 12, 3);
            $t->timestamps();
            $t->unique(['servico_id', 'material_id'], 'clinica_smat_uq');
            $t->foreign('servico_id')->references('id')->on('clinica_servicos');
            $t->foreign('material_id')->references('id')->on('clinica_materiais');
        });
        $this->criar('clinica_modelos', function (Blueprint $t) {
            $t->string('tipo', 12)->comment('anamnese|evolucao');
            $t->string('titulo', 120);
            $t->text('corpo');
            $t->unsignedSmallInteger('versao')->default(1);
            $t->boolean('ativo')->default(true);
            $t->unsignedInteger('created_by');
            $t->timestamps();
        });
        $this->criar('clinica_teleconsultas', function (Blueprint $t) {
            $t->unsignedBigInteger('consulta_id');
            $t->string('sala_url', 255);
            $t->char('token_hash', 64)->unique();
            $t->string('termo_versao', 20)->nullable();
            $t->timestamp('termo_aceito_em')->nullable();
            $t->timestamp('entrou_em')->nullable();
            $t->timestamps();
            $t->unique(['business_id', 'consulta_id'], 'clinica_tele_uq');
            $t->foreign('consulta_id')->references('id')->on('clinica_consultas');
        });
        $this->criar('clinica_pedidos_titular', function (Blueprint $t) {
            $t->unsignedInteger('contact_id');
            $t->string('tipo', 12)->comment('acesso|correcao|exportacao|informacao');
            $t->text('pedido')->nullable()->comment('cifrado (cast encrypted)');
            $t->date('pedido_em');
            $t->date('prazo_em');
            $t->timestamp('respondido_em')->nullable();
            $t->unsignedInteger('respondido_por')->nullable();
            $t->text('resposta')->nullable()->comment('cifrada (cast encrypted)');
            $t->unsignedInteger('created_by')->nullable();
            $t->timestamps();
            $t->index(['business_id', 'respondido_em', 'prazo_em'], 'clinica_ptit_biz_idx');
            $t->foreign('contact_id')->references('id')->on('contacts');
        });
        $this->criar('clinica_acessos', function (Blueprint $t) {
            $t->unsignedInteger('contact_id');
            $t->unsignedInteger('user_id')->nullable();
            $t->string('acao', 80);
            $t->string('origem', 20)->default('clinica');
            $t->timestamp('created_at')->useCurrent();
            $t->index(['business_id', 'contact_id', 'created_at'], 'clinica_aces_biz_pac_idx');
            $t->index(['business_id', 'created_at'], 'clinica_aces_biz_quando_idx');
        });
        $this->criar('clinica_historicos', function (Blueprint $t) {
            $t->unsignedInteger('contact_id');
            $t->date('data');
            $t->string('profissional', 120)->nullable()->comment('como estava no sistema antigo');
            $t->string('conselho', 40)->nullable();
            $t->text('texto')->comment('cifrado');
            $t->char('hash', 64);
            $t->string('arquivo', 120)->nullable();
            $t->unsignedInteger('created_by');
            $t->timestamp('created_at')->useCurrent();
            $t->unique(['business_id', 'contact_id', 'hash'], 'clinica_hist_uq');
            $t->foreign('contact_id')->references('id')->on('contacts');
        });
        $this->criar('clinica_marcacoes', function (Blueprint $t) {
            $t->unsignedInteger('contact_id')->nullable();
            $t->string('nome', 120);
            $t->string('celular', 30)->nullable();
            $t->string('canal', 12)->comment('telefone|whatsapp|site|balcao');
            $t->unsignedBigInteger('unidade_id')->nullable();
            $t->timestamp('pedido_em')->useCurrent();
            $t->unsignedInteger('assumido_por')->nullable();
            $t->timestamp('assumido_em')->nullable();
            $t->string('resultado', 12)->nullable()->comment('marcada|desistiu|sem_vaga');
            $t->unsignedBigInteger('consulta_id')->nullable();
            $t->timestamp('resolvido_em')->nullable();
            $t->unsignedInteger('created_by');
            $t->timestamps();
            $t->index(['business_id', 'resolvido_em', 'pedido_em'], 'clinica_marc_biz_idx');
        });

        foreach (self::SO_INCLUSAO as $tabela) {
            foreach (['UPDATE' => 'upd', 'DELETE' => 'del'] as $op => $s) {
                DB::unprepared("DROP TRIGGER IF EXISTS {$tabela}_{$s}");
                DB::unprepared("CREATE TRIGGER {$tabela}_{$s} BEFORE {$op} ON {$tabela} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabela}: so inclusao'");
            }
        }
    }

    public function down(): void
    {
        foreach (['clinica_marcacoes', 'clinica_historicos', 'clinica_acessos', 'clinica_pedidos_titular', 'clinica_teleconsultas', 'clinica_modelos', 'clinica_servico_materiais',
            'clinica_material_movimentos', 'clinica_material_lotes', 'clinica_materiais', 'clinica_satisfacao', 'clinica_ofertas', 'clinica_espera', 'clinica_guias',
            'clinica_lotes', 'clinica_convenio_precos', 'clinica_convenios', 'clinica_repasses', 'clinica_repasse_regras', 'clinica_responsaveis', 'clinica_bloqueios',
            'clinica_horarios', 'clinica_consulta_eventos'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('clinica_consultas', function (Blueprint $t) {
            $t->dropIndex('clinica_cons_biz_sala_idx');
            $t->dropIndex('clinica_cons_biz_pac_idx');
            $t->dropColumn(['sala_id', 'unidade_id', 'servico_id', 'convenio_id', 'serie', 'falta_avisada', 'desfecho_em', 'desfecho_por']);
        });
        foreach (['clinica_servicos', 'clinica_salas', 'clinica_unidades'] as $t) {
            Schema::dropIfExists($t);
        }
    }

    private function criar(string $tabela, Closure $colunas): void
    {
        if (Schema::hasTable($tabela)) {
            return;
        }
        Schema::create($tabela, function (Blueprint $t) use ($colunas) {
            $t->id();
            $t->unsignedInteger('business_id');
            $t->index('business_id');
            $t->foreign('business_id')->references('id')->on('business');
            $colunas($t);
        });
    }
};
