<?php

declare(strict_types=1);

namespace App\Services\Suprimentos;

use App\Utils\Util;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Papel comprado em kg e gasto em folha (US-ESTOQUE-040, regra `papel_em_kg`). O estoque fica só em folha: a compra em kg é
 * convertida na entrada, pelo formato e pela gramatura de cada papel.
 *
 *   kg por folha = gramatura (g/m²) × largura (m) × altura (m) ÷ 1000   (150 × 0,66 × 0,96 ÷ 1000 = 0,09504)
 *   folhas       = kg ÷ kg por folha, em folha inteira
 *   custo        = o que foi pago ÷ folhas, com 10 casas, para folhas × custo voltar ao valor pago
 *
 * As subunidades do núcleo não servem: o fator é da unidade, não do produto (cada papel pediria um "kg" próprio), e guarda 4
 * casas (1 kg = 10,5219 folhas daria 10.000,01 folhas em 950,4 kg). A resma serve: subunidade de 500 folhas.
 */
final class PapelEmKg
{
    public const REGRA = 'papel_em_kg';

    /** Diferença aceita na balança quando a empresa não diz outra, em %. */
    private const TOLERANCIA = 4;

    private const VALORES = ['pp_without_discount', 'purchase_price', 'purchase_price_inc_tax', 'item_tax'];

    public function __construct(private readonly RegrasDeSuprimentos $regras, private readonly Util $util) {}

    public function ligada(int $empresa): bool
    {
        return $this->regras->ligada($empresa, self::REGRA);
    }

    public function tolerancia(int $empresa): int
    {
        $valor = $this->regras->valor($empresa, self::REGRA);

        return is_int($valor) ? $valor : self::TOLERANCIA;
    }

    /** @param  float  $largura  em cm  @param  float  $altura  em cm */
    public static function kgPorFolha(float $gramatura, float $largura, float $altura): float
    {
        return $gramatura * $largura * $altura / 10_000_000;
    }

    /**
     * Kg por folha dos papéis cadastrados; vazio sem a regra.
     *
     * @param  list<int>  $variacoes
     * @return array<int, float>
     */
    public function pesos(int $empresa, array $variacoes): array
    {
        if ($variacoes === [] || ! $this->ligada($empresa)) {
            return [];
        }

        return DB::table('estoque_papeis')->where('business_id', $empresa)->whereIn('variation_id', $variacoes)->get(['variation_id', 'gramatura', 'largura_cm', 'altura_cm'])
            ->mapWithKeys(fn (\stdClass $p) => [(int) $p->variation_id => self::kgPorFolha((float) $p->gramatura, (float) $p->largura_cm, (float) $p->altura_cm)])
            ->filter(fn (float $kg) => $kg > 0)->all();
    }

    public static function folhas(float $kg, float $kgPorFolha): float
    {
        return round($kg / $kgPorFolha);
    }

    /** A unidade escrita na nota é quilo? */
    public static function ehQuilo(?string $unidade): bool
    {
        return in_array(mb_strtolower(trim((string) $unidade)), ['kg', 'kgs', 'kilo', 'quilo', 'quilos'], true);
    }

    /**
     * Os itens da compra com o que veio em kg (`em_kg`) já em folha. Quem chama confere depois produto, empresa e total, como em
     * qualquer compra. Item sem `em_kg` volta igual.
     *
     * @param  array<int|string, mixed>  $itens
     * @return array<int|string, mixed>
     *
     * @throws DomainException quando o item veio em kg e não há como converter
     */
    public function converter(int $empresa, array $itens): array
    {
        $emKg = array_filter($itens, fn ($i) => is_array($i) && filter_var($i['em_kg'] ?? false, FILTER_VALIDATE_BOOLEAN));
        $pesos = $emKg === [] ? [] : $this->pesos($empresa, array_values(array_map(fn (array $i) => (int) ($i['variation_id'] ?? 0), $emKg)));
        foreach ($emKg as $n => $item) {
            $peso = $pesos[(int) ($item['variation_id'] ?? 0)] ?? throw new DomainException('Um item veio em kg e o papel dele não tem formato e gramatura cadastrados. Cadastre em Papel em kg ou lance em folhas.');
            $kg = (float) $this->util->num_uf($item['quantity'] ?? 0);
            $folhas = self::folhas($kg, $peso);
            if ($folhas < 1) {
                throw new DomainException('O peso informado não dá uma folha. Confira os kg.');
            }
            foreach (self::VALORES as $campo) {
                if (array_key_exists($campo, $item)) {
                    $item[$campo] = $this->texto((float) $this->util->num_uf($item[$campo]) * $kg / $folhas);
                }
            }
            $itens[$n] = ['quantity' => $this->texto($folhas), 'sub_unit_id' => null] + $item;
        }

        return $itens;
    }

    /** Com vírgula e sem milhar: o servidor lê "ponto e três dígitos" como milhar. */
    private function texto(float $n): string
    {
        return number_format($n, 10, ',', '');
    }
}
