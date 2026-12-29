<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Contracts\Oficina\PecasPorVeiculo;
use App\Services\Suprimentos\Balcao\TelaDoBalcao;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Em qual carro cada peça serve. O catálogo é o da oficina: o que se cadastra aqui aparece na OS, e o contrário. */
final class PecasPorCarro extends Assunto
{
    public function regra(): string
    {
        return TelaDoBalcao::CARRO;
    }

    public function ligado(int $empresa, array $ligadas): bool
    {
        return parent::ligado($empresa, $ligadas) && app()->bound(PecasPorVeiculo::class);
    }

    public function titulo(): string
    {
        return 'Peças por carro';
    }

    public function explica(): string
    {
        return 'Em qual marca, modelo, motor e ano cada peça serve. É o mesmo catálogo da ordem de serviço, e a venda acha a peça pelo carro.';
    }

    public function botao(): string
    {
        return 'Dizer onde a peça serve';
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
        return ['peca' => ['rotulo' => 'Peça', 'tipo' => 'produto'], 'marca' => ['rotulo' => 'Marca', 'tipo' => 'texto'],
            'modelo' => ['rotulo' => 'Modelo', 'tipo' => 'texto', 'livre' => true, 'ajuda' => 'Em branco, serve em toda a marca.'],
            'motor' => ['rotulo' => 'Motor', 'tipo' => 'texto', 'livre' => true, 'ajuda' => 'Como 1.0 ou 1.6. Em branco, serve em qualquer motor.'],
            'ano_de' => ['rotulo' => 'Do ano', 'tipo' => 'numero', 'livre' => true, 'minimo' => 1900], 'ano_ate' => ['rotulo' => 'Até o ano', 'tipo' => 'numero', 'livre' => true, 'minimo' => 1900]];
    }

    public function colunas(): array
    {
        return ['peca' => ['Peça', 'texto'], 'marca' => ['Marca', 'texto'], 'modelo' => ['Modelo', 'texto'], 'motor' => ['Motor', 'texto'], 'anos' => ['Anos', 'texto'], 'quem' => ['Quem cadastrou', 'texto']];
    }

    public function acoes(Contexto $c): array
    {
        return ['tirar' => ['rotulo' => 'Tirar', 'confirma' => 'A peça deixa de aparecer para este carro, na venda e na ordem de serviço.']];
    }

    public function linhas(Contexto $c): iterable
    {
        $lista = app(PecasPorVeiculo::class)->aplicacoes($c->empresa);
        $nomes = DB::table('products')->where('business_id', $c->empresa)->whereIn('id', array_unique(array_column($lista, 'product_id')))->pluck('name', 'id');
        $pessoas = Listas::pessoas($c->empresa);

        return array_map(fn (\stdClass $a) => ['id' => $a->id, 'peca' => (string) ($nomes[$a->product_id] ?? ''), 'marca' => $a->marca, 'modelo' => (string) $a->modelo === '' ? 'todos' : $a->modelo,
            'motor' => (string) $a->motor === '' ? 'todos' : $a->motor, 'quem' => $pessoas[$a->created_by ?? 0] ?? '', 'acoes' => ['tirar'],
            'anos' => match (true) {
                ! $a->ano_de && ! $a->ano_ate => 'todos', ! $a->ano_ate => "de {$a->ano_de} em diante", ! $a->ano_de => "até {$a->ano_ate}", default => "{$a->ano_de} a {$a->ano_ate}",
            }], $lista);
    }

    public function gravar(Contexto $c, array $d): string
    {
        foreach (['ano_de', 'ano_ate'] as $k) {
            if ($d[$k] !== null && ($d[$k] > 2100 || floor($d[$k]) !== (float) $d[$k])) {
                $this->recusar('Escreva o ano com quatro números.');
            }
        }
        foreach (['marca' => 60, 'modelo' => 80, 'motor' => 40] as $k => $maximo) {
            if (mb_strlen((string) $d[$k]) > $maximo) {
                $this->recusar("O campo {$k} passa de {$maximo} letras.");
            }
        }
        $produto = (int) DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $c->empresa)->where('v.id', $d['peca'])->value('p.id');
        try {
            app(PecasPorVeiculo::class)->marcarCompativel($c->empresa, $produto, (string) $d['marca'], $d['modelo'], $d['ano_de'] === null ? null : (int) $d['ano_de'],
                $d['ano_ate'] === null ? null : (int) $d['ano_ate'], $d['motor'], (int) $c->usuario->id);
        } catch (InvalidArgumentException $e) {
            $this->recusar($e->getMessage());
        }

        return 'Peça ligada ao carro.';
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        app(PecasPorVeiculo::class)->desmarcar($c->empresa, (int) $id) || $this->recusar('Este registro não existe mais. Atualize a tela.');

        return 'A peça não aparece mais para este carro.';
    }
}
