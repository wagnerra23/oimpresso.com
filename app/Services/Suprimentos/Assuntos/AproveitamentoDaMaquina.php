<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * OEE de cada máquina nos últimos 30 dias, só com o que a equipe apontou na Produção:
 *   tempo   = horas rodando ÷ horas que ela deveria rodar (horas por dia do posto × dias em que alguém apontou nela)
 *   ritmo   = o que produziu ÷ o que produziria nas horas rodando, pela capacidade do cadastro
 *   boas    = peças boas ÷ peças boas e perdidas
 *   índice  = tempo × ritmo × boas. Sem capacidade no cadastro, o ritmo não é medido e o índice fica sem dado.
 */
final class AproveitamentoDaMaquina extends Assunto
{
    private const DIAS = 30;

    public function regra(): string
    {
        return 'aproveitamento_da_maquina';
    }

    public function titulo(): string
    {
        return 'Aproveitamento da máquina';
    }

    public function explica(): string
    {
        return 'Quanto cada máquina rendeu em 30 dias (OEE): tempo rodando, ritmo e peças boas, com o motivo das paradas.';
    }

    public function permissaoDeVer(): string
    {
        return 'manufacturing.access_production';
    }

    public function colunas(): array
    {
        return ['maquina' => ['Máquina', 'texto'], 'rodou' => ['Horas rodando', 'qtd'], 'devia' => ['Horas previstas', 'qtd'], 'tempo' => ['Tempo', 'pct'], 'ritmo' => ['Ritmo', 'pct'], 'boas' => ['Boas', 'pct'], 'indice' => ['Índice', 'pct'],
            'paradas' => ['Paradas', 'texto'], 'situacao' => ['Situação', 'selo']];
    }

    public function linhas(Contexto $c): iterable
    {
        $desde = now()->subDays(self::DIAS)->startOfDay();
        $postos = DB::table('pcp_postos')->where('business_id', $c->empresa)->where('ativo', 1)->whereIn('id', DB::table('pcp_apontamentos')->where('business_id', $c->empresa)->where('momento', '>=', $desde)->select('posto_id'))->get();
        $linhas = DB::table('pcp_apontamentos')->where('business_id', $c->empresa)->where('momento', '>=', $desde)->whereIn('posto_id', $postos->pluck('id'))->orderBy('momento')->orderBy('id')
            ->get(['id', 'posto_id', 'tipo', 'inicio_id', 'motivo_id', 'momento', 'qtd_produzida', 'qtd_perdida'])->groupBy('posto_id');
        $motivos = DB::table('pcp_motivos')->where('business_id', $c->empresa)->pluck('nome', 'id');

        return $postos->map(function ($p) use ($linhas, $motivos) {
            $a = $linhas[$p->id];
            $inicios = $a->where('tipo', 'inicio')->keyBy('id');
            $fechos = $a->whereNotNull('inicio_id')->where('tipo', '<>', 'inicio')->filter(fn ($x) => isset($inicios[$x->inicio_id]));
            $rodou = $this->uniao($fechos->map(fn ($x) => [strtotime($inicios[$x->inicio_id]->momento), strtotime($x->momento)])->all()) / 3600;
            $devia = $a->map(fn ($x) => substr($x->momento, 0, 10))->unique()->count() * (float) $p->horas_por_dia;
            $boas = (float) $a->sum('qtd_produzida');
            $perdidas = (float) $a->sum('qtd_perdida');
            $tempo = $devia > 0 ? min(1, $rodou / $devia) : null;
            $ritmo = (float) $p->capacidade_por_hora > 0 && $rodou > 0 ? min(1, ($boas + $perdidas) / ($p->capacidade_por_hora * $rodou)) : null;
            $qualidade = $boas + $perdidas > 0 ? $boas / ($boas + $perdidas) : null;
            $indice = $tempo === null || $ritmo === null || $qualidade === null ? null : $tempo * $ritmo * $qualidade * 100;

            return ['id' => $p->id, 'maquina' => $p->nome, 'rodou' => round($rodou, 1), 'devia' => $devia, 'tempo' => $tempo === null ? null : $tempo * 100, 'ritmo' => $ritmo === null ? null : $ritmo * 100, 'boas' => $qualidade === null ? null : $qualidade * 100, 'indice' => $indice,
                'paradas' => $this->paradas($a, $motivos),
                'situacao' => $indice === null ? ['Falta a capacidade ou a produção', 'neutral'] : ($indice >= 85 ? ['Muito bom', 'success'] : ($indice >= 60 ? ['Comum', 'warning'] : ['Baixo', 'destructive']))];
        })->sortBy('indice')->values();
    }

    /** Duas ordens ao mesmo tempo na máquina não contam a hora duas vezes. @param list<array{0: int, 1: int}> $trechos */
    private function uniao(array $trechos): int
    {
        sort($trechos);
        $soma = 0;
        $ate = 0;
        foreach ($trechos as [$de, $a]) {
            $soma += max(0, $a - max($de, $ate));
            $ate = max($ate, $a);
        }

        return $soma;
    }

    /** Da pausa com motivo até o próximo início no mesmo dia. */
    private function paradas(Collection $a, Collection $motivos): string
    {
        $horas = [];
        $lista = $a->values();
        foreach ($lista as $i => $x) {
            if ($x->tipo !== 'pausa') {
                continue;
            }
            $volta = $lista->slice($i + 1)->first(fn ($y) => $y->tipo === 'inicio');
            if ($volta !== null && Carbon::parse($volta->momento)->isSameDay(Carbon::parse($x->momento))) {
                $nome = $motivos[$x->motivo_id] ?? 'sem motivo';
                $horas[$nome] = ($horas[$nome] ?? 0) + (strtotime($volta->momento) - strtotime($x->momento)) / 3600;
            }
        }
        arsort($horas);

        return $horas === [] ? 'nenhuma apontada' : implode('; ', array_map(fn ($n, $h) => $n.' '.number_format($h, 1, ',', '.').' h', array_keys($horas), $horas));
    }
}
