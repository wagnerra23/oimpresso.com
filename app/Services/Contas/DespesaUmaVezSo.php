<?php

declare(strict_types=1);

namespace App\Services\Contas;

use App\Services\Estoque\Vez;
use App\Transaction;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * UC-DESPES-10: clicar de novo em Salvar devolve a despesa já gravada, sem outra despesa nem outra conta no Financeiro.
 *
 * Cada abertura da tela manda uma chave (`idempotency_key`). Mesma pessoa, mesma chave e mesmos campos = o mesmo envio.
 * Campo diferente, ou tela aberta de novo, é outra despesa: duas iguais lançadas de propósito são gravadas. Página aberta
 * antes desta regra não manda a chave: aí só os mesmos campos em poucos segundos contam como repetição.
 *
 * O envio repetido espera o primeiro terminar (`Vez`): se o primeiro falhou, ele grava. A marca fica em `app_idempotencia`,
 * na mesma transação da despesa. Tier 0: empresa e pessoa entram na busca.
 */
final class DespesaUmaVezSo
{
    public const SEGUNDOS_SEM_CHAVE = 20;

    private const ROTA = 'despesa';

    public function __construct(private readonly Vez $vez) {}

    /** O que identifica o envio. Tirar do pedido como ele chegou, antes de mudar qualquer campo. */
    public function marca(Request $request): string
    {
        $chave = $request->input('idempotency_key');
        $campos = $this->semArquivo($request->except(['_token', 'idempotency_key']));

        return (is_string($chave) && Str::isUuid($chave) ? 'tela:' : 'campos:').hash('sha256', json_encode([is_string($chave) && Str::isUuid($chave) ? $chave : null, $campos], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /** Pedir antes de abrir a transação, para enxergar o que o envio anterior gravou. */
    public function esperar(int $empresa, int $pessoa, string $marca): bool
    {
        return $this->vez->pegar([$this->fila($empresa, $pessoa, $marca)]);
    }

    public function soltar(int $empresa, int $pessoa, string $marca): void
    {
        $this->vez->soltar([$this->fila($empresa, $pessoa, $marca)]);
    }

    /** A despesa que este mesmo envio já gravou. Excluída depois, não conta. */
    public function jaGravada(int $empresa, int $pessoa, string $marca): ?Transaction
    {
        $id = DB::table('app_idempotencia')->where($this->quem($empresa, $pessoa, $marca))
            ->when(str_starts_with($marca, 'campos:'), fn ($q) => $q->where('created_at', '>=', now()->subSeconds(self::SEGUNDOS_SEM_CHAVE)))
            ->value('transaction_id');

        return $id === null ? null : Transaction::where('business_id', $empresa)->whereIn('type', ['expense', 'expense_refund'])->find($id);
    }

    /** Dentro da transação que grava a despesa. */
    public function anotar(int $empresa, int $pessoa, string $marca, int $despesa): void
    {
        DB::table('app_idempotencia')->updateOrInsert($this->quem($empresa, $pessoa, $marca),
            ['hash_corpo' => hash('sha256', $marca), 'transaction_id' => $despesa, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return array{business_id: int, user_id: int, rota: string, chave: string} */
    private function quem(int $empresa, int $pessoa, string $marca): array
    {
        return ['business_id' => $empresa, 'user_id' => $pessoa, 'rota' => self::ROTA, 'chave' => $marca];
    }

    /** O nome de uma fila no MySQL tem até 64 letras. */
    private function fila(int $empresa, int $pessoa, string $marca): string
    {
        return "despesa:{$empresa}:".sha1($pessoa.'|'.$marca);
    }

    /** Arquivo não vira JSON: entra o nome e o tamanho. */
    private function semArquivo(mixed $valor): mixed
    {
        if ($valor instanceof UploadedFile) {
            return [$valor->getClientOriginalName(), $valor->getSize()];
        }

        return is_array($valor) ? array_map(fn ($v) => $this->semArquivo($v), $valor) : $valor;
    }
}
