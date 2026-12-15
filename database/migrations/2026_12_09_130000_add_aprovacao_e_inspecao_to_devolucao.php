<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Devolução V3.2 · onda 5 (2026-12-09): aprovação por valor (alçada) e inspeção no recebimento.
 *
 * Só colunas novas, todas vazias: nada do que já existe muda (empresa 4 intocada, sem backfill).
 *
 *   devolucao_ocorrencias ....... quem pediu a aprovação e quando; quem aprovou, quando e até que
 *                                 total (editar o rascunho para mais pede outra aprovação)
 *   devolucao_ocorrencia_itens .. o laudo da inspeção de cada item: condição, observação, quem e quando
 *   permissions ................. `sell_return.aprovar` (nova, sem vínculo: o administrador já aprova;
 *                                 a empresa dá a permissão a quem quiser pela tela de papéis)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('devolucao_ocorrencias')) {
            Schema::table('devolucao_ocorrencias', function (Blueprint $t) {
                if (! Schema::hasColumn('devolucao_ocorrencias', 'aprovacao_pedida_em')) {
                    $t->timestamp('aprovacao_pedida_em')->nullable();
                }
                if (! Schema::hasColumn('devolucao_ocorrencias', 'aprovacao_pedida_por')) {
                    $t->unsignedInteger('aprovacao_pedida_por')->nullable();
                }
                if (! Schema::hasColumn('devolucao_ocorrencias', 'aprovada_em')) {
                    $t->timestamp('aprovada_em')->nullable();
                }
                if (! Schema::hasColumn('devolucao_ocorrencias', 'aprovada_por')) {
                    $t->unsignedInteger('aprovada_por')->nullable();
                }
                if (! Schema::hasColumn('devolucao_ocorrencias', 'aprovada_total')) {
                    $t->decimal('aprovada_total', 22, 4)->nullable();
                }
            });
        }
        if (Schema::hasTable('devolucao_ocorrencia_itens')) {
            Schema::table('devolucao_ocorrencia_itens', function (Blueprint $t) {
                if (! Schema::hasColumn('devolucao_ocorrencia_itens', 'inspecao_condicao')) {
                    $t->string('inspecao_condicao', 20)->nullable();
                }
                if (! Schema::hasColumn('devolucao_ocorrencia_itens', 'inspecao_obs')) {
                    $t->string('inspecao_obs', 255)->nullable();
                }
                if (! Schema::hasColumn('devolucao_ocorrencia_itens', 'inspecionado_em')) {
                    $t->timestamp('inspecionado_em')->nullable();
                }
                if (! Schema::hasColumn('devolucao_ocorrencia_itens', 'inspecionado_por')) {
                    $t->unsignedInteger('inspecionado_por')->nullable();
                }
            });
        }
        if (Schema::hasTable('permissions')) {
            Permission::firstOrCreate(['name' => 'sell_return.aprovar', 'guard_name' => 'web']);
            $this->limparCacheDePermissoes();
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('devolucao_ocorrencias')) {
            Schema::table('devolucao_ocorrencias', function (Blueprint $t) {
                foreach (['aprovacao_pedida_em', 'aprovacao_pedida_por', 'aprovada_em', 'aprovada_por', 'aprovada_total'] as $c) {
                    if (Schema::hasColumn('devolucao_ocorrencias', $c)) {
                        $t->dropColumn($c);
                    }
                }
            });
        }
        if (Schema::hasTable('devolucao_ocorrencia_itens')) {
            Schema::table('devolucao_ocorrencia_itens', function (Blueprint $t) {
                foreach (['inspecao_condicao', 'inspecao_obs', 'inspecionado_em', 'inspecionado_por'] as $c) {
                    if (Schema::hasColumn('devolucao_ocorrencia_itens', $c)) {
                        $t->dropColumn($c);
                    }
                }
            });
        }
        if (Schema::hasTable('permissions')) {
            Permission::where('name', 'sell_return.aprovar')->where('guard_name', 'web')->delete();
            $this->limparCacheDePermissoes();
        }
    }

    private function limparCacheDePermissoes(): void
    {
        try {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        } catch (\Throwable $e) {
            // Tolerante a ambiente sem cache configurado.
        }
    }
};
