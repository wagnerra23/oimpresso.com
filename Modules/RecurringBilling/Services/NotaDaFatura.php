<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Qual nota sai quando a fatura de uma assinatura é paga (US-RECURRINGBILLING-004).
 *
 * Resolvedor ÚNICO: a NF-e ao receber (Modules/NfeBrasil) e a NFS-e da fatura recorrente
 * (Modules/NFSe) perguntam aqui, para as duas nunca discordarem sobre a mesma fatura.
 *
 * Contrato (fixado pelo coordenador do lote, 2026-12-18):
 *   - `rb_subscriptions.metadata.nota` = {"tipo": "nfse"|"nfe"|"none", "servico": "17.14", "descricao": "... {mes} {ano} {cliente}"}
 *   - chave ausente ou `tipo` null → herda do plano (`rb_plans.fiscal_type` / `fiscal_servico` / `descricao_curta`);
 *   - campo a campo: o que a assinatura não diz (servico, descricao) vem do plano;
 *   - sem plano e sem `metadata.nota` → `none` (SEM nota). Fatura de valor negociado sem nota
 *     marcada não emite nada — antes saía NF-e 55 de produto como se fosse avulsa.
 *
 * Gravar e mostrar a chave pela tela é do `NotaDaAssinatura` (chip 3, PR #12785); esta classe só
 * RESOLVE na hora de emitir. Nomes separados de propósito: os dois PRs nasceram em paralelo.
 *
 * Nunca inventa código de serviço: `servico` null significa "use o padrão da configuração de
 * NFS-e da empresa, e se não houver, não emita". Tier 0 (ADR 0093): toda leitura recebe o
 * business_id explícito — roda em listener de fila, sem sessão.
 */
class NotaDaFatura
{
    public const TIPOS = ['nfse', 'nfe', 'none'];

    private const MESES = [
        1 => 'janeiro', 2 => 'fevereiro', 3 => 'março', 4 => 'abril', 5 => 'maio', 6 => 'junho',
        7 => 'julho', 8 => 'agosto', 9 => 'setembro', 10 => 'outubro', 11 => 'novembro', 12 => 'dezembro',
    ];

    /**
     * Nota da fatura pelo número do documento. Devolve null quando a fatura não existe na empresa
     * ou não tem assinatura (fatura avulsa): quem chama decide o que fazer com a avulsa.
     *
     * @return array{tipo: string, servico: ?string, descricao: ?string, origem: string, subscription_id: int, contact_id: ?int, cliente: ?string, origem_assinatura: ?string}|null
     */
    public function daFatura(int $businessId, string $numeroDocumento, ?CarbonInterface $referencia = null): ?array
    {
        $fatura = DB::table('rb_invoices')->where('business_id', $businessId)
            ->where('numero_documento', $numeroDocumento)->first(['subscription_id', 'vencimento']);
        if ($fatura === null || empty($fatura->subscription_id)) {
            return null;
        }
        $referencia ??= $fatura->vencimento ? \Illuminate\Support\Carbon::parse((string) $fatura->vencimento) : now();

        return $this->daAssinatura($businessId, (int) $fatura->subscription_id, $referencia);
    }

    /**
     * Nota da assinatura, com a descrição já renderizada para o mês de referência.
     *
     * @return array{tipo: string, servico: ?string, descricao: ?string, origem: string, subscription_id: int, contact_id: ?int, cliente: ?string, origem_assinatura: ?string}
     */
    public function daAssinatura(int $businessId, int $subscriptionId, CarbonInterface $referencia): array
    {
        $sub = DB::table('rb_subscriptions')->where('business_id', $businessId)->where('id', $subscriptionId)
            ->first(['id', 'plan_id', 'contact_id', 'metadata']);
        $vazio = [
            'tipo' => 'none', 'servico' => null, 'descricao' => null, 'origem' => 'nenhuma',
            'subscription_id' => $subscriptionId, 'contact_id' => null, 'cliente' => null, 'origem_assinatura' => null,
        ];
        if ($sub === null) {
            return $vazio;
        }

        $meta = json_decode((string) ($sub->metadata ?? '{}'), true) ?: [];
        $nota = is_array($meta['nota'] ?? null) ? $meta['nota'] : [];
        $plano = empty($sub->plan_id) ? null : DB::table('rb_plans')->where('business_id', $businessId)
            ->where('id', $sub->plan_id)->first(['name', 'fiscal_type', 'fiscal_servico', 'descricao_curta']);

        $tipoSub = $this->tipoValido($nota['tipo'] ?? null);
        $tipoPlano = $plano === null ? null : $this->tipoValido($plano->fiscal_type ?? null);
        $tipo = $tipoSub ?? $tipoPlano ?? 'none';
        $origem = $tipoSub !== null ? 'assinatura' : ($tipoPlano !== null ? 'plano' : 'nenhuma');

        $servico = $this->texto($nota['servico'] ?? null) ?? $this->texto($plano->fiscal_servico ?? null);
        $modelo = $this->texto($nota['descricao'] ?? null) ?? $this->texto($plano->descricao_curta ?? null);

        $cliente = empty($sub->contact_id) ? null : DB::table('contacts')->where('business_id', $businessId)
            ->where('id', $sub->contact_id)->value('name');

        return [
            'tipo' => $tipo,
            'servico' => $tipo === 'none' ? null : $servico,
            'descricao' => $modelo === null ? null : $this->renderizar($modelo, $referencia, (string) ($cliente ?? '')),
            'origem' => $origem,
            'subscription_id' => (int) $sub->id,
            'contact_id' => empty($sub->contact_id) ? null : (int) $sub->contact_id,
            'cliente' => $cliente === null ? null : (string) $cliente,
            'origem_assinatura' => isset($meta['origem']) ? (string) $meta['origem'] : null,
        ];
    }

    /** Troca {mes} (nome do mês, minúsculo), {ano} e {cliente} no texto da nota. */
    public function renderizar(string $modelo, CarbonInterface $referencia, string $cliente): string
    {
        return strtr($modelo, [
            '{mes}' => self::MESES[(int) $referencia->format('n')],
            '{ano}' => $referencia->format('Y'),
            '{cliente}' => $cliente,
        ]);
    }

    private function tipoValido(mixed $tipo): ?string
    {
        return is_string($tipo) && in_array($tipo, self::TIPOS, true) ? $tipo : null;
    }

    private function texto(mixed $v): ?string
    {
        return is_string($v) && trim($v) !== '' ? trim($v) : null;
    }
}
