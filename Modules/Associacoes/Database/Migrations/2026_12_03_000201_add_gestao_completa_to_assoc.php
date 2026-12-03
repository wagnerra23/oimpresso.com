<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gestão da associação completa (US-ASSOC-032 · ADR 0470). Só colunas novas, todas com padrão:
 *
 *  - `assoc_associacoes.mensalidade_conta_id`: a conta do Financeiro (`fin_contas_bancarias.id`, da
 *    MESMA empresa) que recebe a mensalidade. É a conta da baixa do "Marcar como pago". Vazia = a
 *    regra antiga (a primeira conta ativa da empresa). Sem FK: o Financeiro é outro módulo e a conta
 *    é conferida pelo `business_id` em toda leitura.
 *  - `assoc_associacoes.mensalidade_auto`: "Gerar para novas associadas". Ligado, a associada
 *    cadastrada já ganha a assinatura da mensalidade.
 *  - `assoc_assembleias.avisar_whatsapp`: a convocação prepara a mensagem de WhatsApp (o envio
 *    automático não existe: a tela só monta o texto e o link wa.me).
 *  - `assoc_assembleias.mostrar_no_portal`: a assembleia aparece no portal da associada. Padrão
 *    ligado, para as assembleias que já existiam continuarem aparecendo.
 *  Idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('assoc_associacoes')) {
            Schema::table('assoc_associacoes', function (Blueprint $t) {
                if (! Schema::hasColumn('assoc_associacoes', 'mensalidade_conta_id')) {
                    $t->unsignedBigInteger('mensalidade_conta_id')->nullable()->comment('fin_contas_bancarias.id da mesma empresa que recebe a mensalidade');
                }
                if (! Schema::hasColumn('assoc_associacoes', 'mensalidade_auto')) {
                    $t->boolean('mensalidade_auto')->default(false)->comment('gera a mensalidade ao cadastrar associada');
                }
            });
        }
        if (Schema::hasTable('assoc_assembleias')) {
            Schema::table('assoc_assembleias', function (Blueprint $t) {
                if (! Schema::hasColumn('assoc_assembleias', 'avisar_whatsapp')) {
                    $t->boolean('avisar_whatsapp')->default(false)->comment('prepara a mensagem de WhatsApp da convocação');
                }
                if (! Schema::hasColumn('assoc_assembleias', 'mostrar_no_portal')) {
                    $t->boolean('mostrar_no_portal')->default(true)->comment('aparece no portal da associada');
                }
            });
        }
    }

    public function down(): void
    {
        foreach ([['assoc_associacoes', 'mensalidade_conta_id'], ['assoc_associacoes', 'mensalidade_auto'], ['assoc_assembleias', 'avisar_whatsapp'], ['assoc_assembleias', 'mostrar_no_portal']] as [$tabela, $coluna]) {
            if (Schema::hasTable($tabela) && Schema::hasColumn($tabela, $coluna)) {
                Schema::table($tabela, fn (Blueprint $t) => $t->dropColumn($coluna));
            }
        }
    }
};
