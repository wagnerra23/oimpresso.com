<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\BusinessLocation;
use Illuminate\Support\Facades\Log;

/**
 * Quem grava só pode gravar em loja sua. As listas já escondiam as outras lojas, mas o servidor aceitava
 * qualquer `location_id` que viesse no pedido.
 *
 * Duas conferências:
 *  - loja de outra empresa: sempre recusada (Tier 0, ADR 0093);
 *  - loja da empresa fora da permissão do usuário: recusada só com a chave `conferir_loja_ao_gravar`. Sem ela
 *    grava como antes e deixa um aviso no registro, para a empresa ver quem seria barrado antes de ligar.
 */
final class LojaDoUsuario
{
    public const MENSAGEM = 'Você não tem permissão para gravar nesta loja. Escolha uma loja sua ou peça o acesso ao responsável.';

    public function __construct(private readonly RegrasDaLoja $regras) {}

    /** Mensagem da recusa, ou nulo se pode gravar. Basta uma das `$lojas` ser do usuário; todas têm de ser da empresa. */
    public function recusa(int $businessId, string $operacao, mixed ...$lojas): ?string
    {
        $lojas = array_values(array_unique(array_filter(array_map('intval', $lojas))));
        if ($lojas === []) {
            return null; // sem loja informada, ou lançamento que não é da empresa: quem recusa é a rota
        }
        if (! $this->daEmpresa($businessId, $lojas)) {
            return self::MENSAGEM;
        }

        $permitidas = auth()->user()->permitted_locations($businessId);
        if ($permitidas === 'all' || array_intersect($lojas, array_map('intval', (array) $permitidas)) !== []) {
            return null;
        }
        if ($this->regras->ligada($businessId, 'conferir_loja_ao_gravar')) {
            return self::MENSAGEM;
        }
        Log::warning('Gravação em loja sem permissão do usuário (chave conferir_loja_ao_gravar desligada)', [
            'business_id' => $businessId, 'user_id' => (int) auth()->id(), 'location_id' => $lojas[0], 'operacao' => $operacao,
        ]);

        return null;
    }

    /** Pela venda, compra ou devolução já gravada: a loja é a dela, não a que veio no pedido. */
    public function recusaDaConta(int $businessId, string $operacao, mixed $conta): ?string
    {
        return $this->recusa($businessId, $operacao, \App\Transaction::where('business_id', $businessId)->whereKey($conta)->value('location_id'));
    }

    /** O mesmo, para as rotas que recusam com 403. */
    public function exigir(int $businessId, string $operacao, mixed ...$lojas): void
    {
        $recusa = $this->recusa($businessId, $operacao, ...$lojas);
        if ($recusa !== null) {
            abort(403, $recusa);
        }
    }

    /**
     * As lojas da empresa que o usuário pode usar, para as telas que somam ou comparam lojas.
     *
     * @return array<int, string> id => nome, em ordem de nome
     */
    public function lojas(int $businessId, bool $soAtivas = true): array
    {
        $permitidas = auth()->user()->permitted_locations($businessId);

        return BusinessLocation::query()->where('business_id', $businessId)->when($soAtivas, fn ($q) => $q->where('is_active', 1))
            ->when($permitidas !== 'all', fn ($q) => $q->whereIn('id', (array) $permitidas))
            ->orderBy('name')->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();
    }

    /** @param  list<int>  $lojas */
    public function daEmpresa(int $businessId, array $lojas): bool
    {
        $lojas = array_unique(array_filter($lojas));

        return $lojas === [] || BusinessLocation::query()->where('business_id', $businessId)->whereIn('id', $lojas)->count() === count($lojas);
    }
}
