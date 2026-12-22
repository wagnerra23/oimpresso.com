<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MDF-e e CT-e (US-FISCAL-029 · ADR 0444), fatia 1: lista e cadastro em rascunho.
 *
 * Nada aqui transmite. `numero`, `chave_44`, `protocolo` e `cstat` ficam vazios até a fatia
 * de emissão (sped-mdfe / sped-cte). Cada tabela tem `business_id` indexado e FK (ADR 0093).
 * O legado `ctes`/`componente_ctes`/`medida_ctes` (2020) não é reaproveitado (ADR 0444 §3).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('nfe_mdfes')) {
            Schema::create('nfe_mdfes', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('business_id')->index();
                $table->foreign('business_id')->references('id')->on('business');
                $table->string('serie', 3)->default('1');
                $table->unsignedInteger('numero')->nullable()->comment('Reservado na transmissão');
                $table->enum('status', ['rascunho', 'autorizado', 'encerrado', 'cancelado', 'rejeitado'])
                    ->default('rascunho');
                $table->char('uf_carregamento', 2);
                $table->string('municipio_carregamento', 100);
                $table->json('ufs_percurso')->nullable();
                $table->char('uf_descarregamento', 2);
                $table->string('placa', 7);
                $table->unsignedInteger('tara_kg');
                $table->string('condutor_nome', 60);
                $table->char('condutor_cpf', 11)->nullable();
                $table->decimal('peso_bruto_kg', 12, 3);
                $table->string('chave_44', 44)->nullable()->index();
                $table->string('protocolo', 20)->nullable();
                $table->string('cstat', 5)->nullable();
                $table->text('motivo')->nullable();
                $table->dateTime('emitido_em')->nullable();
                $table->dateTime('encerrado_em')->nullable();
                $table->unsignedInteger('created_by')->nullable();
                $table->timestamps();

                $table->index(['business_id', 'status'], 'nfe_mdfes_biz_status_idx');
                $table->unique(['business_id', 'serie', 'numero'], 'nfe_mdfes_biz_seq_unique');
            });
        }

        if (! Schema::hasTable('nfe_mdfe_notas')) {
            Schema::create('nfe_mdfe_notas', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('business_id')->index();
                $table->foreign('business_id')->references('id')->on('business');
                $table->foreignId('mdfe_id')->constrained('nfe_mdfes')->cascadeOnDelete();
                $table->foreignId('nfe_emissao_id')->constrained('nfe_emissoes');
                $table->timestamps();

                $table->unique(['mdfe_id', 'nfe_emissao_id'], 'nfe_mdfe_notas_mdfe_nfe_unique');
            });
        }

        if (! Schema::hasTable('nfe_ctes')) {
            Schema::create('nfe_ctes', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('business_id')->index();
                $table->foreign('business_id')->references('id')->on('business');
                $table->string('serie', 3)->default('1');
                $table->unsignedInteger('numero')->nullable()->comment('Reservado na transmissão');
                $table->enum('status', ['rascunho', 'autorizado', 'cancelado', 'rejeitado'])->default('rascunho');
                $table->enum('tomador', ['remetente', 'expedidor', 'recebedor', 'destinatario']);
                $table->unsignedInteger('remetente_contact_id');
                $table->unsignedInteger('destinatario_contact_id');
                $table->char('cfop', 4);
                $table->string('municipio_inicio', 100);
                $table->string('municipio_fim', 100);
                $table->string('produto_predominante', 120);
                $table->decimal('valor_carga', 15, 2);
                $table->char('chave_nfe_44', 44)->nullable();
                $table->string('chave_44', 44)->nullable()->index();
                $table->string('protocolo', 20)->nullable();
                $table->string('cstat', 5)->nullable();
                $table->text('motivo')->nullable();
                $table->dateTime('emitido_em')->nullable();
                $table->unsignedInteger('created_by')->nullable();
                $table->timestamps();

                $table->index(['business_id', 'status'], 'nfe_ctes_biz_status_idx');
                $table->unique(['business_id', 'serie', 'numero'], 'nfe_ctes_biz_seq_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('nfe_mdfe_notas');
        Schema::dropIfExists('nfe_mdfes');
        Schema::dropIfExists('nfe_ctes');
    }
};
