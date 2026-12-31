<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Estoque\InsumoEquivalente;
use App\Services\Estoque\ReservaDoInsumoDaOrdem;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use Illuminate\Support\Facades\DB;

/** Qual insumo serve no lugar de qual, e quem disse isso. O cadastro é o mesmo das peças similares do balcão. */
final class InsumosEquivalentes extends Assunto
{
    public function __construct(private readonly InsumoEquivalente $equivalente) {}

    public function regra(): string
    {
        return InsumoEquivalente::REGRA;
    }

    public function ligado(int $empresa, array $ligadas): bool
    {
        return parent::ligado($empresa, $ligadas) && (bool) ($ligadas[ReservaDoInsumoDaOrdem::REGRA] ?? null);
    }

    public function titulo(): string
    {
        return 'Equivalentes';
    }

    public function explica(): string
    {
        return 'Papéis e insumos que servem um no lugar do outro. Quando falta um, a troca oferece os outros com saldo.';
    }

    public function botao(): string
    {
        return 'Ligar dois produtos';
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
        return ['produto' => ['rotulo' => 'Produto', 'tipo' => 'produto'], 'equivalente' => ['rotulo' => 'Serve no lugar', 'tipo' => 'produto', 'ajuda' => 'Vale nos dois sentidos. Os dois precisam ter a mesma unidade.']];
    }

    public function colunas(): array
    {
        return ['produto' => ['Produto', 'texto'], 'equivalente' => ['Serve no lugar', 'texto'], 'quem' => ['Quem cadastrou', 'texto'], 'quando' => ['Quando', 'data']];
    }

    public function acoes(Contexto $c): array
    {
        return ['tirar' => ['rotulo' => 'Tirar', 'confirma' => 'Os dois deixam de ser oferecidos um no lugar do outro. Troca já feita não muda.']];
    }

    public function linhas(Contexto $c): iterable
    {
        $pares = DB::table('produtos_similares as s')->leftJoin('users as u', 'u.id', '=', 's.created_by')->where('s.business_id', $c->empresa)->orderByDesc('s.id')->limit(2000)
            ->selectRaw('s.id, s.variation_a, s.variation_b, s.created_at, '.Listas::pessoa().' as quem')->get();
        $nomes = Listas::nomes($c->empresa, $pares->pluck('variation_a')->merge($pares->pluck('variation_b'))->all());

        return $pares->map(fn (\stdClass $p) => ['id' => $p->id, 'produto' => $nomes[$p->variation_a] ?? '', 'equivalente' => $nomes[$p->variation_b] ?? '', 'quem' => (string) $p->quem,
            'quando' => substr((string) $p->created_at, 0, 10), 'acoes' => ['tirar']]);
    }

    public function gravar(Contexto $c, array $d): string
    {
        $this->equivalente->ligar($c->empresa, (int) $d['produto'], (int) $d['equivalente'], (int) $c->usuario->id);

        return 'Os dois passam a ser oferecidos um no lugar do outro.';
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        DB::table('produtos_similares')->where('id', $this->registro('produtos_similares', $c, $id)->id)->delete();

        return 'Os dois não são mais equivalentes.';
    }
}
