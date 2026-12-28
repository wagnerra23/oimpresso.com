<?php

declare(strict_types=1);

namespace App\Services\Suprimentos;

use App\Services\Loja\LojaException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O número de série digitado na venda (US-ESTOQUE-018). O texto mora em `sell_line_note`, onde o formulário antigo
 * sempre o pediu (`sell_line_description_help`); a ligação com a peça, em `estoque_series.sell_line_id`.
 *
 * Ligar e recusar dependem da regra `numero_de_serie`. Soltar não depende: item que deixou de existir ou venda desfeita
 * não segura peça. Tier 0: a empresa é a da venda gravada, nunca a do pedido.
 */
final class SeriesDaVenda
{
    public function __construct(private readonly RegrasDeSuprimentos $regras) {}

    /**
     * Leva o `imei_number` da tela para a observação do item, sem apagar a que já existe.
     *
     * @param  array<string, mixed>  $item  o item como veio no pedido
     * @param  string|null  $gravada  a observação no banco, quando o item já existe
     * @return array<string, mixed>
     */
    public static function textoDoItem(array $item, ?string $gravada = null): array
    {
        $serie = trim((string) ($item['imei_number'] ?? ''));
        $nota = trim((string) (array_key_exists('sell_line_note', $item) ? $item['sell_line_note'] : $gravada));
        if ($serie !== '') {
            $jaEsta = $nota === $serie || in_array($serie, self::numeros($nota), true);
            $item['sell_line_note'] = $jaEsta ? ($item['sell_line_note'] ?? $gravada) : ltrim("{$nota}\n{$serie}");
        }

        return $item;
    }

    /**
     * Os itens da venda como estão no banco, para comparar depois de gravar.
     *
     * @return Collection<int, \stdClass>
     */
    public function itens(int $vendaId): Collection
    {
        return DB::table('transaction_sell_lines')->where('transaction_id', $vendaId)->orderBy('id')
            ->get(['id', 'variation_id', 'quantity', 'sell_line_note'])->keyBy('id');
    }

    /**
     * Acerta as peças depois de gravar os itens. Só o que mudou conta: salvar sem mexer não liga nem solta nada.
     *
     * @param  Collection<int, \stdClass>|null  $antes  o que `itens()` devolveu antes de gravar; nulo = todo item conta como novo
     * @param  bool  $jaEraVenda  falso no orçamento que vira venda: aí todo número digitado é ligado
     */
    public function acertar(int $vendaId, ?Collection $antes = null, bool $jaEraVenda = false): void
    {
        $solta = $liga = $confere = [];
        foreach ($this->itens($vendaId) as $id => $item) {
            $velho = $antes?->get($id);
            $numeros = self::numeros($item->sell_line_note);
            $mesmoProduto = $velho !== null && (int) $velho->variation_id === (int) $item->variation_id;
            $velhos = $velho === null ? [] : self::numeros($velho->sell_line_note);
            if ($velho !== null && ! $mesmoProduto) {
                $solta[$id] = null; // trocou o produto: nenhuma peça do anterior fica
            } elseif (($sairam = array_values(array_diff($velhos, $numeros))) !== []) {
                $solta[$id] = $sairam;
            }
            $entraram = $mesmoProduto && $jaEraVenda ? array_values(array_diff($numeros, $velhos)) : $numeros;
            if ($entraram !== []) {
                $liga[$id] = $entraram;
            }
            if ($entraram !== [] || ($velho !== null && (float) $velho->quantity !== (float) $item->quantity)) {
                $confere[$id] = $item;
            }
        }
        if ($solta === [] && $confere === []) {
            return;
        }

        $venda = DB::table('transactions')->where('id', $vendaId)->first(['business_id', 'type', 'status']);
        if ($venda === null || $venda->type !== 'sell' || $venda->status !== 'final' || ! $this->regras->ligada((int) $venda->business_id, 'numero_de_serie')) {
            return;
        }
        $empresa = (int) $venda->business_id;

        // Primeiro solta tudo: trocar o número entre dois itens da mesma venda não pode ser recusado.
        foreach ($solta as $id => $numeros) {
            $this->solte($this->pecas($empresa)->where('sell_line_id', $id)->when($numeros !== null, fn (Builder $q) => $q->whereIn('numero', $numeros)));
        }
        foreach ($confere as $id => $item) {
            $this->ligue($empresa, $vendaId, $item, $liga[$id] ?? []);
        }
    }

    /**
     * Solta as peças da venda desfeita, ou só as dos itens informados.
     *
     * @param  list<int>|null  $itens
     */
    public function soltar(int $vendaId, ?array $itens = null): void
    {
        if (! Schema::hasTable('estoque_series')) {
            return;
        }
        $empresa = (int) DB::table('transactions')->where('id', $vendaId)->value('business_id');
        $ids = DB::table('transaction_sell_lines')->where('transaction_id', $vendaId)->when($itens !== null, fn (Builder $q) => $q->whereIn('id', $itens))->pluck('id');
        if ($ids->isNotEmpty()) {
            $this->solte($this->pecas($empresa)->whereIn('sell_line_id', $ids));
        }
    }

    /** @param  list<string>  $numeros */
    private function ligue(int $empresa, int $vendaId, \stdClass $item, array $numeros): void
    {
        // A trava faz a segunda venda da mesma peça esperar a primeira e ler o que ela gravou.
        $pecas = $numeros === [] ? collect() : $this->pecas($empresa)->where('variation_id', $item->variation_id)->whereIn('numero', $numeros)
            ->orderBy('id')->lockForUpdate()->get(['id', 'numero', 'sell_line_id']);
        foreach ($pecas as $peca) {
            if ((int) $peca->sell_line_id === (int) $item->id) {
                continue;
            }
            $dona = $peca->sell_line_id === null ? null : DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')
                ->where('l.id', $peca->sell_line_id)->where('t.business_id', $empresa)->where('t.status', 'final')->sharedLock()->first(['t.id', 't.invoice_no']);
            if ($dona !== null) {
                throw new LojaException((int) $dona->id === $vendaId
                    ? "O número de série {$peca->numero} está em dois itens desta venda. Deixe em um só."
                    : "O número de série {$peca->numero} já foi vendido na venda {$dona->invoice_no}. Confira o número; se a peça voltou, marque \"Voltou\" em Números de série.");
            }
            $this->pecas($empresa)->where('id', $peca->id)->update(['sell_line_id' => $item->id, 'updated_at' => now()]);
        }

        $ligadas = $this->pecas($empresa)->where('sell_line_id', $item->id)->count();
        $cabem = (int) floor((float) $item->quantity);
        if ($ligadas > $cabem) {
            throw new LojaException("Um item desta venda tem {$ligadas} números de série para {$cabem} peça(s). Tire o número da peça que não foi, ou marque \"Voltou\" em Números de série.");
        }
    }

    private function solte(Builder $pecas): void
    {
        $pecas->update(['sell_line_id' => null, 'updated_at' => now()]);
    }

    private function pecas(int $empresa): Builder
    {
        return DB::table('estoque_series')->where('business_id', $empresa);
    }

    /**
     * Um número por linha, ou separados por vírgula ou ponto e vírgula.
     *
     * @return list<string>
     */
    private static function numeros(?string $texto): array
    {
        $partes = array_map('trim', [(string) $texto, ...(preg_split('/[\r\n,;]+/', (string) $texto) ?: [])]);

        return array_values(array_unique(array_filter($partes, fn (string $n) => $n !== '' && mb_strlen($n) <= 120)));
    }
}
