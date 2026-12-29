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
    public function __construct(private readonly RegrasDeSuprimentos $regras, private readonly SeriesDaOs $daOs) {}

    /**
     * Leva o `imei_number` da tela para a observação do item, sem apagar a que já existe.
     *
     * @param  array<string, mixed>  $item  o item como veio no pedido
     * @param  string|null  $gravada  a observação no banco, quando o item já existe
     * @return array<string, mixed>
     */
    public static function textoDoItem(array $item, ?string $gravada = null): array
    {
        // Com anexo, o navegador manda a quebra de linha como CRLF; o banco tem LF. É o mesmo texto.
        $serie = self::texto($item['imei_number'] ?? '');
        $nota = self::texto(array_key_exists('sell_line_note', $item) ? $item['sell_line_note'] : $gravada);
        if ($serie !== '') {
            $jaEsta = $nota === $serie || in_array($serie, self::numeros($nota), true);
            $item['sell_line_note'] = $jaEsta ? ($item['sell_line_note'] ?? $gravada) : ltrim("{$nota}\n{$serie}");
        }

        return $item;
    }

    /**
     * O pedido muda a observação de algum item gravado? É o que a venda travada recusa, porque o caminho dela não grava
     * os itens e responderia "salvo". Não depende da regra: o texto se perderia do mesmo jeito.
     *
     * @param  array<int|string, mixed>  $produtos  os itens como vieram no pedido
     */
    public function mudaNoPedido(int $vendaId, array $produtos): bool
    {
        $gravados = $this->itens($vendaId);
        foreach ($produtos as $p) {
            $item = is_array($p) ? $gravados->get((int) ($p['transaction_sell_lines_id'] ?? 0)) : null;
            if ($item === null) {
                continue;
            }
            $novo = self::textoDoItem($p, $item->sell_line_note);
            if (array_key_exists('sell_line_note', $novo) && self::texto($novo['sell_line_note']) !== self::texto($item->sell_line_note)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Marca na busca da venda os produtos que já têm peça registrada, para a tela pedir o número também quando o
     * cadastro não marca "controla série". Uma consulta por busca, e nenhuma com a regra desligada.
     *
     * @param  Collection<int, \App\Product>  $linhas  de `ProductUtil::filterProduct`
     */
    public function naBusca(int $empresa, Collection $linhas): void
    {
        if ($linhas->isEmpty() || ! $this->regras->ligada($empresa, 'numero_de_serie')) {
            return;
        }
        $comPeca = $this->pecas($empresa)->whereIn('variation_id', $linhas->pluck('variation_id')->unique()->values())->distinct()->pluck('variation_id')->flip();
        foreach ($linhas as $linha) {
            if ($comPeca->has((int) $linha->getAttribute('variation_id'))) {
                $linha->setAttribute('pede_serie', 1);
            }
        }
    }

    /**
     * O que foi digitado agora e não está em Números de série deste produto. Só avisa; a venda já foi gravada.
     * Só fala de produto que pede série ou já tem peça registrada, e de texto com algum dígito: o resto é observação.
     *
     * @param  Collection<int, \stdClass>|null  $antes  como em `acertar()`
     */
    public function aviso(int $vendaId, ?Collection $antes = null, bool $jaEraVenda = false): ?string
    {
        $empresa = $this->empresaComRegra($vendaId);
        if ($empresa === null) {
            return null;
        }
        $faltam = [];
        foreach ($this->itens($vendaId) as $id => $item) {
            $velho = $jaEraVenda ? $antes?->get($id) : null;
            $velhos = $velho !== null && (int) $velho->variation_id === (int) $item->variation_id ? self::partes($velho->sell_line_note) : [];
            $novos = array_filter(array_diff(self::partes($item->sell_line_note), $velhos), fn (string $n) => preg_match('/\d/', $n) === 1);
            if ($novos === [] || ! $this->pedeSerie($empresa, (int) $item->variation_id)) {
                continue;
            }
            $registrados = $this->registrados($empresa, (int) $item->variation_id, $item->sell_line_note);
            if (! in_array(mb_strtolower(self::texto($item->sell_line_note)), $registrados, true)) {
                array_push($faltam, ...array_filter($novos, fn (string $n) => ! in_array(mb_strtolower($n), $registrados, true)));
            }
        }
        if ($faltam === []) {
            return null;
        }
        // O PDV antigo escreve a mensagem como HTML: o texto digitado vai sem os sinais de marcação.
        $lista = implode(', ', array_map(fn (string $n) => mb_substr((string) preg_replace('/[<>&"\']/', '', $n), 0, 40), array_slice(array_values(array_unique($faltam)), 0, 5)));

        return "Atenção: {$lista} não está em Números de série deste produto. A venda foi gravada e nenhuma peça foi ligada a esse número. Confira se foi digitado certo.";
    }

    /** A observação do item na cópia da venda: sem os números registrados, que são da peça da venda copiada. */
    public function notaDaCopia(int $empresa, int $variacao, ?string $nota): ?string
    {
        if (self::texto($nota) === '' || ! $this->regras->ligada($empresa, 'numero_de_serie')) {
            return $nota;
        }
        $registrados = $this->registrados($empresa, $variacao, $nota);
        if ($registrados === []) {
            return $nota;
        }
        $registrado = fn (string $n): bool => in_array(mb_strtolower(trim($n)), $registrados, true);
        if ($registrado(self::texto($nota))) {
            return '';
        }
        $linhas = [];
        foreach (explode("\n", self::texto($nota)) as $linha) {
            $partes = preg_split('/[,;]/', $linha) ?: [];
            $ficam = array_filter($partes, fn (string $n) => ! $registrado($n));
            if (count($ficam) === count($partes)) {
                $linhas[] = $linha;
            } elseif (($ficam = array_filter(array_map('trim', $ficam), fn (string $n) => $n !== '')) !== []) {
                $linhas[] = implode(', ', $ficam);
            }
        }

        return implode("\n", $linhas);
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

        $empresa = $this->empresaComRegra($vendaId);
        if ($empresa === null) {
            return;
        }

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
            ->orderBy('id')->lockForUpdate()->get();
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
            $this->exigirDaOsDaVenda($empresa, $vendaId, $peca);
            $this->pecas($empresa)->where('id', $peca->id)->update(['sell_line_id' => $item->id, 'updated_at' => now()]);
        }

        $ligadas = $this->pecas($empresa)->where('sell_line_id', $item->id)->count();
        $cabem = (int) floor((float) $item->quantity);
        if ($ligadas > $cabem) {
            throw new LojaException("Um item desta venda tem {$ligadas} números de série para {$cabem} peça(s). Tire o número da peça que não foi, ou marque \"Voltou\" em Números de série.");
        }
    }

    /** US-ESTOQUE-060: a peça aplicada numa OS só sai na venda dela, e a do aparelho desmontado não sai mais. */
    private function exigirDaOsDaVenda(int $empresa, int $vendaId, \stdClass $peca): void
    {
        if (($peca->desmontagem_id ?? null) !== null) {
            throw new LojaException("O número de série {$peca->numero} é de um aparelho que foi desmontado.");
        }
        $os = $this->daOs->dona($empresa, $peca);
        if ($os === null) {
            return;
        }
        // No PDV os itens são gravados antes do vínculo com a OS; até lá ele só existe no pedido, já conferido na empresa
        // (VendaSoDaPropriaEmpresa).
        $daVenda = (int) (DB::table('transactions')->where('id', $vendaId)->value('repair_job_sheet_id') ?: request()->input('repair_job_sheet_id'));
        if ($daVenda !== (int) $os->id) {
            throw new LojaException("O número de série {$peca->numero} está na OS {$os->job_sheet_no}. Use outra peça, ou tire esta da OS.");
        }
    }

    private function solte(Builder $pecas): void
    {
        $pecas->update(['sell_line_id' => null, 'updated_at' => now()]);
    }

    /** A empresa da venda, se ela é venda de verdade e a regra está ligada; senão nulo. */
    private function empresaComRegra(int $vendaId): ?int
    {
        $venda = DB::table('transactions')->where('id', $vendaId)->first(['business_id', 'type', 'status']);

        return $venda !== null && $venda->type === 'sell' && $venda->status === 'final' && $this->regras->ligada((int) $venda->business_id, 'numero_de_serie')
            ? (int) $venda->business_id : null;
    }

    private function pedeSerie(int $empresa, int $variacao): bool
    {
        return $this->pecas($empresa)->where('variation_id', $variacao)->exists()
            || DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('v.id', $variacao)
                ->where('p.business_id', $empresa)->where('p.enable_sr_no', 1)->exists();
    }

    /**
     * Os números do texto que estão registrados para o produto, em minúsculas (o banco não separa maiúscula de minúscula).
     *
     * @return list<string>
     */
    private function registrados(int $empresa, int $variacao, ?string $texto): array
    {
        return array_values($this->pecas($empresa)->where('variation_id', $variacao)->whereIn('numero', self::numeros($texto))
            ->pluck('numero')->map(fn ($n) => mb_strtolower((string) $n))->all());
    }

    private function pecas(int $empresa): Builder
    {
        return DB::table('estoque_series')->where('business_id', $empresa);
    }

    /**
     * Um número por linha, ou separados por vírgula ou ponto e vírgula; e o texto inteiro, porque o número pode ter vírgula.
     *
     * @return list<string>
     */
    private static function numeros(?string $texto): array
    {
        return array_values(array_unique(array_filter([self::texto($texto), ...self::partes($texto)], fn (string $n) => $n !== '' && mb_strlen($n) <= 120)));
    }

    /** @return list<string> */
    private static function partes(?string $texto): array
    {
        return array_values(array_unique(array_filter(array_map('trim', preg_split('/[\n,;]+/', self::texto($texto)) ?: []), fn (string $n) => $n !== '')));
    }

    /** O texto com a quebra de linha sempre igual, para comparar. */
    private static function texto(mixed $texto): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", is_scalar($texto) ? (string) $texto : ''));
    }
}
