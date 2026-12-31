<?php

declare(strict_types=1);

namespace App\Services\MigracaoDeEmpresa;

use Illuminate\Support\Facades\DB;

/** Antes e depois: contagens, dinheiro em centavos e ligações. Qualquer diferença desfaz a migração. */
final class Conferencia
{
    public function __construct(private readonly Mapa $mapa, private readonly int $origem, private readonly int $destino) {}

    /** @return array{linhas: array<string, array<int, int>>, dinheiro: array<string, string>, ligacoes: array<string, int>} */
    public function foto(): array
    {
        $empresas = [$this->origem, $this->destino];
        $linhas = [];
        foreach ($this->mapa->tabelas as $t => $pk) {
            $n = DB::table($t)->whereIn('business_id', $empresas)->groupBy('business_id')->selectRaw('business_id e, COUNT(*) n')->pluck('n', 'e')->all();
            if ($n !== [] && ! $this->mapa->fica($t)) {
                $linhas[$t] = $n;
            }
        }

        // A soma das duas empresas não pode mudar em nenhum mês, tipo ou situação.
        $dinheiro = [];
        foreach (DB::table('fin_titulos')->whereIn('business_id', $empresas)->groupBy('tipo', 'status', 'mes')
            ->selectRaw("tipo, status, DATE_FORMAT(vencimento, '%Y-%m') mes, COUNT(*) n, SUM(valor_total) total, SUM(valor_aberto) aberto")->get() as $l) {
            $dinheiro["títulos {$l->tipo} {$l->status} {$l->mes}"] = "{$l->n} | {$l->total} | {$l->aberto}";
        }
        foreach (DB::table('fin_titulo_baixas')->whereIn('business_id', $empresas)->groupBy('mes')
            ->selectRaw("DATE_FORMAT(data_baixa, '%Y-%m') mes, COUNT(*) n, SUM(valor_baixa) valor, SUM(juros) juros, SUM(multa) multa, SUM(desconto) desconto")->get() as $l) {
            $dinheiro["baixas {$l->mes}"] = "{$l->n} | {$l->valor} | {$l->juros} | {$l->multa} | {$l->desconto}";
        }

        return ['linhas' => $linhas, 'dinheiro' => $dinheiro, 'ligacoes' => $this->ligacoes($this->destino, $this->origem, false)];
    }

    /**
     * @param array{linhas: array<string, array<int, int>>, dinheiro: array<string, string>, ligacoes: array<string, int>} $antes
     * @param array{linhas: array<string, array<int, int>>, dinheiro: array<string, string>, ligacoes: array<string, int>} $depois
     * @param array<string, int> $movidas
     * @return list<string>
     */
    public function comparar(array $antes, array $depois, array $movidas): array
    {
        $erros = [];
        foreach ($antes['linhas'] + $depois['linhas'] as $t => $_) {
            $m = $movidas[$t] ?? 0;
            $a = $antes['linhas'][$t] ?? [];
            $d = $depois['linhas'][$t] ?? [];
            if (($d[$this->destino] ?? 0) !== ($a[$this->destino] ?? 0) + $m || ($d[$this->origem] ?? 0) !== ($a[$this->origem] ?? 0) - $m) {
                $erros[] = "{$t}: a contagem não fecha.";
            }
        }
        foreach ($antes['dinheiro'] + $depois['dinheiro'] as $k => $_) {
            if (($antes['dinheiro'][$k] ?? null) !== ($depois['dinheiro'][$k] ?? null)) {
                $erros[] = "{$k}: o valor mudou.";
            }
        }
        foreach ($depois['ligacoes'] as $k => $n) {
            if ($n > ($antes['ligacoes'][$k] ?? 0)) {
                $erros[] = "{$k}: {$n} linhas movidas apontam para registro que ficou.";
            }
        }

        return $erros;
    }

    /** Linhas que ficaram na origem (auditoria, prontuário) e apontam para registro que foi. Só informa. */
    public function deQuemFicou(): int
    {
        return array_sum($this->ligacoes($this->origem, $this->destino, true));
    }

    /** @return array<string, int> filho numa empresa apontando para pai na outra */
    private function ligacoes(int $filho, int $pai, bool $comAsQueFicam): array
    {
        $saida = [];
        foreach ($this->mapa->vinculos as ['tabela' => $t, 'coluna' => $c, 'pai' => $p]) {
            // Quem criou ou conferiu pode ser um usuário que ficou: não é ligação de dado.
            if ($p === 'users' || ! isset($this->mapa->tabelas[$p]) || ! array_key_exists($t, $this->mapa->tabelas) || (! $comAsQueFicam && $this->mapa->fica($t))) {
                continue;
            }
            $n = DB::table("{$t} as f")->join("{$p} as p", "p.{$this->mapa->tabelas[$p]}", '=', "f.{$c}")->where('f.business_id', $filho)->where('p.business_id', $pai)->count();
            if ($n > 0) {
                $saida["{$t}.{$c}"] = $n;
            }
        }

        return $saida;
    }
}
