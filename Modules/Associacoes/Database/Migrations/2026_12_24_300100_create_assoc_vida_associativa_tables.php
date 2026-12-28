<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Vida associativa e dinheiro da associação: categorias, dependentes, exclusão com defesa, acordos,
 * votação, eventos, conselho fiscal, voluntários, frequência, doações e contribuição das filiadas.
 *
 * Só cria: nenhuma linha existente muda. As colunas novas em tabelas antigas são nulas. `assoc_trilha`
 * e `assoc_votos` só aceitam inclusão. `assoc_votos` não guarda quem votou nem a hora: o voto secreto
 * não se liga ao associado nem pela ordem de chegada (a chave é sorteada).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->criar('assoc_categorias', function (Blueprint $t) {
            $t->unsignedBigInteger('associacao_id');
            $t->string('nome', 80);
            $t->decimal('valor', 12, 2)->nullable()->comment('nulo = o valor da associação');
            $t->boolean('isenta')->default(false);
            $t->boolean('vota')->default(true);
            $t->boolean('ativa')->default(true);
            $t->timestamps();
            $t->unique(['business_id', 'associacao_id', 'nome'], 'assoc_cat_nome_uq');
            $t->foreign('associacao_id')->references('id')->on('assoc_associacoes');
        });
        $this->colunas('assoc_associadas', [
            'categoria_id' => fn (Blueprint $t) => $t->unsignedBigInteger('categoria_id')->nullable(),
            'desconto_pct' => fn (Blueprint $t) => $t->decimal('desconto_pct', 5, 2)->nullable()->comment('desconto social; 100 = isenta'),
            'desconto_ate' => fn (Blueprint $t) => $t->date('desconto_ate')->nullable(),
            'desconto_motivo' => fn (Blueprint $t) => $t->string('desconto_motivo', 160)->nullable(),
            'interesses' => fn (Blueprint $t) => $t->json('interesses')->nullable(),
        ]);
        $this->colunas('assoc_associacoes', [
            'mandato_ate' => fn (Blueprint $t) => $t->date('mandato_ate')->nullable()->comment('fim do mandato da diretoria'),
            'transparencia_codigo' => fn (Blueprint $t) => $t->string('transparencia_codigo', 16)->nullable()->unique('assoc_transp_uq'),
        ]);
        $this->colunas('assoc_assembleias', [
            'segunda_em' => fn (Blueprint $t) => $t->dateTime('segunda_em')->nullable()->comment('hora da segunda convocação'),
            'instalada_em' => fn (Blueprint $t) => $t->dateTime('instalada_em')->nullable(),
            'convocacao' => fn (Blueprint $t) => $t->unsignedTinyInteger('convocacao')->nullable()->comment('1 ou 2: em qual convocação instalou'),
            'aptos_congelados' => fn (Blueprint $t) => $t->unsignedInteger('aptos_congelados')->nullable()->comment('quantos podiam votar quando a assembleia aconteceu'),
            'online' => fn (Blueprint $t) => $t->boolean('online')->default(false),
        ]);
        $this->criar('assoc_trilha', function (Blueprint $t) {
            $t->unsignedBigInteger('associacao_id')->nullable();
            $t->string('sujeito', 40)->comment('associado|associacao|documento|acordo|...');
            $t->unsignedBigInteger('sujeito_id');
            $t->string('acao', 40);
            $t->json('antes')->nullable();
            $t->json('depois')->nullable();
            $t->unsignedInteger('user_id')->nullable()->comment('nulo = o sistema ou a própria pessoa pelo link');
            $t->timestamp('created_at')->useCurrent();
            $t->index(['business_id', 'sujeito', 'sujeito_id'], 'assoc_trilha_suj_idx');
            $t->index(['business_id', 'created_at'], 'assoc_trilha_quando_idx');
        });
        $this->criar('assoc_dependentes', function (Blueprint $t) {
            $t->unsignedBigInteger('associada_id');
            $t->string('nome', 120);
            $t->string('parentesco', 40);
            $t->date('nascimento')->nullable();
            $t->timestamp('encerrado_em')->nullable();
            $t->timestamps();
            $t->foreign('associada_id')->references('id')->on('assoc_associadas');
        });
        $this->criar('assoc_exclusoes', function (Blueprint $t) {
            $t->unsignedBigInteger('associada_id');
            $t->text('motivo')->comment('cifrado');
            $t->date('aberta_em');
            $t->date('defesa_ate');
            $t->text('defesa')->nullable()->comment('cifrada');
            $t->date('defesa_em')->nullable();
            $t->string('decisao', 12)->nullable()->comment('excluir|arquivar');
            $t->text('decisao_texto')->nullable()->comment('cifrada');
            $t->date('decidida_em')->nullable();
            $t->date('recurso_ate')->nullable();
            $t->text('recurso')->nullable()->comment('cifrado');
            $t->date('recurso_em')->nullable();
            $t->string('recurso_decisao', 12)->nullable()->comment('manter|reformar');
            $t->date('encerrada_em')->nullable();
            $t->unsignedInteger('created_by');
            $t->timestamps();
            $t->foreign('associada_id')->references('id')->on('assoc_associadas');
        });
        $this->criar('assoc_acordos', function (Blueprint $t) {
            $t->unsignedBigInteger('associada_id');
            $t->decimal('total', 12, 2);
            $t->unsignedTinyInteger('parcelas');
            $t->json('origens')->comment('ids dos títulos de mensalidade que entraram');
            $t->string('situacao', 10)->default('vigente')->comment('vigente|desfeito');
            $t->unsignedInteger('created_by');
            $t->timestamps();
            $t->foreign('associada_id')->references('id')->on('assoc_associadas');
        });
        $this->criar('assoc_votacoes', function (Blueprint $t) {
            $t->unsignedBigInteger('associacao_id');
            $t->unsignedBigInteger('assembleia_id')->nullable();
            $t->string('titulo', 191);
            $t->string('tipo', 10)->comment('item|eleicao');
            $t->json('opcoes')->comment('na eleição: chapas com nome e integrantes');
            $t->boolean('secreta')->default(false);
            $t->dateTime('abre_em');
            $t->dateTime('fecha_em');
            $t->timestamp('apurada_em')->nullable();
            $t->json('resultado')->nullable();
            $t->unsignedInteger('created_by');
            $t->timestamps();
            $t->foreign('associacao_id')->references('id')->on('assoc_associacoes');
        });
        $this->criar('assoc_votacao_eleitores', function (Blueprint $t) {
            $t->unsignedBigInteger('votacao_id');
            $t->unsignedBigInteger('associada_id');
            $t->char('token_hash', 64)->nullable()->unique();
            $t->boolean('votou')->default(false);
            $t->unique(['votacao_id', 'associada_id'], 'assoc_vel_uq');
            $t->foreign('votacao_id')->references('id')->on('assoc_votacoes');
            $t->foreign('associada_id')->references('id')->on('assoc_associadas');
        });
        if (! Schema::hasTable('assoc_votos')) {
            Schema::create('assoc_votos', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('votacao_id');
                $t->string('opcao', 20);
                $t->char('recibo', 12)->comment('código que o eleitor confere na apuração');
                $t->unsignedBigInteger('associada_id')->nullable()->comment('só no voto aberto; no secreto fica nulo');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('votacao_id')->references('id')->on('assoc_votacoes');
            });
        }
        $this->criar('assoc_eventos', function (Blueprint $t) {
            $t->unsignedBigInteger('associacao_id');
            $t->string('titulo', 160);
            $t->dateTime('inicio');
            $t->string('local', 191)->nullable();
            $t->unsignedInteger('vagas')->nullable()->comment('nulo = sem limite');
            $t->boolean('so_associados')->default(true);
            $t->string('codigo', 16)->unique()->comment('link de inscrição');
            $t->timestamp('cancelado_em')->nullable();
            $t->unsignedInteger('created_by');
            $t->timestamps();
            $t->foreign('associacao_id')->references('id')->on('assoc_associacoes');
        });
        $this->criar('assoc_evento_inscricoes', function (Blueprint $t) {
            $t->unsignedBigInteger('evento_id');
            $t->unsignedBigInteger('associada_id')->nullable();
            $t->string('nome', 120);
            $t->text('celular')->nullable()->comment('cifrado');
            $t->char('pessoa_hash', 64)->comment('uma inscrição por pessoa');
            $t->string('situacao', 10)->comment('inscrita|espera|cancelada|presente');
            $t->timestamps();
            $t->unique(['evento_id', 'pessoa_hash'], 'assoc_evi_uq');
            $t->foreign('evento_id')->references('id')->on('assoc_eventos');
        });
        $this->criar('assoc_pareceres', function (Blueprint $t) {
            $t->unsignedBigInteger('associacao_id');
            $t->date('de');
            $t->date('ate');
            $t->json('contas')->comment('entradas, saídas e saldo na hora do parecer');
            $t->string('conclusao', 12)->comment('aprovar|ressalvas|reprovar');
            $t->text('texto')->nullable();
            $t->unsignedTinyInteger('assinaturas_minimas')->default(3);
            $t->json('assinaturas')->comment('[{user_id, nome, quando}]');
            $t->timestamp('concluido_em')->nullable();
            $t->unsignedInteger('created_by');
            $t->timestamps();
            $t->foreign('associacao_id')->references('id')->on('assoc_associacoes');
        });
        $this->criar('assoc_voluntarios', function (Blueprint $t) {
            $t->unsignedBigInteger('associacao_id');
            $t->string('nome', 120);
            $t->string('atividade', 191);
            $t->char('token_hash', 64)->nullable()->unique()->comment('link do termo');
            $t->string('termo_versao', 20)->nullable();
            $t->timestamp('termo_aceito_em')->nullable();
            $t->date('saiu_em')->nullable();
            $t->unsignedInteger('created_by');
            $t->timestamps();
            $t->foreign('associacao_id')->references('id')->on('assoc_associacoes');
        });
        $this->criar('assoc_voluntario_horas', function (Blueprint $t) {
            $t->unsignedBigInteger('voluntario_id');
            $t->date('dia');
            $t->decimal('horas', 5, 2);
            $t->string('o_que', 191);
            $t->unsignedInteger('created_by');
            $t->timestamps();
            $t->unique(['voluntario_id', 'dia', 'o_que'], 'assoc_volh_uq');
            $t->foreign('voluntario_id')->references('id')->on('assoc_voluntarios');
        });
        $this->criar('assoc_certificados', function (Blueprint $t) {
            $t->unsignedBigInteger('voluntario_id');
            $t->string('codigo', 16)->unique();
            $t->date('de');
            $t->date('ate');
            $t->decimal('horas', 7, 2);
            $t->unsignedInteger('created_by');
            $t->timestamps();
            $t->foreign('voluntario_id')->references('id')->on('assoc_voluntarios');
        });
        $this->criar('assoc_doadores', function (Blueprint $t) {
            $t->unsignedBigInteger('associacao_id');
            $t->unsignedInteger('contact_id');
            $t->decimal('valor', 12, 2);
            $t->boolean('mensal')->default(false);
            $t->unsignedTinyInteger('dia')->nullable();
            $t->date('desde');
            $t->date('parou_em')->nullable();
            $t->unsignedInteger('created_by');
            $t->timestamps();
            $t->foreign('associacao_id')->references('id')->on('assoc_associacoes');
            $t->foreign('contact_id')->references('id')->on('contacts');
        });
        $this->criar('assoc_doacoes', function (Blueprint $t) {
            $t->unsignedBigInteger('doador_id');
            $t->char('competencia', 7)->comment('AAAA-MM');
            $t->date('prevista_para');
            $t->decimal('valor', 12, 2);
            $t->date('recebida_em')->nullable();
            $t->unsignedInteger('recibo')->nullable()->comment('número do recibo, em ordem, por associação');
            $t->unsignedBigInteger('associacao_id');
            $t->unsignedInteger('created_by');
            $t->timestamps();
            $t->unique(['associacao_id', 'recibo'], 'assoc_doac_recibo_uq');
            $t->index(['doador_id', 'competencia'], 'assoc_doac_comp_idx');
            $t->foreign('doador_id')->references('id')->on('assoc_doadores');
        });
        $this->criar('assoc_contribuicoes', function (Blueprint $t) {
            $t->unsignedBigInteger('associacao_id')->comment('a filiada que contribui');
            $t->char('competencia', 7);
            $t->unsignedInteger('associados')->nullable()->comment('base da conta, quando é por associado');
            $t->decimal('valor', 12, 2);
            $t->date('vence_em');
            $t->unsignedInteger('created_by');
            $t->timestamps();
            $t->unique(['business_id', 'associacao_id', 'competencia'], 'assoc_contrib_uq');
            $t->foreign('associacao_id')->references('id')->on('assoc_associacoes');
        });
        foreach (['assoc_trilha', 'assoc_votos'] as $tabela) {
            foreach (['UPDATE' => 'upd', 'DELETE' => 'del'] as $op => $s) {
                DB::unprepared("DROP TRIGGER IF EXISTS {$tabela}_{$s}");
                DB::unprepared("CREATE TRIGGER {$tabela}_{$s} BEFORE {$op} ON {$tabela} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabela}: so inclusao'");
            }
        }
    }

    public function down(): void
    {
        foreach (['assoc_contribuicoes', 'assoc_doacoes', 'assoc_doadores', 'assoc_certificados', 'assoc_voluntario_horas', 'assoc_voluntarios', 'assoc_pareceres', 'assoc_evento_inscricoes',
            'assoc_eventos', 'assoc_votos', 'assoc_votacao_eleitores', 'assoc_votacoes', 'assoc_acordos', 'assoc_exclusoes', 'assoc_dependentes', 'assoc_trilha', 'assoc_categorias'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('assoc_assembleias', fn (Blueprint $t) => $t->dropColumn(['segunda_em', 'instalada_em', 'convocacao', 'aptos_congelados', 'online']));
        Schema::table('assoc_associacoes', function (Blueprint $t) {
            $t->dropUnique('assoc_transp_uq');
            $t->dropColumn(['mandato_ate', 'transparencia_codigo']);
        });
        Schema::table('assoc_associadas', fn (Blueprint $t) => $t->dropColumn(['categoria_id', 'desconto_pct', 'desconto_ate', 'desconto_motivo', 'interesses']));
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

    /** @param  array<string, Closure>  $novas */
    private function colunas(string $tabela, array $novas): void
    {
        foreach ($novas as $nome => $criar) {
            if (! Schema::hasColumn($tabela, $nome)) {
                Schema::table($tabela, fn (Blueprint $t) => $criar($t));
            }
        }
    }
};
