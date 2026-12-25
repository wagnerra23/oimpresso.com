<?php

declare(strict_types=1);

namespace App\Console\Commands\Compras;

use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * `php artisan compras:conferir-edicoes`: por empresa, as compras editadas que ficaram com sinal do defeito da tela
 * React de edição (US-COM-037).
 *
 * A tela existe desde 16/05/2026, mas até 17/10/2026 nenhum salvar por ela chegava ao banco (#9528). Daí em diante, ao
 * salvar uma compra: a caixa virava unidade (10 caixas de 12 viravam 10 unidades), o câmbio multiplicava de novo os
 * valores, o item perdia o vínculo com o pedido, o lote e a validade, e a data abria vazia e era redigitada.
 *
 * Só lê. Mostra código da empresa e da compra e quantidades, sem nome, documento nem dinheiro. Percorre todas as
 * empresas de propósito (é conferência da plataforma, rodada no servidor). O registro da edição não diz por qual tela
 * ela veio: por isso é sinal, e cada linha pede olhar a compra. Sai com 0 sem sinal e com 1 com sinal.
 */
final class ConferirEdicoesCommand extends Command
{
    protected $signature = 'compras:conferir-edicoes {--business= : confere uma empresa só} {--desde=2026-10-17 : primeira edição que conta}';

    protected $description = 'Lista, por empresa, compras editadas com sinal de unidade, câmbio, pedido ou data trocados ao salvar (só leitura)';

    /** @var array<string, list<float>> */
    private array $fatores = [];

    public function handle(): int
    {
        $editadas = DB::table('transactions as t')
            ->join('activity_log as a', fn ($j) => $j->on('a.subject_id', '=', 't.id')->where('a.subject_type', \App\Transaction::class)->where('a.description', 'edited'))
            ->where('t.type', 'purchase')->where('a.created_at', '>=', (string) $this->option('desde'))
            ->when($this->option('business') !== null, fn ($q) => $q->where('t.business_id', (int) $this->option('business')))
            ->orderBy('a.id')->get(['t.id', 't.business_id', 't.status', 't.exchange_rate', 't.purchase_order_ids', 't.transaction_date', 't.created_at', 'a.created_at as editada_em', 'a.properties'])
            ->groupBy('id');
        if ($editadas->isEmpty()) {
            $this->info('Nenhuma compra editada no período.');

            return self::SUCCESS;
        }

        $linhas = [];
        foreach ($editadas->chunk(500) as $lote) {
            $itens = DB::table('purchase_lines as l')->join('products as p', 'p.id', '=', 'l.product_id')->whereIn('l.transaction_id', $lote->keys())
                ->get(['l.id', 'l.transaction_id', 'l.variation_id', 'l.quantity', 'l.purchase_price', 'l.sub_unit_id', 'l.purchase_order_line_id', 'l.created_at', 'l.updated_at', 'p.unit_id', 'p.sub_unit_ids'])->groupBy('transaction_id');
            foreach ($lote as $id => $edicoes) {
                $compra = $edicoes->last();
                $dela = $itens->get($id, collect());
                foreach (array_filter([
                    'unidade' => $this->unidade($compra, $dela),
                    'câmbio' => $this->cambio($edicoes),
                    'pedido' => $this->pedido($compra, $dela),
                    'data' => $this->data($edicoes),
                ]) as $sinal => $detalhe) {
                    $linhas[] = [(int) $compra->business_id, (int) $id, substr((string) $edicoes->first()->editada_em, 0, 10), count($edicoes), $sinal, $detalhe];
                }
            }
        }

        $this->line(sprintf('Compras editadas desde %s: %d, em %d empresa(s). Com câmbio diferente de 1: %d.', $this->option('desde'), $editadas->count(),
            $editadas->map(fn ($e) => $e[0]->business_id)->unique()->count(), $editadas->filter(fn ($e) => $this->temCambio($e[0]))->count()));
        if ($linhas === []) {
            $this->info('Nenhuma com sinal do defeito.');

            return self::SUCCESS;
        }
        sort($linhas);
        $this->table(['Empresa', 'Compra', 'Editada em', 'Edições', 'Sinal', 'O que se vê'], $linhas);
        $this->table(['Empresa', 'Sinal', 'Compras'], collect($linhas)->groupBy(fn ($l) => $l[0].'|'.$l[4])->map(fn ($g) => [$g[0][0], $g[0][4], count($g)])->values()->all());
        $this->warn('São sinais para conferir na compra. Nada foi alterado. Lote, validade e campos próprios apagados não deixam rastro e não aparecem aqui.');

        return self::FAILURE;
    }

    /**
     * Item sem unidade, de produto que tem caixa (ou outra unidade), com custo perto de o fator vezes o custo que o mesmo
     * produto tem nas outras compras. Sem outra compra para comparar, o item regravado aparece como dúvida.
     */
    private function unidade(object $compra, Collection $itens): ?string
    {
        $achados = [];
        foreach ($itens->whereNull('sub_unit_id') as $l) {
            $fatores = $this->fatores((int) $compra->business_id, (int) $l->unit_id, (string) $l->sub_unit_ids);
            if ($fatores === []) {
                continue;
            }
            $usual = $this->custoUsual($l);
            $fator = $usual === null ? null : collect($fatores)->first(fn (float $f) => $this->perto((float) $l->purchase_price / $usual, $f));
            if ($usual === null && $l->updated_at > $l->created_at) {
                $achados[] = $this->n((float) $l->quantity).' un. de produto que tem caixa, sem outra compra para comparar';
            }
            if ($fator !== null) {
                $achados[] = sprintf('%s un. a %s vezes o custo usual%s', $this->n((float) $l->quantity), $this->n($fator),
                    $compra->status === 'received' ? '; faltariam '.$this->n((float) $l->quantity * ($fator - 1)).' no estoque' : '');
            }
        }

        return $achados === [] ? null : implode(' | ', $achados);
    }

    /** O total guardado no registro da edição cresceu perto de uma vez o câmbio. */
    private function cambio(Collection $edicoes): ?string
    {
        $cambio = (float) $edicoes->last()->exchange_rate;
        if (! $this->temCambio($edicoes->last())) {
            return null;
        }
        $vezes = $edicoes->filter(function (object $e) use ($cambio): bool {
            $p = json_decode((string) $e->properties, true);
            $antes = (float) ($p['old']['final_total'] ?? 0);

            return $antes > 0 && $this->perto((float) ($p['attributes']['final_total'] ?? 0) / $antes, $cambio, 0.05);
        })->count();

        return $vezes === 0 ? null : 'câmbio '.$this->n($cambio).': o total foi multiplicado por ele em '.$vezes.' edição(ões)';
    }

    /** A compra diz que veio de pedido, o pedido tem o mesmo produto e o item não aponta para a linha dele. */
    private function pedido(object $compra, Collection $itens): ?string
    {
        $pedidos = array_filter(array_map('intval', (array) json_decode((string) $compra->purchase_order_ids, true)));
        $soltos = $itens->whereNull('purchase_order_line_id');
        if ($pedidos === [] || $soltos->isEmpty()) {
            return null;
        }
        $n = DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.business_id', $compra->business_id)->where('t.type', 'purchase_order')
            ->whereIn('t.id', $pedidos)->whereIn('l.variation_id', $soltos->pluck('variation_id'))->distinct()->count('l.variation_id');

        return $n === 0 ? null : $n.' item(ns) do pedido sem o vínculo';
    }

    /** Compra lançada em outro dia que ficou com a data do dia em que foi editada. */
    private function data(Collection $edicoes): ?string
    {
        $c = $edicoes->last();
        $dia = substr((string) $c->transaction_date, 0, 10);
        $editada = $edicoes->contains(fn (object $e) => substr((string) $e->editada_em, 0, 10) === $dia);

        return $editada && $dia !== substr((string) $c->created_at, 0, 10) ? 'data da compra igual à da edição ('.$dia.'); lançada em '.substr((string) $c->created_at, 0, 10) : null;
    }

    /** @return list<float> quantas unidades cabem em cada outra unidade deste produto */
    private function fatores(int $empresa, int $unidade, string $permitidas): array
    {
        $so = json_decode($permitidas, true);

        return $this->fatores["{$empresa}|{$unidade}|{$permitidas}"] ??= DB::table('units')->where('business_id', $empresa)->where('base_unit_id', $unidade)
            ->where('base_unit_multiplier', '>', 1)->when(is_array($so) && $so !== [], fn ($q) => $q->whereIn('id', $so))
            ->pluck('base_unit_multiplier')->map(fn ($f) => (float) $f)->unique()->values()->all();
    }

    /** Mediana do custo por unidade do mesmo produto nas outras compras. */
    private function custoUsual(object $linha): ?float
    {
        $custos = DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->whereIn('t.type', ['purchase', 'opening_stock'])
            ->where('l.variation_id', $linha->variation_id)->where('l.transaction_id', '<>', $linha->transaction_id)->where('l.purchase_price', '>', 0)
            ->orderByDesc('l.id')->limit(21)->pluck('l.purchase_price')->map(fn ($v) => (float) $v)->sort()->values();

        return $custos->isEmpty() ? null : $custos[intdiv($custos->count(), 2)];
    }

    private function temCambio(object $compra): bool
    {
        return (float) $compra->exchange_rate > 0 && abs((float) $compra->exchange_rate - 1) > 0.0005;
    }

    private function perto(float $valor, float $alvo, float $folga = 0.25): bool
    {
        return abs($valor - $alvo) <= $alvo * $folga;
    }

    private function n(float $v): string
    {
        return rtrim(rtrim(number_format($v, 4, ',', '.'), '0'), ',');
    }
}
