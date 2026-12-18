<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * As mensalidades da empresa num retrato só de leitura: assinaturas ativas, faturas do mês, faturas
 * pagas sem NFS-e e assinaturas sem nota configurada. Quem está fora do RecurringBilling chega aqui
 * pelos contratos do núcleo ({@see Jana\MensalidadesAoLado} para a conversa da Jana,
 * {@see Motor\MensalidadePagaSemNotaSinal} para o motor da Forja), nunca por `DB::table('rb_*')`.
 *
 * "Sem NFS-e" = fatura paga sem a marca `nfse_despachada_em` no metadata (a marca que o despacho da
 * nota grava, ver EmitirNfseDaMensalidadeVivaFibro). Nota despachada que voltou com erro NÃO entra
 * aqui: ela já aparece pela NfeRejeitadaFonte do motor, que lê `nfse_emissoes`.
 * Nota que vale para a assinatura = a mesma regra do NotaDaAssinatura (#12785): a chave `nota` do
 * metadata (`{tipo: nfse|nfe|none, servico, descricao}`) e, sem ela, o `fiscal_type` do plano.
 * "Sem nota configurada" = nem a assinatura nem o plano dizem nada. `none` escolhido na assinatura
 * é decisão de não emitir: não conta como sem nota e não vira cartão.
 *
 * Tier 0 (ADR 0093): `business_id` explícito em toda consulta; roda no CLI, sem sessão.
 * Tabela ausente = retrato vazio, nunca exceção.
 */
class PainelDasMensalidades
{
    private const TIPOS_DE_NOTA = ['nfse', 'nfe', 'none'];

    private const ATIVAS = ['active', 'trialing', 'past_due'];

    /**
     * @return array{
     *     assinaturas_ativas: int,
     *     faturas: array{pagas: array{quantidade: int, valor: float}, em_aberto: array{quantidade: int, valor: float}, vencidas: array{quantidade: int, valor: float}},
     *     pagas_sem_nfse: list<array{fatura_id: int, numero: string, valor: float, pago_em: ?string, cliente: string}>,
     *     sem_nota_configurada: list<array{assinatura_id: int, cliente: string}>
     * }
     */
    public function retrato(int $businessId, CarbonImmutable $mes, CarbonImmutable $hoje): array
    {
        $vazio = ['quantidade' => 0, 'valor' => 0.0];
        $retrato = [
            'assinaturas_ativas' => 0,
            'faturas' => ['pagas' => $vazio, 'em_aberto' => $vazio, 'vencidas' => $vazio],
            'pagas_sem_nfse' => [],
            'sem_nota_configurada' => [],
        ];
        if ($businessId <= 0 || ! Schema::hasTable('rb_subscriptions') || ! Schema::hasTable('rb_invoices')) {
            return $retrato;
        }

        $assinaturas = DB::table('rb_subscriptions')->where('business_id', $businessId)
            ->whereIn('status', self::ATIVAS)->whereNull('deleted_at')
            ->orderBy('id')->get(['id', 'contact_id', 'plan_id', 'metadata']);
        $retrato['assinaturas_ativas'] = $assinaturas->count();
        $planos = $this->tiposDosPlanos($businessId, $assinaturas->pluck('plan_id')->all());
        $semNota = $assinaturas->filter(fn ($s) => $this->tipoDaNota($s, $planos) === null);

        $faturas = DB::table('rb_invoices')->where('business_id', $businessId)->whereNull('deleted_at')
            ->whereBetween('vencimento', [$mes->startOfMonth()->toDateString(), $mes->endOfMonth()->toDateString()])
            ->whereIn('status', ['open', 'paid', 'overdue'])
            ->get(['status', 'valor', 'vencimento']);
        $dia = $hoje->toDateString();
        foreach ($faturas as $f) {
            $grupo = match (true) {
                $f->status === 'paid' => 'pagas',
                $f->status === 'overdue' || (string) $f->vencimento < $dia => 'vencidas',
                default => 'em_aberto',
            };
            $retrato['faturas'][$grupo]['quantidade']++;
            $retrato['faturas'][$grupo]['valor'] = round($retrato['faturas'][$grupo]['valor'] + (float) $f->valor, 2);
        }

        $pagas = $this->pagasSemNfse($businessId, $hoje->subDays(60), $hoje);
        $nomes = $this->nomes($businessId, array_merge(array_column($pagas, 'contact_id'), $semNota->pluck('contact_id')->all()));
        foreach ($pagas as $p) {
            $retrato['pagas_sem_nfse'][] = [
                'fatura_id' => $p['fatura_id'], 'numero' => $p['numero'], 'valor' => $p['valor'],
                'pago_em' => $p['pago_em'], 'cliente' => $nomes[$p['contact_id']] ?? 'cliente sem cadastro',
            ];
        }
        foreach ($semNota as $s) {
            $retrato['sem_nota_configurada'][] = ['assinatura_id' => (int) $s->id, 'cliente' => $nomes[(int) $s->contact_id] ?? 'cliente sem cadastro'];
        }

        return $retrato;
    }

    /**
     * Faturas pagas entre `$desde` e `$ate` (pelo `pago_em`), de assinatura, sem a marca `nfse_despachada_em`.
     * Em ordem de id.
     *
     * @return list<array{fatura_id: int, subscription_id: int, contact_id: int, numero: string, valor: float, pago_em: ?string}>
     */
    public function pagasSemNfse(int $businessId, CarbonImmutable $desde, CarbonImmutable $ate): array
    {
        if ($businessId <= 0 || ! Schema::hasTable('rb_invoices')) {
            return [];
        }
        $linhas = DB::table('rb_invoices')->where('business_id', $businessId)->where('status', 'paid')
            ->whereNull('deleted_at')->whereNotNull('subscription_id')->whereNotNull('pago_em')
            ->whereBetween('pago_em', [$desde->toDateTimeString(), $ate->toDateTimeString()])
            ->orderBy('id')->get(['id', 'subscription_id', 'contact_id', 'numero_documento', 'valor', 'pago_em', 'metadata']);

        $saida = [];
        foreach ($linhas as $l) {
            if (! empty(self::meta($l->metadata)['nfse_despachada_em'])) {
                continue;
            }
            $saida[] = [
                'fatura_id' => (int) $l->id, 'subscription_id' => (int) $l->subscription_id, 'contact_id' => (int) $l->contact_id,
                'numero' => (string) $l->numero_documento, 'valor' => round((float) $l->valor, 2), 'pago_em' => (string) $l->pago_em,
            ];
        }

        return $saida;
    }

    /** Ids das assinaturas da empresa cuja nota que vale é NFS-e (da assinatura ou do plano). @return list<int> */
    public function assinaturasComNfse(int $businessId): array
    {
        if ($businessId <= 0 || ! Schema::hasTable('rb_subscriptions')) {
            return [];
        }
        $assinaturas = DB::table('rb_subscriptions')->where('business_id', $businessId)->whereNull('deleted_at')
            ->orderBy('id')->get(['id', 'plan_id', 'metadata']);
        $planos = $this->tiposDosPlanos($businessId, $assinaturas->pluck('plan_id')->all());

        return $assinaturas->filter(fn ($s) => $this->tipoDaNota($s, $planos) === 'nfse')
            ->map(fn ($s) => (int) $s->id)->values()->all();
    }

    /** Tipo da nota que vale: o da assinatura, senão o do plano; null = nenhum dos dois diz. */
    private function tipoDaNota(object $assinatura, array $planos): ?string
    {
        $propria = self::meta($assinatura->metadata)['nota'] ?? null;
        if (is_array($propria) && in_array($propria['tipo'] ?? null, self::TIPOS_DE_NOTA, true)) {
            return (string) $propria['tipo'];
        }
        $doPlano = $planos[(int) ($assinatura->plan_id ?? 0)] ?? null;

        return in_array($doPlano, ['nfse', 'nfe'], true) ? $doPlano : null;
    }

    /** @param  list<mixed>  $ids  @return array<int, string> */
    private function tiposDosPlanos(int $businessId, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === [] || ! Schema::hasTable('rb_plans') || ! Schema::hasColumn('rb_plans', 'fiscal_type')) {
            return [];
        }

        return DB::table('rb_plans')->where('business_id', $businessId)->whereIn('id', $ids)
            ->pluck('fiscal_type', 'id')->map(fn ($t) => (string) $t)->all();
    }

    /**
     * A fatura agora, para o motor medir: paga, e se a nota já foi despachada. Null = fatura de outra
     * empresa, apagada ou tabela ausente.
     *
     * @return array{status: string, nfse_despachada_em: ?string}|null
     */
    public function situacaoDaFatura(int $businessId, int $faturaId): ?array
    {
        if ($businessId <= 0 || $faturaId <= 0 || ! Schema::hasTable('rb_invoices')) {
            return null;
        }
        $f = DB::table('rb_invoices')->where('business_id', $businessId)->where('id', $faturaId)
            ->whereNull('deleted_at')->first(['status', 'metadata']);
        if ($f === null) {
            return null;
        }
        $marca = self::meta($f->metadata)['nfse_despachada_em'] ?? null;

        return ['status' => (string) $f->status, 'nfse_despachada_em' => $marca !== null ? (string) $marca : null];
    }

    /** @param  list<int>  $ids  @return array<int, string> */
    private function nomes(int $businessId, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === [] || ! Schema::hasTable('contacts')) {
            return [];
        }

        return DB::table('contacts')->where('business_id', $businessId)->whereIn('id', $ids)
            ->get(['id', 'name', 'supplier_business_name'])
            ->mapWithKeys(fn ($c) => [(int) $c->id => trim((string) ($c->name ?: $c->supplier_business_name))])
            ->all();
    }

    /** @return array<string, mixed> */
    private static function meta(mixed $json): array
    {
        if (is_array($json)) {
            return $json;
        }
        $m = json_decode((string) ($json ?? ''), true);

        return is_array($m) ? $m : [];
    }
}
