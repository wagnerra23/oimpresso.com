<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Support\Facades\DB;

/**
 * Pack de fábrica (chave `pack_na_compra`): quantas peças de cada tamanho vêm na caixa ("1P-2M-2G-1GG").
 * O pack não é produto nem tem estoque: na compra ele só preenche a grade (caixas × peças do tamanho, na cor escolhida),
 * e o que entra são peças. Tier 0: packs só da empresa.
 */
final class PacksDaLoja
{
    public const REGRA = 'pack_na_compra';

    public function __construct(private readonly RegrasDaLoja $regras) {}

    /** Vazio com a chave desligada: a tela da compra nem mostra a opção. */
    public function paraEscolher(int $businessId): array
    {
        return $this->regras->ligada($businessId, self::REGRA) ? $this->todos($businessId) : [];
    }

    /** @return list<array{id: int, nome: string, pecas: int, composicao: list<array{tamanho: string, pecas: int}>}> */
    public function todos(int $businessId): array
    {
        return DB::table('loja_packs')->where('business_id', $businessId)->orderBy('nome')->get()->map(function (object $p) {
            $composicao = array_map(fn (array $c) => ['tamanho' => (string) $c['tamanho'], 'pecas' => (int) $c['pecas']], json_decode((string) $p->composicao, true));

            return ['id' => (int) $p->id, 'nome' => (string) $p->nome, 'pecas' => array_sum(array_column($composicao, 'pecas')), 'composicao' => $composicao];
        })->all();
    }

    /** @param  list<array{tamanho: string, pecas: int}>  $composicao */
    public function gravar(int $businessId, int $userId, ?int $id, string $nome, array $composicao): void
    {
        $dados = ['nome' => $nome, 'composicao' => json_encode($composicao, JSON_UNESCAPED_UNICODE), 'updated_at' => now()];
        if ($id === null) {
            DB::table('loja_packs')->insert($dados + ['business_id' => $businessId, 'created_by' => $userId, 'created_at' => now()]);

            return;
        }
        abort_if(DB::table('loja_packs')->where('business_id', $businessId)->where('id', $id)->update($dados) === 0, 404);
    }

    /** As compras já lançadas não mudam: nelas o pack já virou peças. */
    public function excluir(int $businessId, int $id): void
    {
        abort_if(DB::table('loja_packs')->where('business_id', $businessId)->where('id', $id)->delete() === 0, 404);
    }
}
