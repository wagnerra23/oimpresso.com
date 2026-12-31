<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\MovimentoInterno;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use App\Services\Suprimentos\RetalhosComMedida;
use Illuminate\Support\Facades\DB;

/**
 * Subproduto e retalho que ainda servem voltam ao estoque com valor, e esse valor sai do custo do produto principal: a
 * soma dos dois continua sendo o que a ordem gastou. Só na ordem finalizada cujo lote ainda não saiu, para não mudar venda.
 * Com `medida_da_sobra`, guarda também medida e corrida do aço, e diz para qual ordem aberta o retalho serve.
 */
final class SobrasDaOrdem extends Assunto
{
    public function __construct(private readonly MovimentoInterno $movimento, private readonly RetalhosComMedida $retalhos) {}

    public function regra(): string
    {
        return 'sobra_da_fabricacao';
    }

    public function titulo(): string
    {
        return 'Sobras';
    }

    public function explica(): string
    {
        return 'Retalho e subproduto que ainda servem entram no estoque com valor, e o produto principal fica mais barato nesse valor.';
    }

    public function permissaoDeVer(): string
    {
        return 'manufacturing.access_production';
    }

    public function permissaoDeMudar(): string
    {
        return 'manufacturing.access_production';
    }

    public function botao(): string
    {
        return 'Guardar sobra';
    }

    public function campos(Contexto $c): array
    {
        $campos = ['ordem' => ['rotulo' => 'Ordem finalizada', 'tipo' => 'escolha', 'opcoes' => Listas::documentos($c, 'production_purchase', ['received'])], 'produto' => ['rotulo' => 'O que sobrou', 'tipo' => 'produto'],
            'quantidade' => ['rotulo' => 'Quantidade', 'tipo' => 'numero', 'minimo' => 0.0001], 'valor' => ['rotulo' => 'Valor por unidade', 'tipo' => 'numero', 'ajuda' => 'Quanto você pagaria por ela. Zero só guarda a quantidade.']];

        return $campos + (! $this->retalhos->ligada($c->empresa) ? [] : [
            'comprimento' => ['rotulo' => 'Comprimento (m)', 'tipo' => 'numero', 'minimo' => 0.0001, 'livre' => true], 'largura' => ['rotulo' => 'Largura (m)', 'tipo' => 'numero', 'minimo' => 0.0001, 'livre' => true],
            'espessura' => ['rotulo' => 'Espessura (mm)', 'tipo' => 'numero', 'minimo' => 0.0001, 'livre' => true],
            'material' => ['rotulo' => 'Saiu de qual material', 'tipo' => 'produto', 'livre' => true, 'ajuda' => 'Só precisa quando a ordem usou mais de um.'],
            'corrida' => ['rotulo' => 'Corrida do aço', 'tipo' => 'texto', 'livre' => true, 'ajuda' => 'Vazio copia a do material que a ordem usou.'],
        ]);
    }

    public function colunas(): array
    {
        return ['ordem' => ['Ordem', 'texto'], 'produto' => ['Sobra', 'texto'], 'quantidade' => ['Quantidade', 'qtd'], 'valor' => ['Valor por unidade', 'custo'], 'quando' => ['Guardada em', 'data'], 'principal' => ['Custo da ordem agora', 'custo']];
    }

    public function colunasDaEmpresa(Contexto $c): array
    {
        return $this->colunas() + (! $this->retalhos->ligada($c->empresa) ? [] : ['medida' => ['Medida', 'texto'], 'corrida' => ['Corrida', 'texto'], 'resta' => ['Resta', 'qtd'], 'serve' => ['Serve para', 'texto'], 'certificado' => ['Certificado', 'selo']]);
    }

    public function linhas(Contexto $c): iterable
    {
        $linhas = Listas::comProduto(DB::table('mfg_sobras as x'), $c->empresa, 'x.variation_id')->join('transactions as t', 't.id', '=', 'x.transaction_id')->where('x.business_id', $c->empresa)->when($c->filiais !== null, fn ($q) => $q->whereIn('t.location_id', $c->filiais))
            ->orderByDesc('x.id')->limit(1000)->selectRaw('x.*, t.ref_no, t.final_total, t.location_id, '.Listas::produto().' as produto')->get();
        $medidas = $this->medidas($c, $linhas);

        return $linhas->map(fn ($x) => ['id' => $x->id, 'ordem' => $x->ref_no, 'produto' => $x->produto, 'quantidade' => (float) $x->quantidade, 'valor' => (float) $x->valor_unitario, 'quando' => $x->created_at, 'principal' => (float) $x->final_total] + ($medidas[$x->id] ?? []));
    }

    /**
     * Medida, corrida, quanto resta e as ordens abertas que usam o mesmo material. Vazio sem a regra.
     *
     * @param  \Illuminate\Support\Collection<int, \stdClass>  $linhas
     * @return array<int, array<string, mixed>>
     */
    private function medidas(Contexto $c, \Illuminate\Support\Collection $linhas): array
    {
        if (! $this->retalhos->ligada($c->empresa)) {
            return [];
        }
        $restam = $this->retalhos->restam($c->empresa, $linhas->pluck('id')->map(fn ($i) => (int) $i)->all());
        $ordens = $this->retalhos->ordensQueUsam($c->empresa, $linhas->pluck('origem_variation_id')->filter()->unique()->map(fn ($v) => (int) $v)->values()->all());

        return $linhas->mapWithKeys(function ($x) use ($restam, $ordens): array {
            $resta = $restam[$x->id] ?? 0.0;

            return [$x->id => ['medida' => $this->retalhos->medida($x), 'corrida' => (string) $x->corrida, 'resta' => $resta,
                'serve' => $resta > 0 ? implode(', ', array_slice($ordens[$x->location_id.':'.$x->origem_variation_id] ?? [], 0, 5)) : '',
                'certificado' => $x->corrida === null ? ['Sem corrida: não serve para quem pede certificado', 'warning'] : ['Com corrida', 'success']]];
        })->all();
    }

    public function gravar(Contexto $c, array $d): string
    {
        $o = DB::table('transactions')->where('business_id', $c->empresa)->where('type', 'production_purchase')->where('status', 'received')->where('id', $d['ordem'])->lockForUpdate()->first(['id', 'ref_no', 'location_id', 'final_total', 'transaction_date']);
        $lote = $o === null ? null : DB::table('purchase_lines')->where('transaction_id', $o->id)->lockForUpdate()->first();
        if ($o === null || $lote === null || ! $c->podeFilial((int) $o->location_id)) {
            $this->recusar('Escolha uma ordem finalizada.');
        }
        if ((int) $lote->variation_id === $d['produto']) {
            $this->recusar('A sobra precisa ser outro produto, não o principal da ordem.');
        }
        $valor = round($d['quantidade'] * $d['valor'], 4);
        if ($valor > 0) {
            app(\App\Services\Suprimentos\PeriodoDoEstoque::class)->exigirAberto($c->empresa, $o->transaction_date); // muda o custo da ordem
        }
        if ($valor > 0 && $lote->quantity_sold + $lote->quantity_adjusted + $lote->mfg_quantity_used > 0) {
            $this->recusar('Parte desta ordem já saiu do estoque: o custo dela não muda mais. Guarde a sobra com valor zero.');
        }
        if ($valor >= (float) $o->final_total) {
            $this->recusar('A sobra não pode valer mais do que a ordem inteira custou'.(app(\App\Services\Estoque\CustoSoParaQuemVe::class)->ve($c->empresa, $c->usuario) ? ' ('.Listas::br($o->final_total, 2).')' : '').'.');
        }
        $extra = [];
        if ($this->retalhos->ligada($c->empresa)) {
            if (($d['comprimento'] === null) !== ($d['largura'] === null)) {
                $this->recusar('Diga o comprimento e a largura, ou deixe os dois vazios.');
            }
            $origem = $this->retalhos->origem($c->empresa, (int) $o->id, (int) $d['produto'], $d['material'], $d['corrida']);
            $extra = ['comprimento_m' => $d['comprimento'], 'largura_m' => $d['largura'], 'espessura_mm' => $d['espessura'], 'corrida' => $origem['corrida'], 'origem_variation_id' => $origem['material']];
        }
        $entrada = $this->movimento->entrar($c->empresa, (int) $o->location_id, [['variation_id' => $d['produto'], 'quantidade' => $d['quantidade'], 'custo' => $d['valor'], 'lote' => $extra['corrida'] ?? null]], "Sobra da ordem {$o->ref_no}", (int) $c->usuario->id);
        if ($valor > 0) {
            $unitario = ($o->final_total - $valor) / $lote->quantity;
            DB::table('transactions')->where('id', $o->id)->update(['final_total' => $o->final_total - $valor, 'updated_at' => now()]);
            DB::table('purchase_lines')->where('id', $lote->id)->update(['pp_without_discount' => $unitario, 'purchase_price' => $unitario, 'purchase_price_inc_tax' => $unitario, 'updated_at' => now()]);
        }
        DB::table('mfg_sobras')->insert($extra + ['business_id' => $c->empresa, 'transaction_id' => $o->id, 'variation_id' => $d['produto'], 'quantidade' => $d['quantidade'], 'valor_unitario' => $d['valor'], 'entrada_id' => $entrada->id, 'created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()]);

        return 'Sobra guardada no estoque.'.($extra !== [] && $extra['corrida'] === null ? ' Ficou sem corrida: não serve para quem pede certificado.' : '');
    }
}
