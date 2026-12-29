<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use App\Services\Suprimentos\PapelEmKg;
use Illuminate\Support\Facades\DB;

/** Formato e gramatura de cada papel, para a compra em kg virar folha, e a conferência na balança. */
final class PapeisEmKg extends Assunto
{
    public function __construct(private readonly PapelEmKg $papel) {}

    public function regra(): string
    {
        return PapelEmKg::REGRA;
    }

    public function titulo(): string
    {
        return 'Papel em kg';
    }

    public function explica(): string
    {
        return 'Formato e gramatura de cada papel. A compra em kg entra no estoque em folhas, e o custo da folha fecha com o valor pago.';
    }

    public function botao(): string
    {
        return 'Cadastrar papel';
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
        return ['papel' => ['rotulo' => 'Papel', 'tipo' => 'produto', 'ajuda' => 'O estoque dele precisa ser em folha.']] + $this->medidas();
    }

    public function colunas(): array
    {
        return ['papel' => ['Papel', 'texto'], 'formato' => ['Formato', 'texto'], 'gramatura' => ['Gramatura (g/m²)', 'qtd'], 'kg_folha' => ['Kg por folha', 'texto'], 'folhas_kg' => ['Folhas por kg', 'qtd'],
            'pesado' => ['Na balança (kg por folha)', 'texto'], 'conferencia' => ['Conferência', 'selo']];
    }

    public function acoes(Contexto $c): array
    {
        return [
            'pesar' => ['rotulo' => 'Conferir na balança', 'campos' => ['folhas' => ['rotulo' => 'Folhas no pacote', 'tipo' => 'numero', 'minimo' => 1], 'kg' => ['rotulo' => 'Peso do pacote (kg)', 'tipo' => 'numero', 'minimo' => 0.0001]]],
            'mudar' => ['rotulo' => 'Mudar', 'campos' => $this->medidas()],
            'tirar' => ['rotulo' => 'Tirar', 'confirma' => 'Este papel deixa de ser comprado em kg. O que já entrou não muda.'],
        ];
    }

    public function linhas(Contexto $c): iterable
    {
        $tolerancia = $this->papel->tolerancia($c->empresa);

        return Listas::comProduto(DB::table('estoque_papeis as x'), $c->empresa, 'x.variation_id')->where('x.business_id', $c->empresa)->orderBy('p.name')->orderBy('x.id')->limit(2000)
            ->selectRaw('x.*, '.Listas::produto().' as papel')->get()->map(function (\stdClass $x) use ($tolerancia): array {
                $peso = $this->peso($x);
                $pesado = $x->pesado_kg === null ? null : $x->pesado_kg / $x->pesado_folhas;

                return ['id' => $x->id, 'papel' => $x->papel, 'formato' => Listas::br($x->largura_cm).' × '.Listas::br($x->altura_cm).' cm', 'gramatura' => (float) $x->gramatura,
                    'kg_folha' => Listas::br($peso, 6), 'folhas_kg' => round(1 / $peso, 4), 'pesado' => $pesado === null ? '' : Listas::br($pesado, 6), 'conferencia' => $this->conferencia($peso, $pesado, $tolerancia),
                    'acoes' => ['pesar', 'mudar', 'tirar'], 'valores' => ['mudar' => ['gramatura' => (float) $x->gramatura, 'largura' => (float) $x->largura_cm, 'altura' => (float) $x->altura_cm]]];
            });
    }

    public function gravar(Contexto $c, array $d): string
    {
        $p = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->leftJoin('units as u', 'u.id', '=', 'p.unit_id')->where('p.business_id', $c->empresa)->where('v.id', $d['papel'])
            ->first(['p.enable_stock', 'u.short_name', 'u.actual_name']);
        if ($p === null || (int) $p->enable_stock !== 1) {
            $this->recusar('Este produto não controla estoque.');
        }
        if (PapelEmKg::ehQuilo($p->short_name) || PapelEmKg::ehQuilo($p->actual_name)) {
            $this->recusar('No cadastro, este produto é contado em kg. Para gastar em folhas, a unidade dele precisa ser folha.');
        }
        $novo = DB::table('estoque_papeis')->insertOrIgnore(['business_id' => $c->empresa, 'variation_id' => $d['papel'], 'created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()] + $this->colunasDaMedida($d));
        if ($novo === 0) {
            $this->recusar('Este papel já está cadastrado. Use Mudar.');
        }

        return 'Papel cadastrado: cada folha pesa '.Listas::br(PapelEmKg::kgPorFolha($d['gramatura'], $d['largura'], $d['altura']), 6).' kg.';
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        $x = $this->registro('estoque_papeis', $c, $id);
        if ($acao === 'tirar') {
            DB::table('estoque_papeis')->where('id', $x->id)->delete();

            return 'Papel tirado da lista.';
        }
        if ($acao === 'mudar') {
            // A pesagem é do papel de verdade: continua valendo e passa a ser comparada com a medida nova.
            DB::table('estoque_papeis')->where('id', $x->id)->update($this->colunasDaMedida($d) + ['updated_at' => now()]);

            return 'Medida mudada. Vale para as próximas compras; o que já entrou não muda.';
        }
        DB::table('estoque_papeis')->where('id', $x->id)->update(['pesado_folhas' => $d['folhas'], 'pesado_kg' => $d['kg'], 'pesado_em' => now(), 'updated_at' => now()]);
        [$texto, $tom] = $this->conferencia($this->peso($x), $d['kg'] / $d['folhas'], $this->papel->tolerancia($c->empresa));

        return 'O pacote deveria pesar '.Listas::br($this->peso($x) * $d['folhas']).' kg e pesou '.Listas::br($d['kg']).' kg. '.($tom === 'success' ? 'Confere.' : "{$texto}. Confira a gramatura e o formato antes de dar entrada.");
    }

    private function medidas(): array
    {
        return ['gramatura' => ['rotulo' => 'Gramatura (g/m²)', 'tipo' => 'numero', 'minimo' => 1], 'largura' => ['rotulo' => 'Largura (cm)', 'tipo' => 'numero', 'minimo' => 1], 'altura' => ['rotulo' => 'Altura (cm)', 'tipo' => 'numero', 'minimo' => 1]];
    }

    /** @param  array<string, mixed>  $d  @return array<string, float> */
    private function colunasDaMedida(array $d): array
    {
        return ['gramatura' => $d['gramatura'], 'largura_cm' => $d['largura'], 'altura_cm' => $d['altura']];
    }

    private function peso(\stdClass $x): float
    {
        return PapelEmKg::kgPorFolha((float) $x->gramatura, (float) $x->largura_cm, (float) $x->altura_cm);
    }

    /** @return array{0: string, 1: string} */
    private function conferencia(float $peso, ?float $pesado, int $tolerancia): array
    {
        if ($pesado === null) {
            return ['Sem pesagem', 'warning'];
        }
        $diferenca = round(($pesado / $peso - 1) * 100, 2);

        return abs($diferenca) <= $tolerancia ? ['Confere', 'success'] : [Listas::br(abs($diferenca), 2).'% mais '.($diferenca > 0 ? 'pesado' : 'leve'), 'destructive'];
    }
}
