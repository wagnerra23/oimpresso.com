<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Duas pessoas no mesmo cadastro: a tela leva a impressão do que abriu e a devolve ao salvar. Se o
 * cadastro mudou no meio, quem salva por último é avisado antes de apagar a mudança do outro e decide.
 * Pedido sem `_versao` (tela antiga, API, importação) segue como sempre.
 */
final class MesmaVersao
{
    /** Contas que o sistema refaz sozinho: não são edição de ninguém. */
    private const DO_SISTEMA = ['updated_at', 'balance', 'total_rp', 'total_rp_used', 'total_rp_expired', 'remember_token'];

    /** @param  array<int|string, mixed>  $junto  o que a mesma tela edita e mora em outra tabela */
    public static function de(Model $registro, array $junto = []): string
    {
        $campos = array_diff_key($registro->getAttributes(), array_flip(self::DO_SISTEMA));
        ksort($campos);

        return substr(hash('sha256', json_encode([array_map(fn ($v) => $v === null ? null : (string) $v, $campos), $junto], JSON_INVALID_UTF8_SUBSTITUTE) ?: ''), 0, 24);
    }

    /** Preço, custo e lojas do produto, que a tela dele edita e moram em outras tabelas. @return array<int, string> */
    public static function precos(int $productId): array
    {
        return DB::table('variations')->where('product_id', $productId)->whereNull('deleted_at')->orderBy('id')
            ->get(['id', 'sub_sku', 'default_purchase_price', 'profit_percent', 'default_sell_price', 'sell_price_inc_tax'])
            ->map(fn ($v) => implode('|', array_map(strval(...), (array) $v)))
            ->push('lojas '.DB::table('product_locations')->where('product_id', $productId)->orderBy('location_id')->pluck('location_id')->implode(','))->all();
    }

    /** @param  array<int|string, mixed>  $junto */
    public static function conferir(Request $request, Model $registro, array $junto = []): void
    {
        $aberta = $request->input('_versao');
        if (! is_string($aberta) || $aberta === '' || $request->boolean('_por_cima') || hash_equals(self::de($registro, $junto), $aberta)) {
            return;
        }

        throw ValidationException::withMessages(['_versao' => 'Outra pessoa mudou este cadastro depois que você abriu. Se salvar assim, a mudança dela se perde.']);
    }
}
