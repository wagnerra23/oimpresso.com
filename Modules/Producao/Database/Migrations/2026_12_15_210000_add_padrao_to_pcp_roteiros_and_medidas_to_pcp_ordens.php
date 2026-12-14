<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Núcleo da gráfica na Venda V3, frente F2 (US-SELL-082): a venda aprovada vira uma OS por item.
 *
 * - `pcp_roteiros.padrao`: o roteiro que a OS usa quando o produto do item não tem roteiro ligado
 *   (`pcp_produto_roteiro`). Um por empresa: marcar um desmarca os outros na mesma transação
 *   (RoteirosController::padrao). Sem nenhum marcado, item sem roteiro segue sem OS (UC-PCROT-02).
 * - `pcp_ordens` ganha as medidas do item da venda (peças, altura, largura, área, tipo de impressão,
 *   local de aplicação e o funcionário indicado no item), copiadas de `sell_line_producao` quando a
 *   OS nasce. Cópia, como as programações: mudar o item depois não muda a OS já criada.
 *
 * Multi-tenant Tier 0 (ADR 0093): as duas tabelas já têm `business_id` com chave estrangeira.
 * Idempotente: cada coluna só entra se ainda não existe.
 */
return new class extends Migration
{
    /** Medidas copiadas do item da venda, na ordem em que entram depois de `quantidade`. */
    private const MEDIDAS = ['pecas', 'altura', 'largura', 'area', 'tipo_impressao', 'local_aplicacao', 'funcionario_id'];

    public function up(): void
    {
        if (Schema::hasTable('pcp_roteiros') && ! Schema::hasColumn('pcp_roteiros', 'padrao')) {
            Schema::table('pcp_roteiros', function (Blueprint $t) {
                $t->boolean('padrao')->default(false)->after('ativo');
                $t->index(['business_id', 'padrao'], 'pcp_roteiros_biz_padrao_idx');
            });
        }

        if (Schema::hasTable('pcp_ordens') && ! Schema::hasColumn('pcp_ordens', 'pecas')) {
            Schema::table('pcp_ordens', function (Blueprint $t) {
                $t->unsignedInteger('pecas')->nullable()->after('quantidade');
                $t->decimal('altura', 12, 4)->nullable()->after('pecas');
                $t->decimal('largura', 12, 4)->nullable()->after('altura');
                $t->decimal('area', 14, 4)->nullable()->after('largura');
                $t->string('tipo_impressao', 80)->nullable()->after('area');
                $t->string('local_aplicacao', 160)->nullable()->after('tipo_impressao');
                $t->unsignedInteger('funcionario_id')->nullable()->after('local_aplicacao');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('pcp_ordens') && Schema::hasColumn('pcp_ordens', 'pecas')) {
            Schema::table('pcp_ordens', fn (Blueprint $t) => $t->dropColumn(self::MEDIDAS));
        }

        if (Schema::hasTable('pcp_roteiros') && Schema::hasColumn('pcp_roteiros', 'padrao')) {
            Schema::table('pcp_roteiros', function (Blueprint $t) {
                $t->dropIndex('pcp_roteiros_biz_padrao_idx');
                $t->dropColumn('padrao');
            });
        }
    }
};
