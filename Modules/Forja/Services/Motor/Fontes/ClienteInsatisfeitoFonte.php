<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Fontes;

use App\Services\Sells\PesquisaEntregaConfig;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\Coletores\NomesDosContatos;
use Modules\Forja\Services\Motor\ContextoDoCiclo;

/**
 * Vendas · atender o cliente que deu nota baixa na pesquisa depois da entrega (onda D).
 *
 * Fonte: a pesquisa de satisfação depois da entrega do núcleo (US-SELL-071,
 * `transaction_satisfaction_surveys` + `transactions`; tabelas do núcleo, lidas direto como as
 * outras fontes leem `transactions`). Nota respondida igual ou menor que a "nota baixa" da empresa
 * (`PesquisaEntregaConfig`, padrão 2 na escala de 1 a 5), respondida nos últimos `insatisfeito_dias`
 * dias. O módulo Voz do Cliente não entra: o que ele guarda é o relato de quem usa o sistema sobre
 * o próprio sistema, não a satisfação do cliente da empresa.
 *
 * Uma candidata por pesquisa; assunto `cliente:<id>` (o mesmo da cobrança e da reativação), para a
 * regra de conflito segurar `retomar_negocio` enquanto o cliente está insatisfeito. A rotina da
 * pesquisa já abre a tarefa do vendedor no CRM; o cartão é para o DONO saber e decidir. O cartão só
 * revisa: aprovar não manda nada ao cliente.
 *
 * R$ em jogo = ticket médio do cliente nos 12 meses até a resposta (uma compra que ele pode deixar de
 * fazer), a mesma conta da reativação. Sem cliente cadastrado, 0.
 * Rendeu (janela 30 dias) = o cliente comprou de novo; R$ recuperado = o que ele comprou.
 *
 * Tier 0: `business_id` do ciclo em toda consulta, inclusive no join com `transactions`.
 */
final class ClienteInsatisfeitoFonte implements FonteDeTarefas
{
    public const ACAO = 'atender_cliente_insatisfeito';

    public function __construct(private readonly NomesDosContatos $contatos) {}

    public function objetivo(): string
    {
        return 'vendas';
    }

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    public function janelaDias(): int
    {
        return 30;
    }

    public function candidatas(ContextoDoCiclo $ctx): array
    {
        if (! Schema::hasTable('transaction_satisfaction_surveys') || ! Schema::hasTable('transactions')) {
            return [];
        }
        $biz = $ctx->businessId;
        $notaBaixa = $this->notaBaixa($biz);
        $dias = max(1, (int) $ctx->cfg('insatisfeito_dias', 30));
        $hoje = $ctx->hoje->startOfDay();

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito abaixo (CLI, sem sessão)
        $linhas = DB::table('transaction_satisfaction_surveys as s')
            ->join('transactions as t', function ($j) use ($biz): void {
                $j->on('t.id', '=', 's.transaction_id')->where('t.business_id', '=', $biz);
            })
            ->where('s.business_id', $biz)
            ->whereNotNull('s.nota')
            ->where('s.nota', '<=', $notaBaixa)
            ->whereNotNull('s.respondido_em')
            ->whereDate('s.respondido_em', '>=', $hoje->subDays($dias)->toDateString())
            ->whereDate('s.respondido_em', '<=', $hoje->toDateString())
            ->orderBy('s.id')
            ->get(['s.id', 's.nota', 's.respondido_em', 's.entregue_em', 's.atendimento_schedule_id', 's.contact_id', 't.id as venda_id', 't.contact_id as venda_contato', 't.invoice_no', 't.final_total']);
        if ($linhas->isEmpty()) {
            return [];
        }

        $contatoDe = static fn (object $l): int => (int) ($l->contact_id ?? $l->venda_contato ?? 0);
        $nomes = $this->contatos->deIds($biz, array_map($contatoDe, $linhas->all()));

        $saida = [];
        foreach ($linhas as $l) {
            $cid = $contatoDe($l);
            $cliente = $nomes[$cid]['nome'] ?? '';
            $cliente = $cliente !== '' ? $cliente : 'cliente sem cadastro';
            $respondido = CarbonImmutable::parse((string) $l->respondido_em);
            $diasDesde = (int) $respondido->startOfDay()->diffInDays($hoje);
            [$ticket, $compras] = $cid > 0 && isset($nomes[$cid]) ? $this->ticketMedio($biz, $cid, $respondido) : [0.0, 0];
            $nota = (int) $l->nota;
            $numero = (string) ($l->invoice_no ?: '#'.(int) $l->venda_id);

            $c = new Candidata(
                objetivo: 'vendas',
                acaoTipo: self::ACAO,
                acaoChave: self::ACAO.':nota_'.$nota,
                chave: 'pesquisa:'.(int) $l->id,
                titulo: sprintf('Atender %s: nota %d de 5 na entrega do pedido %s', $cliente, $nota, $numero),
                rsEmJogo: $ticket,
                urgencia: max(0.8, round(match (true) {
                    $nota <= 1 => 2.0,
                    $nota === 2 => 1.6,
                    default     => 1.3,
                } - ($diasDesde > 7 ? 0.4 : 0.0), 2)),
                minutosDono: (int) $ctx->cfg('minutos_'.self::ACAO, 10),
                risco: (float) $ctx->cfg('risco_'.self::ACAO, 0.0),
                prazoCurto: $nota <= 1 && $diasDesde <= 1,
                explicacao: [
                    'origem'             => 'pesquisa_entrega',
                    'pesquisa_id'        => (int) $l->id,
                    'venda_id'           => (int) $l->venda_id,
                    'numero'             => $numero,
                    'nota'               => $nota,
                    'nota_baixa'         => $notaBaixa,
                    'respondido_em'      => $respondido->toDateString(),
                    'dias_desde'         => $diasDesde,
                    'entregue_em'        => $l->entregue_em !== null ? CarbonImmutable::parse((string) $l->entregue_em)->toDateString() : null,
                    'atendimento_no_crm' => $l->atendimento_schedule_id !== null,
                    'cliente'            => $cliente,
                    'cliente_id'         => $cid > 0 && isset($nomes[$cid]) ? $cid : null,
                    'ticket_medio'       => $ticket,
                    'compras_12m'        => $compras,
                    'regra'              => 'R$ = ticket médio do cliente nos 12 meses até a resposta (uma compra em risco)',
                ],
            );
            $c->assunto = $cid > 0 && isset($nomes[$cid]) ? 'cliente:'.$cid : 'pesquisa:'.(int) $l->id;
            $saida[] = $c;
        }

        return $saida;
    }

    public function medir(int $businessId, Tarefa $tarefa, CarbonImmutable $hoje): ?array
    {
        $cid = (int) ($tarefa->explicacao['cliente_id'] ?? 0);
        if ($businessId <= 0 || $cid <= 0 || ! Schema::hasTable('transactions')) {
            return null;
        }
        $inicio = CarbonImmutable::parse((string) $tarefa->ciclo_data)->startOfDay();
        $fim = $inicio->addDays($this->janelaDias() + 1);
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $novas = $this->vendasFinais($businessId)
            ->where('contact_id', $cid)
            ->where('transaction_date', '>=', $inicio->toDateTimeString())
            ->where('transaction_date', '<', $fim->toDateTimeString())
            ->orderBy('id')
            ->get(['id', 'final_total']);

        return [
            'sucesso'       => $novas->isNotEmpty(),
            'rs_recuperado' => round((float) $novas->sum(static fn (object $v): float => (float) $v->final_total), 2),
            'dados'         => ['vendas_novas' => array_map(static fn (object $v): int => (int) $v->id, $novas->all()), 'ticket_na_proposta' => (float) $tarefa->rs_em_jogo],
        ];
    }

    /** A "nota baixa" da empresa (configuração da pesquisa), ou o padrão quando não dá para ler. */
    private function notaBaixa(int $businessId): int
    {
        if (! Schema::hasTable('business') || ! Schema::hasColumn('business', 'common_settings')) {
            return PesquisaEntregaConfig::NOTA_BAIXA_PADRAO;
        }

        return app(PesquisaEntregaConfig::class)->de($businessId)['nota_baixa'];
    }

    /** @return array{0: float, 1: int} ticket médio e número de compras nos 12 meses até `$ate` */
    private function ticketMedio(int $businessId, int $contatoId, CarbonImmutable $ate): array
    {
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $vendas = $this->vendasFinais($businessId)
            ->where('contact_id', $contatoId)
            ->where('transaction_date', '>=', $ate->subMonths(12)->startOfDay()->toDateTimeString())
            ->where('transaction_date', '<=', $ate->endOfDay()->toDateTimeString())
            ->get(['final_total']);
        $n = $vendas->count();

        return [$n > 0 ? round((float) $vendas->sum(static fn (object $v): float => (float) $v->final_total) / $n, 2) : 0.0, $n];
    }

    /** Vendas finalizadas e não canceladas da empresa. */
    private function vendasFinais(int $businessId): Builder
    {
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $q = DB::table('transactions')
            ->where('business_id', $businessId)
            ->where('type', 'sell')
            ->where('status', 'final');
        if (Schema::hasColumn('transactions', 'cancelled_at')) {
            $q->whereNull('cancelled_at');
        }

        return $q;
    }
}
