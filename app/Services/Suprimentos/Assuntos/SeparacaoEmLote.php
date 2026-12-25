<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Estoque\ContagemInventarioService;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Uma caminhada só para vários pedidos: junta as vendas a enviar da filial, soma por produto na ordem dos endereços, e
 * confere bipando. A venda cuja parte foi toda conferida passa a "embalada". Não mexe no saldo: a venda já baixou.
 */
final class SeparacaoEmLote extends Assunto
{
    public function __construct(private readonly ContagemInventarioService $codigos) {}

    public function regra(): string
    {
        return 'separacao_em_lote';
    }

    public function titulo(): string
    {
        return 'Separação';
    }

    public function explica(): string
    {
        return 'Junta as vendas a enviar numa lista só, na ordem dos endereços, e confere bipando.';
    }

    public function permissaoDeVer(): string
    {
        return 'access_shipping';
    }

    public function permissaoDeMudar(): string
    {
        return 'access_shipping';
    }

    public function botao(): string
    {
        return 'Separar vendas a enviar';
    }

    public function campos(Contexto $c): array
    {
        return ['local' => ['rotulo' => 'Filial', 'tipo' => 'local'], 'quantas' => ['rotulo' => 'Quantas vendas, no máximo', 'tipo' => 'numero', 'minimo' => 1, 'inicial' => 20, 'ajuda' => 'As mais antigas com envio pedido e ainda não embaladas.']];
    }

    public function colunas(): array
    {
        return ['lote' => ['Lote', 'texto'], 'endereco' => ['Endereço', 'texto'], 'produto' => ['Produto', 'texto'], 'codigo' => ['Código', 'texto'], 'quantidade' => ['Pegar', 'qtd'], 'conferida' => ['Conferido', 'qtd'],
            'vendas' => ['Vendas', 'texto'], 'situacao' => ['Situação', 'selo']];
    }

    public function acoes(Contexto $c): array
    {
        return ['bipar' => ['rotulo' => 'Bipar', 'campos' => ['codigo' => ['rotulo' => 'Código da peça', 'tipo' => 'texto'], 'quantidade' => ['rotulo' => 'Quantas', 'tipo' => 'numero', 'minimo' => 0.0001, 'inicial' => 1]]],
            'terminar' => ['rotulo' => 'Terminar lote', 'confirma' => 'A venda conferida por inteiro fica embalada. A que faltou peça volta para a próxima separação.']];
    }

    public function linhas(Contexto $c): iterable
    {
        $endereco = DB::table('estoque_por_endereco as q')->join('estoque_enderecos as e', 'e.id', '=', 'q.endereco_id')->where('q.business_id', $c->empresa)->where('q.quantidade', '>', 0)->where('e.situacao', 'disponivel')
            ->groupBy('e.location_id', 'q.variation_id')->selectRaw('e.location_id, q.variation_id, MIN(e.codigo) as codigo');

        return Listas::comProduto(DB::table('estoque_separacao_itens as i'), $c->empresa, 'i.variation_id')->join('estoque_separacoes as s', 's.id', '=', 'i.separacao_id')->join('transactions as t', 't.id', '=', 'i.transaction_id')
            ->leftJoinSub($endereco, 'e', fn ($j) => $j->on('e.location_id', '=', 's.location_id')->on('e.variation_id', '=', 'i.variation_id'))
            ->where('s.business_id', $c->empresa)->where('s.status', 'separando')->when($c->filiais !== null, fn ($q) => $q->whereIn('s.location_id', $c->filiais))
            ->groupBy('s.id', 'i.variation_id', 'e.codigo', 'v.sub_sku', 'p.type', 'p.name', 'v.name')->orderBy('s.id')->orderByRaw('e.codigo IS NULL, e.codigo, p.name')
            ->selectRaw("s.id as lote, i.variation_id, e.codigo as endereco, v.sub_sku, ".Listas::produto()." as produto, SUM(i.quantidade) as quantidade, SUM(i.conferida) as conferida, GROUP_CONCAT(DISTINCT t.invoice_no ORDER BY t.id SEPARATOR ', ') as vendas")->get()
            ->map(fn ($l) => ['id' => "{$l->lote}-{$l->variation_id}", 'lote' => (string) $l->lote, 'endereco' => $l->endereco ?? 'sem endereço', 'produto' => $l->produto, 'codigo' => $l->sub_sku, 'quantidade' => (float) $l->quantidade, 'conferida' => (float) $l->conferida,
                'vendas' => $l->vendas, 'situacao' => $l->conferida >= $l->quantidade ? ['Conferido', 'success'] : ($l->conferida > 0 ? ['Falta parte', 'warning'] : ['A pegar', 'neutral']), 'acoes' => ['bipar', 'terminar']]);
    }

    public function gravar(Contexto $c, array $d): string
    {
        // A mesma venda não entra em dois lotes: a linha é única na tabela e a filial fica travada enquanto escolhe.
        DB::table('business_locations')->where('id', $d['local'])->lockForUpdate()->value('id');
        $vendas = DB::table('transactions as t')->where('t.business_id', $c->empresa)->where('t.type', 'sell')->where('t.status', 'final')->where('t.location_id', $d['local'])->where('t.shipping_status', 'ordered')
            ->whereNotExists(fn ($q) => $q->from('estoque_separacao_itens as i')->whereColumn('i.transaction_id', 't.id')->where('i.business_id', $c->empresa))->orderBy('t.transaction_date')->orderBy('t.id')->limit((int) min(200, $d['quantas']))->pluck('t.id');
        $linhas = DB::table('transaction_sell_lines as l')->join('products as p', 'p.id', '=', 'l.product_id')->whereIn('l.transaction_id', $vendas)->where('p.enable_stock', 1)->whereRaw('l.quantity > l.quantity_returned')
            ->get(['l.id', 'l.transaction_id', 'l.variation_id', 'l.quantity', 'l.quantity_returned']);
        if ($linhas->isEmpty()) {
            $this->recusar('Nenhuma venda com envio pedido esperando separação nesta filial.');
        }
        $base = ['business_id' => $c->empresa, 'created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()];
        $lote = DB::table('estoque_separacoes')->insertGetId(['location_id' => $d['local']] + $base);
        DB::table('estoque_separacao_itens')->insert($linhas->map(fn ($l) => ['separacao_id' => $lote, 'transaction_id' => $l->transaction_id, 'sell_line_id' => $l->id, 'variation_id' => $l->variation_id,
            'quantidade' => round($l->quantity - $l->quantity_returned, 4)] + $base)->all());

        return "Lote {$lote} aberto com ".$linhas->pluck('transaction_id')->unique()->count().' vendas.';
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        $lote = $this->registro('estoque_separacoes', $c, explode('-', $id)[0]);
        if ($lote->status !== 'separando' || ! $c->podeFilial((int) $lote->location_id)) {
            $this->recusar('Este lote já foi terminado.');
        }
        $itens = DB::table('estoque_separacao_itens')->where('separacao_id', $lote->id)->orderBy('id')->lockForUpdate()->get();

        return $acao === 'bipar' ? $this->bipar($c, $itens, $d) : $this->terminar($c, $lote, $itens);
    }

    private function bipar(Contexto $c, Collection $itens, array $d): string
    {
        $variacao = $this->codigos->resolverCodigo($c->empresa, $d['codigo']);
        $deste = $itens->where('variation_id', $variacao);
        if ($variacao === null || $deste->isEmpty()) {
            $this->recusar('Esta peça não é deste lote. Devolva para o lugar.');
        }
        $falta = round($deste->sum(fn ($i) => $i->quantidade - $i->conferida), 4);
        if ($d['quantidade'] > $falta) {
            $this->recusar('Este lote só pede mais '.Listas::br($falta).' desta peça.');
        }
        $resta = $d['quantidade'];
        foreach ($deste as $i) {
            $vai = min($resta, round($i->quantidade - $i->conferida, 4));
            if ($vai > 0) {
                DB::table('estoque_separacao_itens')->where('id', $i->id)->increment('conferida', $vai, ['updated_at' => now()]);
                $resta = round($resta - $vai, 4);
            }
        }
        $falta = round($falta - $d['quantidade'], 4);

        return $falta > 0 ? 'Conferido. Faltam '.Listas::br($falta).' desta peça.' : 'Conferido. Esta peça está completa.';
    }

    private function terminar(Contexto $c, \stdClass $lote, Collection $itens): string
    {
        if ($itens->sum('conferida') <= 0) {
            $this->recusar('Nada foi conferido ainda.');
        }
        $prontas = $itens->groupBy('transaction_id')->filter(fn ($l) => $l->every(fn ($i) => (float) $i->conferida >= (float) $i->quantidade))->keys()->all();
        DB::table('transactions')->where('business_id', $c->empresa)->whereIn('id', $prontas)->where('shipping_status', 'ordered')->update(['shipping_status' => 'packed', 'updated_at' => now()]);
        DB::table('estoque_separacao_itens')->where('separacao_id', $lote->id)->whereNotIn('transaction_id', $prontas)->delete();
        DB::table('estoque_separacoes')->where('id', $lote->id)->update(['status' => 'terminada', 'terminada_em' => now(), 'updated_at' => now()]);
        $faltou = $itens->pluck('transaction_id')->unique()->count() - count($prontas);

        return count($prontas).' vendas embaladas.'.($faltou > 0 ? " {$faltou} ficaram para a próxima separação, por falta de peça." : '');
    }
}
