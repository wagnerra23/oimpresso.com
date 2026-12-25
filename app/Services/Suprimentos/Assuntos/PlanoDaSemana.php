<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** O que se quer fabricar em cada semana, comparado com o que ficou pronto e o que está em ordem. */
final class PlanoDaSemana extends Assunto
{
    public function regra(): string
    {
        return 'plano_da_semana';
    }

    public function titulo(): string
    {
        return 'Plano da semana';
    }

    public function explica(): string
    {
        return 'Quanto fabricar de cada produto por semana, comparado com o que ficou pronto.';
    }

    public function permissaoDeVer(): string
    {
        return 'manufacturing.access_production';
    }

    public function permissaoDeMudar(): string
    {
        return 'manufacturing.access_production';
    }

    public function botao(): string
    {
        return 'Planejar produto';
    }

    public function campos(Contexto $c): array
    {
        $semana = fn (int $n) => now()->startOfWeek()->addWeeks($n);

        return ['produto' => ['rotulo' => 'Produto', 'tipo' => 'produto'], 'semana' => ['rotulo' => 'Semana', 'tipo' => 'escolha', 'inicial' => $semana(0)->toDateString(),
            'opcoes' => collect(range(0, 12))->mapWithKeys(fn ($n) => [$semana($n)->toDateString() => $semana($n)->format('d/m').' a '.$semana($n)->addDays(6)->format('d/m')])->all()], 'quantidade' => ['rotulo' => 'Quantidade', 'tipo' => 'numero', 'minimo' => 0.0001]];
    }

    public function colunas(): array
    {
        return ['semana' => ['Semana', 'texto'], 'produto' => ['Produto', 'texto'], 'quantidade' => ['Planejado', 'qtd'], 'pronto' => ['Ficou pronto', 'qtd'], 'em_ordem' => ['Em ordem', 'qtd'], 'feito' => ['Feito', 'pct'], 'situacao' => ['Situação', 'selo']];
    }

    public function numeros(Contexto $c): array
    {
        // Só as semanas que já terminaram, e cada produto conta no máximo 100%: sobra de um não paga a falta do outro.
        $l = collect($this->linhas($c))->where('terminou', true);
        $soma = $l->sum('quantidade');

        return [['rotulo' => 'Cumprimento do plano', 'valor' => $soma > 0 ? $l->sum(fn ($x) => min($x['pronto'], $x['quantidade'])) / $soma * 100 : null, 'tipo' => 'pct', 'nota' => 'semanas terminadas']];
    }

    public function acoes(Contexto $c): array
    {
        return ['mudar' => ['rotulo' => 'Mudar', 'campos' => ['quantidade' => ['rotulo' => 'Quantidade', 'tipo' => 'numero', 'ajuda' => 'Zero tira do plano.']]]];
    }

    public function linhas(Contexto $c): iterable
    {
        $feito = DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.business_id', $c->empresa)->where('t.type', 'production_purchase')->where('t.transaction_date', '>=', now()->startOfWeek()->subWeeks(12))
            ->when($c->filiais !== null, fn ($q) => $q->whereIn('t.location_id', $c->filiais))->groupBy('l.variation_id', 't.status', 'semana')
            ->selectRaw('l.variation_id, t.status, DATE(DATE_SUB(t.transaction_date, INTERVAL WEEKDAY(t.transaction_date) DAY)) as semana, SUM(l.quantity) as q')->get()->groupBy(fn ($x) => "{$x->variation_id}|{$x->semana}");

        return Listas::comProduto(DB::table('mfg_plano_semanas as x'), $c->empresa, 'x.variation_id')->where('x.business_id', $c->empresa)->where('x.semana', '>=', now()->startOfWeek()->subWeeks(12)->toDateString())->orderByDesc('x.semana')->orderBy('p.name')
            ->selectRaw('x.*, '.Listas::produto().' as produto')->get()->map(function ($x) use ($feito) {
                $f = $feito["{$x->variation_id}|{$x->semana}"] ?? collect();
                $pronto = (float) $f->where('status', 'received')->sum('q');
                $s = Carbon::parse($x->semana);
                $terminou = $s->copy()->addDays(7)->isPast();
                $parte = $pronto / max(0.0001, (float) $x->quantidade) * 100;

                return ['id' => $x->id, 'semana' => $s->format('d/m').' a '.$s->copy()->addDays(6)->format('d/m'), 'produto' => $x->produto, 'quantidade' => (float) $x->quantidade, 'pronto' => $pronto, 'em_ordem' => (float) $f->where('status', 'pending')->sum('q'), 'feito' => $parte, 'terminou' => $terminou,
                    'situacao' => $parte >= 100 ? ['Cumprido', 'success'] : ($terminou ? ['Não cumprido', 'destructive'] : ($s->isFuture() ? ['Ainda vai começar', 'neutral'] : ['Em andamento', 'warning'])),
                    'acoes' => $terminou ? [] : ['mudar'], 'valores' => ['mudar' => ['quantidade' => (float) $x->quantidade]]];
            })->all();
    }

    public function gravar(Contexto $c, array $d): string
    {
        $igual = ['business_id' => $c->empresa, 'variation_id' => $d['produto'], 'semana' => $d['semana']];
        if (DB::table('mfg_plano_semanas')->where($igual)->exists()) {
            $this->recusar('Este produto já está no plano dessa semana. Use Mudar.');
        }
        DB::table('mfg_plano_semanas')->insert($igual + ['quantidade' => $d['quantidade'], 'created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()]);

        return 'Produto planejado.';
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        $x = $this->registro('mfg_plano_semanas', $c, $id);
        if (Carbon::parse($x->semana)->addDays(7)->isPast()) {
            $this->recusar('A semana já terminou: o plano dela não muda mais.');
        }
        $d['quantidade'] > 0 ? DB::table('mfg_plano_semanas')->where('id', $x->id)->update(['quantidade' => $d['quantidade'], 'updated_at' => now()]) : DB::table('mfg_plano_semanas')->where('id', $x->id)->delete();

        return $d['quantidade'] > 0 ? 'Plano mudado.' : 'Tirado do plano.';
    }
}
