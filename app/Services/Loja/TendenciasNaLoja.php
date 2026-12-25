<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Services\Loja\Ia\VocabularioDeModa as V;
use Illuminate\Support\Facades\DB;

/**
 * O que se repete nas fotos lidas, cruzado com o que a loja tem e vende (caso IA-G05, UC-VLOJ-702 a 704). Conta aberta, sem IA:
 *
 *   tendência = a mesma combinação (peça + cor, peça + estampa, peça + comprimento) ou o mesmo estilo em 2 fotos ou mais;
 *               cada foto conta uma vez;
 *   parecida  = peça ativa cujo nome ou categoria fala a mesma peça, e cujo nome, descrição ou cor fala a mesma característica;
 *   vendeu    = peças dos últimos 90 dias, sem o devolvido; giro = vendeu ÷ (vendeu + saldo).
 *
 * O cruzamento é pelo texto do cadastro: peça cadastrada só com código não é achada, e a tela diz isso. Só lê. Tier 0: empresa
 * e lojas recebidas.
 */
final class TendenciasNaLoja
{
    public const JANELA = 90;

    private const MINIMO = 2;

    private const LINHAS = 24;

    public function __construct(private readonly VendasDasPecas $vendas) {}

    /**
     * @param  list<int>  $lojas
     * @return list<array<string, mixed>>
     */
    public function montar(int $biz, int $tendencia, array $lojas): array
    {
        $achadas = [];
        foreach (DB::table('loja_tendencia_fotos')->where('business_id', $biz)->where('tendencia_id', $tendencia)->whereNotNull('lida_em')->orderBy('id')->get(['id', 'pecas']) as $f) {
            $daFoto = [];
            foreach ((array) json_decode((string) $f->pecas, true) as $p) {
                foreach (['cor', 'estampa', 'comprimento'] as $campo) {
                    // "Liso" se repete em quase tudo: não é tendência.
                    if ($p[$campo] !== null && $p[$campo] !== 'lisa') {
                        $daFoto["{$p['peca']}|{$campo}|{$p[$campo]}"] = true;
                    }
                }
                if ($p['estilo'] !== null) {
                    $daFoto["|estilo|{$p['estilo']}"] = true;
                }
            }
            foreach (array_keys($daFoto) as $k) {
                $achadas[$k][] = (int) $f->id;
            }
        }
        $achadas = array_filter($achadas, fn (array $fotos) => count($fotos) >= self::MINIMO);
        uksort($achadas, fn (string $a, string $b) => [count($achadas[$b]), $a] <=> [count($achadas[$a]), $b]);
        $achadas = array_slice($achadas, 0, self::LINHAS, true);
        $daLoja = $this->parecidas($biz, $lojas, array_keys($achadas));
        $saida = [];
        foreach ($achadas as $k => $fotos) {
            [$peca, $campo, $valor] = explode('|', (string) $k);
            $saida[] = ['nome' => V::escrita($peca, $campo, $valor), 'fotos' => $fotos, 'loja' => $peca === '' ? null : $daLoja[$k]];
        }

        return $saida;
    }

    /**
     * @param  list<int>  $lojas
     * @param  list<string>  $chaves
     * @return array<string, array<string, mixed>>
     */
    private function parecidas(int $biz, array $lojas, array $chaves): array
    {
        $buscas = [];
        foreach ($chaves as $k) {
            [$peca, $campo, $valor] = explode('|', $k);
            if ($peca !== '') {
                $buscas[$k] = ['peca' => $peca, 'campo' => $campo, 'valor' => $valor, 'variacoes' => [], 'modelos' => [], 'categorias' => [], 'colecoes' => []];
            }
        }
        if ($buscas === []) {
            return [];
        }
        $categoriaDaPeca = [];
        foreach (DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->leftJoin('categories as c', fn ($j) => $j->on('c.id', '=', 'p.category_id')->where('c.business_id', $biz))
            ->leftJoin('categories as s', fn ($j) => $j->on('s.id', '=', 'p.sub_category_id')->where('s.business_id', $biz))->where('p.business_id', $biz)->where('p.is_inactive', 0)->whereNull('p.deleted_at')->whereNull('v.deleted_at')->where('p.type', '!=', 'modifier')
            ->orderBy('v.id')->select(['v.id', 'v.name as grade', 'p.id as produto', 'p.name', 'p.category_id', 'p.colecao', 'c.name as categoria', 's.name as sub', DB::raw('LEFT(p.product_description, 1000) as descricao')])->lazy(2000) as $l) {
            $tipo = V::limpar("{$l->name} {$l->categoria} {$l->sub}");
            $resto = V::limpar($l->name.' '.strip_tags((string) $l->descricao).' '.$l->sub);
            $cor = V::limpar(TamanhoECor::separar((string) $l->grade)[1]);
            foreach ($buscas as &$b) {
                if (! V::fala($tipo, 'peca', $b['peca'])) {
                    continue;
                }
                if ($l->category_id !== null) {
                    $categoriaDaPeca[$b['peca']][(int) $l->category_id] = ($categoriaDaPeca[$b['peca']][(int) $l->category_id] ?? 0) + 1;
                }
                // A cor é do tamanho: num modelo com três cores, só a verde é parecida com a verde. Sem cor na grade, vale o nome.
                if (! V::fala($b['campo'] === 'cor' && $cor !== '' ? $cor : $resto, $b['campo'], $b['valor'])) {
                    continue;
                }
                $b['variacoes'][] = (int) $l->id;
                $b['modelos'][(int) $l->produto] = (string) $l->name;
                if ((string) $l->colecao !== '') {
                    $b['colecoes'][(string) $l->colecao] = ($b['colecoes'][(string) $l->colecao] ?? 0) + 1;
                }
                if ($l->category_id !== null) {
                    $b['categorias'][(int) $l->category_id] = ($b['categorias'][(int) $l->category_id] ?? 0) + 1;
                }
            }
            unset($b);
        }
        $saida = [];
        foreach ($buscas as $k => $b) {
            $saldo = $vendeu = 0.0;
            foreach (array_chunk($b['variacoes'], 1000) as $lote) {
                $saldo += (float) DB::table('variation_location_details')->whereIn('location_id', $lojas)->whereIn('variation_id', $lote)->sum('qty_available');
                $vendeu += array_sum(array_column($this->vendas->porPeca($biz, $lojas, now()->subDays(self::JANELA - 1), now(), fn ($q) => $q->whereIn('v.id', $lote)), 'pecas'));
            }
            $categorias = $b['categorias'] ?: ($categoriaDaPeca[$b['peca']] ?? []);
            $saida[$k] = ['modelos' => count($b['modelos']), 'exemplos' => array_slice(array_values($b['modelos']), 0, 3), 'saldo' => round($saldo, 4), 'vendeu' => round($vendeu, 4), 'situacao' => self::situacao(count($b['modelos']), $saldo, $vendeu),
                'categoria_id' => self::maisComum($categorias), 'colecao' => self::maisComum($b['colecoes'])];
        }

        return $saida;
    }

    /** falta = ninguém acha na loja; acabou = vendeu e zerou; vende_bem = metade ou mais já saiu; parado = menos de 1 em 5 saiu. */
    public static function situacao(int $modelos, float $saldo, float $vendeu): string
    {
        if ($modelos === 0 || ($saldo <= 0 && $vendeu <= 0)) {
            return 'falta';
        }
        if ($saldo <= 0) {
            return 'acabou';
        }
        $giro = $vendeu / ($vendeu + $saldo);

        return $giro >= 0.5 ? 'vende_bem' : ($giro < 0.2 ? 'parado' : 'tem');
    }

    /** @param array<array-key, int> $contagem */
    private static function maisComum(array $contagem): int|string|null
    {
        arsort($contagem);

        return array_key_first($contagem);
    }
}
