<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Business;
use Illuminate\Support\Facades\DB;

/**
 * Sortimento por grupo de lojas (chave `grupos_de_lojas`, G04 e IA-G04): a loja entra num grupo ("shopping", "praia") e as peças
 * do grupo se escolhem uma vez. O sortimento é o vínculo peça × loja que o sistema já usa (`product_locations`): peça fora da
 * loja não aparece no caixa dela. Tirar do grupo não tira da loja que ainda tem saldo, para ninguém ficar com peça que não vende.
 *
 * A sugestão de grupos compara o que cada loja vendeu em 120 dias, por categoria e tamanho: 85% de semelhança ou mais fica junto.
 * Tier 0: empresa recebida; loja e peça de outra empresa são recusadas.
 */
final class GruposDeLojas
{
    public const REGRA = 'grupos_de_lojas';

    private const LIMITE = 200;

    private const DIAS = 120;

    private const SEMELHANTE = 0.85;

    private const VENDA_MINIMA = 30;

    public function __construct(private readonly VendasDasPecas $vendas) {}

    /** @return list<array{id: int, nome: string, lojas: list<int>}> */
    public function todos(int $biz): array
    {
        $lojas = DB::table('loja_grupo_lojas')->where('business_id', $biz)->orderBy('location_id')->get()->groupBy('grupo_id');

        return DB::table('loja_grupos')->where('business_id', $biz)->orderBy('nome')->get(['id', 'nome'])
            ->map(fn ($g) => ['id' => (int) $g->id, 'nome' => (string) $g->nome, 'lojas' => $lojas->get($g->id, collect())->pluck('location_id')->map(fn ($l) => (int) $l)->values()->all()])->all();
    }

    /** Loja que estava em outro grupo sai de lá. @param list<int> $lojas */
    public function salvar(int $biz, ?int $id, string $nome, array $lojas): int
    {
        return DB::transaction(function () use ($biz, $id, $nome, $lojas) {
            if ($id === null) {
                $id = (int) DB::table('loja_grupos')->insertGetId(['business_id' => $biz, 'nome' => $nome, 'created_at' => now(), 'updated_at' => now()]);
            } else {
                abort_if(DB::table('loja_grupos')->where('business_id', $biz)->where('id', $id)->lockForUpdate()->value('id') === null, 404);
                DB::table('loja_grupos')->where('id', $id)->update(['nome' => $nome, 'updated_at' => now()]);
            }
            DB::table('loja_grupo_lojas')->where('business_id', $biz)->where(fn ($q) => $q->where('grupo_id', $id)->orWhereIn('location_id', $lojas))->delete();
            DB::table('loja_grupo_lojas')->insert(array_map(fn ($l) => ['location_id' => $l, 'business_id' => $biz, 'grupo_id' => $id], $lojas));

            return $id;
        });
    }

    public function excluir(int $biz, int $id): void
    {
        abort_if(DB::table('loja_grupos')->where('business_id', $biz)->where('id', $id)->delete() === 0, 404);
    }

    /**
     * As peças da empresa e em quantas lojas do grupo cada uma está.
     *
     * @return array{pecas: list<array{id: int, nome: string, sku: string, em: string, saldo: float}>, cortou: bool}
     */
    public function sortimento(int $biz, int $id, ?int $categoria, ?string $colecao, string $busca): array
    {
        $lojas = $this->lojas($biz, $id);
        $like = '%'.addcslashes(trim($busca), '%_\\').'%';
        $pecas = DB::table('products as p')->where('p.business_id', $biz)->whereNull('p.deleted_at')->where('p.is_inactive', 0)->whereIn('p.type', ['single', 'variable'])
            ->when($categoria, fn ($q) => $q->where(fn ($w) => $w->where('p.category_id', $categoria)->orWhere('p.sub_category_id', $categoria)))
            ->when($colecao, fn ($q) => $q->where('p.colecao', $colecao))
            ->when(trim($busca) !== '', fn ($q) => $q->where(fn ($w) => $w->where('p.name', 'like', $like)->orWhere('p.sku', 'like', $like)))
            ->select(['p.id', 'p.name', 'p.sku'])
            ->selectSub(DB::table('product_locations as l')->whereColumn('l.product_id', 'p.id')->whereIn('l.location_id', $lojas ?: [0])->selectRaw('COUNT(DISTINCT l.location_id)'), 'em')
            ->selectSub(DB::table('variation_location_details as d')->whereColumn('d.product_id', 'p.id')->whereIn('d.location_id', $lojas ?: [0])->selectRaw('COALESCE(SUM(d.qty_available), 0)'), 'saldo')
            ->orderBy('p.name')->orderBy('p.id')->limit(self::LIMITE + 1)->get();

        return ['cortou' => $pecas->count() > self::LIMITE, 'pecas' => $pecas->take(self::LIMITE)->map(fn ($p) => ['id' => (int) $p->id, 'nome' => (string) $p->name, 'sku' => (string) $p->sku,
            'em' => (int) $p->em === 0 ? 'nenhuma' : ((int) $p->em === count($lojas) ? 'todas' : 'algumas'), 'saldo' => round((float) $p->saldo, 4)])->values()->all()];
    }

    /**
     * Põe e tira peças das lojas do grupo.
     *
     * @param  list<int>  $entram
     * @param  list<int>  $saem
     * @return array{entraram: int, sairam: int, ficaram: list<string>} ficaram = saíram do grupo, menos da loja que ainda tem saldo
     */
    public function aplicar(int $biz, int $id, array $entram, array $saem): array
    {
        $lojas = $this->lojas($biz, $id);
        if ($lojas === []) {
            throw new LojaException('Este grupo não tem loja.');
        }
        $nomes = DB::table('products')->where('business_id', $biz)->whereNull('deleted_at')->whereIn('id', [...$entram, ...$saem])->pluck('name', 'id');
        if ($nomes->count() !== count(array_unique([...$entram, ...$saem]))) {
            throw new LojaException('Uma das peças não existe mais. Recarregue a tela.');
        }

        return DB::transaction(function () use ($biz, $id, $lojas, $entram, $saem, $nomes) {
            $ja = DB::table('product_locations')->whereIn('product_id', $entram)->whereIn('location_id', $lojas)->get()->mapWithKeys(fn ($l) => ["{$l->product_id}:{$l->location_id}" => true])->all();
            $novas = [];
            foreach ($entram as $p) {
                foreach ($lojas as $l) {
                    if (! isset($ja["{$p}:{$l}"])) {
                        $novas[] = ['product_id' => $p, 'location_id' => $l];
                    }
                }
            }
            foreach (array_chunk($novas, 500) as $lote) {
                DB::table('product_locations')->insert($lote);
            }
            $comSaldo = DB::table('variation_location_details')->whereIn('product_id', $saem)->whereIn('location_id', $lojas)->where('qty_available', '<>', 0)->distinct()->get(['product_id', 'location_id']);
            $tirar = DB::table('product_locations')->whereIn('product_id', $saem)->whereIn('location_id', $lojas);
            foreach ($comSaldo as $c) {
                $tirar->where(fn ($q) => $q->where('product_id', '<>', $c->product_id)->orWhere('location_id', '<>', $c->location_id));
            }
            $sairam = $tirar->delete();
            activity('loja_sortimento')->performedOn(Business::query()->findOrFail($biz))->withProperties(['grupo_id' => $id, 'lojas' => $lojas, 'entram' => $entram, 'saem' => $saem])->log('mudou o sortimento');

            return ['entraram' => count($novas), 'sairam' => $sairam, 'ficaram' => $comSaldo->pluck('product_id')->unique()->map(fn ($p) => (string) $nomes[$p])->values()->all()];
        });
    }

    /**
     * @param  array<int, string>  $lojas
     * @return array{grupos: list<array{lojas: list<int>, porque: string}>, pouca_venda: list<int>}
     */
    public function sugerir(int $biz, array $lojas): array
    {
        $vetores = [];
        $forte = [];
        foreach ($this->vendas->linhas($biz, array_keys($lojas), now()->subDays(self::DIAS), now())->leftJoin('categories as c', 'c.id', '=', 'p.category_id')->groupBy('t.location_id', 'c.name', 'v.name')
            ->selectRaw('t.location_id as loja, COALESCE(c.name, "Sem categoria") as categoria, v.name as grade, SUM(l.quantity - l.quantity_returned) as q')->get() as $r) {
            $chave = $r->categoria.'|'.mb_strtoupper(TamanhoECor::separar((string) $r->grade)[0]);
            $vetores[(int) $r->loja][$chave] = ($vetores[(int) $r->loja][$chave] ?? 0.0) + max(0.0, (float) $r->q);
            $forte[(int) $r->loja][(string) $r->categoria] = ($forte[(int) $r->loja][(string) $r->categoria] ?? 0.0) + max(0.0, (float) $r->q);
        }
        $pouca = array_values(array_filter(array_keys($lojas), fn ($l) => array_sum($vetores[$l] ?? []) < self::VENDA_MINIMA));
        $vetores = array_diff_key($vetores, array_flip($pouca));
        uasort($vetores, fn ($a, $b) => array_sum($b) <=> array_sum($a)); // a loja que mais vende puxa o grupo
        $grupos = [];
        foreach ($vetores as $loja => $v) {
            $melhor = null;
            foreach ($grupos as $i => $g) {
                $s = self::semelhanca($v, $vetores[$g[0]]);
                if ($s >= self::SEMELHANTE && ($melhor === null || $s > $melhor[1])) {
                    $melhor = [$i, $s];
                }
            }
            $melhor === null ? $grupos[] = [$loja] : $grupos[$melhor[0]][] = $loja;
        }

        return ['grupos' => array_map(function (array $g) use ($forte) {
            $soma = [];
            foreach ($g as $loja) {
                foreach ($forte[$loja] as $c => $q) {
                    $soma[$c] = ($soma[$c] ?? 0.0) + $q;
                }
            }
            arsort($soma);

            return ['lojas' => $g, 'porque' => 'Vendem mais: '.implode(' e ', array_slice(array_keys($soma), 0, 2)).'.'];
        }, $grupos), 'pouca_venda' => $pouca];
    }

    /** Cosseno entre as duas vendas: 1 = a mesma mistura, qualquer que seja o tamanho da loja. */
    private static function semelhanca(array $a, array $b): float
    {
        $ponto = 0.0;
        foreach ($a as $k => $v) {
            $ponto += $v * ($b[$k] ?? 0.0);
        }
        $norma = fn (array $x) => sqrt(array_sum(array_map(fn ($v) => $v * $v, $x)));

        return $norma($a) > 0 && $norma($b) > 0 ? $ponto / ($norma($a) * $norma($b)) : 0.0;
    }

    /** @return list<int> */
    private function lojas(int $biz, int $id): array
    {
        abort_unless(DB::table('loja_grupos')->where('business_id', $biz)->where('id', $id)->exists(), 404);

        return DB::table('loja_grupo_lojas')->where('business_id', $biz)->where('grupo_id', $id)->orderBy('location_id')->pluck('location_id')->map(fn ($l) => (int) $l)->all();
    }
}
