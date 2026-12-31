<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\Balcao\CascoDaVenda;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use Illuminate\Support\Facades\DB;

/** Casco cobrado na venda, esperando o cliente trazer a peça velha. */
final class CascosDosClientes extends Assunto
{
    public function __construct(private readonly CascoDaVenda $cascos) {}

    public function regra(): string
    {
        return CascoDaVenda::REGRA;
    }

    public function titulo(): string
    {
        return 'Cascos dos clientes';
    }

    public function explica(): string
    {
        return 'O que foi cobrado de casco e volta para o cliente quando ele traz a peça velha. É dinheiro que a loja deve: não entra no faturamento nem na nota.';
    }

    public function permissaoDeVer(): string
    {
        return 'sell.view';
    }

    /** Devolve dinheiro: a mesma permissão de cancelar um vale-presente. */
    public function permissaoDeMudar(): string
    {
        return 'sell.delete';
    }

    public function colunas(): array
    {
        return ['venda' => ['Venda', 'texto'], 'cliente' => ['Cliente', 'texto'], 'peca' => ['Peça', 'texto'], 'filial' => ['Filial', 'texto'], 'quantidade' => ['Cascos', 'qtd'], 'cobrado' => ['Cobrado', 'dinheiro'],
            'devolvido' => ['Devolvido', 'dinheiro'], 'conosco' => ['Está na loja', 'dinheiro'], 'ate' => ['Trazer até', 'data'], 'situacao' => ['Situação', 'selo']];
    }

    public function acoes(Contexto $c): array
    {
        $qtd = ['rotulo' => 'Quantos cascos', 'tipo' => 'numero', 'minimo' => 0.0001];

        return ['devolver' => ['rotulo' => 'Trouxe a velha', 'confirma' => 'Devolve o dinheiro do casco ao cliente.', 'campos' => ['quantidade' => $qtd, 'metodo' => ['rotulo' => 'Como devolveu', 'tipo' => 'escolha', 'opcoes' => $this->cascos->formas($c->empresa)]]],
            'recusar' => ['rotulo' => 'Não aceitar', 'confirma' => 'Casco quebrado ou de outra peça. O dinheiro não é devolvido.', 'campos' => ['quantidade' => $qtd, 'motivo' => ['rotulo' => 'Por quê', 'tipo' => 'texto']]]];
    }

    public function linhas(Contexto $c): iterable
    {
        $hoje = now()->toDateString();

        return Listas::comProduto(DB::table('cascos_cobrados as x'), $c->empresa, 'x.variation_id')->join('business_locations as f', 'f.id', '=', 'x.location_id')->leftJoin('contacts as k', 'k.id', '=', 'x.contact_id')
            ->where('x.business_id', $c->empresa)->when($c->filiais !== null, fn ($q) => $q->whereIn('x.location_id', $c->filiais))
            ->orderByRaw('(x.quantidade - x.quantidade_devolvida - x.quantidade_recusada <= 0), x.devolver_ate is null, x.devolver_ate, x.id desc')->limit(2000)
            ->selectRaw('x.*, f.name as filial, k.name as cliente, '.Listas::produto().' as peca')->get()->map(function (\stdClass $x) use ($hoje) {
                $falta = CascoDaVenda::falta($x);
                $vencido = $x->devolver_ate !== null && $x->devolver_ate < $hoje;

                return ['id' => $x->id, 'venda' => (string) $x->venda, 'cliente' => (string) $x->cliente, 'peca' => $x->peca, 'filial' => $x->filial, 'quantidade' => (float) $x->quantidade, 'cobrado' => (float) $x->valor_total,
                    'devolvido' => (float) $x->valor_devolvido, 'conosco' => round((float) $x->valor_total - (float) $x->valor_devolvido, 2), 'ate' => $x->devolver_ate,
                    'situacao' => match (true) {
                        $falta > 0 => $vencido ? ['Prazo terminou', 'destructive'] : ['Falta trazer', 'warning'],
                        (float) $x->quantidade_recusada > 0 => ['Não aceito', 'neutral'], default => ['Devolvido', 'neutral'],
                    },
                    'acoes' => $falta <= 0 ? [] : ($vencido ? ['recusar'] : ['devolver', 'recusar']),
                    'valores' => ['devolver' => ['quantidade' => $falta, 'metodo' => $x->metodo], 'recusar' => ['quantidade' => $falta]]];
            });
    }

    public function numeros(Contexto $c): array
    {
        $s = DB::table('cascos_cobrados')->where('business_id', $c->empresa)->when($c->filiais !== null, fn ($q) => $q->whereIn('location_id', $c->filiais))
            ->selectRaw('COALESCE(SUM(valor_total), 0) as cobrado, COALESCE(SUM(valor_devolvido), 0) as devolvido')->first();

        return [['rotulo' => 'Cobrado de casco', 'valor' => (float) $s->cobrado, 'tipo' => 'dinheiro', 'nota' => 'Fora do faturamento.'], ['rotulo' => 'Devolvido', 'valor' => (float) $s->devolvido, 'tipo' => 'dinheiro'],
            ['rotulo' => 'Está na loja', 'valor' => round((float) $s->cobrado - (float) $s->devolvido, 2), 'tipo' => 'dinheiro', 'nota' => 'O que fazer com o casco que ninguém trouxe é com o contador.']];
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        $casco = $this->registro('cascos_cobrados', $c, $id);
        $c->podeFilial((int) $casco->location_id) || $this->recusar('Este casco é de outra filial.');
        if ($acao === 'recusar') {
            $this->cascos->recusar($c->empresa, (int) $casco->id, $d['quantidade'], $d['motivo'], (int) $c->usuario->id);

            return 'Casco não aceito. Nada foi devolvido.';
        }
        $valor = $this->cascos->devolver($c->empresa, (int) $casco->id, $d['quantidade'], $d['metodo'], (int) $c->usuario->id);

        return 'Devolva R$ '.Listas::br($valor, 2).' ao cliente.';
    }
}
