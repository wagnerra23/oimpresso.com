<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use App\Contracts\Producao\CustoRealDaOs;
use App\Domain\Fsm\Modelos\CatalogoModelos;
use App\Transaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * US-FIN-111 · a empresa tem os dados que a DRE do ramo dela precisa? SÓ LEITURA.
 *
 * `ConferenciaDaDre` diz se o que foi lançado chegou à DRE. Esta diz o que nem foi lançado: venda sem custo, OS
 * concluída sem venda, mês sem folha ou sem imposto. Sem isso a DRE fecha a conta e mesmo assim mostra lucro que não há.
 *
 * O que cada ramo precisa sai da atividade escolhida em Fluxos e regras (`CatalogoModelos::ATIVIDADES`). Sem atividade
 * escolhida, mede tudo. Só conta registros, nunca valor, e não diz que falta o que não conseguiu medir.
 *
 * Tier 0 (ADR 0093): toda consulta filtra por `business_id`, recebido por parâmetro.
 */
final class DadosParaAnalisarDre
{
    public const PRONTO = 'pronto';

    public const PARCIAL = 'parcial';

    public const FALTA = 'falta';

    /** Não houve no mês o que medir, ou o módulo não está instalado. */
    public const SEM_DADO = 'sem_dado';

    /** Status da tabela `transactions` (core), não do título. */
    private const VENDA_FINAL = 'final';

    /** @var array<string, array{0: string, 1: string}> item => [o que é, o que fazer quando falta] */
    public const ITENS = [
        'atividade' => ['Atividade da empresa', 'Escolher a atividade em Fluxos e regras.'],
        'custo_da_venda' => ['Itens vendidos com custo', 'Lançar a compra (ou o estoque inicial) com o custo do produto.'],
        'os_vira_venda' => ['OS concluídas que viraram venda', 'Fechar a OS gerando a venda.'],
        'custo_da_os' => ['OS de produção prontas com custo', 'Apontar material e horas, com custo-hora no posto.'],
        'produto_e_servico' => ['Receita de produto separada da de serviço', 'Usar a conta de receita de serviços nos serviços.'],
        'folha' => ['Salários do mês', 'Lançar a folha ou a despesa numa conta de salários.'],
        'impostos' => ['Impostos sobre a venda', 'Lançar os impostos do mês e classificar numa conta de deduções.'],
    ];

    /** Todo ramo precisa destes. */
    private const COMUNS = ['atividade', 'custo_da_venda', 'folha', 'impostos'];

    /** @var array<string, list<string>> atividade => o que ela precisa além dos comuns (ADR 0490: R9, R10, R12) */
    private const DO_RAMO = [
        'cv' => ['os_vira_venda', 'custo_da_os', 'produto_e_servico'],
        'rapida' => ['custo_da_os'],
        'offset' => ['custo_da_os'],
        'brindes' => ['custo_da_os'],
        'textil' => ['custo_da_os'],
        'instal' => ['os_vira_venda', 'custo_da_os', 'produto_e_servico'],
        'oficina' => ['os_vira_venda', 'produto_e_servico'],
        'roupa' => [],
    ];

    private const NOME_FOLHA = '/sal[aá]rio|folha|pr[oó][- ]?labore|ordenado/iu';

    /** DAS só em maiúsculas: "Despesas das lojas" não é imposto. */
    private const NOME_IMPOSTO = '/\b(icms|iss|issqn|pis|cofins|ipi|(?-i:DAS)|simples|impostos?|tributos?)\b/iu';

    public function __construct(private readonly DreService $dre) {}

    /** @return list<string> */
    public static function itensDe(?string $atividade): array
    {
        $doRamo = $atividade === null ? array_keys(self::ITENS) : [...self::COMUNS, ...(self::DO_RAMO[$atividade] ?? [])];

        // Na ordem do quadro.
        return array_values(array_intersect(array_keys(self::ITENS), $doRamo));
    }

    /**
     * @return array{mes: string, atividade: string|null, itens: array<string, array{situacao: string, tem: int|null, de: int|null}>}
     */
    public function medir(int $businessId, string $mes): array
    {
        if ($businessId <= 0) {
            throw new \InvalidArgumentException('A empresa é obrigatória.');
        }
        $de = Carbon::createFromFormat('!Y-m', $mes) ?: throw new \InvalidArgumentException("Mês inválido: {$mes}");
        $periodo = [$de->toDateTimeString(), $de->copy()->addMonthNoOverflow()->toDateTimeString()];

        $atividade = $this->atividade($businessId);
        $contas = $this->contasNoResultado($businessId, $mes);
        $itens = [];
        foreach (self::itensDe($atividade) as $item) {
            $itens[$item] = match ($item) {
                'atividade' => $this->simNao($atividade !== null),
                'custo_da_venda' => $this->parte(...$this->custoDaVenda($businessId, $periodo)),
                'os_vira_venda' => $this->parte(...$this->osViraVenda($businessId, $periodo)),
                'custo_da_os' => $this->parte(...$this->custoDaOs($businessId, $periodo)),
                'produto_e_servico' => $this->receitas($contas),
                'folha' => $this->simNao($this->tem($contas, ['custos', 'despesas'], self::NOME_FOLHA, 'folha')),
                'impostos' => $this->simNao($this->tem($contas, ['deducoes', 'despesas'], self::NOME_IMPOSTO)),
                default => throw new \LogicException("Item sem medição: {$item}"),
            };
        }

        return ['mes' => $mes, 'atividade' => $atividade, 'itens' => $itens];
    }

    private function atividade(int $biz): ?string
    {
        if (! Schema::hasTable('fsm_modelos_empresa')) {
            return null;
        }
        $a = DB::table('fsm_modelos_empresa')->where('business_id', $biz)->value('atividade');

        return is_string($a) && isset(CatalogoModelos::ATIVIDADES[$a]) ? $a : null;
    }

    /**
     * Item vendido que controla estoque e tem custo de compra em toda a quantidade. O kit fica de fora: quem baixa
     * estoque e tem custo são as peças dele, que são linhas próprias.
     *
     * @param  array{0: string, 1: string}  $periodo
     * @return array{0: int, 1: int} com custo, total
     */
    private function custoDaVenda(int $biz, array $periodo): array
    {
        $custo = DB::table('transaction_sell_lines_purchase_lines as b')
            ->join('purchase_lines as c', 'c.id', '=', 'b.purchase_line_id')
            ->join('transactions as ct', fn ($j) => $j->on('ct.id', '=', 'c.transaction_id')->where('ct.business_id', '=', $biz))
            ->whereColumn('b.sell_line_id', 'l.id')->where('c.purchase_price_inc_tax', '>', 0)
            ->selectRaw('COALESCE(SUM(b.quantity), 0)');
        $linhas = DB::table('transaction_sell_lines as l')
            ->join('transactions as tx', 'tx.id', '=', 'l.transaction_id')
            ->join('products as p', 'p.id', '=', 'l.product_id')
            ->where('tx.business_id', $biz)->where('tx.type', 'sell')->where('tx.status', self::VENDA_FINAL)->whereNull('tx.cancelled_at')
            ->where(fn ($q) => Transaction::filtrarSemBonificacao($q, 'tx.sub_type'))
            ->where('tx.transaction_date', '>=', $periodo[0])->where('tx.transaction_date', '<', $periodo[1])
            ->where('p.enable_stock', 1)->where('p.type', '<>', 'combo')->where('l.quantity', '>', 0)
            ->select('l.quantity')->selectSub($custo, 'com_custo');
        $r = DB::query()->fromSub($linhas, 'x')->selectRaw('COUNT(*) AS total, SUM(CASE WHEN x.com_custo >= x.quantity THEN 1 ELSE 0 END) AS tem')->first();

        return [(int) ($r->tem ?? 0), (int) ($r->total ?? 0)];
    }

    /**
     * OS da Comunicação visual e da Oficina. A da Produção nasce da venda, então não entra aqui.
     *
     * @param  array{0: string, 1: string}  $periodo
     * @return array{0: int, 1: int}
     */
    private function osViraVenda(int $biz, array $periodo): array
    {
        $tem = $total = 0;
        foreach (['comvis_os' => ['status_etapa', 'data_conclusao'], 'service_orders' => ['status', 'completed_at']] as $tabela => [$situacao, $data]) {
            if (! Schema::hasColumn($tabela, 'transaction_id')) {
                continue;
            }
            $os = fn () => DB::table("{$tabela} as o")->where('o.business_id', $biz)->whereNull('o.deleted_at')->where("o.{$situacao}", '<>', 'cancelada')
                ->where("o.{$data}", '>=', $periodo[0])->where("o.{$data}", '<', $periodo[1]);
            $total += $os()->count();
            $tem += $os()->whereExists(fn ($q) => $q->selectRaw('1')->from('transactions as tx')->whereColumn('tx.id', 'o.transaction_id')
                ->where('tx.business_id', $biz)->where('tx.status', self::VENDA_FINAL)->whereNull('tx.cancelled_at'))->count();
        }

        return [$tem, $total];
    }

    /**
     * Pelo contrato: o Financeiro não lê `pcp_*` direto.
     *
     * @param  array{0: string, 1: string}  $periodo
     * @return array{0: int, 1: int}
     */
    private function custoDaOs(int $biz, array $periodo): array
    {
        if (! app()->bound(CustoRealDaOs::class)) {
            return [0, 0];
        }
        $os = app(CustoRealDaOs::class)->prontasNoPeriodo($biz, ...$periodo);

        return [$os['com_custo'], $os['total']];
    }

    /**
     * As contas com lançamento na DRE do mês, com a linha em que caem.
     *
     * @return list<array{linha: string, codigo: string, nome: string, origem: string}>
     */
    private function contasNoResultado(int $biz, string $mes): array
    {
        $contas = [];
        foreach (DB::table('fin_titulos as t')
            ->join('fin_planos_conta as p', fn ($j) => $j->on('p.id', '=', 't.plano_conta_id')->on('p.business_id', '=', 't.business_id'))
            ->where('t.business_id', $biz)->where('t.competencia_mes', $mes)->where('t.status', '<>', 'cancelado')->whereNull('t.deleted_at')
            ->where(fn ($q) => $q->whereNull('t.origem_chave')->orWhere('t.origem_chave', 'not like', AgrupamentoDeTitulos::PREFIXO_CHAVE.'%'))
            ->distinct()->get(['p.codigo as plano_codigo', 'p.nome', 'p.tipo as plano_tipo', 'p.dre_linha as plano_dre_linha', 't.tipo as titulo_tipo', 't.origem']) as $c) {
            $linha = $this->dre->linhaDaConta($c);
            if ($linha !== null) {
                $contas[] = ['linha' => $linha, 'codigo' => (string) $c->plano_codigo, 'nome' => (string) $c->nome, 'origem' => (string) $c->origem];
            }
        }

        return $contas;
    }

    /**
     * @param  list<array{linha: string, codigo: string, nome: string, origem: string}>  $contas
     * @param  list<string>  $linhas
     */
    private function tem(array $contas, array $linhas, string $nome, ?string $origem = null): bool
    {
        foreach ($contas as $c) {
            if (in_array($c['linha'], $linhas, true) && ($c['origem'] === $origem || preg_match($nome, $c['nome']) === 1)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Uma conta de receita só não separa peça de serviço. A conta "a classificar" não conta como separação.
     *
     * @param  list<array{linha: string, codigo: string, nome: string, origem: string}>  $contas
     * @return array{situacao: string, tem: int|null, de: int|null}
     */
    private function receitas(array $contas): array
    {
        $aClassificar = Simulacao\SimuladorRegrasDre::PLANO_PADRAO['receber']['codigo'];
        $codigos = array_unique(array_column(array_filter($contas, fn ($c) => $c['linha'] === 'receita_bruta'), 'codigo'));
        if ($codigos === []) {
            return ['situacao' => self::SEM_DADO, 'tem' => null, 'de' => null];
        }

        return $this->simNao(count(array_diff($codigos, [$aClassificar])) >= 2);
    }

    /** @return array{situacao: string, tem: int|null, de: int|null} */
    private function simNao(bool $tem): array
    {
        return ['situacao' => $tem ? self::PRONTO : self::FALTA, 'tem' => null, 'de' => null];
    }

    /** @return array{situacao: string, tem: int|null, de: int|null} */
    private function parte(int $tem, int $total): array
    {
        return ['situacao' => match (true) {
            $total === 0 => self::SEM_DADO,
            $tem >= $total => self::PRONTO,
            $tem === 0 => self::FALTA,
            default => self::PARCIAL,
        }, 'tem' => $tem, 'de' => $total];
    }
}
