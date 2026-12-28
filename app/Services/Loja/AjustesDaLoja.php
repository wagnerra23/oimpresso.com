<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Domain\Devolucao\Exceptions\ConsignacaoRecusada;
use App\Domain\Devolucao\Services\VendaDoAcerto;
use App\Utils\TransactionUtil;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Ajuste e bainha (chave `ajuste_de_peca`, UC-VLOJ-358 a 362): a ordem para a costureira nasce da peça de uma venda.
 *
 * É a ordem de serviço do módulo Repair (`repair_job_sheets`), com três situações próprias da loja criadas no primeiro
 * uso. Quem tem o módulo contratado vê a mesma ordem lá. Cobrado: o valor vira uma venda do serviço (item sem estoque) na
 * entrega; cortesia: nada a receber. Tier 0: a empresa é sempre explícita.
 */
final class AjustesDaLoja
{
    /**
     * Vocabulário do reparo na loja de roupa (US-REPA-002): o mesmo do RepairSettingsSeeder, que lê daqui.
     *
     * @return array<string, mixed>
     */
    public static function rotulos(): array
    {
        return [
            'slots' => [
                ['key' => 'slot', 'label' => 'Arara', 'options' => array_map(fn (int $i) => "A{$i}", range(1, 20))],
                ['key' => 'area', 'label' => 'Mesa de corte', 'options' => ['M1', 'M2', 'M3']],
            ],
            'labels' => ['code' => 'SKU', 'item' => 'Peça', 'usage_meter' => 'Tamanho', 'usage_unit' => '', 'executor' => 'Costureira', 'pending_approval' => 'Aguardando cliente',
                'quote_total' => 'Valor estimado', 'quote_items' => 'Peças', 'quote_status' => 'Status orçamento'],
        ];
    }

    private const SITUACOES = ['Na costureira' => ['#F59E0B', 0], 'Pronto para retirar' => ['#10B981', 1], 'Entregue' => ['#64748B', 1]];

    public function __construct(private readonly RegrasDaLoja $regras, private readonly TransactionUtil $util, private readonly VendaDoAcerto $venda) {}

    /** Link "Mandar ajustar" da venda. Nulo com a chave desligada ou venda não finalizada. */
    public function endereco(int $biz, int $vendaId, string $status): ?string
    {
        return $status === 'final' && $this->regras->ligada($biz, 'ajuste_de_peca') ? "/loja/ajustes?venda={$vendaId}" : null;
    }

    /**
     * As peças da venda que ainda podem ir para ajuste.
     *
     * @param  list<int>  $lojas
     * @return array{id:int, numero:string, cliente:string, pecas:list<array{linha:int, nome:string, livres:float}>}|null
     */
    public function daVenda(int $biz, array $lojas, ?int $vendaId, string $numero = ''): ?array
    {
        $t = DB::table('transactions as t')->leftJoin('contacts as c', 'c.id', '=', 't.contact_id')->where('t.business_id', $biz)->where('t.type', 'sell')->where('t.status', 'final')
            ->whereIn('t.location_id', $lojas)->when($vendaId !== null, fn (Builder $q) => $q->where('t.id', $vendaId), fn (Builder $q) => $q->where('t.invoice_no', $numero))
            ->orderByDesc('t.id')->first(['t.id', 't.invoice_no', 'c.name']);
        if ($t === null) {
            return null;
        }
        $emAjuste = DB::table('repair_job_sheets')->where('business_id', $biz)->whereNotNull('loja_linha_id')->whereNull('loja_entregue_em')->groupBy('loja_linha_id')
            ->selectRaw('loja_linha_id, COUNT(*) as n')->pluck('n', 'loja_linha_id');

        return ['id' => (int) $t->id, 'numero' => (string) $t->invoice_no, 'cliente' => (string) $t->name,
            'pecas' => DB::table('transaction_sell_lines as l')->join('products as p', 'p.id', '=', 'l.product_id')->join('variations as v', 'v.id', '=', 'l.variation_id')
                ->where('l.transaction_id', $t->id)->whereNull('l.parent_sell_line_id')->where('p.enable_stock', 1)->orderBy('l.id')->get(['l.id', 'l.quantity', 'l.quantity_returned', 'p.name', 'v.name as grade'])
                ->map(fn (object $l) => ['linha' => (int) $l->id, 'nome' => $l->name.($l->grade === 'DUMMY' ? '' : ' — '.$l->grade),
                    'livres' => max(0.0, round((float) $l->quantity - (float) $l->quantity_returned - (int) ($emAjuste[$l->id] ?? 0), 4))])->all()];
    }

    /**
     * @param  list<int>  $lojas
     * @param  array{linha:int, o_que:string, prazo:string, costureira_id?:?int, costureira?:?string, servico_id?:?int, valor?:?float}  $d
     */
    public function mandar(int $biz, array $lojas, array $d, int $userId): int
    {
        return DB::transaction(function () use ($biz, $lojas, $d, $userId) {
            $l = DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.business_id', $biz)->where('l.id', $d['linha'])
                ->lockForUpdate()->first(['t.id', 't.location_id', 't.contact_id']);
            $peca = $l === null ? null : collect($this->daVenda($biz, $lojas, (int) $l->id)['pecas'] ?? [])->firstWhere('linha', (int) $d['linha']);
            if ($l === null || $peca === null) {
                throw new LojaException('Peça não encontrada nesta venda.');
            }
            if ($peca['livres'] < 1) {
                throw new LojaException('Todas as unidades desta peça já estão em ajuste ou foram devolvidas.');
            }
            $servico = empty($d['servico_id']) ? null : (int) $d['servico_id'];
            $valor = round((float) ($d['valor'] ?? 0), 2);
            if ($servico !== null && (! array_key_exists($servico, $this->servicos($biz)) || $valor <= 0)) {
                throw new LojaException($valor <= 0 ? 'Informe o valor do ajuste, ou marque como cortesia.' : 'Serviço não encontrado.');
            }
            $costureira = empty($d['costureira_id']) ? null : (int) $d['costureira_id'];
            if ($costureira !== null && ! DB::table('users')->where('business_id', $biz)->where('id', $costureira)->exists()) {
                throw new LojaException('Costureira não encontrada.');
            }
            // Loja sem os rótulos do reparo ganha os do vestuário (Peça, Costureira); quem já configurou não perde nada.
            if (empty(DB::table('business')->where('id', $biz)->value('repair_settings'))) {
                DB::table('business')->where('id', $biz)->update(['repair_settings' => json_encode(self::rotulos(), JSON_UNESCAPED_UNICODE)]);
            }
            return (int) DB::table('repair_job_sheets')->insertGetId(['created_at' => now(), 'updated_at' => now(),
                'business_id' => $biz, 'location_id' => $l->location_id, 'contact_id' => $l->contact_id, 'service_type' => 'carry_in',
                'job_sheet_no' => $this->util->generateReferenceNumber('job_sheet', $this->util->setAndGetReferenceCount('job_sheet', $biz), $biz, 'AJ'),
                'serial_no' => mb_substr($peca['nome'], 0, 190), 'status_id' => $this->situacao($biz, 'Na costureira'), 'delivery_date' => $d['prazo'].' 18:00:00', 'defects' => $d['o_que'],
                'service_staff' => $costureira, 'estimated_cost' => $servico === null ? 0 : $valor, 'created_by' => $userId,
                'loja_linha_id' => (int) $d['linha'], 'loja_executor' => $costureira === null ? (trim((string) ($d['costureira'] ?? '')) ?: null) : null, 'loja_servico_id' => $servico,
            ]);
        });
    }

    /** Pronto, ou de volta para a costureira. @param list<int> $lojas */
    public function pronto(int $biz, array $lojas, int $id, bool $pronto): void
    {
        DB::transaction(function () use ($biz, $lojas, $id, $pronto) {
            $o = $this->ordem($biz, $lojas, $id);
            if ($o->loja_entregue_em !== null) {
                throw new LojaException('Este ajuste já foi entregue.');
            }
            $this->gravar($biz, $id, ['status_id' => $this->situacao($biz, $pronto ? 'Pronto para retirar' : 'Na costureira')]);
        });
    }

    /** O cliente levou: o ajuste cobrado vira uma venda do serviço, uma vez só. @param list<int> $lojas @return array{venda_id: ?int} */
    public function entregar(int $biz, array $lojas, int $id, string $forma, int $userId): array
    {
        return DB::transaction(function () use ($biz, $lojas, $id, $forma, $userId) {
            $o = $this->ordem($biz, $lojas, $id);
            if ($o->loja_entregue_em !== null) {
                return ['venda_id' => $o->loja_cobranca_id === null ? null : (int) $o->loja_cobranca_id];
            }
            if ((int) $o->status_id !== $this->situacao($biz, 'Pronto para retirar')) {
                throw new LojaException('Marque o ajuste como pronto antes de entregar.');
            }
            $venda = null;
            if ($o->loja_servico_id !== null) {
                try {
                    $venda = (int) $this->venda->criar($biz, (int) $o->location_id, (int) $o->contact_id, [[
                        'product_id' => (int) DB::table('variations')->where('id', $o->loja_servico_id)->value('product_id'), 'variation_id' => (int) $o->loja_servico_id,
                        'quantidade' => 1.0, 'preco' => (float) $o->estimated_cost,
                    ]], $forma, Carbon::today()->toDateString(), 'Ajuste '.$o->job_sheet_no.' · '.$o->serial_no, $userId, 'cliente')['venda']->id;
                } catch (ConsignacaoRecusada $e) {
                    throw new LojaException($e->getMessage());
                }
                DB::table('transactions')->where('id', $venda)->update(['repair_job_sheet_id' => $o->id]);
            }
            $this->gravar($biz, $id, ['status_id' => $this->situacao($biz, 'Entregue'), 'loja_entregue_em' => now(), 'loja_cobranca_id' => $venda]);

            return ['venda_id' => $venda];
        });
    }

    /**
     * @param  list<int>  $lojas
     * @return list<array<string, mixed>>
     */
    public function lista(int $biz, array $lojas, string $situacao): array
    {
        $loja = (string) DB::table('business')->where('id', $biz)->value('name');

        return $this->daSituacao($biz, $lojas, $situacao)->leftJoin('contacts as c', 'c.id', '=', 'j.contact_id')->leftJoin('users as u', 'u.id', '=', 'j.service_staff')
            ->leftJoin('transaction_sell_lines as l', 'l.id', '=', 'j.loja_linha_id')->leftJoin('transactions as t', 't.id', '=', 'l.transaction_id')
            ->when($situacao === 'entregue', fn (Builder $q) => $q->orderByDesc('j.loja_entregue_em'), fn (Builder $q) => $q->orderBy('j.delivery_date'))->orderBy('j.id')->limit(200)
            ->get(['j.*', 'c.name as cliente', 'c.mobile', 'u.first_name', 'u.last_name', 't.id as venda_id', 't.invoice_no', 's.is_completed_status'])
            ->map(function (object $j) use ($loja) {
                $prazo = substr((string) $j->delivery_date, 0, 10);
                $valor = $j->loja_servico_id === null ? 0.0 : round((float) $j->estimated_cost, 2);
                $pronto = (int) $j->is_completed_status === 1;
                $brl = 'R$ '.number_format($valor, 2, ',', '.');

                return ['id' => (int) $j->id, 'numero' => (string) $j->job_sheet_no, 'peca' => (string) $j->serial_no, 'o_que' => (string) $j->defects, 'cliente' => (string) $j->cliente, 'celular' => $j->mobile,
                    'costureira' => trim($j->first_name.' '.$j->last_name) ?: (string) $j->loja_executor, 'prazo' => $prazo, 'atrasado' => ! $pronto && $prazo < Carbon::today()->toDateString(),
                    'valor' => $valor, 'situacao' => $j->loja_entregue_em !== null ? 'entregue' : ($pronto ? 'pronto' : 'costureira'), 'venda' => ['id' => (int) $j->venda_id, 'numero' => (string) $j->invoice_no],
                    'cobranca_id' => $j->loja_cobranca_id === null ? null : (int) $j->loja_cobranca_id,
                    'mensagem' => 'Oi, '.explode(' ', trim((string) $j->cliente))[0]."! Aqui é da {$loja}. O ajuste da sua peça ({$j->serial_no}) está pronto, pode vir buscar.".($valor > 0 ? " O valor do ajuste é {$brl}." : '')];
            })->all();
    }

    /** @param list<int> $lojas @return array<string, int> */
    public function contagem(int $biz, array $lojas): array
    {
        return array_combine(['costureira', 'pronto', 'entregue'], array_map(fn (string $s) => $this->daSituacao($biz, $lojas, $s)->count(), ['costureira', 'pronto', 'entregue']));
    }

    /** Serviços do cadastro (item sem estoque), com o preço. @return array<int, array{nome: string, preco: float}> */
    public function servicos(int $biz): array
    {
        return DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $biz)->where('p.enable_stock', 0)->where('p.type', 'single')
            ->where('p.is_inactive', 0)->whereNull('v.deleted_at')->orderBy('p.name')->limit(200)->get(['v.id', 'p.name', 'v.sell_price_inc_tax'])
            ->mapWithKeys(fn (object $s) => [(int) $s->id => ['nome' => (string) $s->name, 'preco' => round((float) $s->sell_price_inc_tax, 2)]])->all();
    }

    /** @param list<int> $lojas */
    private function daSituacao(int $biz, array $lojas, string $situacao): Builder
    {
        return DB::table('repair_job_sheets as j')->leftJoin('repair_statuses as s', 's.id', '=', 'j.status_id')->where('j.business_id', $biz)->whereNotNull('j.loja_linha_id')->whereIn('j.location_id', $lojas)
            ->when($situacao === 'entregue', fn (Builder $q) => $q->whereNotNull('j.loja_entregue_em'),
                fn (Builder $q) => $q->whereNull('j.loja_entregue_em')->where('s.is_completed_status', $situacao === 'pronto' ? 1 : 0));
    }

    /** @param list<int> $lojas */
    private function ordem(int $biz, array $lojas, int $id): object
    {
        $o = DB::table('repair_job_sheets')->where('business_id', $biz)->where('id', $id)->whereNotNull('loja_linha_id')->whereIn('location_id', $lojas)->lockForUpdate()->first();
        abort_if($o === null, 404);

        return $o;
    }

    /** @param array<string, mixed> $campos */
    private function gravar(int $biz, int $id, array $campos): void
    {
        DB::table('repair_job_sheets')->where('business_id', $biz)->where('id', $id)->update($campos + ['updated_at' => now()]);
    }

    private function situacao(int $biz, string $nome): int
    {
        $id = DB::table('repair_statuses')->where('business_id', $biz)->where('name', $nome)->value('id');

        return (int) ($id ?? DB::table('repair_statuses')->insertGetId(['name' => $nome, 'color' => self::SITUACOES[$nome][0], 'is_completed_status' => self::SITUACOES[$nome][1],
            'sort_order' => 90 + (int) array_search($nome, array_keys(self::SITUACOES), true), 'business_id' => $biz, 'created_at' => now(), 'updated_at' => now()]));
    }
}
