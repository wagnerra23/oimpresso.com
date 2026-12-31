<?php

declare(strict_types=1);

namespace App\Services\Suprimentos;

use App\Exceptions\PurchaseSellMismatch;
use App\Transaction;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * US-ESTOQUE-020: o local que não vende e não repõe (depósito de defeito). Única porta da decisão; quem vende, repõe ou
 * sugere só pergunta aqui.
 *
 *  - não vende: `daVenda` (chamado pelo próprio documento, seja qual for a tela, a importação ou a API) recusa a venda e o
 *    pedido de venda novos, a troca para este local e o orçamento que vira venda; `itensAntes` e `naoAumentou` recusam
 *    pôr mais peças na venda que já existe;
 *  - não repõe: `locais` diz o que tirar do mínimo, do plano, da previsão e das sugestões de transferência.
 *
 * Seguem livres: ver, receber, cancelar e devolver a venda antiga; receber devolução, ajuste, transferência e compra;
 * devolver ao fornecedor. O saldo e o valor não mudam. Sem a regra ligada, nenhum local está fora.
 * Tier 0 (ADR 0093): a empresa é sempre explícita.
 */
final class LocalForaDaVenda
{
    public const REGRA = 'local_que_nao_vende';

    public const TABELA = 'estoque_locais_fora_da_venda';

    private const VENDEM = ['sell', 'sales_order'];

    public function __construct(private readonly RegrasDeSuprimentos $regras) {}

    /** @return list<int> os locais marcados desta empresa; vazio com a regra desligada */
    public function locais(int $empresa): array
    {
        return $empresa <= 0 || ! $this->regras->ligada($empresa, self::REGRA) ? []
            : DB::table(self::TABELA)->where('business_id', $empresa)->orderBy('location_id')->pluck('location_id')->map(fn ($id): int => (int) $id)->values()->all();
    }

    /** O motivo da recusa, para a tela; nulo = pode vender. */
    public function recusa(int $empresa, int $local): ?string
    {
        if ($local <= 0 || ! in_array($local, $this->locais($empresa), true)) {
            return null;
        }
        $nome = (string) DB::table('business_locations')->where('business_id', $empresa)->where('id', $local)->value('name');

        return "A loja {$nome} está marcada como \"não vende\". Venda de outra loja, ou transfira antes a peça para uma loja que vende.";
    }

    /**
     * Tira da lista de escolha o que não vende.
     *
     * @param  iterable<int, mixed>  $locais  id => qualquer coisa
     * @return Collection<int, mixed>
     */
    public function soOsQueVendem(int $empresa, iterable $locais): Collection
    {
        return collect($locais)->except($this->locais($empresa));
    }

    /** O documento de venda nasceu ou mudou. Só recusa o que passa a vender daqui; o resto da venda antiga segue como era. */
    public function daVenda(Transaction $t): void
    {
        if (! in_array($t->getAttribute('type'), self::VENDEM, true)) {
            return;
        }
        $passaAVender = ! $t->exists || $t->isDirty('location_id') || ($t->getAttribute('status') === 'final' && $t->getOriginal('status') !== 'final');
        $recusa = $passaAVender ? $this->recusa((int) $t->getAttribute('business_id'), (int) $t->getAttribute('location_id')) : null;
        if ($recusa !== null) {
            throw new PurchaseSellMismatch($recusa);
        }
    }

    /**
     * Quanto a venda tinha de cada produto, antes de gravar os itens. Nulo = nem a venda nem o local informado estão fora.
     *
     * @return array<int, float>|null variação => quantidade
     */
    public function itensAntes(int $empresa, int $venda, int $local): ?array
    {
        $fora = $this->locais($empresa);
        if ($fora === []) {
            return null;
        }
        // O estoque sai do local informado pelo formulário, que pode não ser o da venda.
        $daVenda = (int) DB::table('transactions')->where('business_id', $empresa)->where('id', $venda)->value('location_id');

        return array_intersect([$daVenda, $local], $fora) === [] ? null : $this->quantidades($venda);
    }

    /** Venda efetivada ou pedido num local que não vende: pode diminuir, tirar item e mudar preço; não pode levar mais. @param array<int, float>|null $antes de `itensAntes` */
    public function naoAumentou(int $venda, ?array $antes): void
    {
        if ($antes === null) {
            return;
        }
        $t = DB::table('transactions')->where('id', $venda)->first(['type', 'status']);
        if ($t === null || ! in_array($t->type, self::VENDEM, true)) {
            return; // a transferência também grava itens de saída, e mandar peça para lá é livre
        }
        if ($t->type === 'sell' && $t->status !== 'final') {
            return; // orçamento e rascunho não tiram do estoque; quando virarem venda, `daVenda` recusa
        }
        foreach ($this->quantidades($venda) as $variacao => $quantidade) {
            if ($quantidade > ($antes[$variacao] ?? 0.0) + 0.00005) {
                throw new PurchaseSellMismatch('Esta venda é de uma loja marcada como "não vende": dá para tirar itens, mas não para levar mais. Faça uma venda nova em outra loja.', $variacao);
            }
        }
    }

    /** @return array<int, float> */
    private function quantidades(int $venda): array
    {
        return DB::table('transaction_sell_lines')->where('transaction_id', $venda)->groupBy('variation_id')
            ->selectRaw('variation_id, SUM(quantity) as q')->pluck('q', 'variation_id')->map(fn ($q): float => (float) $q)->all();
    }
}
