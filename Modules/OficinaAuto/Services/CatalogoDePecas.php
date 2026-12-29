<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services;

use App\Contracts\Oficina\PecasPorVeiculo;
use App\Services\Suprimentos\Balcao\TelaDoBalcao;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\OficinaAuto\Entities\Vehicle;

/**
 * US-AUTO-008 — catálogo de peças por veículo (decisão [W] 2026-10-26: marca e modelo em texto).
 *
 * A peça é um `product` da própria empresa; a compatibilidade é uma linha em
 * `oficina_pecas_compativeis`. Na OS de um veículo, o catálogo devolve as peças que servem nele:
 * mesma marca, mesmo modelo (ou modelo vazio = toda a marca), ano dentro da faixa (se o veículo
 * tiver ano) e motor igual (se o veículo e a linha tiverem motor). Comparação sem caixa e sem espaço nas pontas.
 *
 * US-AP-017: o balcão usa o mesmo catálogo, pelo contrato `PecasPorVeiculo`, com a regra da empresa ligada.
 *
 * Só leitura e cadastro de compatibilidade: não mexe em preço nem em estoque.
 * Tier 0 (ADR 0093): todo acesso filtra pelo `business_id` recebido, nunca pela sessão.
 */
class CatalogoDePecas implements PecasPorVeiculo
{
    /** Ligado para o servidor inteiro (quem já usava continua) ou só para esta empresa, pela regra dela. */
    public function ligado(?int $businessId = null): bool
    {
        return (bool) config('oficina-auto.catalogo_pecas.enabled', false)
            || ($businessId !== null && app(RegrasDeSuprimentos::class)->ligada($businessId, TelaDoBalcao::CARRO));
    }

    /** {@inheritDoc} */
    public function servemNo(int $businessId, string $marca, string $modelo = '', string $motor = '', ?int $ano = null): array
    {
        $linhas = $this->linhas($businessId, $marca, $modelo, $motor, $ano);
        $produtos = [];
        foreach ($linhas as $l) {
            $produtos[(int) $l->product_id][] = trim((string) $l->motor);
        }

        return [
            'cadastrado' => $produtos !== [] || $this->linhas($businessId, $marca, $modelo, '', null)->isNotEmpty(),
            // Uma linha sem motor quer dizer qualquer motor: não há o que conferir.
            'produtos' => array_map(fn (array $motores) => in_array('', $motores, true) ? '' : implode(', ', array_unique($motores)), $produtos),
        ];
    }

    /** {@inheritDoc} */
    public function carros(int $businessId): array
    {
        return array_values(DB::table('oficina_pecas_compativeis')->where('business_id', $businessId)->orderBy('brand')->orderBy('model')->orderBy('engine')
            ->distinct()->limit(3000)->get(['brand', 'model', 'engine'])
            ->map(fn (\stdClass $c) => ['marca' => trim((string) $c->brand), 'modelo' => trim((string) $c->model), 'motor' => trim((string) $c->engine)])->all());
    }

    /** {@inheritDoc} */
    public function aplicacoes(int $businessId, int $limite = 2000): array
    {
        return array_values(DB::table('oficina_pecas_compativeis')->where('business_id', $businessId)->orderByDesc('id')->limit($limite)
            ->get(['id', 'product_id', 'brand as marca', 'model as modelo', 'engine as motor', 'year_from as ano_de', 'year_to as ano_ate', 'created_by'])->all());
    }

    public function desmarcar(int $businessId, int $id): bool
    {
        return DB::table('oficina_pecas_compativeis')->where('business_id', $businessId)->where('id', $id)->delete() === 1;
    }

    /**
     * @return list<array{product_id:int, nome:string, sku:?string, marca:string, modelo:?string}>
     */
    public function compativeisCom(int $businessId, Vehicle $veiculo): array
    {
        if ((int) $veiculo->business_id !== $businessId) {
            throw new InvalidArgumentException('Veículo não pertence à empresa.');
        }
        // brand/model lidos por atributo: o Model não declara @property para eles (US-AUTO-008).
        $marca = self::norm($veiculo->getAttribute('brand'));
        if ($marca === '') {
            return [];
        }
        $ano = $veiculo->model_year ?: $veiculo->manufacture_year;

        return $this->linhas($businessId, $marca, (string) $veiculo->getAttribute('model'), (string) $veiculo->getAttribute('engine'), $ano ? (int) $ano : null)
            ->unique('product_id')
            ->map(fn ($r) => [
                'product_id' => (int) $r->product_id,
                'nome'       => (string) $r->nome,
                'sku'        => $r->sku,
                'marca'      => (string) $r->marca,
                'modelo'     => $r->modelo,
            ])
            ->values()
            ->all();
    }

    /** As aplicações que servem no carro, com a peça. @return Collection<int, \stdClass> */
    private function linhas(int $businessId, string $marca, string $modelo, string $motor, ?int $ano): Collection
    {
        [$marca, $modelo, $motor] = [self::norm($marca), self::norm($modelo), self::norm($motor)];

        $q = DB::table('oficina_pecas_compativeis as c')
            ->join('products as p', function ($j) {
                $j->on('p.id', '=', 'c.product_id')->on('p.business_id', '=', 'c.business_id');
            })
            ->where('c.business_id', $businessId)
            ->whereRaw('LOWER(TRIM(c.brand)) = ?', [$marca])
            ->where(function ($w) use ($modelo) {
                $w->whereNull('c.model')->orWhereRaw("TRIM(c.model) = ''");
                if ($modelo !== '') {
                    $w->orWhereRaw('LOWER(TRIM(c.model)) = ?', [$modelo]);
                }
            });

        if ($ano) {
            $q->where(fn ($w) => $w->whereNull('c.year_from')->orWhere('c.year_from', '<=', $ano))
                ->where(fn ($w) => $w->whereNull('c.year_to')->orWhere('c.year_to', '>=', $ano));
        }

        // "1.0" no cadastro serve no veículo anotado como "1.0 Flex"; o contrário não se supõe.
        if ($motor !== '') {
            $q->where(fn ($w) => $w->where('c.engine', '')->orWhereRaw('LOWER(TRIM(c.engine)) = ?', [$motor])->orWhereRaw("? LIKE CONCAT(LOWER(TRIM(c.engine)), ' %')", [$motor]));
        }

        return $q->orderBy('p.name')->get(['p.id as product_id', 'p.name as nome', 'p.sku', 'c.brand as marca', 'c.model as modelo', 'c.engine as motor']);
    }

    /**
     * Peças da empresa por nome ou código, com o preço de venda e o saldo somado dos locais. Só produto sem variação:
     * o item da OS guarda o produto, não o tamanho ou a cor.
     *
     * @return list<array{id:int, nome:string, preco:?float, saldo:?float}>
     */
    public function doEstoque(int $businessId, string $busca, bool $comPreco = true, int $limite = 20): array
    {
        $como = '%'.addcslashes($busca, '%_\\').'%';

        return DB::table('products as p')->join('variations as v', fn ($j) => $j->on('v.product_id', '=', 'p.id')->whereNull('v.deleted_at'))
            ->leftJoin('variation_location_details as s', 's.variation_id', '=', 'v.id')
            ->where('p.business_id', $businessId)->where('p.type', 'single')->where('p.is_inactive', 0)
            ->when($busca !== '', fn ($q) => $q->where(fn ($w) => $w->where('p.name', 'like', $como)->orWhere('p.sku', 'like', $como)))
            ->groupBy('p.id', 'p.name', 'p.enable_stock', 'v.id', 'v.sell_price_inc_tax')->orderBy('p.name')->limit($limite)
            ->get(['p.id', 'p.name', 'p.enable_stock', 'v.sell_price_inc_tax as preco', DB::raw('COALESCE(SUM(s.qty_available), 0) as saldo')])
            ->map(fn ($p) => ['id' => (int) $p->id, 'nome' => (string) $p->name, 'preco' => $comPreco ? round((float) $p->preco, 2) : null, 'saldo' => $p->enable_stock ? (float) $p->saldo : null])->all();
    }

    /** Registra "esta peça serve em <marca> <modelo>". Idempotente. */
    public function marcarCompativel(
        int $businessId,
        int $productId,
        string $marca,
        ?string $modelo = null,
        ?int $anoDe = null,
        ?int $anoAte = null,
        ?string $motor = null,
        ?int $quem = null,
    ): int {
        $marca = trim($marca);
        $motor = trim((string) $motor);
        $modelo = $modelo !== null && trim($modelo) !== '' ? trim($modelo) : null;
        if ($marca === '') {
            throw new InvalidArgumentException('Informe a marca.');
        }
        if ($anoDe && $anoAte && $anoDe > $anoAte) {
            throw new InvalidArgumentException('Ano inicial maior que o final.');
        }
        $daEmpresa = DB::table('products')->where('id', $productId)->where('business_id', $businessId)->exists();
        if (! $daEmpresa) {
            throw new InvalidArgumentException('Peça não encontrada nesta empresa.');
        }

        $chave = ['business_id' => $businessId, 'product_id' => $productId, 'brand' => $marca, 'model' => $modelo, 'engine' => $motor];
        $existente = DB::table('oficina_pecas_compativeis')->where($chave)->value('id');
        $dados = ['year_from' => $anoDe, 'year_to' => $anoAte, 'updated_at' => now()];
        if ($existente) {
            DB::table('oficina_pecas_compativeis')->where('id', $existente)->update($dados);

            return (int) $existente;
        }

        return (int) DB::table('oficina_pecas_compativeis')->insertGetId($chave + $dados + ['created_by' => $quem ?? auth()->id(), 'created_at' => now()]);
    }

    private static function norm(?string $s): string
    {
        return mb_strtolower(trim((string) $s));
    }
}
