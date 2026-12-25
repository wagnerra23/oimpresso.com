<?php

declare(strict_types=1);

namespace Modules\Financeiro\Listeners;

use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Models\ContaBancaria;
use Modules\Financeiro\Services\BaixaManual;
use Modules\Financeiro\Services\ContaAClassificar;
use Modules\Financeiro\Services\LancamentoDeTitulo;
use Modules\Financeiro\Services\Recursos\AlcadaDePagamento;
use Modules\Financeiro\Services\Recursos\DivisaoDoRecebimento;
use Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro;
use Modules\PaymentGateway\Events\CobrancaPaga;
use Modules\PaymentGateway\Models\Cobranca;

/**
 * Cobrança dividida paga (US-FIN-102): o cliente pagou tudo, mas a parte do parceiro não entrou na conta da empresa. Ela
 * vira despesa já paga, uma vez por cobrança, para o saldo bater com o banco.
 */
final class LancarParteDoParceiro
{
    public function handle(CobrancaPaga $e): void
    {
        $divisao = DivisaoDoRecebimento::meta($e->businessId)['split'][0] ?? null;
        // SUPERADMIN: aviso do banco, sem sessão; a empresa do aviso filtra.
        $cobranca = $divisao === null ? null : Cobranca::withoutGlobalScopes()->with('credential')->where('business_id', $e->businessId)->find($e->cobrancaId);
        $chave = "divisao:{$e->cobrancaId}";
        if ($cobranca === null || $cobranca->credential?->gateway_key !== 'asaas' || DB::table('fin_titulos')->where('business_id', $e->businessId)->where('origem_chave', $chave)->exists()) {
            return;
        }
        $parte = (int) round($e->valorPagoCentavos * $divisao['percentualValue'] / 100);
        $dono = (int) DB::table('business')->where('id', $e->businessId)->value('owner_id');
        $conta = ContaBancaria::withoutGlobalScopes()->where('business_id', $e->businessId)->whereNull('deleted_at')->where('account_id', $cobranca->credential->conta_bancaria_id)->value('id'); // SUPERADMIN: idem
        if ($parte < 1) {
            return;
        }
        $nome = (string) (app(RecursosDoFinanceiro::class)->opcoes($e->businessId, 'dividir_recebimento')['parceiro'] ?? 'Parceiro');
        AlcadaDePagamento::jaSaiu(fn () => DB::transaction(function () use ($e, $parte, $nome, $dono, $conta, $chave): void {
            $dia = $e->pagaEm->format('Y-m-d');
            $t = app(LancamentoDeTitulo::class)->criar(['business_id' => $e->businessId, 'tipo' => 'pagar', 'valor_total' => $parte / 100, 'cliente_descricao' => $nome, 'emissao' => $dia, 'vencimento' => $dia,
                'competencia_mes' => substr($dia, 0, 7), 'origem_chave' => $chave, 'observacoes' => 'Parte do parceiro, descontada pelo banco', 'created_by' => $dono,
                'plano_conta_id' => ContaAClassificar::garantir($e->businessId, '5.3.99.904', 'Repasse a parceiros', 'despesa', 'debito', '5.3')]);
            if ($conta !== null) { // sem conta ligada à credencial, fica em aberto para a pessoa baixar
                app(BaixaManual::class)->gravar($t, (int) $conta, null, 'transferencia', $dia, $dono, '', [], 'Descontada pelo banco na cobrança');
            }
        }));
    }
}
