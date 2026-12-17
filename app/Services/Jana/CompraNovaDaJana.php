<?php

declare(strict_types=1);

namespace App\Services\Jana;

use App\Product;
use Illuminate\Support\Facades\DB;

/**
 * A compra nova que a Jana preencheu pela conversa, aberta na tela de compra (`/purchases/create`) para a pessoa
 * conferir e salvar (UC-JUNICA-36: estoque). É a decisão "Comprar 2 rolos de lona" do protótipo
 * (`prototipo-ui/cowork/Wagner/jana-tela-unica.html`, Compras › Pedidos). A mudança é o formulário: a tela é a de
 * sempre e o Salvar é o mesmo `POST /purchases`.
 *
 * O rascunho fica em `jana_rascunhos` (tipo {@see self::TIPO}, `registro_id` 0: a compra ainda não existe), com UM
 * campo `compra`: o fornecedor e os itens (produto e quantidade). Nenhum valor vem do rascunho: o custo entra pelo
 * mesmo caminho da busca de produtos da tela (UC-PURCRE-09), e o total é o que a tela calcula (regra mestre de valor
 * e estoque). O estoque só muda no Salvar, pela situação que a pessoa escolher na tela.
 *
 * Só a empresa e a pessoa do rascunho (Tier 0, ADR 0093): fornecedor e produto são relidos na empresa com a regra da
 * tela (produto ativo e com controle de estoque, como `getProducts`); o que saiu do cadastro não entra.
 */
final class CompraNovaDaJana
{
    public const TIPO = 'compra_nova';

    /**
     * Guarda a compra que a Jana preencheu, substituindo o rascunho aberto anterior desta pessoa. Só ids e quantidades.
     * Devolve o id, que abre a tela em `/purchases/create?rascunho={id}`.
     *
     * @param  list<array<string, mixed>>  $itens  produto (`product_id`) e quantidade (`quantidade`)
     */
    public function guardar(int $businessId, int $userId, ?int $fornecedorId, array $itens, ?string $motivo): int
    {
        $soIds = array_values(array_map(fn (array $i): array => [
            'product_id' => (int) ($i['product_id'] ?? 0),
            'quantidade' => round(max(0.0, (float) ($i['quantidade'] ?? 0)), 4),
        ], array_filter($itens, 'is_array')));

        return app(RascunhosAoLado::class)->guardar($businessId, $userId, self::TIPO, 0, [
            ['campo' => 'compra', 'fornecedor_id' => (int) ($fornecedorId ?? 0), 'itens' => $soIds],
        ], $motivo);
    }

    /**
     * O rascunho aberto desta pessoa, no formato que a tela preenche, ou `null` se o id não é o rascunho aberto dela
     * nesta empresa. Item com produto fora da regra da tela ou sem quantidade fica de fora.
     *
     * @phpstan-impure
     *
     * @return array{id: int, motivo: string|null, fornecedor: array{id: int, nome: string}|null, itens: list<array{product_id: int, label: string, quantidade: float}>}|null
     */
    public function paraTela(int $businessId, int $userId, int $rascunhoId): ?array
    {
        if ($businessId <= 0 || $userId <= 0 || $rascunhoId <= 0) {
            return null;
        }
        $r = app(RascunhosAoLado::class)->aberto($businessId, $userId, self::TIPO, 0);
        if ($r === null || $r['id'] !== $rascunhoId) {
            return null;
        }
        $compra = collect($r['campos'])->firstWhere('campo', 'compra') ?? [];
        $pedidos = array_values(array_filter((array) ($compra['itens'] ?? []), fn ($i) => is_array($i) && (float) ($i['quantidade'] ?? 0) > 0));
        $nomes = Product::where('business_id', $businessId)
            ->active()
            ->where('enable_stock', 1)
            ->whereIn('id', array_map(fn (array $i) => (int) ($i['product_id'] ?? 0), $pedidos))
            ->pluck('name', 'id')
            ->all();

        $itens = [];
        foreach ($pedidos as $i) {
            $id = (int) ($i['product_id'] ?? 0);
            if (isset($nomes[$id])) {
                $itens[] = ['product_id' => $id, 'label' => (string) $nomes[$id], 'quantidade' => round((float) $i['quantidade'], 4)];
            }
        }

        return [
            'id' => $r['id'],
            'motivo' => $r['motivo'],
            'fornecedor' => $this->fornecedor($businessId, (int) ($compra['fornecedor_id'] ?? 0)),
            'itens' => $itens,
        ];
    }

    /** @return array{id: int, nome: string}|null */
    private function fornecedor(int $businessId, int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $c = DB::table('contacts')->where('business_id', $businessId)->where('id', $id)
            ->whereIn('type', ['supplier', 'both'])->whereNull('deleted_at')->first(['id', 'name', 'supplier_business_name']);
        if ($c === null) {
            return null;
        }
        $nome = trim((string) ($c->supplier_business_name ?: $c->name));

        return ['id' => (int) $c->id, 'nome' => $nome];
    }
}
