<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use App\Services\Suprimentos\SeriesDaOs;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Cada peça com o seu número: de qual compra veio, para quem foi vendida e até quando tem garantia. */
final class NumerosDeSerie extends Assunto
{
    public function __construct(private readonly SeriesDaOs $daOs) {}

    public function regra(): string
    {
        return 'numero_de_serie';
    }

    public function titulo(): string
    {
        return 'Números de série';
    }

    public function explica(): string
    {
        return 'Cada peça com o seu número: a compra de onde veio, o cliente que levou e a garantia.';
    }

    public function botao(): string
    {
        return 'Registrar números';
    }

    public function campos(Contexto $c): array
    {
        return ['produto' => ['rotulo' => 'Produto', 'tipo' => 'produto'], 'compra' => ['rotulo' => 'Compra', 'tipo' => 'escolha', 'opcoes' => Listas::documentos($c, 'purchase', ['received']), 'livre' => true],
            'local' => ['rotulo' => 'Filial', 'tipo' => 'local'], 'garantia' => ['rotulo' => 'Garantia do fornecedor até', 'tipo' => 'data', 'livre' => true], 'numeros' => ['rotulo' => 'Números', 'tipo' => 'area', 'ajuda' => 'Um por linha. O leitor de código de barras já separa.']];
    }

    public function colunas(): array
    {
        return ['numero' => ['Número', 'texto'], 'produto' => ['Produto', 'texto'], 'origem' => ['Veio de', 'texto'], 'destino' => ['Vendido para', 'texto'], 'garantia' => ['Garantia do cliente até', 'data'],
            'fornecedor_ate' => ['Garantia do fornecedor até', 'data'], 'situacao' => ['Situação', 'selo']];
    }

    public function acoes(Contexto $c): array
    {
        return ['vender' => ['rotulo' => 'Foi na venda', 'campos' => ['venda' => ['rotulo' => 'Número da venda', 'tipo' => 'texto']]], 'voltar' => ['rotulo' => 'Voltou', 'confirma' => 'A peça fica de novo em estoque, livre para outra venda.']];
    }

    public function linhas(Contexto $c): iterable
    {
        $busca = addcslashes($c->busca, '%_\\');
        $comOs = $this->daOs->ligada($c->empresa);

        return Listas::comProduto(DB::table('estoque_series as s'), $c->empresa, 's.variation_id')->leftJoin('warranties as w', 'w.id', '=', 'p.warranty_id')
            ->leftJoin('purchase_lines as pl', 'pl.id', '=', 's.purchase_line_id')->leftJoin('transactions as co', 'co.id', '=', 'pl.transaction_id')->leftJoin('contacts as f', 'f.id', '=', 'co.contact_id')
            ->leftJoin('transaction_sell_lines as sl', 'sl.id', '=', 's.sell_line_id')->leftJoin('transactions as ve', 've.id', '=', 'sl.transaction_id')->leftJoin('contacts as k', 'k.id', '=', 've.contact_id')
            ->where('s.business_id', $c->empresa)->when($c->filiais !== null, fn ($q) => $q->whereIn('s.location_id', $c->filiais))
            ->when($busca !== '', fn ($q) => $q->where(fn ($w) => $w->where('s.numero', 'like', "%$busca%")->orWhere('p.name', 'like', "%$busca%")->orWhere('k.name', 'like', "%$busca%")->orWhere('ve.invoice_no', $c->busca)->orWhere('co.ref_no', $c->busca)))
            ->orderByDesc('s.id')->limit(2000)
            ->selectRaw("s.*, ".Listas::produto()." as produto, co.ref_no, COALESCE(NULLIF(f.supplier_business_name, ''), f.name) as fornecedor, ve.invoice_no, ve.transaction_date as vendida_em, k.name as cliente, w.duration, w.duration_type")->get()->map(function ($s) use ($comOs) {
                $naOs = $comOs && $s->job_sheet_id !== null && ! $s->sell_line_id;
                $desmontada = $s->desmontagem_id !== null;
                $ate = $s->vendida_em && $s->duration ? Carbon::parse($s->vendida_em)->add((string) $s->duration_type, (int) $s->duration)->toDateString() : null;

                return ['id' => $s->id, 'numero' => $s->numero, 'produto' => $s->produto, 'origem' => trim("{$s->fornecedor} · {$s->ref_no}", ' ·') ?: 'sem compra', 'destino' => $s->sell_line_id ? trim("{$s->cliente} · {$s->invoice_no}", ' ·') : ($naOs ? 'está em uma OS' : 'ainda não'),
                    'garantia' => $ate, 'fornecedor_ate' => $s->garantia_ate, 'acoes' => $s->sell_line_id ? ['voltar'] : ($naOs || $desmontada ? [] : ['vender']),
                    'situacao' => match (true) {
                        $desmontada => ['Desmontada', 'neutral'], $naOs => ['Na OS', 'warning'], ! $s->sell_line_id => ['Em estoque', 'success'], $ate === null => ['Vendida', 'neutral'], $ate >= now()->toDateString() => ['Na garantia', 'success'], default => ['Garantia vencida', 'neutral'],
                    }];
            });
    }

    public function gravar(Contexto $c, array $d): string
    {
        $numeros = array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/', $d['numeros']) ?: []))));
        $repetido = DB::table('estoque_series')->where('business_id', $c->empresa)->where('variation_id', $d['produto'])->whereIn('numero', $numeros)->value('numero');
        if ($repetido !== null) {
            $this->recusar("O número {$repetido} já está registrado neste produto.");
        }
        $linha = null;
        if ($d['compra'] !== null) {
            $linha = DB::table('purchase_lines')->where('transaction_id', $d['compra'])->where('variation_id', $d['produto'])->first(['id', 'quantity', 'quantity_returned']) ?? $this->recusar('Este produto não está nessa compra.');
            $cabem = (int) floor($linha->quantity - $linha->quantity_returned) - DB::table('estoque_series')->where('business_id', $c->empresa)->where('purchase_line_id', $linha->id)->count();
            if (count($numeros) > $cabem) {
                $this->recusar("Nessa compra só cabem mais {$cabem} números deste produto.");
            }
        }
        DB::table('estoque_series')->insert(array_map(fn ($n) => ['business_id' => $c->empresa, 'variation_id' => $d['produto'], 'numero' => mb_substr($n, 0, 120), 'purchase_line_id' => $linha?->id, 'location_id' => $d['local'],
            'garantia_ate' => $d['garantia'], 'created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()], $numeros));

        return count($numeros).(count($numeros) === 1 ? ' número registrado.' : ' números registrados.').$this->alemDoSaldo($c->empresa, (int) $d['produto'], (int) $d['local']);
    }

    /** Mais números livres do que peças no estoque é erro de digitação ou entrada que falta lançar: avisa, não impede. */
    private function alemDoSaldo(int $empresa, int $variacao, int $local): string
    {
        $livres = DB::table('estoque_series')->where('business_id', $empresa)->where('variation_id', $variacao)->where('location_id', $local)->whereNull('sell_line_id')->whereNull('desmontagem_id')->count();
        $saldo = (float) DB::table('variation_location_details as v')->join('business_locations as f', 'f.id', '=', 'v.location_id')->where('f.business_id', $empresa)
            ->where('v.variation_id', $variacao)->where('v.location_id', $local)->sum('v.qty_available');

        return $livres <= $saldo ? '' : " Atenção: são {$livres} números livres para ".Listas::br($saldo).' em estoque nesta filial. Confira.';
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        $s = $this->registro('estoque_series', $c, $id);
        $c->podeFilial((int) $s->location_id) || $this->recusar('Esta peça é de outra filial.');
        if ($acao === 'voltar') {
            if ($s->sell_line_id === null && $s->job_sheet_id !== null) {
                $this->recusar('Esta peça está em uma OS e ainda não foi vendida. Tire-a pela OS.');
            }
            DB::table('estoque_series')->where('id', $s->id)->update(['sell_line_id' => null, 'job_sheet_id' => null, 'os_em' => null, 'updated_at' => now()]);

            return "A peça {$s->numero} voltou ao estoque.";
        }
        if ($s->sell_line_id !== null) {
            $this->recusar('Esta peça já foi vendida.');
        }
        if ($s->desmontagem_id !== null) {
            $this->recusar('Este aparelho foi desmontado.');
        }
        if (($os = $this->daOs->dona($c->empresa, $s)) !== null) {
            $this->recusar("Esta peça está na OS {$os->job_sheet_no}. A venda da OS a leva sozinha.");
        }
        $linhas = DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.business_id', $c->empresa)->where('t.type', 'sell')->where('t.status', 'final')
            ->where('t.invoice_no', $d['venda'])->where('l.variation_id', $s->variation_id)->lockForUpdate()->get(['l.id', 'l.quantity', 'l.quantity_returned']);
        foreach ($linhas as $l) {
            if (DB::table('estoque_series')->where('business_id', $c->empresa)->where('sell_line_id', $l->id)->count() < (int) floor($l->quantity - $l->quantity_returned)) {
                DB::table('estoque_series')->where('id', $s->id)->update(['sell_line_id' => $l->id, 'updated_at' => now()]);

                return "A peça {$s->numero} foi ligada à venda {$d['venda']}.";
            }
        }
        $this->recusar($linhas->isEmpty() ? 'Essa venda não tem este produto.' : 'Todas as peças dessa venda já têm número.');
    }
}
