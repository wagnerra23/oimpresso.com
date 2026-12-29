<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Contracts\Fabricacao\OrdemDeFabricacao;
use App\Services\Suprimentos\MovimentoInterno;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use App\Services\Suprimentos\PlanoDeEstoque;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** O plano em ação: cada falta vira requisição de compra ou ordem de fabricação em rascunho, uma a uma ou todas. */
final class OQueFazerHoje extends Assunto
{
    public function __construct(private readonly PlanoDeEstoque $plano, private readonly MovimentoInterno $movimento) {}

    public function regra(): string
    {
        return 'plano_de_compra_e_producao';
    }

    public function titulo(): string
    {
        return 'O que comprar e fabricar';
    }

    public function explica(): string
    {
        return 'O que falta para atender os pedidos e o mínimo, do produto pronto até o último insumo da receita.';
    }

    public function permissaoDeMudar(): string
    {
        return 'purchase.create';
    }

    public function botao(): string
    {
        return 'Gerar tudo';
    }

    public function campos(Contexto $c): array
    {
        return ['local' => ['rotulo' => 'Filial', 'tipo' => 'local'], 'o_que' => ['rotulo' => 'Gerar', 'tipo' => 'escolha', 'opcoes' => ['tudo' => 'Requisições e ordens', 'comprar' => 'Só as requisições de compra', 'fabricar' => 'Só as ordens de fabricação'], 'inicial' => 'tudo',
            'ajuda' => 'As ordens nascem em rascunho e as requisições, abertas. Nada sai do estoque.']];
    }

    public function colunas(): array
    {
        return ['produto' => ['Produto', 'texto'], 'filial' => ['Filial', 'texto'], 'o_que' => ['O que fazer', 'selo'], 'falta' => ['Quanto', 'qtd'], 'saldo' => ['Saldo', 'qtd'], 'chega' => ['A chegar', 'qtd'], 'prometido' => ['Prometido', 'qtd'],
            'guardar' => ['Repor até', 'qtd'], 'motivo' => ['Por quê', 'texto']];
    }

    public function acoes(Contexto $c): array
    {
        $q = ['quantidade' => ['rotulo' => 'Quantidade', 'tipo' => 'numero', 'minimo' => 0.0001]];

        return ['comprar' => ['rotulo' => 'Requisitar', 'campos' => $q, 'confirma' => 'Abre uma requisição de compra.'], 'fabricar' => ['rotulo' => 'Criar ordem', 'campos' => $q, 'confirma' => 'Cria a ordem em rascunho, pela receita.']];
    }

    public function linhas(Contexto $c): iterable
    {
        return $this->faltas($c->empresa, $c->filiais)->map(fn ($x) => ['id' => "{$x->location_id}-{$x->variation_id}", 'produto' => $x->produto, 'filial' => $x->filial, 'o_que' => $x->fabricar ? ['Fabricar', 'neutral'] : ['Comprar', 'warning'],
            'falta' => $x->falta, 'saldo' => $x->saldo, 'chega' => $x->chega, 'prometido' => $x->prometido, 'guardar' => max($x->maximo, $x->ponto),
            'motivo' => match (true) {
                $x->nivel > 0 => 'insumo do que vai ser fabricado', $x->previsto < 0 => 'o que foi prometido passa do que há', $x->previsto >= $x->minimo => 'chegou à hora de pedir', default => 'abaixo do mínimo',
            }.($x->bloqueada > 0 ? ' ('.Listas::br($x->bloqueada).' do saldo não pode sair)' : ''),
            'acoes' => [$x->fabricar ? 'fabricar' : 'comprar'], 'valores' => [$x->fabricar ? 'fabricar' : 'comprar' => ['quantidade' => $x->falta]]]);
    }

    public function gravar(Contexto $c, array $d): string
    {
        $faltas = $this->faltas($c->empresa, [$d['local']]);
        $comprar = $d['o_que'] === 'fabricar' ? collect() : $faltas->where('fabricar', false);
        $fabricar = $d['o_que'] === 'comprar' ? collect() : $faltas->where('fabricar', true);
        if ($comprar->isEmpty() && $fabricar->isEmpty()) {
            $this->recusar('Nada falta nesta filial.');
        }
        foreach ($fabricar as $x) {
            $this->ordem($c, $d['local'], $x->variation_id, $x->falta);
        }
        if ($comprar->isNotEmpty()) {
            $this->requisitar($c, $d['local'], $comprar->map(fn ($x) => ['variation_id' => $x->variation_id, 'quantidade' => $x->falta])->values()->all());
        }

        return trim(($comprar->isNotEmpty() ? "Requisição criada com {$comprar->count()} produtos. " : '').($fabricar->isNotEmpty() ? "{$fabricar->count()} ordens em rascunho." : ''));
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        [$filial, $variacao] = array_pad(array_map('intval', explode('-', $id)), 2, 0);
        $c->podeFilial($filial) || $this->recusar('Você não cuida desta filial.');
        app(\App\Services\Suprimentos\LocalForaDaVenda::class)->recusa($c->empresa, $filial) === null || $this->recusar('Este local não vende e não é reposto.'); // US-ESTOQUE-020

        return $acao === 'fabricar' ? 'Ordem '.$this->ordem($c, $filial, $variacao, $d['quantidade']).' criada em rascunho.'
            : 'Requisição '.$this->requisitar($c, $filial, [['variation_id' => $variacao, 'quantidade' => $d['quantidade']]]).' aberta.';
    }

    private function ordem(Contexto $c, int $filial, int $variacao, float $quantidade): string
    {
        return (string) app(OrdemDeFabricacao::class)->criar($c->empresa, $filial, $variacao, $quantidade, 'Do plano de '.now()->format('d/m/Y'), (int) $c->usuario->id)->getAttribute('ref_no');
    }

    private function requisitar(Contexto $c, int $filial, array $itens): string
    {
        return (string) $this->movimento->requisicao($c->empresa, $filial, $itens, 'Do plano de '.now()->format('d/m/Y'), (int) $c->usuario->id)->getAttribute('ref_no');
    }

    /** @param list<int>|null $filiais */
    private function faltas(int $empresa, ?array $filiais): Collection
    {
        // O que já está em requisição aberta foi pedido ontem: não pede de novo.
        $pedido = DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.business_id', $empresa)->where('t.type', 'purchase_requisition')->whereIn('t.status', ['ordered', 'partial'])
            ->groupBy('t.location_id', 'l.variation_id')->selectRaw("CONCAT(t.location_id, '-', l.variation_id) as k, SUM(GREATEST(l.quantity - l.po_quantity_purchased, 0)) as q")->pluck('q', 'k');
        $l = $this->plano->calcular($empresa, $filiais)->map(function ($x, $k) use ($pedido) {
            $x->falta = $x->fabricar ? $x->falta : round($x->falta - (float) ($pedido[$k] ?? 0), 4);

            return $x;
        })->filter(fn ($x) => $x->falta > 0);
        $nomes = Listas::nomes($empresa, $l->pluck('variation_id')->all());
        $locais = DB::table('business_locations')->where('business_id', $empresa)->pluck('name', 'id');

        return $l->filter(fn ($x) => isset($nomes[$x->variation_id]))->each(function ($x) use ($nomes, $locais): void {
            $x->produto = $nomes[$x->variation_id];
            $x->filial = $locais[$x->location_id] ?? '';
        })->sortBy([['nivel', 'asc'], ['produto', 'asc']])->values();
    }
}
