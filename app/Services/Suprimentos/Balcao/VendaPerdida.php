<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Balcao;

use App\Services\Suprimentos\RegrasDeSuprimentos;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * O que o cliente pediu e a loja não tinha (US-AP-019, regra `venda_perdida`). Guarda o preço e o custo do dia, para o que
 * se perdeu não mudar quando o cadastro mudar. O mesmo cliente pedindo a mesma peça no mesmo mês conta uma vez: fica a
 * maior quantidade e quantas vezes ele perguntou. Sem cliente identificado, cada anotação conta.
 */
final class VendaPerdida
{
    public const REGRA = 'venda_perdida';

    /** Até quando um pedido perdido ainda pesa na compra. */
    public const DIAS = 30;

    public function __construct(private readonly RegrasDeSuprimentos $regras) {}

    public function ligada(int $empresa): bool
    {
        return $this->regras->ligada($empresa, self::REGRA);
    }

    /** @return bool verdadeiro se é um pedido novo; falso se este cliente já tinha pedido */
    public function anotar(int $empresa, int $loja, ?int $peca, string $descricao, float $quantidade, ?int $cliente, int $quem): bool
    {
        $descricao = mb_substr(trim($descricao), 0, 191);
        if ($quantidade <= 0) {
            throw new DomainException('Diga quantas peças faltaram.');
        }
        $cadastro = null;
        if ($peca !== null) {
            $cadastro = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $empresa)->where('v.id', $peca)
                ->first(['v.sell_price_inc_tax as preco', 'v.dpp_inc_tax as custo']) ?? throw new DomainException('Esta peça não é desta empresa.');
        } elseif ($descricao === '') {
            throw new DomainException('Escolha a peça ou escreva o que o cliente pediu.');
        }
        // O consumidor sem nome é o mesmo cadastro para todo mundo: juntar por ele esconderia pedidos de pessoas diferentes.
        if ($cliente !== null) {
            $c = DB::table('contacts')->where('business_id', $empresa)->where('id', $cliente)->first(['is_default']) ?? throw new DomainException('Este cliente não é desta empresa.');
            $cliente = (int) $c->is_default === 1 ? null : $cliente;
        }
        $oque = $peca !== null ? "v{$peca}" : 'd'.substr(sha1(Str::lower(Str::ascii($descricao))), 0, 16);
        $chave = $cliente === null ? 'a-'.Str::uuid() : "c{$cliente}-{$oque}-".now()->format('Ym');

        return DB::transaction(function () use ($empresa, $loja, $peca, $descricao, $quantidade, $cliente, $quem, $cadastro, $chave): bool {
            $novo = DB::table('vendas_perdidas')->insertOrIgnore([
                'business_id' => $empresa, 'location_id' => $loja, 'variation_id' => $peca, 'descricao' => $descricao === '' ? null : $descricao, 'contact_id' => $cliente,
                'quantidade' => $quantidade, 'preco' => $cadastro?->preco, 'custo' => $cadastro?->custo, 'chave' => $chave, 'created_by' => $quem, 'created_at' => now(), 'updated_at' => now(),
            ]) === 1;
            if (! $novo) {
                DB::table('vendas_perdidas')->where('business_id', $empresa)->where('chave', $chave)->update([
                    'quantidade' => DB::raw('GREATEST(quantidade, '.sprintf('%.4F', $quantidade).')'), 'vezes' => DB::raw('vezes + 1'), 'updated_at' => now(),
                ]);
            }

            return $novo;
        });
    }

    /**
     * Quanto faltou de cada peça em cada filial, no último mês, e ainda não foi pedido. Vazio com a regra desligada.
     *
     * @return array<string, float> "filial:variação" => quantidade
     */
    public function semPedido(int $empresa): array
    {
        if (! Schema::hasTable('vendas_perdidas') || ! $this->ligada($empresa)) {
            return [];
        }

        return DB::table('vendas_perdidas')->where('business_id', $empresa)->whereNotNull('variation_id')->whereNull('requisicao_id')->where('created_at', '>=', now()->subDays(self::DIAS))
            ->groupBy('location_id', 'variation_id')->selectRaw('location_id, variation_id, SUM(quantidade) as q')->get()
            ->mapWithKeys(fn (\stdClass $l) => [$l->location_id.':'.$l->variation_id => round((float) $l->q, 4)])->all();
    }
}
