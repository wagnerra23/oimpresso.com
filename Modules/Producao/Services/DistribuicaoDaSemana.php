<?php

declare(strict_types=1);

namespace Modules\Producao\Services;

/**
 * A conta de "Distribuir a semana" (US-PCP-036 · UC-PCPES-01): quem faz e quando, para cada etapa que ainda não tem dia.
 * Não lê banco nem relógio: recebe o retrato montado por `SemanaDaProducao` e devolve a proposta. A prévia (`propor`) e a
 * confirmação (`recusa`) usam as MESMAS regras daqui, então o que a prévia oferece a confirmação aceita, salvo mudança
 * feita por outra pessoa no meio.
 *
 * Ordem: a OS que vence antes; a etapa anterior pronta; quem faz e tem espaço no horário; o dia mais cedo; no empate,
 * quem já responde pela etapa, depois quem é do setor, depois quem tem menos horas marcadas.
 *
 * Regra simples, uma OS por vez: não procura a melhor combinação da semana inteira.
 *
 * Horário aqui é minuto inteiro desde 1970 na hora da parede (sem fuso): `minuto()` e `texto()` convertem.
 *
 * Retrato:
 *   agora, dias (list<Y-m-d>)
 *   pessoas  [id => {nome, setor, abre, fecha}] (abre e fecha em minutos do dia)
 *   ausentes [id => [Y-m-d => true]]
 *   gente    [id => list<[ini, fim]>]   horários ocupados da pessoa
 *   maquinas [posto_id => list<[ini, fim]>]   horários ocupados; só máquina (na bancada cabem várias pessoas)
 *   paradas  [posto_id => list<[ini, fim]>]   manutenção marcada, de qualquer posto
 *   ordens   [chave => {numero, cliente, prazo, parada, chega, etapas: list<Etapa>}]
 *   Etapa = {id, nome, bloco, trilha, ordem, dura, fim, solta, fora_daqui, posto_id, posto, setor, user_id, operadores}
 *     fim: quando termina (0 = já feita; nulo = ainda sem dia) · solta: pendente e sem dia
 *     fora_daqui: motivo para nunca distribuir (instalação, posto desativado) ou nulo
 *
 * @phpstan-type Etapa array{id:int, nome:string, bloco:int, trilha:int, ordem:int, dura:int, fim:?int, solta:bool, fora_daqui:?string, posto_id:?int, posto:?string, setor:?string, user_id:?int, operadores:list<int>}
 * @phpstan-type OrdemDaSemana array{numero:string, cliente:?string, prazo:?string, parada:?string, chega:?string, etapas:list<Etapa>}
 * @phpstan-type Retrato array{agora:int, dias:list<string>, pessoas:array<int, array{nome:string, setor:?string, abre:int, fecha:int}>, ausentes:array<int, array<string, bool>>, gente:array<int, list<array{0:int, 1:int}>>, maquinas:array<int, list<array{0:int, 1:int}>>, paradas:array<int, list<array{0:int, 1:int}>>, ordens:array<string, OrdemDaSemana>}
 */
final class DistribuicaoDaSemana
{
    /** A prévia começa de 15 em 15 minutos, como a Linha do tempo. */
    public const PASSO = 15;

    /** @var Retrato */
    private array $r;

    /** @param Retrato $retrato */
    public function __construct(array $retrato)
    {
        $this->r = $retrato;
    }

    public static function minuto(string $dataHora): int
    {
        return intdiv((int) strtotime(substr(str_replace('T', ' ', $dataHora), 0, 16).' UTC'), 60);
    }

    public static function texto(int $minuto): string
    {
        return gmdate('Y-m-d H:i', $minuto * 60);
    }

    /**
     * @param  array<int, int>  $fixos  etapa => pessoa escolhida pelo gestor
     * @param  list<int>  $tirados  etapas que o gestor tirou da prévia
     * @return array{plano: list<array<string, mixed>>, fora: list<array<string, mixed>>}
     */
    public function propor(array $fixos = [], array $tirados = []): array
    {
        $plano = $fora = [];
        $chaves = array_keys($this->r['ordens']);
        usort($chaves, fn ($a, $b) => [$this->r['ordens'][$a]['prazo'] ?? '9999', $this->primeira($a)] <=> [$this->r['ordens'][$b]['prazo'] ?? '9999', $this->primeira($b)]);

        foreach ($chaves as $chave) {
            $o = $this->r['ordens'][$chave];
            $soltas = array_values(array_filter($this->etapas($chave), fn ($e) => $e['solta'] && $e['fora_daqui'] === null));
            if ($soltas === []) {
                continue;
            }
            $base = ['chave' => $chave, 'numero' => $o['numero'], 'cliente' => $o['cliente']];
            if ($o['parada'] !== null) {
                $n = count($soltas);
                $fora[] = $base + ['id' => $soltas[0]['id'], 'etapa' => $n === 1 ? $soltas[0]['nome'] : $n.' etapas', 'motivo' => $o['parada'], 'volta' => false];

                continue;
            }
            foreach ($soltas as $e) {
                $nada = fn (string $motivo, bool $volta = false) => $base + ['id' => $e['id'], 'etapa' => $e['nome'], 'motivo' => $motivo, 'volta' => $volta];
                if (in_array($e['id'], $tirados, true)) {
                    $fora[] = $nada('Você tirou da prévia', true);

                    continue;
                }
                $antes = $this->anteriores($chave, $e);
                $sem = $this->semDia($antes);
                if ($sem !== null) {
                    $fora[] = $nada("Espera {$sem}, que está sem dia");

                    continue;
                }
                $gente = $this->quemFaz($e);
                if ($gente === []) {
                    $fora[] = $nada($e['posto'] === null ? 'A etapa não tem posto nem responsável' : "Ninguém está marcado para operar {$e['posto']}");

                    continue;
                }
                $fixo = isset($fixos[$e['id']]) && in_array($fixos[$e['id']], $gente, true) ? $fixos[$e['id']] : null;
                $vaga = null;
                foreach ($fixo !== null ? [$fixo] : $gente as $p) {
                    $v = $this->vaga($chave, $e, $p, $this->maiorFim($antes));
                    // Só troca de pessoa se o DIA for mais cedo: no mesmo dia vale a ordem de `quemFaz`.
                    if ($v !== null && ($vaga === null || intdiv($v[1], 1440) < intdiv($vaga[1], 1440))) {
                        $vaga = [$p, $v[1]];
                    }
                }
                if ($vaga === null) {
                    $quem = $fixo !== null ? $this->r['pessoas'][$fixo]['nome'] : 'Ninguém que faz isso';
                    $ate = $this->br((string) end($this->r['dias']));
                    $fora[] = $nada("{$quem} não tem {$this->horas($e['dura'])} livres seguidas até {$ate}", $fixo !== null);

                    continue;
                }
                [$pessoa, $ini] = $vaga;
                $this->marcar($chave, $e['id'], $pessoa, $ini);
                $dia = substr(self::texto($ini), 0, 10);
                $plano[] = $base + ['id' => $e['id'], 'etapa' => $e['nome'], 'user_id' => $pessoa, 'gente' => $gente,
                    'inicio' => self::texto($ini), 'fim' => self::texto($ini + $e['dura']),
                    'motivo' => $this->motivo($o, $e, $pessoa, $gente, $fixo !== null, $antes, $dia),
                    'passa_do_prazo' => $o['prazo'] !== null && $dia > $o['prazo'] ? $o['prazo'] : null];
            }
        }
        usort($plano, fn ($a, $b) => [$a['inicio'], $a['id']] <=> [$b['inicio'], $b['id']]);

        return ['plano' => $plano, 'fora' => $fora];
    }

    /** Por que esta etapa não pode ficar com esta pessoa nesta hora. Nulo = pode. Mesmas regras da prévia. */
    public function recusa(string $chave, int $etapaId, int $pessoa, int $ini): ?string
    {
        $o = $this->r['ordens'][$chave] ?? null;
        $e = $o === null ? null : $this->etapa($chave, $etapaId);
        if ($e === null || ! $e['solta']) {
            return 'Esta etapa já foi programada, começou ou terminou';
        }
        if ($o['parada'] !== null || $e['fora_daqui'] !== null) {
            return $o['parada'] ?? $e['fora_daqui'];
        }
        $antes = $this->anteriores($chave, $e);
        if (($sem = $this->semDia($antes)) !== null) {
            return "Espera {$sem}, que está sem dia";
        }
        if (! in_array($pessoa, $this->quemFaz($e), true)) {
            return 'Quem foi escolhido não faz mais esta etapa';
        }
        if ($ini < $this->r['agora']) {
            return 'O horário da prévia já passou';
        }
        if ($ini < $this->maiorFim($antes)) {
            return 'A etapa anterior desta OS mudou de horário';
        }
        $dia = substr(self::texto($ini), 0, 10);
        if (! $this->trabalha($pessoa, $dia, $o['chega'])) {
            return $o['chega'] !== null && $dia <= $o['chega'] ? 'O material chega depois desse dia' : 'Esse dia ficou sem expediente ou a pessoa está ausente';
        }
        $p = $this->r['pessoas'][$pessoa];
        $zero = self::minuto($dia.' 00:00');
        if ($ini < $zero + $p['abre'] || $ini + $e['dura'] > $zero + $p['fecha']) {
            return "Fica fora do horário de {$p['nome']}";
        }
        if ($this->bate($this->r['gente'][$pessoa] ?? [], $ini, $ini + $e['dura'])) {
            return "{$p['nome']} já tem outro trabalho nessa hora";
        }
        if ($this->bate($this->doPosto($e), $ini, $ini + $e['dura'])) {
            return "{$e['posto']} já tem outro trabalho ou está parada nessa hora";
        }

        return null;
    }

    /** Ocupa a pessoa e a máquina, e dá fim à etapa: as seguintes da mesma OS partem daqui. */
    public function marcar(string $chave, int $etapaId, int $pessoa, int $ini): void
    {
        foreach ($this->r['ordens'][$chave]['etapas'] as $i => $e) {
            if ($e['id'] !== $etapaId) {
                continue;
            }
            $faixa = [$ini, $ini + $e['dura']];
            $this->r['ordens'][$chave]['etapas'][$i] = ['solta' => false, 'fim' => $faixa[1]] + $e;
            $this->r['gente'][$pessoa][] = $faixa;
            if ($e['posto_id'] !== null && isset($this->r['maquinas'][$e['posto_id']])) {
                $this->r['maquinas'][$e['posto_id']][] = $faixa;
            }
        }
    }

    // ── peças ──

    /** @return list<Etapa> na ordem do roteiro; empate (etapa refeita) = a mais antiga antes */
    private function etapas(string $chave): array
    {
        $es = $this->r['ordens'][$chave]['etapas'];
        usort($es, fn ($a, $b) => [$a['bloco'], $a['trilha'], $a['ordem'], $a['id']] <=> [$b['bloco'], $b['trilha'], $b['ordem'], $b['id']]);

        return $es;
    }

    /** @return Etapa|null */
    private function etapa(string $chave, int $id): ?array
    {
        foreach ($this->r['ordens'][$chave]['etapas'] as $e) {
            if ($e['id'] === $id) {
                return $e;
            }
        }

        return null;
    }

    private function primeira(string $chave): int
    {
        return min(array_column($this->r['ordens'][$chave]['etapas'], 'id') ?: [0]);
    }

    /**
     * Todas dos blocos de trás e, no mesmo bloco, as de trás na mesma trilha (trilhas paralelas não se esperam).
     *
     * @param  Etapa  $e
     * @return list<Etapa>
     */
    private function anteriores(string $chave, array $e): array
    {
        return array_values(array_filter($this->etapas($chave), fn ($x) => $x['bloco'] < $e['bloco']
            || ($x['bloco'] === $e['bloco'] && $x['trilha'] === $e['trilha'] && [$x['ordem'], $x['id']] < [$e['ordem'], $e['id']])));
    }

    /** @param list<Etapa> $antes */
    private function semDia(array $antes): ?string
    {
        foreach ($antes as $x) {
            if ($x['fim'] === null) {
                return $x['nome'];
            }
        }

        return null;
    }

    /** @param list<Etapa> $antes */
    private function maiorFim(array $antes): int
    {
        return max([0, ...array_map(fn ($x) => (int) $x['fim'], $antes)]);
    }

    /**
     * Posto com operadores: só eles. Sem operadores, só quem já responde pela etapa: a prévia nunca escolhe alguém ao acaso.
     *
     * @param  Etapa  $e
     * @return list<int>
     */
    private function quemFaz(array $e): array
    {
        $ids = $e['operadores'] !== [] ? $e['operadores'] : ($e['user_id'] !== null ? [$e['user_id']] : []);
        $ids = array_values(array_filter($ids, fn ($id) => isset($this->r['pessoas'][$id])));
        $peso = fn (int $id) => [$id === $e['user_id'] ? 0 : 1, $this->doSetor($id, $e) ? 0 : 1, $this->ocupado($id), $id];
        usort($ids, fn ($a, $b) => $peso($a) <=> $peso($b));

        return $ids;
    }

    /** @param Etapa $e */
    private function doSetor(int $id, array $e): bool
    {
        $s = $this->r['pessoas'][$id]['setor'];

        return $s !== null && $e['setor'] !== null && mb_strtolower(trim($s)) === mb_strtolower(trim($e['setor']));
    }

    /** Minutos já marcados nos dias da distribuição (para o desempate). */
    private function ocupado(int $id): int
    {
        $de = self::minuto($this->r['dias'][0].' 00:00');
        $ate = self::minuto(end($this->r['dias']).' 23:59');
        $n = 0;
        foreach ($this->r['gente'][$id] ?? [] as [$a, $b]) {
            $n += max(0, min($b, $ate) - max($a, $de));
        }

        return $n;
    }

    private function trabalha(int $pessoa, string $dia, ?string $chega): bool
    {
        return in_array($dia, $this->r['dias'], true) && ! isset($this->r['ausentes'][$pessoa][$dia]) && ($chega === null || $dia > $chega);
    }

    /**
     * Primeira hora livre da pessoa (e da máquina) depois de `$depoisDe`.
     *
     * @param  Etapa  $e
     * @return array{0:int, 1:int}|null [pessoa, início]
     */
    private function vaga(string $chave, array $e, int $pessoa, int $depoisDe): ?array
    {
        $p = $this->r['pessoas'][$pessoa];
        $cheio = array_merge($this->r['gente'][$pessoa] ?? [], $this->doPosto($e));
        usort($cheio, fn ($a, $b) => $a <=> $b);
        foreach ($this->r['dias'] as $dia) {
            if (! $this->trabalha($pessoa, $dia, $this->r['ordens'][$chave]['chega'])) {
                continue;
            }
            $zero = self::minuto($dia.' 00:00');
            $h = $this->passo(max($zero + $p['abre'], $depoisDe, $this->r['agora']));
            foreach ($cheio as [$a, $b]) {
                if ($a < $h + $e['dura'] && $b > $h) {
                    $h = $this->passo($b);
                }
            }
            if ($h + $e['dura'] <= $zero + $p['fecha']) {
                return [$pessoa, $h];
            }
        }

        return null;
    }

    /**
     * @param  Etapa  $e
     * @return list<array{0:int, 1:int}>
     */
    private function doPosto(array $e): array
    {
        return $e['posto_id'] === null ? [] : array_merge($this->r['maquinas'][$e['posto_id']] ?? [], $this->r['paradas'][$e['posto_id']] ?? []);
    }

    private function passo(int $m): int
    {
        return intdiv($m + self::PASSO - 1, self::PASSO) * self::PASSO;
    }

    /** @param list<array{0:int, 1:int}> $faixas */
    private function bate(array $faixas, int $ini, int $fim): bool
    {
        foreach ($faixas as [$a, $b]) {
            if ($a < $fim && $b > $ini) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  OrdemDaSemana  $o
     * @param  Etapa  $e
     * @param  list<int>  $gente
     * @param  list<Etapa>  $antes
     */
    private function motivo(array $o, array $e, int $pessoa, array $gente, bool $escolha, array $antes, string $dia): string
    {
        if ($escolha) {
            return 'Escolha sua';
        }
        $nome = fn (int $id) => $this->r['pessoas'][$id]['nome'];
        if ($pessoa !== $gente[0]) {
            return $nome($gente[0]).(isset($this->r['ausentes'][$gente[0]][$dia]) ? ' está ausente' : ' está sem espaço').'; '.$nome($pessoa).' também faz';
        }
        if ($o['chega'] !== null) {
            return 'Depois que o material chegar, '.$this->br($o['chega']);
        }
        $ultima = $antes === [] ? null : $antes[count($antes) - 1];

        return $ultima !== null && $ultima['fim'] > 0 ? 'Depois de '.$ultima['nome'] : 'Primeiro horário livre';
    }

    private function br(string $dia): string
    {
        return substr($dia, 8, 2).'/'.substr($dia, 5, 2);
    }

    private function horas(int $min): string
    {
        return intdiv($min, 60) === 0 ? $min.' min' : intdiv($min, 60).' h'.($min % 60 ? ' '.($min % 60).' min' : '');
    }
}
