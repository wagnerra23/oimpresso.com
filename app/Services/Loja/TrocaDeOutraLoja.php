<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Transaction;
use App\User;
use Illuminate\Support\Facades\DB;

/**
 * Trocar em uma loja o que a cliente comprou em outra (caso M05, chave `troca_de_outra_loja`, UC-VLOJ-405 a 407).
 *
 * Quem só tem a loja B digita o número que está no papel da cliente. A venda da loja A fica liberada para esta pessoa, só
 * nesta sessão e só na tela de devolução; a lista de vendas da A continua fechada. A peça entra no estoque da loja que
 * recebe: a única da pessoa ou, para quem tem mais de uma, a que ela escolhe antes de abrir a devolução.
 *
 * Tier 0: só vendas da empresa da sessão.
 */
final class TrocaDeOutraLoja
{
    public const CHAVE = 'troca_de_outra_loja';

    private const SESSAO = 'vendas_de_outra_loja';

    public function __construct(private readonly RegrasDaLoja $regras) {}

    /**
     * Acha pelo número exato, em qualquer loja da empresa, e libera. Número repetido em duas lojas: devolve as duas para a
     * pessoa escolher pela loja e data que estão no papel.
     *
     * @return list<array{id: int, numero: string, data: string, loja: string}>
     */
    public function achar(int $biz, string $numero, User $user): array
    {
        $numero = trim($numero);
        $vendas = $numero === '' ? collect() : DB::table('transactions as t')->join('business_locations as l', 'l.id', '=', 't.location_id')
            ->where('t.business_id', $biz)->where('t.type', 'sell')->where('t.status', 'final')->where('t.invoice_no', $numero)
            ->orderByDesc('t.transaction_date')->limit(5)->get(['t.id', 't.invoice_no', 't.transaction_date', 'l.name as loja']);
        if ($vendas->isEmpty()) {
            throw new LojaException('Nenhuma venda com este número. Confira o número no cupom ou na nota da cliente.');
        }
        $liberadas = (array) session(self::SESSAO, []);
        foreach ($vendas as $v) {
            $liberadas[(int) $v->id] = $biz;
        }
        session([self::SESSAO => array_slice($liberadas, -20, null, true)]);
        foreach (Transaction::query()->where('business_id', $biz)->whereIn('id', $vendas->pluck('id'))->get() as $venda) {
            activity()->performedOn($venda)->causedBy($user)->withProperties(['business_id' => $biz])->log('aberta_para_troca_em_outra_loja');
        }

        return $vendas->map(fn (object $v) => ['id' => (int) $v->id, 'numero' => (string) $v->invoice_no,
            'data' => substr((string) $v->transaction_date, 0, 10), 'loja' => (string) $v->loja])->values()->all();
    }

    public function liberada(int $biz, int $vendaId): bool
    {
        return (((array) session(self::SESSAO, []))[$vendaId] ?? null) === $biz && $this->regras->ligada($biz, self::CHAVE);
    }

    /**
     * A loja que recebe a peça, quando não é a da venda. Quem tem mais de uma loja (a dona, a gerente da rede) diz em qual está
     * (`$escolhida`, UC-VLOJ-753); sem escolher, é a loja da pessoa, ou nulo quando a venda é de loja dela.
     */
    public function lojaQueRecebe(int $biz, Transaction $venda, ?int $escolhida = null): ?int
    {
        if ($escolhida !== null) {
            abort_unless($this->regras->ligada($biz, self::CHAVE) && isset(app(LojaDoUsuario::class)->lojas($biz)[$escolhida]), 404);

            return $escolhida === (int) $venda->location_id ? null : $escolhida;
        }
        $permitidas = auth()->user()->permitted_locations($biz);
        if ($permitidas === 'all' || in_array((int) $venda->location_id, array_map('intval', (array) $permitidas), true)) {
            return null;
        }
        $ids = array_keys(app(LojaDoUsuario::class)->lojas($biz));

        return $ids[0] ?? null;
    }
}
