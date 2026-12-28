<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Barcode;
use Illuminate\Support\Facades\DB;

/**
 * Modelos de etiqueta prontos para a empresa que não tem nenhum (UC-VLOJ-711). Só nascem no clique, e só para ela.
 *
 * Medidas em centímetros, a unidade em que `labels/partials/preview_2.blade.php` imprime. A folha impressa é uma tabela: cada
 * casa ganha 2 px (0,053 cm) além da medida, e o vão entre colunas também entra nas duas pontas. Por isso a etiqueta fica 0,06
 * menor que o papel e a margem esquerda já desconta um vão: assim o passo de uma etiqueta à outra é o do papel.
 */
final class ModelosDeEtiqueta
{
    /** Colunas na ordem do cadastro. */
    private const PRONTOS = [
        // Folha A4 com 33 etiquetas de 63,5 × 25,4 mm, 3 por linha (a Pimaco A4356 e as iguais).
        ['name' => 'Folha A4, 33 etiquetas', 'description' => '63,5 × 25,4 mm, 3 por linha (igual à Pimaco A4356)', 'width' => 6.297, 'height' => 2.48,
            'paper_width' => 21, 'paper_height' => 29.7, 'top_margin' => 0.88, 'left_margin' => 0.46, 'row_distance' => 0, 'col_distance' => 0.254,
            'stickers_in_one_row' => 3, 'stickers_in_one_sheet' => 33, 'is_continuous' => 0, 'is_default' => 1],
        // Rolo de impressora térmica. No contínuo a impressão usa a altura da etiqueta como altura da página.
        ['name' => 'Bobina de roupa, 3 colunas', 'description' => '33 × 22 mm, rolo de 107 mm', 'width' => 3.24, 'height' => 2.2,
            'paper_width' => 10.7, 'paper_height' => 0, 'top_margin' => 0, 'left_margin' => 0, 'row_distance' => 0, 'col_distance' => 0.2,
            'stickers_in_one_row' => 3, 'stickers_in_one_sheet' => 28, 'is_continuous' => 1, 'is_default' => 0],
        ['name' => 'Bobina de roupa, 1 coluna', 'description' => '40 × 25 mm', 'width' => 3.94, 'height' => 2.5,
            'paper_width' => 4, 'paper_height' => 0, 'top_margin' => 0, 'left_margin' => 0, 'row_distance' => 0, 'col_distance' => 0,
            'stickers_in_one_row' => 1, 'stickers_in_one_sheet' => 28, 'is_continuous' => 1, 'is_default' => 0],
    ];

    /** Cria os que faltam. Clicar de novo, ou duas pessoas ao mesmo tempo, não repete nenhum. */
    public function criar(int $businessId): int
    {
        return DB::transaction(function () use ($businessId): int {
            DB::table('business')->where('id', $businessId)->lockForUpdate()->value('id');
            $jaTem = Barcode::where('business_id', $businessId)->pluck('name')->all();
            $temPadrao = Barcode::where('business_id', $businessId)->where('is_default', 1)->exists();
            $novos = array_filter(self::PRONTOS, fn (array $m) => ! in_array($m['name'], $jaTem, true));
            foreach ($novos as $m) {
                Barcode::create(['business_id' => $businessId, 'is_default' => $temPadrao ? 0 : $m['is_default']] + $m);
            }

            return count($novos);
        });
    }
}
