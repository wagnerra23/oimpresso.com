<?php

declare(strict_types=1);

namespace App\Services\Estoque;

use App\BusinessLocation;
use App\Contact;
use App\Utils\Util;
use App\Variation;
use Illuminate\Validation\ValidationException;

/**
 * US-ESTOQUE-006: a conferência de entrada de tudo que mexe no estoque pelo formulário (compra, pedido,
 * requisição, ajuste, transferência, estoque inicial, ordem de fabricação).
 *
 * Antes cada tela conferia uma parte e só no navegador. Aqui a regra é uma só, no servidor e ANTES de
 * qualquer gravação: a filial é desta empresa e o usuário pode usá-la, o produto e o fornecedor são desta
 * empresa, a quantidade é maior que zero, o custo não é negativo e o total fecha com os itens (ADR 0093).
 *
 * A recusa é uma `ValidationException` (volta à tela com o erro do campo; em AJAX, 422) e também vai no
 * `status` da sessão, que é onde as telas antigas mostram o aviso. Chamar FORA do try das telas.
 */
final class PortaDoMovimento
{
    public function __construct(private readonly Util $util) {}

    /** A filial é desta empresa e, com `$exigirPermissao`, está entre as que o usuário pode usar. */
    public function filial(int $businessId, mixed $locationId, string $campo = 'location_id', bool $exigirPermissao = true): int
    {
        $id = is_scalar($locationId) ? (int) $locationId : 0;
        if ($id <= 0 || ! BusinessLocation::where('business_id', $businessId)->whereKey($id)->exists()) {
            $this->recusar($campo, 'Filial não encontrada nesta empresa.');
        }
        if ($exigirPermissao) {
            $user = auth()->user();
            $permitidas = $user?->can('superadmin') ? 'all' : $user?->permitted_locations($businessId);
            if ($permitidas !== 'all' && ! in_array($id, array_map('intval', (array) $permitidas), true)) {
                $this->recusar($campo, 'Você não tem acesso a esta filial.');
            }
        }

        return $id;
    }

    public function contato(int $businessId, mixed $contactId, string $campo = 'contact_id'): void
    {
        $id = is_scalar($contactId) ? (int) $contactId : 0;
        if ($id <= 0 || ! Contact::where('business_id', $businessId)->whereKey($id)->exists()) {
            $this->recusar($campo, 'Fornecedor não encontrado neste negócio.');
        }
    }

    /** @param array<string, string> $aceitas */
    public function situacao(mixed $situacao, array $aceitas, string $campo = 'status'): void
    {
        if (! is_string($situacao) || ! array_key_exists($situacao, $aceitas)) {
            $this->recusar($campo, 'Situação inválida.');
        }
    }

    /**
     * Itens do formulário: ao menos um, cada variação de um produto desta empresa (e o produto é o dela),
     * quantidade maior que zero e nenhum dos `$custos` negativo.
     *
     * @param  list<string>  $custos  campos de valor de cada item
     */
    public function itens(int $businessId, mixed $itens, string $campo, array $custos = []): void
    {
        if (! is_array($itens) || $itens === []) {
            $this->recusar($campo, 'Adicione ao menos um item.');
        }
        $ids = [];
        foreach ($itens as $i => $item) {
            if (! is_array($item) || ! is_scalar($item['variation_id'] ?? null) || (int) $item['variation_id'] <= 0) {
                $this->recusar("{$campo}.{$i}.variation_id", 'Há item sem produto do cadastro.');
            }
            $ids[] = (int) $item['variation_id'];
        }
        $produtoDa = Variation::query()->join('products', 'products.id', '=', 'variations.product_id')
            ->where('products.business_id', $businessId)->whereIn('variations.id', array_unique($ids))
            ->pluck('variations.product_id', 'variations.id');

        foreach ($itens as $i => $item) {
            $produto = $produtoDa[(int) $item['variation_id']] ?? null;
            if ($produto === null || (int) ($item['product_id'] ?? 0) !== (int) $produto) {
                $this->recusar("{$campo}.{$i}.variation_id", 'Produto não encontrado nesta empresa.');
            }
            if ($this->numero($item['quantity'] ?? null) <= 0) {
                $this->recusar("{$campo}.{$i}.quantity", 'A quantidade precisa ser maior que zero.');
            }
            foreach ($custos as $custo) {
                if ($this->numero($item[$custo] ?? null) < 0) {
                    $this->recusar("{$campo}.{$i}.{$custo}", 'O custo não pode ser negativo.');
                }
            }
        }
    }

    /**
     * O total que veio da tela fecha com os itens: Σ quantidade × custo com imposto − desconto + imposto +
     * frete + despesas. Não troca o número de ninguém: recusa quando a diferença passa do que o
     * arredondamento do custo unitário explica (meio centavo por unidade, mais cinco centavos).
     *
     * @param  array<string, mixed>  $entrada  corpo do formulário de compra ou de pedido
     */
    public function totalDaCompra(array $entrada, string $campo = 'final_total'): void
    {
        $soma = 0.0;
        $folga = 0.05;
        foreach ((array) ($entrada['purchases'] ?? []) as $item) {
            $qtd = $this->numero($item['quantity'] ?? null);
            $soma += $qtd * $this->numero($item['purchase_price_inc_tax'] ?? null);
            $folga += $qtd * 0.005;
        }
        $desconto = $this->numero($entrada['discount_amount'] ?? null);
        if (($entrada['discount_type'] ?? null) === 'percentage') {
            $desconto = $soma * $desconto / 100;
        } elseif (($entrada['discount_type'] ?? null) !== 'fixed') {
            $desconto = 0.0;
        }
        $extras = $this->numero($entrada['tax_amount'] ?? null) + $this->numero($entrada['shipping_charges'] ?? null);
        for ($n = 1; $n <= 4; $n++) {
            $extras += $this->numero($entrada["additional_expense_value_{$n}"] ?? null);
        }
        $esperado = $soma - $desconto + $extras;
        if (abs($this->numero($entrada[$campo] ?? null) - $esperado) > $folga) {
            $this->recusar($campo, 'O total não fecha com os itens: a soma dá '.number_format($esperado, 2, ',', '.').'. Confira e salve de novo.');
        }
    }

    public function numero(mixed $valor): float
    {
        return is_scalar($valor) ? (float) $this->util->num_uf($valor) : 0.0;
    }

    /** @throws ValidationException */
    public function recusar(string $campo, string $mensagem): never
    {
        if (request()->hasSession()) {
            session()->flash('status', ['success' => 0, 'msg' => $mensagem]);
        }
        throw ValidationException::withMessages([$campo => $mensagem]);
    }
}
