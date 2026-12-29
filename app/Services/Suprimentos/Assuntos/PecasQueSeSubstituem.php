<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\Balcao\PecasSimilares;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use Illuminate\Support\Facades\DB;

/** Qual peça serve no lugar de qual, e quem disse isso. */
final class PecasQueSeSubstituem extends Assunto
{
    public function __construct(private readonly PecasSimilares $similares) {}

    public function regra(): string
    {
        return PecasSimilares::REGRA;
    }

    public function titulo(): string
    {
        return 'Peças similares';
    }

    public function explica(): string
    {
        return 'Peças que servem uma no lugar da outra. Quando falta uma na venda, a tela oferece as outras com saldo, e quem vende decide. Nada é trocado sozinho.';
    }

    public function botao(): string
    {
        return 'Ligar duas peças';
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
        return ['peca' => ['rotulo' => 'Peça', 'tipo' => 'produto'], 'similar' => ['rotulo' => 'Serve no lugar', 'tipo' => 'produto', 'ajuda' => 'Vale nos dois sentidos.']];
    }

    public function colunas(): array
    {
        return ['peca' => ['Peça', 'texto'], 'similar' => ['Serve no lugar', 'texto'], 'quem' => ['Quem cadastrou', 'texto'], 'quando' => ['Quando', 'data']];
    }

    public function acoes(Contexto $c): array
    {
        return ['tirar' => ['rotulo' => 'Tirar', 'confirma' => 'As duas peças deixam de ser oferecidas uma no lugar da outra.']];
    }

    public function linhas(Contexto $c): iterable
    {
        $pares = DB::table('produtos_similares as s')->leftJoin('users as u', 'u.id', '=', 's.created_by')->where('s.business_id', $c->empresa)->orderByDesc('s.id')->limit(2000)
            ->selectRaw('s.id, s.variation_a, s.variation_b, s.created_at, '.Listas::pessoa().' as quem')->get();
        $nomes = Listas::nomes($c->empresa, $pares->pluck('variation_a')->merge($pares->pluck('variation_b'))->all());

        return $pares->map(fn (\stdClass $p) => ['id' => $p->id, 'peca' => $nomes[$p->variation_a] ?? '', 'similar' => $nomes[$p->variation_b] ?? '', 'quem' => (string) $p->quem,
            'quando' => substr((string) $p->created_at, 0, 10), 'acoes' => ['tirar']]);
    }

    public function gravar(Contexto $c, array $d): string
    {
        $this->similares->ligar($c->empresa, (int) $d['peca'], (int) $d['similar'], (int) $c->usuario->id);

        return 'As duas peças passam a ser oferecidas uma no lugar da outra.';
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        DB::table('produtos_similares')->where('id', $this->registro('produtos_similares', $c, $id)->id)->delete();

        return 'As duas peças não são mais similares.';
    }
}
