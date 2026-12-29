<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Estoque\AcertoETiragem;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Perda do acerto e da tiragem de cada ordem, prevista e usada, e quanto a diferença custou. */
final class AcertoDaOrdem extends Assunto
{
    public function __construct(private readonly AcertoETiragem $acerto) {}

    public function regra(): string
    {
        return AcertoETiragem::REGRA;
    }

    public function titulo(): string
    {
        return 'Acerto e tiragem';
    }

    public function explica(): string
    {
        return 'O que se perde acertando a máquina (malas) separado do que se perde rodando. As duas entram no consumo e no custo da ordem.';
    }

    public function botao(): string
    {
        return 'Prever a perda';
    }

    public function permissaoDeVer(): string
    {
        return 'manufacturing.access_production';
    }

    public function permissaoDeMudar(): string
    {
        return 'manufacturing.access_production';
    }

    public function campos(Contexto $c): array
    {
        return ['ordem' => ['rotulo' => 'Ordem em rascunho', 'tipo' => 'escolha', 'opcoes' => Listas::documentos($c, 'production_purchase', ['pending'])],
            'material' => ['rotulo' => 'Papel ou material', 'tipo' => 'produto', 'ajuda' => 'Um que a ordem já usa. A quantidade dela é a base, sem perda.']] + $this->previsao();
    }

    public function colunas(): array
    {
        return ['ordem' => ['Ordem', 'texto'], 'material' => ['Material', 'texto'], 'base' => ['Sem perda', 'qtd'], 'acerto' => ['Acerto previsto', 'qtd'], 'acerto_real' => ['Acerto usado', 'qtd'], 'tiragem' => ['Tiragem prevista', 'qtd'], 'tiragem_real' => ['Tiragem usada', 'qtd'],
            'previsto' => ['Total previsto', 'qtd'], 'usado' => ['Total usado', 'qtd'], 'diferenca' => ['Diferença', 'qtd'], 'custo_acerto' => ['Custo do acerto', 'custo'], 'custo_tiragem' => ['Custo da tiragem', 'custo'], 'custo' => ['Custo da diferença', 'custo'], 'situacao' => ['Situação', 'selo']];
    }

    public function acoes(Contexto $c): array
    {
        return [
            'apontar' => ['rotulo' => 'Apontar o usado', 'campos' => ['acerto' => ['rotulo' => 'Perdido no acerto', 'tipo' => 'numero'], 'tiragem' => ['rotulo' => 'Perdido na tiragem', 'tipo' => 'numero']]],
            'mudar' => ['rotulo' => 'Mudar a previsão', 'campos' => $this->previsao()],
            'tirar' => ['rotulo' => 'Tirar', 'confirma' => 'A ordem volta a consumir só a quantidade sem perda.'],
        ];
    }

    public function linhas(Contexto $c): iterable
    {
        return $this->registros($c)->map(function (\stdClass $x): array {
            $previsto = round($x->base + $x->acerto + $x->tiragem, 4);
            $apontado = $x->acerto_real !== null;
            $usado = $apontado ? round($x->base + $x->acerto_real + $x->tiragem_real, 4) : null;
            $diferenca = $apontado ? round($usado - $previsto, 4) : null;
            $custo = (float) $x->custo;

            return ['id' => $x->id, 'ordem' => $x->ref_no, 'material' => $x->material, 'base' => (float) $x->base, 'acerto' => (float) $x->acerto, 'acerto_real' => $apontado ? (float) $x->acerto_real : null,
                'tiragem' => (float) $x->tiragem, 'tiragem_real' => $apontado ? (float) $x->tiragem_real : null, 'previsto' => $previsto, 'usado' => $usado, 'diferenca' => $diferenca,
                'custo_acerto' => round(($x->acerto_real ?? $x->acerto) * $custo, 2), 'custo_tiragem' => round(($x->tiragem_real ?? $x->tiragem) * $custo, 2), 'custo' => $apontado ? round($diferenca * $custo, 2) : null,
                'situacao' => ! $apontado ? ['Sem apontar', 'warning'] : ($diferenca > 0 ? ['Gastou mais', 'destructive'] : ['Dentro do previsto', 'success']),
                'acoes' => (int) $x->mfg_is_final === 1 ? [] : ['apontar', 'mudar', 'tirar'],
                'valores' => ['apontar' => ['acerto' => (float) ($x->acerto_real ?? $x->acerto), 'tiragem' => (float) ($x->tiragem_real ?? $x->tiragem)], 'mudar' => ['acerto' => (float) $x->acerto, 'pct' => (float) $x->tiragem_pct]]];
        });
    }

    public function numeros(Contexto $c): array
    {
        $linhas = collect($this->linhas($c));

        return [['rotulo' => 'Perdido no acerto', 'valor' => round((float) $linhas->sum('custo_acerto'), 2), 'tipo' => 'custo', 'nota' => 'Sem apontar, conta o previsto'],
            ['rotulo' => 'Perdido na tiragem', 'valor' => round((float) $linhas->sum('custo_tiragem'), 2), 'tipo' => 'custo', 'nota' => 'Sem apontar, conta o previsto'],
            ['rotulo' => 'Diferença do previsto', 'valor' => round((float) $linhas->sum('custo'), 2), 'tipo' => 'custo', 'nota' => 'Só as ordens apontadas']];
    }

    public function gravar(Contexto $c, array $d): string
    {
        $this->filial($c, (int) $d['ordem']);
        $this->acerto->prever($c->empresa, (int) $d['ordem'], (int) $d['material'], (float) $d['acerto'], (float) $d['pct'], (int) $c->usuario->id);

        return 'Perda prevista. A ordem já conta com ela.';
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        $ordem = DB::table('mfg_acertos')->where('business_id', $c->empresa)->where('id', (int) $id)->value('transaction_id') ?? $this->recusar('Este registro não existe mais. Atualize a tela.');
        $this->filial($c, (int) $ordem);
        match ($acao) {
            'apontar' => $this->acerto->apontar($c->empresa, (int) $id, (float) $d['acerto'], (float) $d['tiragem'], (int) $c->usuario->id),
            'mudar' => $this->acerto->mudar($c->empresa, (int) $id, (float) $d['acerto'], (float) $d['pct']),
            default => $this->acerto->tirar($c->empresa, (int) $id),
        };

        return match ($acao) {
            'apontar' => 'Usado apontado. O consumo e o custo da ordem já são os de verdade.',
            'mudar' => 'Previsão mudada.',
            default => 'Perda tirada. A ordem voltou à quantidade sem perda.',
        };
    }

    /** O custo por unidade é o da linha da ordem: finalizada, é o dos lotes consumidos, se a empresa ligou essa regra. */
    private function registros(Contexto $c): Collection
    {
        return Listas::comProduto(DB::table('mfg_acertos as x'), $c->empresa, 'x.variation_id')->join('transactions as t', 't.id', '=', 'x.transaction_id')
            ->leftJoin('transactions as s', fn ($j) => $j->on('s.mfg_parent_production_purchase_id', '=', 't.id')->where('s.type', 'production_sell'))
            ->leftJoin('transaction_sell_lines as l', fn ($j) => $j->on('l.transaction_id', '=', 's.id')->on('l.variation_id', '=', 'x.variation_id'))
            ->where('x.business_id', $c->empresa)->where('t.business_id', $c->empresa)->when($c->filiais !== null, fn ($q) => $q->whereIn('t.location_id', $c->filiais))
            ->groupBy('x.id', 't.ref_no', 't.mfg_is_final', 'p.type', 'p.name', 'v.name')->orderByDesc('x.id')->limit(1000)
            ->selectRaw('x.*, t.ref_no, t.mfg_is_final, '.Listas::produto().' as material, COALESCE(MAX(l.unit_price_inc_tax), 0) as custo')->get();
    }

    private function previsao(): array
    {
        return ['acerto' => ['rotulo' => 'Perda do acerto', 'tipo' => 'numero', 'ajuda' => 'Quantidade fixa, por exemplo 200 folhas.'], 'pct' => ['rotulo' => 'Perda da tiragem (%)', 'tipo' => 'numero', 'ajuda' => 'Sobre a quantidade sem perda.']];
    }

    private function filial(Contexto $c, int $ordem): void
    {
        $local = DB::table('transactions')->where('business_id', $c->empresa)->where('type', 'production_purchase')->where('id', $ordem)->value('location_id');
        if ($local === null || ! $c->podeFilial((int) $local)) {
            $this->recusar('Escolha uma ordem em rascunho.');
        }
    }
}
