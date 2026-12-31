<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lote recolhido, medicamento controlado, vacina e temperatura da geladeira (US-CLIN-011 a 013). O saldo
 * continua saindo de `clinica_material_movimentos`; `clinica_lancamentos` conta a história de cada movimento
 * de controlado e de vacina (para quem, por quê, qual documento). Nenhum dado existente muda: o material de
 * hoje fica com tipo "comum" e nenhum lote nasce bloqueado.
 *
 * Só inclusão no banco (trigger): todas as tabelas novas, menos `clinica_geladeiras`.
 */
return new class extends Migration
{
    private const SO_INCLUSAO = ['clinica_lancamentos', 'clinica_lancamento_confirmacoes', 'clinica_lote_eventos', 'clinica_lote_avisos', 'clinica_contagens', 'clinica_contagem_respostas', 'clinica_geladeira_leituras'];

    public function up(): void
    {
        $this->criar('clinica_geladeiras', function (Blueprint $t) {
            $t->string('nome', 80);
            $t->decimal('temp_min', 4, 1)->default(2);
            $t->decimal('temp_max', 4, 1)->default(8);
            $t->boolean('ativa')->default(true);
            $t->timestamps();
        });
        $this->colunas('clinica_materiais', [
            'tipo' => fn (Blueprint $t) => $t->string('tipo', 12)->default('comum')->comment('comum|controlado|vacina'),
            'lista' => fn (Blueprint $t) => $t->string('lista', 4)->nullable()->comment('lista do controlado, como na embalagem'),
        ]);
        $this->colunas('clinica_material_lotes', [
            'fabricante' => fn (Blueprint $t) => $t->string('fabricante', 80)->nullable(),
            'geladeira_id' => fn (Blueprint $t) => $t->unsignedBigInteger('geladeira_id')->nullable(),
            'recolhido_em' => fn (Blueprint $t) => $t->timestamp('recolhido_em')->nullable()->comment('bloqueado por recolhimento'),
            'isolado_em' => fn (Blueprint $t) => $t->timestamp('isolado_em')->nullable()->comment('bloqueado por temperatura fora da faixa'),
        ]);
        if (! Schema::hasIndex('clinica_material_lotes', 'clinica_mlote_gelad_idx')) {
            Schema::table('clinica_material_lotes', function (Blueprint $t) {
                $t->index('geladeira_id', 'clinica_mlote_gelad_idx');
                $t->foreign('geladeira_id', 'clinica_mlote_gelad_fk')->references('id')->on('clinica_geladeiras');
            });
        }
        $this->criar('clinica_lancamentos', function (Blueprint $t) {
            $t->unsignedBigInteger('lote_id');
            $t->unsignedBigInteger('movimento_id')->unique('clinica_lanc_mov_uq');
            $t->string('tipo', 10)->comment('entrada|uso|perda|diferenca|estorno');
            $t->decimal('quantidade', 12, 3)->comment('igual ao movimento: entrada positiva, saída negativa');
            $t->unsignedInteger('contact_id')->nullable()->comment('paciente, no uso');
            $t->text('dose')->nullable()->comment('cifrada');
            $t->text('motivo')->nullable()->comment('cifrado');
            $t->string('documento', 60)->nullable()->comment('nota de compra');
            $t->date('quando')->comment('dia da aplicação ou do lançamento');
            $t->date('proxima_em')->nullable();
            $t->unsignedInteger('user_id');
            $t->unsignedInteger('segunda_pessoa_id')->nullable();
            $t->unsignedBigInteger('estorno_de')->nullable()->unique('clinica_lanc_est_uq');
            $t->char('chave', 40)->nullable()->comment('o mesmo envio não grava duas vezes');
            $t->timestamp('created_at')->useCurrent();
            $t->unique(['business_id', 'chave'], 'clinica_lanc_chave_uq');
            $t->index(['lote_id', 'id'], 'clinica_lanc_lote_idx');
            $t->index(['business_id', 'contact_id'], 'clinica_lanc_biz_pac_idx');
            $t->foreign('lote_id')->references('id')->on('clinica_material_lotes');
            $t->foreign('movimento_id')->references('id')->on('clinica_material_movimentos');
            $t->foreign('contact_id')->references('id')->on('contacts');
            $t->foreign('estorno_de')->references('id')->on('clinica_lancamentos');
        });
        $this->criar('clinica_lancamento_confirmacoes', function (Blueprint $t) {
            $t->unsignedBigInteger('lancamento_id')->unique('clinica_lconf_uq');
            $t->unsignedInteger('user_id');
            $t->timestamp('created_at')->useCurrent();
            $t->foreign('lancamento_id')->references('id')->on('clinica_lancamentos');
        });
        $this->criar('clinica_lote_eventos', function (Blueprint $t) {
            $t->unsignedBigInteger('lote_id');
            $t->string('tipo', 24)->comment('recolhido|recolhimento_encerrado|isolado|temperatura_liberada');
            $t->string('motivo', 200);
            $t->decimal('saldo', 12, 3)->comment('quanto havia no lote na hora');
            $t->unsignedInteger('user_id');
            $t->timestamp('created_at')->useCurrent();
            $t->foreign('lote_id')->references('id')->on('clinica_material_lotes');
        });
        $this->criar('clinica_lote_avisos', function (Blueprint $t) {
            $t->unsignedBigInteger('lote_id');
            $t->unsignedInteger('contact_id');
            $t->unsignedInteger('user_id');
            $t->timestamp('created_at')->useCurrent();
            $t->unique(['business_id', 'lote_id', 'contact_id'], 'clinica_lavi_uq');
            $t->foreign('lote_id')->references('id')->on('clinica_material_lotes');
            $t->foreign('contact_id')->references('id')->on('contacts');
        });
        $this->criar('clinica_contagens', function (Blueprint $t) {
            $t->unsignedBigInteger('lote_id');
            $t->decimal('contado', 12, 3);
            $t->decimal('saldo', 12, 3)->comment('o que o livro dizia na hora');
            $t->decimal('diferenca', 12, 3)->comment('contado menos saldo; diferente de zero abre ocorrência');
            $t->unsignedBigInteger('ultimo_lancamento_id')->nullable()->comment('até onde o livro ia na hora da contagem');
            $t->unsignedInteger('user_id');
            $t->char('chave', 40)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->unique(['business_id', 'chave'], 'clinica_cont_chave_uq');
            $t->foreign('lote_id')->references('id')->on('clinica_material_lotes');
        });
        $this->criar('clinica_contagem_respostas', function (Blueprint $t) {
            $t->unsignedBigInteger('contagem_id')->unique('clinica_cresp_uq');
            $t->text('explicacao')->comment('cifrada');
            $t->unsignedBigInteger('lancamento_id')->nullable()->comment('o acerto do saldo, se houve');
            $t->unsignedInteger('user_id');
            $t->timestamp('created_at')->useCurrent();
            $t->foreign('contagem_id')->references('id')->on('clinica_contagens');
            $t->foreign('lancamento_id')->references('id')->on('clinica_lancamentos');
        });
        $this->criar('clinica_geladeira_leituras', function (Blueprint $t) {
            $t->unsignedBigInteger('geladeira_id');
            $t->date('dia');
            $t->decimal('minima', 4, 1);
            $t->decimal('maxima', 4, 1);
            $t->boolean('fora')->comment('fora da faixa da geladeira na hora da anotação');
            $t->unsignedInteger('user_id');
            $t->char('chave', 40)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->unique(['business_id', 'chave'], 'clinica_glei_chave_uq');
            $t->index(['geladeira_id', 'dia'], 'clinica_glei_gel_dia_idx');
            $t->foreign('geladeira_id')->references('id')->on('clinica_geladeiras');
        });

        foreach (self::SO_INCLUSAO as $tabela) {
            foreach (['UPDATE' => 'upd', 'DELETE' => 'del'] as $op => $s) {
                DB::unprepared("DROP TRIGGER IF EXISTS {$tabela}_{$s}");
                DB::unprepared("CREATE TRIGGER {$tabela}_{$s} BEFORE {$op} ON {$tabela} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabela}: so inclusao'");
            }
        }
    }

    /** Com lançamento gravado não há volta: o livro e as doses não podem sumir num rollback. */
    public function down(): void
    {
        foreach (['clinica_lancamentos', 'clinica_geladeira_leituras', 'clinica_lote_eventos', 'clinica_contagens'] as $t) {
            if (Schema::hasTable($t) && DB::table($t)->exists()) {
                throw new LogicException("{$t} tem registro: esta migration não volta.");
            }
        }
        foreach (['clinica_geladeira_leituras', 'clinica_contagem_respostas', 'clinica_contagens', 'clinica_lote_avisos', 'clinica_lote_eventos', 'clinica_lancamento_confirmacoes', 'clinica_lancamentos'] as $t) {
            Schema::dropIfExists($t);
        }
        if (Schema::hasIndex('clinica_material_lotes', 'clinica_mlote_gelad_idx')) {
            Schema::table('clinica_material_lotes', function (Blueprint $t) {
                $t->dropForeign('clinica_mlote_gelad_fk');
                $t->dropIndex('clinica_mlote_gelad_idx');
            });
        }
        foreach (['clinica_material_lotes' => ['fabricante', 'geladeira_id', 'recolhido_em', 'isolado_em'], 'clinica_materiais' => ['tipo', 'lista']] as $tabela => $colunas) {
            $ha = array_values(array_filter($colunas, fn (string $c) => Schema::hasColumn($tabela, $c)));
            if ($ha !== []) {
                Schema::table($tabela, fn (Blueprint $t) => $t->dropColumn($ha));
            }
        }
        Schema::dropIfExists('clinica_geladeiras');
    }

    /** @param  array<string, Closure>  $novas */
    private function colunas(string $tabela, array $novas): void
    {
        $faltam = array_filter($novas, fn (string $c) => ! Schema::hasColumn($tabela, $c), ARRAY_FILTER_USE_KEY);
        if ($faltam !== []) {
            Schema::table($tabela, function (Blueprint $t) use ($faltam) {
                foreach ($faltam as $criar) {
                    $criar($t);
                }
            });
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
