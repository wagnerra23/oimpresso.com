<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Leitura e escrita pontual em rb_subscriptions / rb_plans / rb_invoices para módulos que
 * consomem a cobrança recorrente (hoje: a mensalidade VivaFibro em Modules/Associacoes).
 *
 * O RecurringBilling é o dono dessas tabelas (ADR 0485 D5): quem está fora dele pede aqui em
 * vez de abrir `DB::table('rb_*')`. Cada método é a MESMA consulta que vivia no consumidor,
 * transcrita sem mudar SQL, bindings nem a forma do resultado (stdClass cru, metadata como
 * string JSON, datas como string) — o teste RegistrosDaCobrancaRecorrenteEquivalenciaTest prova
 * por DB::pretend que o SQL é idêntico ao antigo. Por isso NÃO usa os Models (que somariam
 * escopo de soft delete, casts, observers e activity log e mudariam o que é lido e gravado).
 *
 * Tier 0 (ADR 0093): toda leitura recebe o business_id explícito. As quatro operações por id
 * puro (nomeDoPlano, definirProximoVencimento, gravarMetadataDaFatura) mantêm o SQL antigo, que
 * não filtrava empresa: o id sempre vem de uma linha já lida com business_id pelo chamador.
 */
class RegistrosDaCobrancaRecorrente
{
    /**
     * Assinatura da empresa pelo id, só com as colunas pedidas.
     *
     * @param  list<string>  $colunas
     */
    public function assinatura(int $businessId, int $id, array $colunas): ?object
    {
        return DB::table('rb_subscriptions')->where('business_id', $businessId)->where('id', $id)->first($colunas);
    }

    /**
     * Nome do plano pelo id. O id vem de uma assinatura já lida com business_id.
     */
    public function nomeDoPlano(mixed $planoId): mixed
    {
        return DB::table('rb_plans')->where('id', $planoId)->value('name');
    }

    /** Há fatura em aberto ou vencida (não apagada) da assinatura? */
    public function temFaturaEmAberto(int $businessId, int $assinaturaId): bool
    {
        return DB::table('rb_invoices')->where('business_id', $businessId)->where('subscription_id', $assinaturaId)
            ->whereIn('status', ['open', 'overdue'])->whereNull('deleted_at')->exists();
    }

    /** Próximo vencimento da assinatura recém-criada pelo AssinaturaService (id da própria empresa). */
    public function definirProximoVencimento(int $assinaturaId, string $data): int
    {
        return DB::table('rb_subscriptions')->where('id', $assinaturaId)->update(['next_due_date' => $data, 'updated_at' => now()]);
    }

    /**
     * Todas as assinaturas da empresa, só com as colunas pedidas.
     *
     * @param  list<string>  $colunas
     */
    public function assinaturasDaEmpresa(int $businessId, array $colunas): Collection
    {
        return DB::table('rb_subscriptions')->where('business_id', $businessId)->get($colunas);
    }

    /**
     * Faturas pagas das assinaturas cujo metadata é nulo ou NÃO contém o termo, em ordem de id.
     *
     * @param  list<int>  $assinaturaIds
     * @param  list<string>  $colunas
     */
    public function faturasPagasSemTermoNoMetadata(int $businessId, array $assinaturaIds, string $termo, array $colunas): Collection
    {
        return DB::table('rb_invoices')->where('business_id', $businessId)->where('status', 'paid')
            ->whereIn('subscription_id', $assinaturaIds)
            ->where(fn ($q) => $q->whereNull('metadata')->orWhere('metadata', 'not like', '%'.$termo.'%'))
            ->orderBy('id')->get($colunas);
    }

    /**
     * Faturas pagas das assinaturas cujo metadata contém o termo.
     *
     * @param  list<int>  $assinaturaIds
     * @param  list<string>  $colunas
     */
    public function faturasPagasComTermoNoMetadata(int $businessId, array $assinaturaIds, string $termo, array $colunas): Collection
    {
        return DB::table('rb_invoices')->where('business_id', $businessId)->where('status', 'paid')
            ->whereIn('subscription_id', $assinaturaIds)->where('metadata', 'like', '%'.$termo.'%')
            ->get($colunas);
    }

    /** Regrava o metadata (JSON já serializado) da fatura. O id vem de fatura já lida com business_id. */
    public function gravarMetadataDaFatura(int $faturaId, string|false $metadataJson): int
    {
        return DB::table('rb_invoices')->where('id', $faturaId)->update(['metadata' => $metadataJson, 'updated_at' => now()]);
    }

    /** Fatura da empresa pelo número do documento, travada (lockForUpdate) — chamar dentro de transação. */
    public function faturaPorNumeroComTrava(int $businessId, string $numeroDocumento): ?object
    {
        return DB::table('rb_invoices')->where('business_id', $businessId)
            ->where('numero_documento', $numeroDocumento)->lockForUpdate()->first();
    }

    /**
     * Faturas (não apagadas) das assinaturas: id da fatura → id da assinatura.
     *
     * @param  list<int>  $assinaturaIds
     * @return array<int, int|string>
     */
    public function assinaturaPorFatura(int $businessId, array $assinaturaIds): array
    {
        return DB::table('rb_invoices')->where('business_id', $businessId)
            ->whereIn('subscription_id', $assinaturaIds)->whereNull('deleted_at')
            ->pluck('subscription_id', 'id')->all();
    }

    /**
     * Ids das faturas (não apagadas) das assinaturas.
     *
     * @param  list<int>  $assinaturaIds
     */
    public function idsDasFaturas(int $businessId, array $assinaturaIds): Collection
    {
        return DB::table('rb_invoices')->where('business_id', $businessId)
            ->whereIn('subscription_id', $assinaturaIds)->whereNull('deleted_at')
            ->pluck('id');
    }

    /**
     * Assinaturas não canceladas e não apagadas dos contatos, em plano da empresa cujo slug começa
     * pelo prefixo. Linhas {id, contact_id}.
     *
     * @param  list<int>  $contactIds
     */
    public function assinaturasAtivasPorPrefixoDePlano(int $businessId, string $prefixoSlug, array $contactIds): Collection
    {
        return DB::table('rb_subscriptions as s')
            ->join('rb_plans as p', 'p.id', '=', 's.plan_id')
            ->where('s.business_id', $businessId)->where('p.business_id', $businessId)
            ->where('p.slug', 'like', $prefixoSlug.'%')
            ->whereIn('s.contact_id', $contactIds)
            ->whereNull('s.deleted_at')
            ->where('s.status', '!=', 'canceled')
            ->get(['s.id', 's.contact_id']);
    }
}
