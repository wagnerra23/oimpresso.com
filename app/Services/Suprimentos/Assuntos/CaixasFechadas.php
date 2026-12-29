<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\CaixaFechada;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use Illuminate\Support\Facades\DB;

/** Quais produtos só saem em caixa fechada, de quanto é a caixa, e a venda quebrada que a gerente liberou hoje. */
final class CaixasFechadas extends Assunto
{
    public function regra(): string
    {
        return CaixaFechada::REGRA;
    }

    public function titulo(): string
    {
        return 'Só caixa fechada';
    }

    public function explica(): string
    {
        return 'Estes produtos só são vendidos em caixa fechada. Quem pede quantidade quebrada vê as duas que fecham. A gerente pode liberar uma venda quebrada para um cliente.';
    }

    public function permissaoDeVer(): string
    {
        return 'sell.create';
    }

    /** A permissão que a loja já usa para o que só a gerente decide. */
    public function permissaoDeMudar(): string
    {
        return 'sell.delete';
    }

    public function botao(): string
    {
        return 'Novo produto';
    }

    public function campos(Contexto $c): array
    {
        return ['produto' => ['rotulo' => 'Produto', 'tipo' => 'produto', 'ajuda' => 'Vale para todos os tamanhos e cores dele, cada um com a sua caixa.'], 'caixa' => $this->caixa()];
    }

    private function caixa(): array
    {
        return ['rotulo' => 'Quantas unidades na caixa', 'tipo' => 'numero', 'ajuda' => 'Na unidade do estoque.'];
    }

    public function colunas(): array
    {
        return ['produto' => ['Produto', 'texto'], 'caixa' => ['Unidades na caixa', 'qtd'], 'liberado' => ['Liberado hoje', 'texto']];
    }

    public function acoes(Contexto $c): array
    {
        return [
            'liberar' => ['rotulo' => 'Liberar uma venda', 'confirma' => 'Vale hoje, para uma venda só, com esta quantidade exata.', 'campos' => [
                'cliente' => ['rotulo' => 'Cliente', 'tipo' => 'cliente'], 'quantidade' => ['rotulo' => 'Quantidade', 'tipo' => 'numero', 'ajuda' => 'Na unidade do estoque.']]],
            'mudar' => ['rotulo' => 'Mudar', 'campos' => ['caixa' => $this->caixa()]],
            'tirar' => ['rotulo' => 'Tirar', 'confirma' => 'Este produto volta a ser vendido em qualquer quantidade.'],
        ];
    }

    public function linhas(Contexto $c): iterable
    {
        $hoje = DB::table(CaixaFechada::LIBERACOES.' as x')->join('contacts as k', 'k.id', '=', 'x.contact_id')->where('x.business_id', $c->empresa)->where('k.business_id', $c->empresa)
            ->whereNull('x.transaction_id')->where('x.vale_ate', '>=', now()->toDateString())->orderBy('x.id')->get(['x.product_id', 'x.quantidade', 'k.name'])->groupBy('product_id');

        return DB::table(CaixaFechada::TABELA.' as x')->join('products as p', 'p.id', '=', 'x.product_id')->where('x.business_id', $c->empresa)->where('p.business_id', $c->empresa)
            ->orderBy('p.name')->limit(3000)->get(['x.id', 'x.product_id', 'x.multiplo', 'p.name'])
            ->map(fn ($x) => ['id' => $x->id, 'produto' => $x->name, 'caixa' => (float) $x->multiplo,
                'liberado' => ($hoje[$x->product_id] ?? collect())->map(fn ($l) => Listas::br($l->quantidade).' para '.$l->name)->implode('; ') ?: 'Nada',
                'acoes' => ['liberar', 'mudar', 'tirar'], 'valores' => ['mudar' => ['caixa' => (float) $x->multiplo]]]);
    }

    public function gravar(Contexto $c, array $d): string
    {
        $chave = ['business_id' => $c->empresa, 'product_id' => (int) DB::table('variations')->where('id', $d['produto'])->value('product_id')];
        if (DB::table(CaixaFechada::TABELA)->where($chave)->exists()) {
            $this->recusar('Este produto já tem caixa. Use Mudar.');
        }
        DB::table(CaixaFechada::TABELA)->insert($chave + ['multiplo' => $this->positivo($d['caixa']), 'created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()]);

        return 'A partir de agora este produto só é vendido em caixa fechada.';
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        $x = $this->registro(CaixaFechada::TABELA, $c, $id);
        if ($acao === 'tirar') {
            DB::table(CaixaFechada::TABELA)->where('id', $x->id)->delete();

            return 'Este produto volta a ser vendido em qualquer quantidade.';
        }
        if ($acao === 'mudar') {
            DB::table(CaixaFechada::TABELA)->where('id', $x->id)->update(['multiplo' => $this->positivo($d['caixa']), 'updated_at' => now()]);

            return 'Caixa mudada.';
        }
        $quantidade = (float) $d['quantidade'];
        if ($quantidade <= 0 || CaixaFechada::fecha($quantidade, (float) $x->multiplo)) {
            $this->recusar('Esta quantidade não precisa de liberação.');
        }
        // Liberar de novo o que ainda não foi usado não vira duas vendas.
        $igual = ['business_id' => $c->empresa, 'product_id' => $x->product_id, 'contact_id' => $d['cliente'], 'quantidade' => $quantidade, 'vale_ate' => now()->toDateString(), 'transaction_id' => null];
        if (DB::table(CaixaFechada::LIBERACOES)->where($igual)->exists()) {
            $this->recusar('Esta venda já está liberada.');
        }
        DB::table(CaixaFechada::LIBERACOES)->insert($igual + ['created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()]);

        return 'Liberado: '.Listas::br($quantidade).', hoje, para uma venda.';
    }

    private function positivo(float $caixa): float
    {
        if ($caixa <= 0) {
            $this->recusar('A caixa precisa ter mais que zero.');
        }

        return $caixa;
    }
}
