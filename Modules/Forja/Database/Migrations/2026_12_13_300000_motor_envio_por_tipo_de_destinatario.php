<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Motor de decisão — rascunho para qualquer pessoa (US-FORJA-014, onda B parte 3).
 *
 * A chave da EMPRESA para mandar a mensagem que o dono aprovou passa a existir também por tipo de
 * destinatário, cada uma separada da chave do cliente (`envio_cliente`, ADR 0497):
 * - `envio_fornecedor`: contato de fornecedor da empresa;
 * - `envio_funcionario`: usuário do negócio;
 * - `envio_parceiro`: contato marcado como representante, ou contato livre (nunca cliente final).
 *
 * As três nascem DESLIGADAS, como a do cliente: o dono liga cada uma na tela. Desligada, aprovar o
 * cartão só registra a decisão e nada sai. Tier 0 (ADR 0093): a política já é por `business_id`.
 */
return new class extends Migration
{
    private const COLUNAS = ['envio_fornecedor', 'envio_funcionario', 'envio_parceiro'];

    public function up(): void
    {
        if (! Schema::hasTable('forja_motor_politicas')) {
            return;
        }
        Schema::table('forja_motor_politicas', function (Blueprint $t) {
            foreach (self::COLUNAS as $coluna) {
                if (! Schema::hasColumn('forja_motor_politicas', $coluna)) {
                    $t->boolean($coluna)->default(false);
                }
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('forja_motor_politicas')) {
            return;
        }
        $existentes = array_values(array_filter(self::COLUNAS, fn (string $c): bool => Schema::hasColumn('forja_motor_politicas', $c)));
        if ($existentes !== []) {
            Schema::table('forja_motor_politicas', function (Blueprint $t) use ($existentes) {
                $t->dropColumn($existentes);
            });
        }
    }
};
