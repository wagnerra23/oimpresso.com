<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Estoque da assistência técnica (US-ESTOQUE-060 a 062): a peça com número guardada pela OS, o aparelho desmontado e a
 * peça que está com o técnico externo. Tudo vazio ou zero: registro antigo segue valendo como estava.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('assistencia_desmontagens')) {
            Schema::create('assistencia_desmontagens', function (Blueprint $t): void {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('variation_id');
                $t->unsignedInteger('location_id');
                $t->unsignedBigInteger('serie_id')->nullable();
                $t->string('numero', 120)->nullable();
                $t->string('motivo')->nullable();
                $t->string('status', 12)->default('espera'); // espera, feita, recusada, desfeita
                $t->decimal('custo', 22, 4)->nullable(); // o que o lote do aparelho custou, quando saiu
                $t->decimal('descarte_dito', 22, 4)->nullable();
                $t->decimal('descarte', 22, 4)->nullable();
                $t->unsignedInteger('saida_id')->nullable();
                $t->unsignedInteger('entrada_id')->nullable();
                $t->string('resposta')->nullable();
                $t->unsignedInteger('decidida_por')->nullable();
                $t->timestamp('decidida_em')->nullable();
                $t->unsignedInteger('desfeita_por')->nullable();
                $t->timestamp('desfeita_em')->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'status'], 'assist_desm_status');
                $t->index(['business_id', 'saida_id'], 'assist_desm_saida');
                $t->foreign('business_id', 'assist_desm_empresa_fk')->references('id')->on('business')->onDelete('cascade');
            });
        }
        if (! Schema::hasTable('assistencia_desmontagem_itens')) {
            Schema::create('assistencia_desmontagem_itens', function (Blueprint $t): void {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('desmontagem_id');
                $t->unsignedInteger('variation_id');
                $t->decimal('quantidade', 22, 4);
                $t->decimal('valor_dito', 22, 4)->nullable(); // vazio = divide o que sobrar do custo
                $t->decimal('valor', 22, 4)->nullable(); // o que entrou no estoque
                $t->timestamps();
                $t->index(['business_id', 'desmontagem_id'], 'assist_desm_item');
                $t->foreign('business_id', 'assist_desm_item_empresa_fk')->references('id')->on('business')->onDelete('cascade');
                $t->foreign('desmontagem_id', 'assist_desm_item_fk')->references('id')->on('assistencia_desmontagens')->onDelete('cascade');
            });
        }
        if (! Schema::hasTable('assistencia_tecnico_movimentos')) {
            Schema::create('assistencia_tecnico_movimentos', function (Blueprint $t): void {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('remessa_id'); // estoque_com_terceiros
                $t->string('tipo', 12); // aplicou, voltou, perdeu
                $t->decimal('quantidade', 22, 4);
                $t->decimal('valor', 22, 4)->nullable();
                $t->unsignedInteger('job_sheet_id')->nullable();
                $t->unsignedInteger('ajuste_id')->nullable();
                $t->string('motivo')->nullable();
                $t->timestamp('desfeito_em')->nullable();
                $t->unsignedInteger('desfeito_por')->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'remessa_id'], 'assist_tec_remessa');
                $t->index(['business_id', 'job_sheet_id'], 'assist_tec_os');
                $t->index(['business_id', 'ajuste_id'], 'assist_tec_ajuste');
                $t->foreign('business_id', 'assist_tec_empresa_fk')->references('id')->on('business')->onDelete('cascade');
            });
        }
        foreach ($this->colunas() as $tabela => $colunas) {
            foreach ($colunas as $coluna => $criar) {
                if (Schema::hasTable($tabela) && ! Schema::hasColumn($tabela, $coluna)) {
                    Schema::table($tabela, $criar);
                }
            }
        }
    }

    public function down(): void
    {
        foreach ($this->colunas() as $tabela => $colunas) {
            foreach (array_keys($colunas) as $coluna) {
                if (Schema::hasTable($tabela) && Schema::hasColumn($tabela, $coluna)) {
                    Schema::table($tabela, fn (Blueprint $t) => $t->dropColumn($coluna));
                }
            }
        }
        foreach (['assistencia_tecnico_movimentos', 'assistencia_desmontagem_itens', 'assistencia_desmontagens'] as $tabela) {
            Schema::dropIfExists($tabela);
        }
    }

    /**
     * Sem FK para a OS e a desmontagem, como as outras colunas de `estoque_series`: a tabela de lá pode ser de um módulo
     * desligado, e o código confere a empresa.
     *
     * @return array<string, array<string, callable(Blueprint): mixed>>
     */
    private function colunas(): array
    {
        return [
            'estoque_series' => [
                'job_sheet_id' => fn (Blueprint $t) => $t->unsignedInteger('job_sheet_id')->nullable()->index('estoque_series_os'),
                'os_em' => fn (Blueprint $t) => $t->timestamp('os_em')->nullable(),
                'desmontagem_id' => fn (Blueprint $t) => $t->unsignedBigInteger('desmontagem_id')->nullable(),
            ],
            // Em `voltou` fica tudo o que já não está fora; o que foi aplicado e perdido é parte dele.
            'estoque_com_terceiros' => [
                'tecnico' => fn (Blueprint $t) => $t->boolean('tecnico')->default(false),
                'aplicada' => fn (Blueprint $t) => $t->decimal('aplicada', 22, 4)->default(0),
                'perdida' => fn (Blueprint $t) => $t->decimal('perdida', 22, 4)->default(0),
                'explicacao' => fn (Blueprint $t) => $t->string('explicacao')->nullable(),
            ],
        ];
    }
};
