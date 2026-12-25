<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gestão do escritório (US-JURIDICO-030): processo, partes, publicação, compromisso, honorário, horas, peça,
 * portal do cliente, equipe do caso, unidade, barreira e correspondente. Só cria; nada gravado muda.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->criar('jr_unidades', fn (Blueprint $t) => [$t->string('nome', 120), $t->boolean('ativa')->default(true), $t->timestamps()]);
        $this->colunas('jr_casos', [
            'titulo' => fn (Blueprint $t) => $t->string('titulo', 191)->nullable(),
            'area' => fn (Blueprint $t) => $t->string('area', 30)->nullable()->index('jr_casos_area_idx'),
            'etapa' => fn (Blueprint $t) => $t->string('etapa', 40)->nullable(),
            'etapa_em' => fn (Blueprint $t) => $t->dateTime('etapa_em')->nullable(),
            'unidade_id' => fn (Blueprint $t) => $t->unsignedBigInteger('unidade_id')->nullable()->index('jr_casos_unidade_idx'),
            'sigiloso' => fn (Blueprint $t) => $t->boolean('sigiloso')->default(false)->comment('só quem está na equipe do caso vê'),
            'valor_causa' => fn (Blueprint $t) => $t->decimal('valor_causa', 14, 2)->nullable(),
            'risco' => fn (Blueprint $t) => $t->string('risco', 10)->nullable()->comment('provavel|possivel|remoto'),
            'valor_risco' => fn (Blueprint $t) => $t->decimal('valor_risco', 14, 2)->nullable(),
        ]);
        $this->colunas('jr_prazos', [
            'responsavel_id' => fn (Blueprint $t) => $t->unsignedInteger('responsavel_id')->nullable()->index('jr_prazos_resp_idx'),
            'conferido_por' => fn (Blueprint $t) => $t->unsignedInteger('conferido_por')->nullable(),
            'conferido_em' => fn (Blueprint $t) => $t->dateTime('conferido_em')->nullable(),
            'comprovante' => fn (Blueprint $t) => $t->string('comprovante', 255)->nullable()->comment('arquivo no disco privado'),
            'protocolo' => fn (Blueprint $t) => $t->string('protocolo', 80)->nullable(),
            'cancelado_em' => fn (Blueprint $t) => $t->dateTime('cancelado_em')->nullable(),
            'cancelado_por' => fn (Blueprint $t) => $t->unsignedInteger('cancelado_por')->nullable(),
            'motivo_cancelamento' => fn (Blueprint $t) => $t->string('motivo_cancelamento', 255)->nullable(),
        ]);
        $this->colunas('jr_advogados', ['diario_ate' => fn (Blueprint $t) => $t->date('diario_ate')->nullable()->comment('último dia do Diário buscado com sucesso')]);
        $this->criar('jr_processos', function (Blueprint $t) {
            $t->unsignedBigInteger('caso_id');
            $t->char('numero', 20)->comment('CNJ, só números');
            $t->string('tipo', 12)->default('principal')->comment('principal|recurso|incidente|execucao');
            $t->unsignedBigInteger('principal_id')->nullable();
            $t->string('tribunal', 12)->nullable();
            $t->string('vara', 160)->nullable();
            $t->string('classe', 160)->nullable();
            $t->dateTime('consultado_em')->nullable();
            $t->timestamps();
            $t->unique(['business_id', 'numero'], 'jr_proc_num_uq');
            $t->foreign('caso_id')->references('id')->on('jr_casos');
        });
        $this->criar('jr_partes', function (Blueprint $t) {
            $t->unsignedBigInteger('caso_id');
            $t->string('lado', 10)->comment('cliente|contraria|terceiro');
            $t->string('nome', 191);
            $t->string('nome_chave', 191)->index('jr_partes_nome_idx')->comment('sem acento, minúsculo');
            $t->char('documento_hash', 64)->nullable()->index('jr_partes_doc_idx');
            $t->text('documento')->nullable()->comment('cifrado');
            $t->unsignedInteger('contact_id')->nullable();
            $t->timestamps();
            $t->foreign('caso_id')->references('id')->on('jr_casos');
        });
        $this->criar('jr_publicacoes', function (Blueprint $t) {
            $t->string('origem_chave', 100)->comment('id da comunicação no Diário');
            $t->char('numero', 20)->nullable()->index('jr_pub_num_idx');
            $t->string('tribunal', 12)->nullable();
            $t->string('orgao', 191)->nullable();
            $t->date('disponibilizada_em');
            $t->date('publicada_em')->comment('primeiro dia útil depois da disponibilização');
            $t->mediumText('texto');
            $t->string('oab', 20)->nullable();
            $t->unsignedBigInteger('caso_id')->nullable();
            $t->string('situacao', 12)->default('tratar')->comment('tratar|tratada|descartada');
            $t->string('como', 255)->nullable();
            $t->unsignedBigInteger('prazo_id')->nullable();
            $t->unsignedInteger('tratada_por')->nullable();
            $t->dateTime('tratada_em')->nullable();
            $t->timestamps();
            $t->unique(['business_id', 'origem_chave'], 'jr_pub_uq');
            $t->index(['business_id', 'situacao', 'publicada_em'], 'jr_pub_sit_idx');
            $t->foreign('caso_id')->references('id')->on('jr_casos');
        });
        $this->criar('jr_andamentos', function (Blueprint $t) {
            $t->unsignedBigInteger('caso_id');
            $t->unsignedBigInteger('processo_id')->nullable();
            $t->dateTime('quando');
            $t->text('texto');
            $t->text('para_cliente')->nullable()->comment('em linguagem simples; só o que está aqui aparece no link do cliente');
            $t->string('origem', 12)->comment('manual|diario|tribunal|sistema');
            $t->char('chave', 64);
            $t->unsignedInteger('created_by')->nullable();
            $t->timestamps();
            $t->unique(['business_id', 'chave'], 'jr_and_uq');
            $t->index(['caso_id', 'quando'], 'jr_and_caso_idx');
            $t->foreign('caso_id')->references('id')->on('jr_casos');
        });
        $this->criar('jr_compromissos', function (Blueprint $t) {
            $t->unsignedBigInteger('caso_id')->nullable();
            $t->string('tipo', 12)->comment('audiencia|pericia|reuniao|diligencia|tarefa');
            $t->string('titulo', 191);
            $t->dateTime('inicio');
            $t->string('local', 255)->nullable();
            $t->string('link', 500)->nullable();
            $t->string('levar', 255)->nullable();
            $t->unsignedInteger('responsavel_id')->nullable();
            $t->dateTime('feito_em')->nullable();
            $t->dateTime('cancelado_em')->nullable();
            $t->string('chave', 80)->nullable()->comment('passo criado pela etapa: uma vez só');
            $t->unsignedInteger('created_by')->nullable();
            $t->timestamps();
            $t->unique(['business_id', 'chave'], 'jr_comp_uq');
            $t->index(['business_id', 'inicio'], 'jr_comp_ini_idx');
            $t->foreign('caso_id')->references('id')->on('jr_casos');
        });
        $this->criar('jr_equipes', function (Blueprint $t) {
            $t->unsignedBigInteger('caso_id');
            $t->unsignedInteger('user_id');
            $t->string('papel', 12)->default('advogado')->comment('responsavel|advogado|estagiario');
            $t->decimal('percentual', 5, 2)->nullable()->comment('divisão do honorário');
            $t->timestamps();
            $t->unique(['caso_id', 'user_id'], 'jr_eq_uq');
            $t->foreign('caso_id')->references('id')->on('jr_casos');
        });
        $this->criar('jr_ausencias', fn (Blueprint $t) => [$t->unsignedInteger('user_id'), $t->unsignedInteger('substituto_id'), $t->date('de'), $t->date('ate'), $t->timestamps(), $t->index(['business_id', 'user_id', 'ate'], 'jr_aus_idx')]);
        $this->criar('jr_feriados', fn (Blueprint $t) => [$t->date('dia'), $t->string('nome', 120), $t->string('tribunal', 12)->default('')->comment('vazio = vale para todos'), $t->timestamps(), $t->unique(['business_id', 'dia', 'tribunal'], 'jr_fer_uq')]);
        $this->criar('jr_unidade_pessoas', function (Blueprint $t) {
            $t->unsignedBigInteger('unidade_id');
            $t->unsignedInteger('user_id');
            $t->timestamps();
            $t->unique(['unidade_id', 'user_id'], 'jr_unp_uq');
            $t->foreign('unidade_id')->references('id')->on('jr_unidades');
        });
        $this->criar('jr_barreiras', fn (Blueprint $t) => [$t->unsignedInteger('user_id'), $t->unsignedInteger('contact_id')->comment('cliente que a pessoa não pode ver'), $t->string('motivo', 255), $t->dateTime('encerrada_em')->nullable(), $t->unsignedInteger('created_by'), $t->timestamps(), $t->index(['business_id', 'user_id'], 'jr_bar_idx')]);
        $this->criar('jr_contratos', function (Blueprint $t) {
            $t->unsignedBigInteger('caso_id');
            $t->string('tipo', 8)->comment('fixo|mensal|exito|hora');
            $t->decimal('valor', 14, 2)->nullable()->comment('total do fixo, valor do mês ou da hora');
            $t->unsignedTinyInteger('parcelas')->nullable();
            $t->decimal('percentual', 5, 2)->nullable()->comment('êxito');
            $t->decimal('teto', 14, 2)->nullable()->comment('êxito: máximo em dinheiro');
            $t->unsignedTinyInteger('dia')->nullable();
            $t->date('inicio');
            $t->date('fim')->nullable();
            $t->unsignedInteger('created_by');
            $t->timestamps();
            $t->foreign('caso_id')->references('id')->on('jr_casos');
        });
        $this->criar('jr_cobrancas', function (Blueprint $t) {
            $t->unsignedBigInteger('caso_id');
            $t->unsignedBigInteger('contrato_id')->nullable();
            $t->unsignedInteger('contact_id');
            $t->string('tipo', 8)->comment('parcela|mensal|exito|horas|despesa');
            $t->string('chave', 80)->comment('uma cobrança por parcela, mês, êxito ou fechamento');
            $t->string('descricao', 191);
            $t->decimal('valor', 14, 2);
            $t->date('vence_em');
            $t->unsignedInteger('created_by')->nullable();
            $t->timestamps();
            $t->unique(['business_id', 'chave'], 'jr_cob_uq');
            $t->foreign('caso_id')->references('id')->on('jr_casos');
        });
        $this->criar('jr_despesas', function (Blueprint $t) {
            $t->unsignedBigInteger('caso_id');
            $t->string('descricao', 191);
            $t->decimal('valor', 14, 2);
            $t->date('dia');
            $t->boolean('reembolsavel')->default(true);
            $t->unsignedBigInteger('cobranca_id')->nullable();
            $t->unsignedBigInteger('diligencia_id')->nullable()->unique();
            $t->unsignedInteger('created_by')->nullable();
            $t->timestamp('tirada_em')->nullable();
            $t->unsignedInteger('tirada_por')->nullable();
            $t->string('tirada_motivo', 191)->nullable();
            $t->timestamps();
            $t->foreign('caso_id')->references('id')->on('jr_casos');
        });
        $this->criar('jr_custodia', function (Blueprint $t) {
            $t->unsignedBigInteger('caso_id');
            $t->string('tipo', 10)->comment('entrada|repasse|honorario|despesa');
            $t->decimal('valor', 14, 2);
            $t->date('dia');
            $t->string('descricao', 191);
            $t->unsignedBigInteger('estorno_de_id')->nullable()->unique()->comment('a linha que esta desfaz; o valor entra negativo');
            $t->unsignedInteger('created_by');
            $t->timestamp('created_at')->useCurrent();
            $t->foreign('caso_id')->references('id')->on('jr_casos');
        });
        $this->criar('jr_horas', function (Blueprint $t) {
            $t->unsignedBigInteger('caso_id');
            $t->unsignedInteger('user_id');
            $t->date('dia');
            $t->unsignedSmallInteger('minutos');
            $t->string('o_que', 191);
            $t->boolean('cobravel')->default(true);
            $t->unsignedBigInteger('cobranca_id')->nullable();
            $t->timestamp('tirada_em')->nullable();
            $t->unsignedInteger('tirada_por')->nullable();
            $t->string('tirada_motivo', 191)->nullable();
            $t->timestamps();
            $t->index(['caso_id', 'cobranca_id'], 'jr_horas_idx');
            $t->foreign('caso_id')->references('id')->on('jr_casos');
        });
        $this->criar('jr_pecas', fn (Blueprint $t) => [$t->unsignedBigInteger('caso_id'), $t->string('titulo', 191), $t->dateTime('protocolada_em')->nullable(), $t->string('protocolo', 80)->nullable(), $t->unsignedInteger('versao_protocolada')->nullable(), $t->unsignedInteger('created_by'), $t->timestamps(), $t->foreign('caso_id')->references('id')->on('jr_casos')]);
        $this->criar('jr_peca_versoes', function (Blueprint $t) {
            $t->unsignedBigInteger('peca_id');
            $t->unsignedInteger('versao');
            $t->longText('texto')->comment('cifrado');
            $t->string('origem', 8)->default('pessoa')->comment('pessoa|ia');
            $t->json('fontes')->nullable();
            $t->string('situacao', 10)->default('rascunho')->comment('rascunho|pedida|aprovada|devolvida');
            $t->string('observacao', 500)->nullable();
            $t->unsignedInteger('decidida_por')->nullable();
            $t->dateTime('decidida_em')->nullable();
            $t->unsignedInteger('created_by');
            $t->timestamps();
            $t->unique(['peca_id', 'versao'], 'jr_pv_uq');
            $t->foreign('peca_id')->references('id')->on('jr_pecas');
        });
        $this->criar('jr_links', function (Blueprint $t) {
            $t->string('tipo', 12)->comment('cliente|cadastro|diligencia');
            $t->unsignedBigInteger('alvo_id')->nullable()->comment('caso ou diligência');
            $t->char('token_hash', 64)->unique();
            $t->dateTime('expira_em');
            $t->dateTime('usado_em')->nullable();
            $t->dateTime('revogado_em')->nullable();
            $t->unsignedInteger('created_by');
            $t->timestamps();
        });
        $this->criar('jr_cadastros', function (Blueprint $t) {
            $t->unsignedBigInteger('link_id')->unique();
            $t->longText('dados')->comment('cifrado: nome, celular, documento e relato');
            $t->json('arquivos')->nullable();
            $t->string('situacao', 10)->default('novo')->comment('novo|aceito|recusado');
            $t->unsignedInteger('contact_id')->nullable();
            $t->timestamps();
            $t->foreign('link_id')->references('id')->on('jr_links');
        });
        $this->criar('jr_diligencias', function (Blueprint $t) {
            $t->unsignedBigInteger('caso_id');
            $t->string('correspondente', 160);
            $t->text('pedido')->comment('o que a pessoa vê: sem dado do cliente além do necessário');
            $t->date('ate');
            $t->decimal('valor', 14, 2)->nullable()->comment('combinado');
            $t->string('situacao', 10)->default('pedida')->comment('pedida|entregue|aceita');
            $t->text('relato')->nullable();
            $t->decimal('despesas', 14, 2)->nullable();
            $t->string('arquivo', 255)->nullable();
            $t->dateTime('entregue_em')->nullable();
            $t->unsignedInteger('created_by');
            $t->timestamps();
            $t->foreign('caso_id')->references('id')->on('jr_casos');
        });
        $this->criar('jr_passos', fn (Blueprint $t) => [$t->string('area', 30)->default('')->comment('vazio = todas'), $t->string('etapa', 40), $t->string('titulo', 191), $t->unsignedSmallInteger('dias')->default(1), $t->timestamps(), $t->unique(['business_id', 'area', 'etapa', 'titulo'], 'jr_pas_uq')]);
        $this->soInclusao('jr_custodia');
    }

    public function down(): void
    {
        foreach (['jr_passos', 'jr_diligencias', 'jr_cadastros', 'jr_links', 'jr_peca_versoes', 'jr_pecas', 'jr_horas', 'jr_custodia', 'jr_despesas', 'jr_cobrancas', 'jr_contratos', 'jr_barreiras', 'jr_unidade_pessoas', 'jr_feriados', 'jr_ausencias', 'jr_equipes', 'jr_compromissos', 'jr_andamentos', 'jr_publicacoes', 'jr_partes', 'jr_processos', 'jr_unidades'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('jr_prazos', fn (Blueprint $t) => $t->dropColumn(['responsavel_id', 'conferido_por', 'conferido_em', 'comprovante', 'protocolo', 'cancelado_em', 'cancelado_por', 'motivo_cancelamento']));
        Schema::table('jr_advogados', fn (Blueprint $t) => $t->dropColumn('diario_ate'));
        Schema::table('jr_casos', fn (Blueprint $t) => $t->dropColumn(['titulo', 'area', 'etapa', 'etapa_em', 'unidade_id', 'sigiloso', 'valor_causa', 'risco', 'valor_risco']));
    }

    /** @param  array<string, Closure>  $colunas */
    private function colunas(string $tabela, array $colunas): void
    {
        foreach ($colunas as $c => $fn) {
            Schema::hasColumn($tabela, $c) || Schema::table($tabela, $fn);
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

    /** Dinheiro do cliente: lançamento não se edita nem se apaga; erro se corrige com outro lançamento. */
    private function soInclusao(string $tabela): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }
        foreach (['bu' => 'UPDATE', 'bd' => 'DELETE'] as $s => $op) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$tabela}_{$s}");
            DB::unprepared("CREATE TRIGGER {$tabela}_{$s} BEFORE {$op} ON {$tabela} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabela}: so inclusao'");
        }
    }
};
