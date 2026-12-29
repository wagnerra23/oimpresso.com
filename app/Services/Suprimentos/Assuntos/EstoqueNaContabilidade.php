<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Estoque\ConsultasDeEstoque;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** O valor do estoque no fim do mês contra o saldo que o contador tem, com a pista de onde vem a diferença. */
final class EstoqueNaContabilidade extends Assunto
{
    public function __construct(private readonly ConsultasDeEstoque $consultas) {}

    public function regra(): string
    {
        return 'estoque_na_contabilidade';
    }

    public function titulo(): string
    {
        return 'Bater com a contabilidade';
    }

    public function explica(): string
    {
        return 'O valor do estoque no fim de cada mês contra o saldo da contabilidade, com a pista de onde vem a diferença.';
    }

    public function permissaoDeVer(): string
    {
        return 'view_purchase_price';
    }

    public function botao(): string
    {
        return 'Informar saldo do contador';
    }

    public function campos(Contexto $c): array
    {
        $m = fn (int $n) => now()->startOfMonth()->subMonths($n);

        return ['mes' => ['rotulo' => 'Mês fechado', 'tipo' => 'escolha', 'opcoes' => collect(range(1, 13))->mapWithKeys(fn ($n) => [$m($n)->format('Y-m') => $m($n)->format('m/Y')])->all(), 'inicial' => $m(1)->format('Y-m')],
            'valor' => ['rotulo' => 'Saldo da conta Estoques', 'tipo' => 'dinheiro']];
    }

    public function colunas(): array
    {
        return ['mes' => ['Mês', 'texto'], 'contabil' => ['Contabilidade', 'dinheiro'], 'sistema' => ['Estoque', 'dinheiro'], 'diferenca' => ['Diferença', 'dinheiro'], 'depois' => ['Lançado depois do mês', 'texto'], 'explicacao' => ['Explicação', 'texto'], 'situacao' => ['Situação', 'selo']];
    }

    public function acoes(Contexto $c): array
    {
        return ['explicar' => ['rotulo' => 'Explicar', 'campos' => ['explicacao' => ['rotulo' => 'De onde vem a diferença', 'tipo' => 'texto']]]];
    }

    public function linhas(Contexto $c): iterable
    {
        // A contabilidade é da empresa inteira: quem só vê uma filial não tem como comparar.
        if ($c->filiais !== null) {
            return [];
        }

        return DB::table('estoque_saldo_contabil')->where('business_id', $c->empresa)->orderByDesc('mes')->limit(13)->get()->map(function ($x) use ($c) {
            $fim = Carbon::createFromFormat('!Y-m', $x->mes)->endOfMonth();
            $dif = $this->diferenca($c->empresa, $x->mes, (float) $x->valor);
            $sistema = round((float) $x->valor + $dif, 2);
            // Documento com data do mês gravado depois que ele acabou: o contador não viu.
            $depois = DB::table('transactions')->where('business_id', $c->empresa)->whereIn('type', ['purchase', 'opening_stock', 'stock_adjustment', 'purchase_return', 'production_purchase', 'sell', 'sell_return'])
                ->whereBetween('transaction_date', [$fim->copy()->startOfMonth(), $fim])->where('created_at', '>', $fim)->count();
            $certo = abs($dif) < 0.01;

            return ['id' => $x->id, 'mes' => $fim->format('m/Y'), 'contabil' => (float) $x->valor, 'sistema' => $sistema, 'diferenca' => $dif, 'depois' => $depois === 0 ? 'nada' : "{$depois} lançamentos", 'explicacao' => $x->explicacao ?? ($certo ? 'não precisa' : 'falta explicar'),
                'situacao' => $certo ? ['Bate', 'success'] : ($x->explicacao ? ['Explicada', 'warning'] : ['Não bate', 'destructive']), 'acoes' => $certo ? [] : ['explicar'], 'valores' => ['explicar' => ['explicacao' => $x->explicacao]]];
        });
    }

    /** Estoque no último dia do mês menos o saldo do contador. */
    public function diferenca(int $empresa, string $mes, float $contador): float
    {
        $fim = Carbon::createFromFormat('!Y-m', $mes)->endOfMonth()->toDateString();

        return round(round((float) $this->consultas->naData($empresa, null, $fim)->sum('valor'), 2) - $contador, 2);
    }

    public function gravar(Contexto $c, array $d): string
    {
        $c->filiais === null || $this->recusar('Só quem vê todas as filiais informa o saldo da contabilidade.');
        DB::table('estoque_saldo_contabil')->updateOrInsert(['business_id' => $c->empresa, 'mes' => $d['mes']], ['valor' => $d['valor'], 'explicacao' => null, 'created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()]);

        return 'Saldo informado.';
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        DB::table('estoque_saldo_contabil')->where('id', $this->registro('estoque_saldo_contabil', $c, $id)->id)->update(['explicacao' => $d['explicacao'], 'updated_at' => now()]);

        return 'Explicação gravada.';
    }
}
