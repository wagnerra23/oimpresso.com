<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A mesma nota do fornecedor lançada por dois caminhos (XML, foto ou digitada), UC-VLOJ-534 e 535.
 *
 * Procura compra do mesmo fornecedor pelo número da nota, na referência e no número da NF-e de entrada. O número se repete
 * em série diferente e em pedido, então não proíbe: pede que a pessoa confirme na tela. Tier 0: empresa sempre explícita.
 */
final class NotaRepetida
{
    /** Campo do erro que a tela troca pelo botão "Lançar mesmo assim". */
    public const CAMPO = 'repetida';

    /** Chamar dentro da transação que grava a compra: trava o fornecedor, e dois lançamentos juntos esperam um pelo outro. */
    public function conferir(int $biz, int $fornecedorId, ?string $numero, bool $confirmou): void
    {
        DB::table('contacts')->where('business_id', $biz)->where('id', $fornecedorId)->lockForUpdate()->value('id');
        $n = self::numero($numero);
        if ($n === '' || $confirmou) {
            return;
        }
        // "NF-77", "000.077" e "77/1" (série) são a nota 77. Leitura com trava: enxerga a compra que outra pessoa acabou de gravar.
        $ref = DB::table('transactions')->where('business_id', $biz)->where('type', 'purchase')->where('contact_id', $fornecedorId)
            ->where(fn ($q) => $q->whereRaw("REPLACE(ref_no, '.', '') REGEXP ?", ['^[^0-9]*0*'.$n.'([-/ ]+[0-9]{1,3})?$'])->when(strlen($n) <= 9, fn ($w) => $w->orWhere('numero_nfe_entrada', (int) $n)))
            ->orderBy('id')->sharedLock()->value('ref_no');
        if ($ref !== null) {
            throw ValidationException::withMessages([self::CAMPO => "A compra {$ref} deste fornecedor já foi lançada."]);
        }
    }

    /** O número sem prefixo, pontos, zeros à esquerda e série. */
    private static function numero(?string $texto): string
    {
        return preg_match('/\d+/', str_replace('.', '', (string) $texto), $m) === 1 ? ltrim($m[0], '0') : '';
    }
}
