<?php

declare(strict_types=1);

namespace App\Services\Suprimentos;

use App\Exceptions\PurchaseSellMismatch;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Onde está cada mercadoria dentro da filial (US-ESTOQUE-012). O saldo da filial continua sendo o único: o endereço só o
 * reparte. O que ainda não tem endereço é saldo menos o endereçado; quando a venda leva mais do que estava solto, a sobra
 * de endereço é tirada dos endereços livres na leitura (`acertar`). Endereço bloqueado ou em inspeção não é vendido.
 */
final class EnderecosDoEstoque
{
    public const REGRA = 'enderecos_do_estoque';

    public const SITUACOES = ['disponivel' => 'Disponível', 'bloqueado' => 'Bloqueado', 'inspecao' => 'Em inspeção'];

    public function __construct(private readonly RegrasDeSuprimentos $regras) {}

    /** Recusa a saída que levaria mercadoria bloqueada ou em inspeção. O saldo da filial já foi baixado por quem chama. */
    public function exigirLivre(int $empresa, int $filial, iterable $linhas): void
    {
        if (! $this->regras->ligada($empresa, self::REGRA)) {
            return;
        }
        $variacoes = collect($linhas)->pluck('variation_id')->unique()->all();
        $presos = DB::table('estoque_por_endereco as q')->join('estoque_enderecos as e', 'e.id', '=', 'q.endereco_id')->join('variations as v', 'v.id', '=', 'q.variation_id')->join('products as p', 'p.id', '=', 'v.product_id')
            ->where('q.business_id', $empresa)->where('e.location_id', $filial)->where('e.situacao', '<>', 'disponivel')->whereIn('q.variation_id', $variacoes)
            ->groupBy('q.variation_id', 'p.name')->selectRaw('q.variation_id, p.name, SUM(q.quantidade) as preso')->get();
        foreach ($presos as $x) {
            $saldo = (float) DB::table('variation_location_details')->where('location_id', $filial)->where('variation_id', $x->variation_id)->sum('qty_available');
            if ($saldo + 0.00005 < (float) $x->preso) {
                throw new PurchaseSellMismatch("{$x->name}: parte do saldo está bloqueada ou em inspeção (".rtrim(rtrim(number_format((float) $x->preso, 4, ',', '.'), '0'), ',').') e não pode sair.');
            }
        }
    }

    /**
     * Saldo solto (sem endereço) por filial e produto, depois de acertar o que a saída já levou.
     *
     * @param  list<int>|null  $filiais
     * @return Collection<int, \stdClass> com location_id, variation_id, saldo, solto
     */
    public function soltos(int $empresa, ?array $filiais): Collection
    {
        $linhas = DB::table('variation_location_details as s')->join('business_locations as f', 'f.id', '=', 's.location_id')->join('products as p', 'p.id', '=', 's.product_id')
            ->leftJoinSub(DB::table('estoque_por_endereco as q')->join('estoque_enderecos as e', 'e.id', '=', 'q.endereco_id')->where('q.business_id', $empresa)
                ->groupBy('e.location_id', 'q.variation_id')->selectRaw('e.location_id, q.variation_id, SUM(q.quantidade) as guardado'), 'g',
                fn ($j) => $j->on('g.location_id', '=', 's.location_id')->on('g.variation_id', '=', 's.variation_id'))
            ->where('f.business_id', $empresa)->where('p.business_id', $empresa)->where('p.enable_stock', 1)->when($filiais !== null, fn ($q) => $q->whereIn('s.location_id', $filiais))
            ->whereExists(fn ($q) => $q->from('estoque_enderecos as e2')->whereColumn('e2.location_id', 's.location_id')->where('e2.business_id', $empresa))
            ->groupBy('s.location_id', 's.variation_id', 'g.guardado')
            ->selectRaw('s.location_id, s.variation_id, SUM(s.qty_available) as saldo, SUM(s.qty_available) - COALESCE(g.guardado, 0) as solto')->havingRaw('ABS(solto) > 0.00005')->get();
        foreach ($linhas->where('solto', '<', 0) as $l) {
            $this->tirar($empresa, (int) $l->location_id, (int) $l->variation_id, -(float) $l->solto);
        }

        return $linhas->where('solto', '>', 0)->values();
    }

    /** A venda levou o que estava guardado: sai dos endereços livres primeiro, do que tem menos para o que tem mais. */
    private function tirar(int $empresa, int $filial, int $variacao, float $falta): void
    {
        DB::transaction(function () use ($empresa, $filial, $variacao, $falta): void {
            $guardados = DB::table('estoque_por_endereco as q')->join('estoque_enderecos as e', 'e.id', '=', 'q.endereco_id')->where('q.business_id', $empresa)->where('e.location_id', $filial)
                ->where('q.variation_id', $variacao)->orderByRaw("(e.situacao <> 'disponivel'), q.quantidade, q.id")->lockForUpdate()->get(['q.id', 'q.quantidade']);
            foreach ($guardados as $g) {
                $sai = min($falta, (float) $g->quantidade);
                if ($sai <= 0) {
                    break;
                }
                $falta = round($falta - $sai, 4);
                DB::table('estoque_por_endereco')->where('id', $g->id)->update(['quantidade' => DB::raw("quantidade - {$sai}"), 'updated_at' => now()]);
            }
        });
    }

    /** Onde guardar: onde o produto já está, depois o endereço da categoria dele, depois um vazio; sempre com espaço. */
    public function sugerir(int $empresa, int $filial, int $variacao): ?\stdClass
    {
        $categoria = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('v.id', $variacao)->value('p.category_id');

        return DB::table('estoque_enderecos as e')->leftJoinSub(DB::table('estoque_por_endereco')->where('business_id', $empresa)->groupBy('endereco_id')
            ->selectRaw('endereco_id, SUM(quantidade) as usado, SUM(IF(variation_id = ?, quantidade, 0)) as deste', [$variacao]), 'u', 'u.endereco_id', '=', 'e.id')
            ->where('e.business_id', $empresa)->where('e.location_id', $filial)->where('e.situacao', 'disponivel')->whereRaw('(e.capacidade = 0 OR COALESCE(u.usado, 0) < e.capacidade)')
            ->where(fn ($q) => $q->whereNull('e.category_id')->orWhere('e.category_id', $categoria)->orWhere('u.deste', '>', 0))
            ->orderByRaw('(COALESCE(u.deste, 0) > 0) DESC, (e.category_id IS NOT NULL) DESC, (COALESCE(u.usado, 0) = 0) DESC, e.codigo')
            ->selectRaw('e.id, e.codigo, IF(e.capacidade = 0, NULL, e.capacidade - COALESCE(u.usado, 0)) as cabe')->first();
    }

    /** Põe (ou tira, se negativo) num endereço, sem deixar passar da capacidade nem ficar negativo. */
    public function por(int $empresa, int $enderecoId, int $variacao, float $quantidade, int $usuario): void
    {
        $e = DB::table('estoque_enderecos')->where('business_id', $empresa)->where('id', $enderecoId)->lockForUpdate()->first() ?? throw new \DomainException('Escolha um endereço desta empresa.');
        $usado = (float) DB::table('estoque_por_endereco')->where('endereco_id', $enderecoId)->sum('quantidade');
        if ($quantidade > 0 && (float) $e->capacidade > 0 && $usado + $quantidade > (float) $e->capacidade + 0.00005) {
            throw new \DomainException("No endereço {$e->codigo} só cabem mais ".rtrim(rtrim(number_format(max(0, $e->capacidade - $usado), 4, ',', '.'), '0'), ',').'.');
        }
        $linha = DB::table('estoque_por_endereco')->where('endereco_id', $enderecoId)->where('variation_id', $variacao)->lockForUpdate()->first(['id', 'quantidade']);
        $fica = round((float) ($linha->quantidade ?? 0) + $quantidade, 4);
        if ($fica < 0) {
            throw new \DomainException("No endereço {$e->codigo} não há tudo isso.");
        }
        $linha === null
            ? DB::table('estoque_por_endereco')->insert(['business_id' => $empresa, 'endereco_id' => $enderecoId, 'variation_id' => $variacao, 'quantidade' => $fica, 'created_by' => $usuario, 'created_at' => now(), 'updated_at' => now()])
            : DB::table('estoque_por_endereco')->where('id', $linha->id)->update(['quantidade' => $fica, 'updated_at' => now()]);
    }
}
