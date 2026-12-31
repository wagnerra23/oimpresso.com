<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\ComunicacaoVisual\Entities\Orcamento;

/**
 * Cliente devedor ou sem limite não abre pedido novo (US-COMVIS-055). Com a função ligada, o orçamento só vira OS se:
 *
 *  atraso   o cliente não tem venda vencida em aberto: data da venda + prazo dela; na venda com parcelas combinadas
 *           (`sell_parcelas`, como a venda da OS), só a parcela que já venceu e a entrada que ficou sem pagar
 *  limite   vendas em aberto + OS abertas ainda não faturadas + este orçamento cabem no limite do cadastro dele
 *
 * Sem limite no cadastro só vale o atraso. O cliente que aceita pelo link lê só "fale com a gráfica", nunca o que deve.
 * Só lê. Tier 0 (ADR 0093): filtra o `$businessId`.
 */
final class LimiteDoCliente
{
    public function __construct(private readonly RecursosDaGrafica $recursos) {}

    /** @return array{limite: float|null, devendo: float, vencido: float, em_producao: float} */
    public function situacao(int $businessId, int $contatoId, ?int $semOs = null): array
    {
        $pago = '(SELECT COALESCE(SUM(IF(p.is_return = 1, -1 * p.amount, p.amount)), 0) FROM transaction_payments p WHERE p.transaction_id = t.id)';
        // O plano de parcelas vale enquanto o total da venda é o do plano (`PlanoDeParcelasDaVenda`): entrada + parcelas = total.
        $doPlano = 'FROM sell_parcelas sp WHERE sp.transaction_id = t.id AND sp.business_id = t.business_id AND sp.total_da_venda = t.final_total';
        $semPlano = "IF(DATE(IF(t.pay_term_type = 'months', DATE_ADD(t.transaction_date, INTERVAL COALESCE(t.pay_term_number, 0) MONTH), DATE_ADD(t.transaction_date, INTERVAL COALESCE(t.pay_term_number, 0) DAY))) < ?, GREATEST(t.final_total - {$pago}, 0), 0)";
        // Com plano, o que já devia ter entrado é a entrada (do dia seguinte ao da venda em diante) mais as parcelas vencidas.
        $comPlano = "GREATEST(IF(DATE(t.transaction_date) < ?, t.final_total - (SELECT COALESCE(SUM(sp.valor), 0) {$doPlano}), 0) + (SELECT COALESCE(SUM(sp.valor), 0) {$doPlano} AND sp.vencimento < ?) - {$pago}, 0)";
        $hoje = now()->toDateString();
        $vendas = DB::table('transactions as t')->where('t.business_id', $businessId)->where('t.contact_id', $contatoId)->where('t.type', 'sell')->where('t.status', 'final')
            ->selectRaw("COALESCE(SUM(t.final_total - {$pago}), 0) as devendo")
            ->when(Schema::hasTable('sell_parcelas'),
                fn ($q) => $q->selectRaw("COALESCE(SUM(IF(EXISTS (SELECT 1 {$doPlano}), {$comPlano}, {$semPlano})), 0) as vencido", [$hoje, $hoje, $hoje]),
                fn ($q) => $q->selectRaw("COALESCE(SUM({$semPlano}), 0) as vencido", [$hoje]))->first();
        $producao = DB::table('comvis_os as o')->join('comvis_orcamentos as q', fn ($j) => $j->on('q.id', '=', 'o.orcamento_id')->on('q.business_id', '=', 'o.business_id'))
            ->where('o.business_id', $businessId)->where('q.contato_id', $contatoId)->whereNull('o.deleted_at')->whereNull('o.transaction_id')->where('o.status_etapa', '!=', 'cancelada')
            ->when($semOs !== null, fn ($q) => $q->where('o.id', '!=', $semOs))
            ->selectRaw('COALESCE(SUM(o.valor_total - (SELECT COALESCE(SUM(f.valor), 0) FROM comvis_faturas_parciais f WHERE f.os_id = o.id AND f.business_id = o.business_id)), 0) as v')->value('v');
        $limite = DB::table('contacts')->where('business_id', $businessId)->where('id', $contatoId)->value('credit_limit');

        return ['limite' => $limite === null ? null : (float) $limite, 'devendo' => round((float) $vendas->devendo, 2), 'vencido' => round((float) $vendas->vencido, 2), 'em_producao' => round((float) $producao, 2)];
    }

    /** @throws \DomainException cliente com atraso ou fora do limite */
    public function conferir(int $businessId, Orcamento $orc, ?int $userId): void
    {
        if ($orc->contato_id === null || ! $this->recursos->ligado($businessId, 'limite_cliente')) {
            return;
        }
        $s = $this->situacao($businessId, (int) $orc->contato_id, $orc->os_alterada_id === null ? null : (int) $orc->os_alterada_id);
        $brl = fn (float $v) => 'R$ '.number_format($v, 2, ',', '.');
        $motivo = match (true) {
            $s['vencido'] >= 0.005 => "Este cliente tem {$brl($s['vencido'])} vencidos. Receba ou renegocie antes de abrir o pedido.",
            $s['limite'] !== null && round($s['devendo'] + $s['em_producao'] + (float) $orc->total - $s['limite'], 2) > 0 => "Passa do limite deste cliente ({$brl($s['limite'])}): ele já tem {$brl($s['devendo'])} em aberto e {$brl($s['em_producao'])} em produção.",
            default => null,
        };
        if ($motivo !== null) {
            throw new \DomainException($userId === null ? 'Fale com a gráfica para seguir com este pedido.' : $motivo);
        }
    }
}
