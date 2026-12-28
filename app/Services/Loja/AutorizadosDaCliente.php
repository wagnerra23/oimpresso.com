<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Services\Sells\PlanoDeParcelasInvalido;
use App\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Quem pode comprar na ficha da cliente (chave `crediario`): nome, parentesco e os 4 últimos dígitos do
 * documento. O documento inteiro nunca chega ao banco: a validação recusa mais que 4 caracteres.
 *
 * Tier 0 (ADR 0093): empresa e cliente em toda leitura e escrita.
 */
final class AutorizadosDaCliente
{
    /** 4 dígitos; o RG pode terminar em X. */
    public const DOC_FINAL = '/^\d{3}[\dXx]$/';

    public static function disponivel(): bool
    {
        return Schema::hasTable('contact_autorizados') && Schema::hasTable('venda_retiradas');
    }

    /** @return list<array{id: int, nome: string, parentesco: string|null, doc_final: string|null}> */
    public function da(int $businessId, int $contactId): array
    {
        if (! self::disponivel()) {
            return [];
        }

        return DB::table('contact_autorizados')->where('business_id', $businessId)->where('contact_id', $contactId)
            ->whereNull('deleted_at')->orderBy('nome')->get(['id', 'nome', 'parentesco', 'doc_final'])
            ->map(fn ($r) => ['id' => (int) $r->id, 'nome' => (string) $r->nome,
                'parentesco' => $r->parentesco, 'doc_final' => $r->doc_final])->values()->all();
    }

    public function incluir(int $businessId, int $contactId, string $nome, ?string $parentesco, ?string $docFinal, int $userId): int
    {
        return (int) DB::table('contact_autorizados')->insertGetId([
            'business_id' => $businessId, 'contact_id' => $contactId, 'nome' => trim($nome),
            'parentesco' => $parentesco, 'doc_final' => $docFinal === null ? null : mb_strtoupper($docFinal),
            'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Sai da ficha; as vendas que a pessoa retirou seguem com o nome dela. */
    public function remover(int $businessId, int $contactId, int $id): bool
    {
        return DB::table('contact_autorizados')->where('business_id', $businessId)->where('contact_id', $contactId)
            ->where('id', $id)->whereNull('deleted_at')->update(['deleted_at' => now(), 'updated_at' => now()]) === 1;
    }

    /** Guarda na venda quem retirou. Vazio = a própria cliente. Pessoa de outra ficha ou empresa recusa a venda. */
    public function registrarRetirada(Transaction $venda, mixed $autorizadoId): void
    {
        if (! is_scalar($autorizadoId) || (int) $autorizadoId < 1 || ! self::disponivel()) {
            return;
        }
        $empresa = (int) $venda->business_id;
        $pessoa = DB::table('contact_autorizados')->where('business_id', $empresa)->where('contact_id', $venda->contact_id)
            ->where('id', (int) $autorizadoId)->whereNull('deleted_at')->first();
        if ($pessoa === null) {
            throw new PlanoDeParcelasInvalido('Esta pessoa não está autorizada a comprar na ficha desta cliente.');
        }
        DB::table('venda_retiradas')->updateOrInsert(
            ['business_id' => $empresa, 'transaction_id' => (int) $venda->id],
            ['autorizado_id' => (int) $pessoa->id, 'nome' => $pessoa->nome, 'parentesco' => $pessoa->parentesco,
                'doc_final' => $pessoa->doc_final, 'created_at' => now(), 'updated_at' => now()],
        );
    }

    /** @return array{nome: string, parentesco: string|null, doc_final: string|null}|null */
    public function quemRetirou(int $businessId, int $transactionId): ?array
    {
        if (! self::disponivel()) {
            return null;
        }
        $r = DB::table('venda_retiradas')->where('business_id', $businessId)->where('transaction_id', $transactionId)->first();

        return $r === null ? null : ['nome' => (string) $r->nome, 'parentesco' => $r->parentesco, 'doc_final' => $r->doc_final];
    }
}
