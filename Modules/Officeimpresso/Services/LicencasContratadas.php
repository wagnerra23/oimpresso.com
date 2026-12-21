<?php

declare(strict_types=1);

namespace Modules\Officeimpresso\Services;

use Illuminate\Support\Facades\DB;

/**
 * Quantas licenças (máquinas do Office Impresso) a empresa-cliente contratou.
 *
 * Decisão [W] 2026-12-21: o número mora na assinatura do RecurringBilling
 * (`rb_subscriptions.licencas_contratadas`), na empresa das mensalidades
 * (`officeimpresso.mensalidade_business_id`, 247). A assinatura aponta para um CONTATO dessa
 * empresa; a ligação com o `business` do cliente é o CNPJ, só dígitos — o mesmo vínculo do
 * SituacaoPagamento. O pacote do superadmin (`officeimpresso_limitemaquinas`) não é mais lido:
 * as assinaturas de lá deixaram de ser renovadas (4 de 82 ativas, medido no mesmo dia).
 *
 * Cross-tenant de propósito e por isso só devolve o número: nenhum valor, vencimento ou contato.
 *
 *  - assinatura = false : sem CNPJ, sem contato com o CNPJ ou sem assinatura viva
 *  - contratadas = null : há assinatura, mas ninguém informou o número
 *  - contratadas = N    : soma das assinaturas vivas que informaram (um cliente pode ter mais de uma)
 */
final class LicencasContratadas
{
    /** Assinatura que ainda cobra: as mesmas que a edição aceita (RecurringBillingController::update). */
    private const VIVAS = ['active', 'trialing', 'past_due', 'paused'];

    /** @return array{assinatura: bool, contratadas: int|null} */
    public function paraEmpresa(int $empresaId): array
    {
        $nada = ['assinatura' => false, 'contratadas' => null];
        $cobranca = (int) config('officeimpresso.mensalidade_business_id', 0);
        if ($cobranca <= 0) {
            return $nada;
        }

        $cnpj = self::digitos(DB::table('business')->where('id', $empresaId)->value('cnpj'));
        if ($cnpj === '') {
            return $nada;
        }

        // Tabelas sem escopo global aqui (query builder): o business_id é filtrado à mão.
        $contatos = DB::table('contacts')
            ->where('business_id', $cobranca)
            ->whereNull('deleted_at')
            ->whereNotNull('tax_number')
            ->where(DB::raw(self::sqlDigitos('tax_number')), $cnpj)
            ->pluck('id');
        if ($contatos->isEmpty()) {
            return $nada;
        }

        $licencas = DB::table('rb_subscriptions')
            ->where('business_id', $cobranca)
            ->whereIn('contact_id', $contatos)
            ->whereIn('status', self::VIVAS)
            ->whereNull('deleted_at')
            ->pluck('licencas_contratadas');
        if ($licencas->isEmpty()) {
            return $nada;
        }

        $informadas = $licencas->filter(fn ($n) => $n !== null);

        return [
            'assinatura'  => true,
            'contratadas' => $informadas->isEmpty() ? null : (int) $informadas->sum(),
        ];
    }

    private static function digitos(?string $v): string
    {
        return preg_replace('/\D+/', '', (string) $v) ?? '';
    }

    private static function sqlDigitos(string $coluna): string
    {
        return "REPLACE(REPLACE(REPLACE(REPLACE({$coluna}, '.', ''), '/', ''), '-', ''), ' ', '')";
    }
}
