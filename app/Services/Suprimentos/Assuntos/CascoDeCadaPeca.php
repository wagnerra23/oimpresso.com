<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\Balcao\CascoDaVenda;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use Illuminate\Support\Facades\DB;

/** Quanto se cobra de casco em cada peça vendida à base de troca. */
final class CascoDeCadaPeca extends Assunto
{
    public function regra(): string
    {
        return CascoDaVenda::REGRA;
    }

    public function titulo(): string
    {
        return 'Valor do casco';
    }

    public function explica(): string
    {
        return 'Quanto a venda cobra a mais, por peça, até o cliente trazer a velha. Mudar aqui vale para as próximas vendas; o que já foi cobrado não muda.';
    }

    public function botao(): string
    {
        return 'Definir o casco';
    }

    public function permissaoDeVer(): string
    {
        return 'product.view';
    }

    public function permissaoDeMudar(): string
    {
        return 'product.update';
    }

    public function campos(Contexto $c): array
    {
        return ['peca' => ['rotulo' => 'Peça', 'tipo' => 'produto'], 'valor' => ['rotulo' => 'Casco por unidade', 'tipo' => 'dinheiro', 'minimo' => 0.01]];
    }

    public function colunas(): array
    {
        return ['peca' => ['Peça', 'texto'], 'valor' => ['Casco por unidade', 'dinheiro']];
    }

    public function acoes(Contexto $c): array
    {
        return ['mudar' => ['rotulo' => 'Mudar', 'campos' => ['valor' => ['rotulo' => 'Casco por unidade', 'tipo' => 'dinheiro', 'minimo' => 0.01]]], 'tirar' => ['rotulo' => 'Tirar', 'confirma' => 'As próximas vendas desta peça não cobram casco.']];
    }

    public function linhas(Contexto $c): iterable
    {
        return Listas::comProduto(DB::table('cascos_das_pecas as x'), $c->empresa, 'x.variation_id')->where('x.business_id', $c->empresa)->orderBy('p.name')->limit(2000)
            ->selectRaw('x.id, x.valor, '.Listas::produto().' as peca')->get()
            ->map(fn (\stdClass $x) => ['id' => $x->id, 'peca' => $x->peca, 'valor' => (float) $x->valor, 'acoes' => ['mudar', 'tirar'], 'valores' => ['mudar' => ['valor' => (float) $x->valor]]]);
    }

    public function gravar(Contexto $c, array $d): string
    {
        DB::table('cascos_das_pecas')->upsert([['business_id' => $c->empresa, 'variation_id' => $d['peca'], 'valor' => round($d['valor'], 2), 'created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()]],
            ['business_id', 'variation_id'], ['valor', 'updated_at']);

        return 'Casco definido.';
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        $linha = DB::table('cascos_das_pecas')->where('id', $this->registro('cascos_das_pecas', $c, $id)->id);
        if ($acao === 'tirar') {
            $linha->delete();

            return 'Esta peça não cobra mais casco.';
        }
        $linha->update(['valor' => round($d['valor'], 2), 'updated_at' => now()]);

        return 'Casco mudado.';
    }
}
