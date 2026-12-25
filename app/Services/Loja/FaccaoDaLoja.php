<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Transaction;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use Illuminate\Support\Facades\DB;
use Modules\Manufacturing\Utils\ManufacturingUtil;

/**
 * Confecção própria com a grade inteira (caso G21, chave `faccao`, UC-VLOJ-572 a 576), sobre a ficha técnica da Fabricação.
 *
 * ⚠️ VALOR E ESTOQUE:
 *  - a ordem nasce em rascunho e não mexe em nada;
 *  - mandar para a facção tira o tecido do nosso saldo (documento `production_sell`, o mesmo da Fabricação), pelo lote;
 *  - cada retorno dá entrada nas peças boas (`production_purchase`), com custo = tecido delas e das perdidas + mão de obra;
 *  - a mão de obra vira UMA conta a pagar por retorno: Σ peças boas × combinado. Perdida não é paga;
 *  - nada é contado duas vezes: o mesmo retorno reenviado devolve o que já foi gravado.
 *
 * O custo da mão de obra está no custo da peça, então `mfg_production_cost` fica zero: ele somaria de novo no resultado.
 * Tier 0: empresa sempre explícita; as lojas vêm de quem chama.
 */
final class FaccaoDaLoja
{
    public const CHAVE = 'faccao';

    /** sub_type da compra só de dinheiro que paga a facção. */
    public const MAO_DE_OBRA = 'mao_de_obra_faccao';

    public const SITUACOES = ['rascunho' => 'Ainda aqui', 'na_faccao' => 'Na facção', 'encerrada' => 'Terminada', 'cancelada' => 'Cancelada'];

    public function __construct(private readonly MovimentoEntreLojas $movimento, private readonly GravarCompra $compras, private readonly ProductUtil $produtos,
        private readonly TransactionUtil $transacoes, private readonly ManufacturingUtil $fabricacao) {}

    /** @return list<array{variation_id: int, nome: string, tem_ficha: bool}> os tamanhos da peça */
    public function grade(int $biz, int $produtoId): array
    {
        return DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->leftJoin('mfg_recipes as r', 'r.variation_id', '=', 'v.id')
            ->where('p.business_id', $biz)->where('p.id', $produtoId)->whereNull('v.deleted_at')->orderBy('v.id')->groupBy('v.id', 'v.name')->get(['v.id', 'v.name', DB::raw('MAX(r.id) as ficha')])
            ->map(fn (object $v) => ['variation_id' => (int) $v->id, 'nome' => $v->name === 'DUMMY' ? 'Único' : (string) $v->name, 'tem_ficha' => $v->ficha !== null])->all();
    }

    /**
     * @param  array{location_id: int, contact_id: int, product_id: int, prazo: ?string, observacao: ?string}  $d
     * @param  array<int, array{quantidade: float, mao_de_obra: float}>  $grade  por variação
     * @param  bool  $semFicha  aceita tamanho sem ficha técnica: o tecido dele não sai do estoque, e o custo da peça é a mão de obra (UC-VLOJ-756)
     */
    public function criar(int $biz, array $d, array $grade, int $userId, bool $semFicha = false): int
    {
        $conhecidas = array_column($this->grade($biz, $d['product_id']), null, 'variation_id');
        $grade = array_filter($grade, fn (array $g) => $g['quantidade'] > 0);
        if ($grade === []) {
            throw new LojaException('Diga quantas peças de cada tamanho.');
        }
        foreach (array_keys($grade) as $v) {
            if (! isset($conhecidas[$v])) {
                throw new LojaException('Um dos tamanhos não é desta peça.');
            }
            if (! $conhecidas[$v]['tem_ficha'] && ! $semFicha) {
                throw new LojaException("O tamanho {$conhecidas[$v]['nome']} não tem ficha técnica. Cadastre em Fabricação › Receitas.");
            }
            if (! $conhecidas[$v]['tem_ficha'] && $grade[$v]['mao_de_obra'] <= 0) {
                throw new LojaException('Diga a mão de obra por peça: sem ficha técnica, ela é o custo da peça.');
            }
        }

        return DB::transaction(function () use ($biz, $d, $grade, $userId) {
            $id = (int) DB::table('loja_faccao_ordens')->insertGetId($d + ['business_id' => $biz, 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]);
            foreach ($grade as $v => $g) {
                DB::table('loja_faccao_itens')->insert(['business_id' => $biz, 'ordem_id' => $id, 'variation_id' => $v, 'quantidade' => $g['quantidade'], 'mao_de_obra' => $g['mao_de_obra'], 'created_at' => now(), 'updated_at' => now()]);
            }

            return $id;
        });
    }

    /**
     * O tecido cortado sai do nosso saldo. `$real`: quanto foi de cada material, quando o corte gastou diferente da ficha.
     *
     * @param  array<int, float>  $real  variação do material => quantidade
     */
    public function enviar(int $biz, int $ordemId, array $real, int $userId): void
    {
        DB::transaction(function () use ($biz, $ordemId, $real, $userId) {
            $o = $this->travada($biz, $ordemId, ['rascunho'], 'Esta ordem já saiu para a facção ou foi cancelada.');
            $porItem = $this->pelaFicha($biz, $ordemId);
            if ($porItem === [] && $this->temFicha($biz, $ordemId)) {
                throw new LojaException('A ficha técnica desta peça não tem material. Confira em Fabricação › Receitas.');
            }
            $totais = $this->somar($porItem);
            foreach ($real as $v => $q) {
                if (! isset($totais[$v]) || $q <= 0) {
                    throw new LojaException('Confira a quantidade de cada material.');
                }
            }
            $vai = array_replace($totais, $real);
            $controla = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $biz)->whereIn('v.id', array_keys($vai))->get(['v.id', 'p.enable_stock', 'v.dpp_inc_tax'])->keyBy('id');
            $saem = [];
            foreach ($vai as $v => $q) {
                if ((int) ($controla[$v]->enable_stock ?? 0) === 1) {
                    $saem[] = ['variation_id' => $v, 'quantidade' => $q];
                }
            }
            $custos = [];
            $consumo = null;
            if ($saem !== []) {
                $consumo = $this->movimento->consumir($biz, (int) $o->location_id, $saem, "Tecido na facção, ordem {$ordemId}", $userId);
                $custos = $this->movimento->custoDosLotes((int) $consumo->id);
            }
            foreach ($porItem as $itemId => $materiais) {
                foreach ($materiais as $v => $q) {
                    $parte = $q / $totais[$v]; // quanto deste material é deste tamanho
                    DB::table('loja_faccao_materiais')->insert(['business_id' => $biz, 'ordem_id' => $ordemId, 'item_id' => $itemId, 'variation_id' => $v, 'quantidade' => round($vai[$v] * $parte, 4),
                        'custo' => round(($custos[$v] ?? $vai[$v] * (float) ($controla[$v]->dpp_inc_tax ?? 0)) * $parte, 4), 'created_at' => now(), 'updated_at' => now()]);
                }
            }
            DB::table('loja_faccao_ordens')->where('id', $ordemId)->update(['situacao' => 'na_faccao', 'consumo_id' => $consumo?->id, 'enviada_em' => now(), 'updated_at' => now()]);
        });
    }

    /**
     * O que voltou, tudo ou parte. Peça perdida não entra no estoque nem é paga; o tecido dela pesa no custo das boas.
     *
     * @param  array<int, array{boas: float, perdidas: float}>  $pecas  por item da ordem
     * @return array{boas: float, valor: float, encerrada: bool}
     */
    public function retornar(int $biz, int $ordemId, array $pecas, ?string $vencimento, string $chave, int $userId): array
    {
        return DB::transaction(function () use ($biz, $ordemId, $pecas, $vencimento, $chave, $userId) {
            $o = $this->travada($biz, $ordemId, ['na_faccao', 'encerrada'], 'O tecido desta ordem ainda não saiu para a facção.');
            if (($feito = DB::table('loja_faccao_retornos')->where('business_id', $biz)->where('chave', $chave)->first()) !== null) {
                return ['boas' => (float) array_sum(array_column((array) json_decode($feito->pecas, true), 'boas')), 'valor' => (float) $feito->valor, 'encerrada' => $o->situacao === 'encerrada'];
            }
            $itens = DB::table('loja_faccao_itens as i')->join('variations as v', 'v.id', '=', 'i.variation_id')->where('i.business_id', $biz)->where('i.ordem_id', $ordemId)->orderBy('i.id')->get(['i.*', 'v.name as grade', 'v.product_id'])->keyBy('id');
            $tecido = DB::table('loja_faccao_materiais')->where('ordem_id', $ordemId)->groupBy('item_id')->selectRaw('item_id, SUM(custo) as c')->pluck('c', 'item_id');
            $gravar = [];
            $valor = $boasTodas = 0.0;
            foreach ($pecas as $id => $p) {
                if ($p['boas'] <= 0 && $p['perdidas'] <= 0) {
                    continue;
                }
                $i = $itens[$id] ?? throw new LojaException('Um dos tamanhos não é desta ordem.');
                $resta = round((float) $i->quantidade - (float) $i->voltou - (float) $i->perdida, 4);
                if (round($p['boas'] + $p['perdidas'] - $resta, 4) > 0) {
                    throw new LojaException(($i->grade === 'DUMMY' ? 'Esta peça' : "Tamanho {$i->grade}").': só '.MovimentoEntreLojas::qtd($resta).' ainda com a facção.');
                }
                $aRatear = round((float) $i->perda_a_ratear + $p['perdidas'], 4);
                $custo = null;
                $producao = null;
                if ($p['boas'] > 0) {
                    $porPeca = (float) ($tecido[$id] ?? 0) / (float) $i->quantidade;
                    $custo = round(($p['boas'] + $aRatear) * $porPeca / $p['boas'] + (float) $i->mao_de_obra, 4);
                    $producao = $this->entrar($biz, $o, $i, $p, $custo, $userId);
                    $aRatear = 0.0;
                    $valor += $p['boas'] * (float) $i->mao_de_obra;
                    $boasTodas += $p['boas'];
                }
                DB::table('loja_faccao_itens')->where('id', $id)->update(['voltou' => round((float) $i->voltou + $p['boas'], 4), 'perdida' => round((float) $i->perdida + $p['perdidas'], 4), 'perda_a_ratear' => $aRatear, 'updated_at' => now()]);
                $gravar[] = ['item_id' => (int) $id, 'boas' => $p['boas'], 'perdidas' => $p['perdidas'], 'producao_id' => $producao, 'custo' => $custo];
            }
            if ($gravar === []) {
                throw new LojaException('Diga quantas peças voltaram ou se perderam.');
            }
            $valor = round($valor, 2);
            $conta = $valor <= 0 ? null : $this->compras->gravar($biz, $userId, ['sub_type' => self::MAO_DE_OBRA, 'contact_id' => $o->contact_id, 'location_id' => $o->location_id, 'status' => 'received',
                'due_date' => $vencimento, 'total_before_tax' => $valor, 'final_total' => $valor, 'additional_notes' => "Mão de obra da facção, ordem {$ordemId}"], []);
            DB::table('loja_faccao_retornos')->insert(['business_id' => $biz, 'ordem_id' => $ordemId, 'chave' => $chave, 'pecas' => json_encode($gravar), 'valor' => $valor, 'conta_id' => $conta?->id, 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]);
            $fim = ! DB::table('loja_faccao_itens')->where('ordem_id', $ordemId)->whereRaw('quantidade > voltou + perdida')->exists();
            DB::table('loja_faccao_ordens')->where('id', $ordemId)->update(['situacao' => $fim ? 'encerrada' : 'na_faccao', 'updated_at' => now()]);

            return ['boas' => $boasTodas, 'valor' => $valor, 'encerrada' => $fim];
        });
    }

    /** Desiste: em rascunho não há o que desfazer; na facção e sem retorno, o tecido volta para o mesmo lote. */
    public function cancelar(int $biz, int $ordemId): void
    {
        DB::transaction(function () use ($biz, $ordemId) {
            $o = $this->travada($biz, $ordemId, ['rascunho', 'na_faccao'], 'Esta ordem já terminou ou foi cancelada.');
            if (DB::table('loja_faccao_retornos')->where('ordem_id', $ordemId)->exists()) {
                throw new LojaException('Já voltou peça desta ordem. Registre o que falta como perdida para terminar.');
            }
            if ($o->consumo_id !== null) {
                $this->movimento->desfazerConsumo($biz, (int) $o->consumo_id);
            }
            DB::table('loja_faccao_materiais')->where('ordem_id', $ordemId)->delete();
            DB::table('loja_faccao_ordens')->where('id', $ordemId)->update(['situacao' => 'cancelada', 'consumo_id' => null, 'updated_at' => now()]);
        });
    }

    /**
     * @param  list<int>  $lojas
     * @return list<array<string, mixed>>
     */
    public function lista(int $biz, array $lojas): array
    {
        return DB::table('loja_faccao_ordens as o')->join('contacts as c', 'c.id', '=', 'o.contact_id')->join('products as p', 'p.id', '=', 'o.product_id')
            ->joinSub(DB::table('loja_faccao_itens')->where('business_id', $biz)->groupBy('ordem_id')->selectRaw('ordem_id, SUM(quantidade) as pedidas, SUM(voltou) as voltou, SUM(perdida) as perdidas'), 'i', 'i.ordem_id', '=', 'o.id')
            ->where('o.business_id', $biz)->whereIn('o.location_id', $lojas)->orderByRaw("FIELD(o.situacao, 'na_faccao', 'rascunho', 'encerrada', 'cancelada')")->orderByDesc('o.id')->limit(100)
            ->get(['o.id', 'o.situacao', 'o.prazo', 'p.name as peca', 'c.name', 'c.supplier_business_name', 'i.pedidas', 'i.voltou', 'i.perdidas'])
            ->map(fn (object $o) => ['id' => (int) $o->id, 'peca' => (string) $o->peca, 'faccao' => (string) ($o->supplier_business_name ?: $o->name), 'situacao' => (string) $o->situacao, 'prazo' => $o->prazo,
                'atrasada' => $o->situacao === 'na_faccao' && $o->prazo !== null && $o->prazo < now()->toDateString(), 'pedidas' => (float) $o->pedidas, 'voltou' => (float) $o->voltou, 'perdidas' => (float) $o->perdidas])->all();
    }

    /** @param list<int> $lojas @return array<string, mixed>|null */
    public function detalhe(int $biz, int $ordemId, array $lojas, bool $verCusto): ?array
    {
        $o = DB::table('loja_faccao_ordens')->where('business_id', $biz)->where('id', $ordemId)->whereIn('location_id', $lojas)->first();
        if ($o === null) {
            return null;
        }
        $itens = DB::table('loja_faccao_itens as i')->join('variations as v', 'v.id', '=', 'i.variation_id')->where('i.ordem_id', $ordemId)->orderBy('i.id')->get(['i.*', 'v.name as grade']);
        // Em rascunho, o que a ficha pede; depois, o que saiu e quanto dele ainda está com a facção.
        $materiais = [];
        if ($o->situacao === 'rascunho') {
            foreach ($this->somar($this->pelaFicha($biz, $ordemId)) as $v => $q) {
                $materiais[$v] = ['quantidade' => $q, 'com_a_faccao' => 0.0, 'custo' => null];
            }
        } else {
            $resta = $itens->mapWithKeys(fn (object $i) => [(int) $i->id => max(0.0, ((float) $i->quantidade - (float) $i->voltou - (float) $i->perdida) / (float) $i->quantidade)]);
            foreach (DB::table('loja_faccao_materiais')->where('ordem_id', $ordemId)->orderBy('id')->get() as $m) {
                $x = $materiais[(int) $m->variation_id] ?? ['quantidade' => 0.0, 'com_a_faccao' => 0.0, 'custo' => 0.0];
                $materiais[(int) $m->variation_id] = ['quantidade' => round($x['quantidade'] + (float) $m->quantidade, 4), 'com_a_faccao' => round($x['com_a_faccao'] + (float) $m->quantidade * ($resta[(int) $m->item_id] ?? 0), 4),
                    'custo' => $verCusto ? round((float) $x['custo'] + (float) $m->custo, 2) : null];
            }
        }
        $nomes = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
            ->leftJoin('variation_location_details as d', fn ($j) => $j->on('d.variation_id', '=', 'v.id')->where('d.location_id', $o->location_id))
            ->where('p.business_id', $biz)->whereIn('v.id', array_keys($materiais))->get(['v.id', 'p.name', 'v.name as grade', 'u.short_name', 'p.enable_stock', 'd.qty_available'])->keyBy('id');
        $contas = DB::table('transactions')->where('business_id', $biz)->whereIn('id', DB::table('loja_faccao_retornos')->where('ordem_id', $ordemId)->pluck('conta_id')->filter())->pluck('payment_status', 'id');

        return ['id' => (int) $o->id, 'situacao' => (string) $o->situacao, 'observacao' => $o->observacao,
            'itens' => $itens->map(fn (object $i) => ['id' => (int) $i->id, 'nome' => $i->grade === 'DUMMY' ? 'Único' : (string) $i->grade, 'quantidade' => (float) $i->quantidade, 'voltou' => (float) $i->voltou, 'perdida' => (float) $i->perdida,
                'resta' => round((float) $i->quantidade - (float) $i->voltou - (float) $i->perdida, 4), 'mao_de_obra' => (float) $i->mao_de_obra])->all(),
            'materiais' => array_map(fn (int $v, array $m) => ['variation_id' => $v, 'nome' => trim(($nomes[$v]->name ?? 'Material').(($nomes[$v]->grade ?? 'DUMMY') === 'DUMMY' ? '' : ' '.$nomes[$v]->grade)), 'unidade' => (string) ($nomes[$v]->short_name ?? ''),
                'saldo' => (int) ($nomes[$v]->enable_stock ?? 0) === 1 ? (float) ($nomes[$v]->qty_available ?? 0) : null] + $m, array_keys($materiais), $materiais),
            'retornos' => DB::table('loja_faccao_retornos')->where('ordem_id', $ordemId)->orderBy('id')->get()->map(fn (object $r) => ['id' => (int) $r->id, 'dia' => substr((string) $r->created_at, 0, 10), 'valor' => (float) $r->valor,
                'boas' => (float) array_sum(array_column((array) json_decode($r->pecas, true), 'boas')), 'perdidas' => (float) array_sum(array_column((array) json_decode($r->pecas, true), 'perdidas')),
                'conta' => $r->conta_id === null ? null : (isset($contas[$r->conta_id]) ? ($contas[$r->conta_id] === 'paid' ? 'paga' : 'a pagar') : 'excluída')])->all()];
    }

    /** Entrada das peças boas de um tamanho, com o mesmo documento da Fabricação. */
    private function entrar(int $biz, object $o, object $i, array $p, float $custo, int $userId): int
    {
        $total = round($custo * $p['boas'], 4);
        $config = $this->fabricacao->getSettings($biz);
        $producao = Transaction::create(['business_id' => $biz, 'location_id' => $o->location_id, 'type' => 'production_purchase', 'status' => 'received', 'payment_status' => 'due', 'transaction_date' => now()->toDateTimeString(),
            'final_total' => $total, 'total_before_tax' => $total, 'mfg_wasted_units' => $p['perdidas'], 'mfg_production_cost' => 0, 'mfg_production_cost_type' => 'fixed', 'mfg_is_final' => 1, 'essentials_duration' => 0, 'created_by' => $userId,
            'additional_notes' => "Retorno da facção, ordem {$o->id}",
            'ref_no' => $this->produtos->generateReferenceNumber('production_purchase', $this->produtos->setAndGetReferenceCount('production_purchase', $biz), $biz, $config['ref_no_prefix'] ?? null)]);
        $this->produtos->createOrUpdatePurchaseLines($producao, [['product_id' => (int) $i->product_id, 'variation_id' => (int) $i->variation_id, 'quantity' => $p['boas'], 'pp_without_discount' => $custo, 'discount_percent' => 0,
            'purchase_price' => $custo, 'purchase_price_inc_tax' => $custo, 'item_tax' => 0, 'purchase_line_tax_id' => null]], $this->transacoes->purchaseCurrencyDetails($biz), ! empty($config['enable_updating_product_price'])); // @phpstan-ignore argument.type
        $this->produtos->adjustStockOverSelling($producao); // @phpstan-ignore argument.type
        $this->transacoes->activityLog($producao, 'added');

        return (int) $producao->id;
    }

    /**
     * Quanto de cada material a ficha pede para cada tamanho da ordem, na unidade do estoque. Tamanho sem ficha não aparece.
     *
     * @return array<int, array<int, float>> item => material => quantidade
     */
    private function pelaFicha(int $biz, int $ordemId): array
    {
        $linhas = DB::table('loja_faccao_itens as i')->join('mfg_recipes as r', 'r.variation_id', '=', 'i.variation_id')->join('mfg_recipe_ingredients as g', 'g.mfg_recipe_id', '=', 'r.id')
            ->join('variations as v', 'v.id', '=', 'g.variation_id')->join('products as p', fn ($j) => $j->on('p.id', '=', 'v.product_id')->where('p.business_id', $biz)) // material é da empresa
            ->leftJoin('units as su', fn ($j) => $j->on('su.id', '=', 'g.sub_unit_id')->where('su.business_id', $biz))->leftJoin('units as ru', fn ($j) => $j->on('ru.id', '=', 'r.sub_unit_id')->where('ru.business_id', $biz))
            ->where('i.business_id', $biz)->where('i.ordem_id', $ordemId)->orderBy('i.id')->orderBy('g.id')
            ->get(['i.id', 'i.quantidade', 'g.variation_id', 'g.quantity', 'r.total_quantity', 'su.base_unit_multiplier as m', 'ru.base_unit_multiplier as rende']);
        $saida = [];
        foreach ($linhas as $l) {
            $rende = ((float) $l->total_quantity > 0 ? (float) $l->total_quantity : 1.0) * ((float) $l->rende > 0 ? (float) $l->rende : 1.0);
            $q = (float) $l->quantity * ((float) $l->m > 0 ? (float) $l->m : 1.0) * (float) $l->quantidade / $rende;
            $saida[(int) $l->id][(int) $l->variation_id] = round(($saida[(int) $l->id][(int) $l->variation_id] ?? 0.0) + $q, 4);
        }

        return array_filter(array_map(fn (array $m) => array_filter($m, fn (float $q) => $q > 0), $saida));
    }

    /** Algum tamanho da ordem tem ficha técnica? Sem nenhuma, a ordem vai sem tecido, de propósito. */
    private function temFicha(int $biz, int $ordemId): bool
    {
        return DB::table('loja_faccao_itens as i')->join('mfg_recipes as r', 'r.variation_id', '=', 'i.variation_id')->where('i.business_id', $biz)->where('i.ordem_id', $ordemId)->exists();
    }

    /** @param array<int, array<int, float>> $porItem @return array<int, float> */
    private function somar(array $porItem): array
    {
        $totais = [];
        foreach ($porItem as $materiais) {
            foreach ($materiais as $v => $q) {
                $totais[$v] = round(($totais[$v] ?? 0.0) + $q, 4);
            }
        }

        return $totais;
    }

    /** @param list<string> $situacoes */
    private function travada(int $biz, int $ordemId, array $situacoes, string $recusa): object
    {
        $o = DB::table('loja_faccao_ordens')->where('business_id', $biz)->where('id', $ordemId)->lockForUpdate()->first();
        abort_if($o === null, 404);
        if (! in_array($o->situacao, $situacoes, true)) {
            throw new LojaException($recusa);
        }

        return $o;
    }
}
