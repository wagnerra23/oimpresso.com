<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use App\Services\Suprimentos\PrevisaoDeVenda;
use Illuminate\Support\Facades\DB;

/** Mínimo, ponto de pedido e máximo por filial. Sem linha aqui, vale o alerta do cadastro para todas. */
final class LimitesPorFilial extends Assunto
{
    public function __construct(private readonly PrevisaoDeVenda $previsao) {}

    public function regra(): string
    {
        return 'limites_por_filial';
    }

    public function titulo(): string
    {
        return 'Mínimo e máximo';
    }

    public function explica(): string
    {
        return 'Quando pedir e até quanto repor em cada filial. Sem limite aqui, vale o alerta do cadastro do produto.';
    }

    public function botao(): string
    {
        return 'Novo limite';
    }

    public function campos(Contexto $c): array
    {
        return ['produto' => ['rotulo' => 'Produto', 'tipo' => 'produto'], 'local' => ['rotulo' => 'Filial', 'tipo' => 'local']] + $this->numerosDoLimite();
    }

    private function numerosDoLimite(): array
    {
        return ['minimo' => ['rotulo' => 'Mínimo', 'tipo' => 'numero', 'ajuda' => 'Abaixo disso é falta.'], 'ponto' => ['rotulo' => 'Pedir quando chegar a', 'tipo' => 'numero'], 'maximo' => ['rotulo' => 'Repor até', 'tipo' => 'numero']];
    }

    public function colunas(): array
    {
        return ['produto' => ['Produto', 'texto'], 'filial' => ['Filial', 'texto'], 'saldo' => ['Saldo', 'qtd'], 'minimo' => ['Mínimo', 'qtd'], 'ponto' => ['Pedir em', 'qtd'], 'maximo' => ['Repor até', 'qtd'], 'mes' => ['Sai em 30 dias', 'qtd'], 'situacao' => ['Situação', 'selo']];
    }

    public function acoes(Contexto $c): array
    {
        return ['mudar' => ['rotulo' => 'Mudar', 'campos' => $this->numerosDoLimite()], 'tirar' => ['rotulo' => 'Tirar', 'confirma' => 'Volta a valer o alerta do cadastro.']];
    }

    public function linhas(Contexto $c): iterable
    {
        $previsao = $this->previsao->calcular($c->empresa, $c->filiais, null, DB::table('estoque_limites')->where('business_id', $c->empresa)->distinct()->pluck('variation_id')->map(fn ($v) => (int) $v)->all());

        return Listas::comProduto(DB::table('estoque_limites as x'), $c->empresa, 'x.variation_id')->join('business_locations as f', 'f.id', '=', 'x.location_id')->where('x.business_id', $c->empresa)->when($c->filiais !== null, fn ($q) => $q->whereIn('x.location_id', $c->filiais))
            ->orderBy('p.name')->selectRaw('x.*, f.name as filial, '.Listas::produto().' as produto, (SELECT SUM(s.qty_available) FROM variation_location_details s WHERE s.location_id = x.location_id AND s.variation_id = x.variation_id) as saldo')->get()
            ->map(fn ($x) => ['id' => $x->id, 'produto' => $x->produto, 'filial' => $x->filial, 'saldo' => (float) $x->saldo, 'minimo' => (float) $x->minimo, 'ponto' => (float) $x->ponto, 'maximo' => (float) $x->maximo, 'mes' => isset($previsao["{$x->location_id}-{$x->variation_id}"]) ? round($previsao["{$x->location_id}-{$x->variation_id}"]->dias30, 1) : null,
                'situacao' => $x->saldo < $x->minimo ? ['Abaixo do mínimo', 'destructive'] : ($x->saldo <= $x->ponto ? ['Hora de pedir', 'warning'] : ($x->maximo > 0 && $x->saldo > $x->maximo ? ['Acima do máximo', 'neutral'] : ['Certo', 'success'])),
                'acoes' => ['mudar', 'tirar'], 'valores' => ['mudar' => ['minimo' => (float) $x->minimo, 'ponto' => (float) $x->ponto, 'maximo' => (float) $x->maximo]]]);
    }

    public function gravar(Contexto $c, array $d): string
    {
        $this->conferir($d);
        $igual = ['business_id' => $c->empresa, 'location_id' => $d['local'], 'variation_id' => $d['produto']];
        if (DB::table('estoque_limites')->where($igual)->exists()) {
            $this->recusar('Este produto já tem limite nesta filial. Use Mudar.');
        }
        DB::table('estoque_limites')->insert($igual + ['minimo' => $d['minimo'], 'ponto' => $d['ponto'], 'maximo' => $d['maximo'], 'created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()]);

        return 'Limite gravado.';
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        $x = $this->registro('estoque_limites', $c, $id);
        $c->podeFilial((int) $x->location_id) || $this->recusar('Você não cuida desta filial.');
        if ($acao === 'tirar') {
            DB::table('estoque_limites')->where('id', $x->id)->delete();

            return 'Limite tirado.';
        }
        $this->conferir($d);
        DB::table('estoque_limites')->where('id', $x->id)->update(['minimo' => $d['minimo'], 'ponto' => $d['ponto'], 'maximo' => $d['maximo'], 'updated_at' => now()]);

        return 'Limite mudado.';
    }

    private function conferir(array $d): void
    {
        if ($d['ponto'] < $d['minimo'] || $d['maximo'] < $d['ponto']) {
            $this->recusar('O certo é mínimo, depois o ponto de pedir, depois o máximo, cada um maior ou igual ao anterior.');
        }
    }
}
