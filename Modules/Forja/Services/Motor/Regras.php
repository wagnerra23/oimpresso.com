<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

/**
 * As regras medidas do motor (ADR 0496 item 2) — puro PHP, sem banco, sem IA.
 * Cada função é determinística e coberta por MotorRegrasTest.
 */
final class Regras
{
    /** Chance de dar certo por tipo de ação: (s + 1) ÷ (t + 2). Começa em 0,5. */
    public static function chance(int $sucessos, int $tentativas): float
    {
        $s = max(0, $sucessos);
        $t = max($s, $tentativas);

        return ($s + 1) / ($t + 2);
    }

    /** Nota = R$ em jogo × chance × urgência ÷ minutos do dono × (1 − risco). */
    public static function pontuacao(float $rsEmJogo, float $chance, float $urgencia, int $minutosDono, float $risco): float
    {
        $minutos = max(1, $minutosDono);
        $risco = min(1.0, max(0.0, $risco));

        return round(max(0.0, $rsEmJogo) * $chance * $urgencia / $minutos * (1 - $risco), 4);
    }

    /**
     * Grupo de controle estável: o mesmo caso (empresa + chave) cai sempre no mesmo
     * grupo, para a comparação valer ao longo do tempo. Não depende de sorteio.
     */
    public static function grupo(int $businessId, string $chave, int $controlePercent): string
    {
        if ($controlePercent <= 0) {
            return 'tratado';
        }
        $balde = crc32($businessId.'|'.$chave) % 100;

        return $balde < min(100, $controlePercent) ? 'controle' : 'tratado';
    }

    /** Limiar do aviso na hora: o maior entre o mínimo e o percentual do faturamento de 30 dias. */
    public static function limiar(float $faturamento30d, float $minimo, float $percent, ?float $override = null): float
    {
        if ($override !== null && $override > 0) {
            return round($override, 2);
        }

        return round(max($minimo, $percent * max(0.0, $faturamento30d)), 2);
    }

    /**
     * Urgência da cobrança pela idade do atraso. Atraso recente ainda se recupera bem;
     * acima de 90 dias a chance cai e a pressa não ajuda.
     */
    public static function urgenciaPorAtraso(int $diasAtraso): float
    {
        return match (true) {
            $diasAtraso <= 7  => 1.0,
            $diasAtraso <= 30 => 1.3,
            $diasAtraso <= 60 => 1.6,
            $diasAtraso <= 90 => 1.8,
            default           => 0.8,
        };
    }

    public static function faixaAtraso(int $diasAtraso): string
    {
        return match (true) {
            $diasAtraso <= 30 => '0-30',
            $diasAtraso <= 60 => '31-60',
            $diasAtraso <= 90 => '61-90',
            default           => '90+',
        };
    }

    /**
     * Ordena pela nota (maior primeiro) e desempata pela chave, para que a mesma
     * entrada dê sempre a mesma lista.
     *
     * @param  list<Candidata>  $candidatas
     * @return list<Candidata>
     */
    public static function ordenar(array $candidatas): array
    {
        usort($candidatas, static function (Candidata $a, Candidata $b): int {
            return [$b->pontuacao, $a->chave] <=> [$a->pontuacao, $b->chave];
        });

        return $candidatas;
    }

    /**
     * Quando avisar. Só casos tratados recebem aviso; controle nunca aparece.
     *  - imediato: R$ em jogo ≥ limiar E (prazo ≤ 24 h OU risco fiscal), até `maxImediatos` por dia
     *  - resumo: os `topResumo` seguintes de maior nota
     *  - lista: o resto fica só na tela
     *
     * @param  list<Candidata>  $ordenadas  já ordenadas
     */
    public static function classificarAvisos(array $ordenadas, float $limiar, int $imediatosJaHoje, int $maxImediatos, int $topResumo): void
    {
        $imediatos = max(0, $imediatosJaHoje);
        $resumo = 0;
        foreach ($ordenadas as $c) {
            if ($c->grupo !== 'tratado') {
                $c->aviso = null;

                continue;
            }
            if ($c->rsEmJogo >= $limiar && ($c->prazoCurto || $c->riscoFiscal) && $imediatos < $maxImediatos) {
                $c->aviso = 'imediato';
                $imediatos++;

                continue;
            }
            if ($resumo < $topResumo) {
                $c->aviso = 'resumo';
                $resumo++;

                continue;
            }
            $c->aviso = 'lista';
        }
    }

    /**
     * As vagas de "para hoje" do dia, disputadas pelos cartões novos e pelos que já esperavam o dono.
     * O novo que não foi imediato e ganha vaga vira `resumo` aqui mesmo; devolve o aviso de cada antigo:
     *  - já era imediato e o caso de hoje ainda pede pressa: continua imediato, sem tomar vaga de ninguém
     *  - o caso segue na fonte: disputa pela nota de hoje (a chance é a de quando nasceu)
     *  - o caso não veio hoje (segurado por regra do dono ou fora da fonte): pode esperar
     *
     * @param  list<Candidata>  $novas  já ordenadas e com o imediato decidido
     * @param  list<\Modules\Forja\Entities\Motor\Tarefa>  $antigas
     * @param  array<string, Candidata>  $frescas  `acao|chave` => o caso lido hoje
     * @return array<int, string> id da antiga => aviso
     */
    public static function paraHoje(array $novas, array $antigas, array $frescas, float $limiar, int $vagas): array
    {
        $avisos = [];
        $disputa = [];
        foreach ($novas as $c) {
            if ($c->aviso === 'lista') {
                $disputa[] = ['nota' => $c->pontuacao, 'chave' => $c->chave, 'nova' => $c, 'id' => 0];
            }
        }
        foreach ($antigas as $t) {
            $id = (int) $t->id;
            $avisos[$id] = 'lista';
            $c = $frescas[$t->acao_tipo.'|'.$t->chave] ?? null;
            if ($c === null) {
                continue;
            }
            if ($t->aviso === 'imediato' && $c->rsEmJogo >= $limiar && ($c->prazoCurto || $c->riscoFiscal)) {
                $avisos[$id] = 'imediato';

                continue;
            }
            $disputa[] = ['nota' => self::pontuacao($c->rsEmJogo, (float) $t->chance, $c->urgencia, $c->minutosDono, $c->risco), 'chave' => $c->chave, 'nova' => null, 'id' => $id];
        }
        usort($disputa, static fn (array $a, array $b): int => [$b['nota'], $a['chave'], $a['id']] <=> [$a['nota'], $b['chave'], $b['id']]);
        foreach (array_slice($disputa, 0, max(0, $vagas)) as $d) {
            if ($d['nova'] !== null) {
                $d['nova']->aviso = 'resumo';
            } else {
                $avisos[$d['id']] = 'resumo';
            }
        }

        return $avisos;
    }

    /**
     * Desvio contra o histórico (8 semanas, 2 desvios-padrão). Com menos de 4 pontos
     * não há base: devolve `base=false` e nunca acusa anomalia.
     *
     * @param  list<float>  $historico
     * @return array{base: bool, media: float, desvio_padrao: float, z: float, anormal: bool}
     */
    public static function desvioHistorico(float $atual, array $historico, float $limiteZ = 2.0): array
    {
        $n = count($historico);
        if ($n < 4) {
            return ['base' => false, 'media' => 0.0, 'desvio_padrao' => 0.0, 'z' => 0.0, 'anormal' => false];
        }
        $media = array_sum($historico) / $n;
        $var = 0.0;
        foreach ($historico as $v) {
            $var += ($v - $media) ** 2;
        }
        $dp = sqrt($var / ($n - 1));
        $z = $dp > 0 ? ($atual - $media) / $dp : 0.0;

        return [
            'base'          => true,
            'media'         => round($media, 2),
            'desvio_padrao' => round($dp, 2),
            'z'             => round($z, 2),
            'anormal'       => abs($z) >= $limiteZ,
        ];
    }

    /**
     * Farol contra meta, a mesma régua da Jana: até −5% verde, até −15% amarelo,
     * pior que isso vermelho. `$maiorMelhor=false` inverte (ex.: inadimplência).
     */
    public static function farol(float $realizado, float $meta, bool $maiorMelhor = true): string
    {
        if ($meta == 0.0) {
            return 'sem_meta';
        }
        $gap = ($realizado - $meta) / abs($meta);
        if (! $maiorMelhor) {
            $gap = -$gap;
        }

        return match (true) {
            $gap >= -0.05 => 'verde',
            $gap >= -0.15 => 'amarelo',
            default       => 'vermelho',
        };
    }

    /**
     * Regras de conflito, curtas e testadas (ADR 0496): uma candidata da ação X cai quando
     * existe, para o mesmo assunto, uma candidata de uma ação que bloqueia X.
     * Ex.: não reativar quem está sendo cobrado; não lembrar orçamento abaixo da margem.
     *
     * @param  list<Candidata>  $candidatas
     * @param  array<string, list<string>>  $bloqueadaPor  acao => ações que a bloqueiam
     * @return array{0: list<Candidata>, 1: list<array{acao: string, assunto: string, por: string}>}
     */
    public static function resolverConflitos(array $candidatas, array $bloqueadaPor): array
    {
        $presentes = [];
        foreach ($candidatas as $c) {
            $presentes[$c->assunto()][$c->acaoTipo] = true;
        }

        $ficam = [];
        $caidas = [];
        foreach ($candidatas as $c) {
            $por = null;
            foreach ($bloqueadaPor[$c->acaoTipo] ?? [] as $bloqueadora) {
                if ($bloqueadora !== $c->acaoTipo && isset($presentes[$c->assunto()][$bloqueadora])) {
                    $por = $bloqueadora;
                    break;
                }
            }
            if ($por === null) {
                $ficam[] = $c;
            } else {
                $caidas[] = ['acao' => $c->acaoTipo, 'assunto' => $c->assunto(), 'por' => $por];
            }
        }

        return [$ficam, $caidas];
    }
}
