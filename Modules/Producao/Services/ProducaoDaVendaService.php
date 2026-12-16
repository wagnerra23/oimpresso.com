<?php

declare(strict_types=1);

namespace Modules\Producao\Services;

use App\Contracts\Producao\ProducaoDaVenda;
use App\Domain\Fsm\Exceptions\UnauthorizedActionException;
use Illuminate\Support\Facades\DB;
use Modules\Producao\Entities\AprovacaoArte;
use Modules\Producao\Entities\Ordem;

/**
 * O painel da produção na gaveta da venda (US-SELL-083 · UC-SH-01..04), implementação de
 * `App\Contracts\Producao\ProducaoDaVenda`. Só leitura, e só o que a Produção já tem:
 *  - as OS da venda e a contagem de prontas vêm do `OsDaVenda` (`daVenda`, `placar`);
 *  - "Entregue travado" é a própria guarda `OsDaVenda::guardar`, chamada com a etapa `entregue`
 *    do processo da venda: se ela recusaria a mudança, o painel diz que está travado e por quê;
 *  - a prova é o pedido mais recente de `pcp_aprovacoes_arte` (a mesma regra do `ArteDasOrdens`);
 *  - o material é a soma de `pcp_consumos` da OS por material (o que o `ConsumoMaterialService`
 *    baixou), sem custo: a gaveta mostra quantidade, não dinheiro.
 *
 * Gerar o link da prova não passa por aqui: a tela chama o `AprovacaoArteController` da Produção.
 * Este serviço só diz qual das ações vale e, no primeiro pedido, qual é a etapa de aprovação
 * pendente (a que o roteiro nomeia "Aprovação ...").
 *
 * Tier 0 (ADR 0093): toda consulta filtra o `$businessId` de quem chama; OS de outra empresa com
 * o mesmo `transaction_id` nunca entra.
 */
final class ProducaoDaVendaService implements ProducaoDaVenda
{
    public function __construct(private readonly OsDaVenda $osDaVenda) {}

    public function ordens(int $businessId, int $transactionId): array
    {
        if ($businessId <= 0 || $transactionId <= 0) {
            return [];
        }

        return DB::table('pcp_ordens')->where('business_id', $businessId)->where('transaction_id', $transactionId)
            ->orderBy('id')->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all();
    }

    public function placar(int $businessId, int $transactionId): array
    {
        if ($businessId <= 0 || $transactionId <= 0) {
            return ['total' => 0, 'prontas' => 0];
        }

        return $this->osDaVenda->placar($businessId, $transactionId);
    }

    public function painel(int $businessId, int $transactionId): array
    {
        $vazio = ['disponivel' => true, 'ordens' => [], 'entregue' => ['bloqueado' => false, 'total' => 0, 'prontas' => 0, 'motivo' => null]];
        if ($businessId <= 0 || $transactionId <= 0) {
            return $vazio;
        }

        $ordens = $this->osDaVenda->daVenda($businessId, $transactionId);
        if ($ordens->isEmpty()) {
            return $vazio;
        }
        $ids = $ordens->map(static fn (Ordem $o): int => (int) $o->id)->values()->all();

        $produtos = DB::table('products')->where('business_id', $businessId)
            ->whereIn('id', $ordens->map(static fn (Ordem $o): int => (int) $o->product_id)->unique()->values()->all())
            ->pluck('name', 'id');
        $etapas = DB::table('pcp_programacoes')->where('business_id', $businessId)->where('os_tipo', Ordem::OS_TIPO)->whereIn('os_id', $ids)
            ->orderBy('bloco')->orderBy('trilha')->orderBy('ordem')->orderBy('id')
            ->get(['id', 'os_id', 'nome', 'status'])->groupBy('os_id');
        $provas = DB::table('pcp_aprovacoes_arte')->where('business_id', $businessId)->whereIn('ordem_id', $ids)
            ->orderByDesc('id')->get(['ordem_id', 'versao', 'decisao', 'comentario', 'expira_em'])->unique('ordem_id')->keyBy('ordem_id');
        $materiais = $this->materiais($businessId, $ids);

        $saida = [];
        foreach ($ordens as $o) {
            $id = (int) $o->id;
            $daOs = $etapas->get($id, collect());
            $vivas = $daOs->reject(static fn ($e): bool => $e->status === 'cancelada');
            $atual = $vivas->first(static fn ($e): bool => $e->status === 'iniciada') ?? $vivas->first(static fn ($e): bool => $e->status === 'pendente');
            $situacao = $o->currentStage?->key;

            $saida[] = [
                'id' => $id,
                'numero' => 'OP '.$id,
                'produto' => isset($produtos[(int) $o->product_id]) ? (string) $produtos[(int) $o->product_id] : null,
                'quantidade' => (string) $o->quantidade,
                'situacao' => $situacao,
                'situacao_nome' => $o->currentStage?->name,
                'etapa_atual' => $atual !== null ? (string) $atual->nome : null,
                'etapas_total' => $vivas->count(),
                'etapas_feitas' => $vivas->where('status', 'concluida')->count(),
                'prazo' => $o->getAttribute('prazo_prometido') !== null ? substr((string) $o->getAttribute('prazo_prometido'), 0, 10) : null,
                'arte' => $this->arte($provas->get($id), $vivas->values()->all(), $situacao),
                'material' => $materiais[$id] ?? [],
            ];
        }

        return ['disponivel' => true, 'ordens' => $saida, 'entregue' => $this->entregue($businessId, $transactionId)];
    }

    /**
     * Estado da prova e a ação que o botão faz (ver `ProducaoDaVenda::ACOES_DA_PROVA`).
     *
     * @param  list<object>  $etapas  etapas vivas da OS, na ordem do roteiro
     * @return array{estado: string, versao: ?int, expira_em: ?string, comentario: ?string, acao: ?string, programacao_id: ?int}
     */
    private function arte(?object $prova, array $etapas, ?string $situacao): array
    {
        $encerrada = in_array($situacao, ['concluida', 'cancelada'], true);
        if ($prova === null) {
            // Primeiro link: precisa da etapa de aprovação pendente; sem ela o roteiro não pede prova.
            $aprovacao = null;
            foreach ($etapas as $e) {
                if ($e->status === 'pendente' && str_starts_with(mb_strtolower(trim((string) $e->nome)), 'aprova')) {
                    $aprovacao = (int) $e->id;
                    break;
                }
            }

            return ['estado' => 'sem_prova', 'versao' => null, 'expira_em' => null, 'comentario' => null,
                'acao' => ! $encerrada && $aprovacao !== null ? 'solicitar' : null, 'programacao_id' => $encerrada ? null : $aprovacao];
        }

        $expira = $prova->expira_em !== null ? (string) $prova->expira_em : null;
        $estado = match ($prova->decisao) {
            AprovacaoArte::APROVADA => 'aprovada',
            AprovacaoArte::RECUSADA => 'ajuste',
            default => $expira !== null && strtotime($expira) < now()->getTimestamp() ? 'vencida' : 'aguardando',
        };
        $acao = match (true) {
            $encerrada, $estado === 'aprovada' => null,
            $estado === 'ajuste' => 'nova_prova',
            default => 'reenviar',
        };

        return ['estado' => $estado, 'versao' => (int) $prova->versao, 'expira_em' => $expira !== null ? substr($expira, 0, 16) : null,
            'comentario' => $estado === 'ajuste' ? ($prova->comentario !== null ? (string) $prova->comentario : null) : null,
            'acao' => $acao, 'programacao_id' => null];
    }

    /**
     * Material baixado em cada OS, somado por material, na ordem em que foi baixado pela primeira vez.
     *
     * @param  list<int>  $ids
     * @return array<int, list<array{variation_id: int, nome: string, unidade: ?string, quantidade: string}>>
     */
    private function materiais(int $businessId, array $ids): array
    {
        $linhas = DB::table('pcp_consumos as c')
            ->join('variations as v', 'v.id', '=', 'c.variation_id')
            ->join('products as p', fn ($j) => $j->on('p.id', '=', 'v.product_id')->where('p.business_id', $businessId))
            ->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
            ->where('c.business_id', $businessId)->whereIn('c.ordem_id', $ids)
            ->groupBy('c.ordem_id', 'c.variation_id', 'p.name', 'v.name', 'u.short_name')
            ->orderBy('c.ordem_id')->orderByRaw('MIN(c.id)')
            ->get(['c.ordem_id', 'c.variation_id', 'p.name as produto', 'v.name as variacao', 'u.short_name as unidade', DB::raw('SUM(c.quantidade) as total')]);

        $saida = [];
        foreach ($linhas as $l) {
            $variacao = trim((string) $l->variacao);
            $saida[(int) $l->ordem_id][] = [
                'variation_id' => (int) $l->variation_id,
                'nome' => (string) $l->produto.($variacao !== '' && $variacao !== 'DUMMY' ? ' · '.$variacao : ''),
                'unidade' => $l->unidade !== null ? (string) $l->unidade : null,
                'quantidade' => self::quantidade((string) $l->total),
            ];
        }

        return $saida;
    }

    /**
     * "Entregue" travado? A guarda é a do `OsDaVenda`, chamada com a etapa `entregue` do processo
     * em que a venda está: processo legado ou sem essa etapa, a guarda deixa passar.
     *
     * @return array{bloqueado: bool, total: int, prontas: int, motivo: ?string}
     */
    private function entregue(int $businessId, int $transactionId): array
    {
        ['total' => $total, 'prontas' => $prontas] = $this->osDaVenda->placar($businessId, $transactionId);

        $etapaEntregue = DB::table('transactions as t')
            ->join('sale_process_stages as atual', 'atual.id', '=', 't.current_stage_id')
            ->join('sale_process_stages as e', fn ($j) => $j->on('e.process_id', '=', 'atual.process_id')->where('e.key', OsDaVenda::ETAPA_ENTREGUE))
            ->where('t.business_id', $businessId)->where('t.id', $transactionId)
            ->value('e.id');

        $motivo = null;
        if ($etapaEntregue !== null) {
            try {
                $this->osDaVenda->guardar($businessId, $transactionId, (int) $etapaEntregue);
            } catch (UnauthorizedActionException $e) {
                $motivo = $e->getMessage();
            }
        }

        return ['bloqueado' => $motivo !== null, 'total' => $total, 'prontas' => $prontas, 'motivo' => $motivo];
    }

    /** "12.5000" → "12,5"; sem casas à toa. */
    private static function quantidade(string $valor): string
    {
        $n = str_contains($valor, '.') ? rtrim(rtrim($valor, '0'), '.') : $valor;

        return str_replace('.', ',', $n === '' || $n === '-' ? '0' : $n);
    }
}
