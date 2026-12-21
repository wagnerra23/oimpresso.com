<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services\Venda;

use App\Contracts\Grafica\PrecoPorMedida;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\ComunicacaoVisual\Http\Middleware\ComunicacaoVisualLiberado;
use Modules\ComunicacaoVisual\Services\OrcamentoCalculator;

/**
 * Preço da linha da Venda V3 pelo cadastro de materiais e acabamentos (US-SELL-087 · UC-V443).
 *
 * A conta é a do OrcamentoCalculator, a mesma do orçamento da Comunicação Visual: aqui só se acha o
 * material do produto e se traduz o resultado para quantidade × unitário, que é o que a venda grava.
 *
 * Exemplo (à mão): 2 peças de 1,000 × 1,250 m, material a 50,00/m² com perda de 5%:
 *   área cobrada = 1,250 × 1,05 × 2 = 2,625 m² → material 131,25
 *   8 ilhoses × 1,50 = 12,00 → total 143,25 → unitário efetivo 143,25 ÷ 2,625 = 54,5714
 *   volta: 2,625 × 54,5714 = 143,2499 → 143,25
 *
 * Tier 0 (ADR 0093): `business_id` explícito em toda consulta.
 */
final class PrecoPorMedidaDaGrafica implements PrecoPorMedida
{
    /** Diferença máxima entre quantidade × unitário e o total da linha: um centésimo de centavo. */
    private const TOLERANCIA = 0.0001;

    public function __construct(private readonly OrcamentoCalculator $calculadora) {}

    public function catalogo(int $businessId): ?array
    {
        if ($businessId <= 0 || ! ComunicacaoVisualLiberado::pacoteAtivo($businessId)) {
            return null;
        }
        $materiais = $this->materiais($businessId)->orderBy('m.id')->get(['m.id', 'm.nome', 'm.product_id', 'm.preco_venda_m2']);
        if ($materiais->isEmpty()) {
            return null;
        }

        return [
            'materiais' => $materiais->mapWithKeys(fn ($m) => [(int) $m->product_id => [
                'id' => (int) $m->id, 'nome' => (string) $m->nome, 'preco' => (float) $m->preco_venda_m2,
            ]])->all(),
            'acabamentos' => DB::table('cv_acabamentos')->where('business_id', $businessId)->where('ativo', true)
                ->whereNull('deleted_at')->orderBy('nome')->get(['id', 'nome', 'tipo', 'preco'])
                ->map(fn ($a) => ['id' => (int) $a->id, 'nome' => (string) $a->nome, 'tipo' => (string) $a->tipo, 'preco' => (float) $a->preco])
                ->values()->all(),
        ];
    }

    public function calcular(int $businessId, int $productId, array $entrada): ?array
    {
        if ($businessId <= 0 || $productId <= 0 || ! ComunicacaoVisualLiberado::pacoteAtivo($businessId)) {
            return null;
        }
        $material = $this->materiais($businessId)->where('m.product_id', $productId)->first(['m.id', 'm.nome', 'm.preco_venda_m2']);
        if ($material === null) {
            return null;
        }

        $largura = (float) ($entrada['largura_m'] ?? 0);
        $altura = (float) ($entrada['altura_m'] ?? 0);
        $pecas = (int) ($entrada['pecas'] ?? 0);
        // O preço vai sempre explícito: sem ele a calculadora leria o material pelo escopo da sessão.
        $preco = round((float) ($entrada['preco_m2'] ?? $material->preco_venda_m2), 2, PHP_ROUND_HALF_UP);
        if ($largura <= 0 || $altura <= 0 || $pecas < 1) {
            throw new InvalidArgumentException('Informe peças, altura e largura maiores que zero.');
        }
        if ($preco <= 0) {
            throw new InvalidArgumentException("O material {$material->nome} está sem preço por m².");
        }
        $this->conferirAcabamentos($businessId, $entrada['acabamentos'] ?? []);

        $item = $this->calculadora->calcular([
            'data_emissao' => now()->toDateString(),
            'itens' => [[
                'material_id' => (int) $material->id, 'descricao' => (string) $material->nome,
                'largura_m' => $largura, 'altura_m' => $altura, 'quantidade' => $pecas,
                'preco_unitario_m2' => $preco, 'acabamentos' => $entrada['acabamentos'] ?? [],
            ]],
        ], $businessId)['itens'][0];

        $area = (float) $item['area_cobrada_m2'];
        if ($area <= 0) {
            throw new InvalidArgumentException('A peça é pequena demais: a área cobrada deu zero. Cadastre um mínimo por peça no material.');
        }
        $total = round($item['subtotal'] + $item['valor_acabamentos'], 2, PHP_ROUND_HALF_UP);

        return [
            'material_id' => (int) $material->id,
            'material' => (string) $material->nome,
            'preco_m2' => $preco,
            'area_m2' => (float) $item['area_m2'],
            'minimo_m2' => $item['minimo_m2'],
            'perda_pct' => $item['perda_pct'],
            'quantidade' => $area,
            'unitario' => self::unitario($total, $area),
            'subtotal' => (float) $item['subtotal'],
            'valor_acabamentos' => (float) $item['valor_acabamentos'],
            'total' => $total,
            'acabamentos' => $item['acabamentos'],
        ];
    }

    /**
     * O unitário com o MENOR número de casas (de 2 a 10) que faz quantidade × unitário fechar no total.
     * Texto com ponto decimal, para não perder casa no transporte. 10 é o que a venda guarda (UC-V424).
     */
    public static function unitario(float $total, float $area): string
    {
        for ($casas = 2; $casas < 10; $casas++) {
            $u = round($total / $area, $casas, PHP_ROUND_HALF_UP);
            if (abs($u * $area - $total) < self::TOLERANCIA) {
                return number_format($u, $casas, '.', '');
            }
        }

        return number_format(round($total / $area, 10, PHP_ROUND_HALF_UP), 10, '.', '');
    }

    /** Materiais ativos, por m², ligados a um produto desta mesma empresa. */
    private function materiais(int $businessId): \Illuminate\Database\Query\Builder
    {
        return DB::table('comvis_materiais as m')
            ->join('products as p', fn ($j) => $j->on('p.id', '=', 'm.product_id')->on('p.business_id', '=', 'm.business_id'))
            ->where('m.business_id', $businessId)->where('m.ativo', true)->where('m.unidade', 'm2')->whereNull('m.deleted_at');
    }

    /** Acabamento de outra empresa, desativado ou repetido é recusado com uma frase que o vendedor entende. */
    private function conferirAcabamentos(int $businessId, array $pedidos): void
    {
        $ids = array_map(fn ($a) => (int) ($a['acabamento_id'] ?? 0), $pedidos);
        if (count($ids) !== count(array_unique($ids))) {
            throw new InvalidArgumentException('O mesmo acabamento está repetido na linha.');
        }
        $achados = $ids === [] ? 0 : DB::table('cv_acabamentos')->where('business_id', $businessId)->where('ativo', true)
            ->whereNull('deleted_at')->whereIn('id', $ids)->count();
        if ($achados !== count($ids)) {
            throw new InvalidArgumentException('Um dos acabamentos não está mais no cadastro. Escolha de novo.');
        }
        foreach ($pedidos as $p) {
            foreach (['quantidade', 'metros'] as $campo) {
                if (isset($p[$campo]) && (float) $p[$campo] <= 0) {
                    throw new InvalidArgumentException('A quantidade do acabamento tem de ser maior que zero.');
                }
            }
        }
    }
}
