<?php

namespace Modules\Juridico\Services\Calculo;

use DateTimeImmutable;

/**
 * Aptidão por regra de aposentadoria do RGPS (US-JURIDICO-009): cumpre na data de referência? se não, em que data
 * cumpre mantendo a contribuição (um dia de tempo por dia, sem lacuna). Parâmetros em regras_ec103.php.
 *
 * Direito adquirido (até 13/11/2019): aposentadoria por tempo (35/30), regra 86/96 (Lei 8.213 art. 29-C) e por
 * idade (65/60 + 180 contribuições). Transições da EC 103: art. 15 (pontos), 16 (idade progressiva), 17 (pedágio
 * 50%), 18 (idade), 20 (pedágio 100%); permanente art. 19. Professor, especial e rural ficam fora (o advogado
 * confere).
 */
final class RegrasDeAposentadoria
{
    public const LIMITE_PROJECAO_ANOS = 45;

    /** @var array<string, mixed> */
    private array $p;

    public function __construct(private readonly Tabelas $tabelas)
    {
        $this->p = $tabelas->regras();
    }

    /**
     * @param  array{sexo: string, nascimento: DateTimeImmutable, referencia: DateTimeImmutable, dias_ref: int, dias_ec: int, carencia_ref: int, carencia_ec: int}  $s
     * @return array<string, array<string, mixed>>
     */
    public function avaliar(array $s): array
    {
        $sx = $s['sexo'];
        $ec = Tempo::data((string) $this->p['data_ec103']);
        $nasc = $s['nascimento'];
        $out = [];

        // ── Direito adquirido em 13/11/2019 ──────────────────────────────────────────────────────────────────
        $da = $this->p['direito_adquirido'];
        $idadeEc = Tempo::idadeDecimal($nasc, $ec);
        $anosEc = Tempo::anos($s['dias_ec']);
        $exigeTc = (int) $da['tempo_anos'][$sx] * 365;
        $out['da_tempo'] = $this->adquirido('Aposentadoria por tempo de contribuição (direito adquirido)', 'Lei 8.213 arts. 52–53 e 29 (fator); EC 103 art. 3º',
            $s['dias_ec'] >= $exigeTc && $s['carencia_ec'] >= (int) $da['carencia_meses'],
            [sprintf('tempo em 13/11/2019 ≥ %d anos (%d dias): tinha %d', $da['tempo_anos'][$sx], $exigeTc, $s['dias_ec']), sprintf('carência ≥ 180: tinha %d', $s['carencia_ec'])]);
        $pontosEc = $idadeEc + $anosEc;
        $out['da_8696'] = $this->adquirido('Regra 86/96 sem fator (direito adquirido)', 'Lei 8.213 art. 29-C (Lei 13.183/2015)',
            $s['dias_ec'] >= $exigeTc && $pontosEc + 1e-9 >= (float) $da['pontos_8696'][$sx] && $s['carencia_ec'] >= (int) $da['carencia_meses'],
            [sprintf('pontos em 13/11/2019 (idade %.2f + tempo %.2f) = %.2f ≥ %d', $idadeEc, $anosEc, $pontosEc, $da['pontos_8696'][$sx])]);
        $out['da_idade'] = $this->adquirido('Aposentadoria por idade (direito adquirido)', 'Lei 8.213 arts. 48 e 50',
            $idadeEc >= (float) $da['idade_aposentadoria_idade'][$sx] && $s['carencia_ec'] >= (int) $da['carencia_meses'],
            [sprintf('idade em 13/11/2019 %.2f ≥ %d; carência %d ≥ 180 (tabela do art. 142 para filiados antes de 24/07/1991: o advogado confere)', $idadeEc, $da['idade_aposentadoria_idade'][$sx], $s['carencia_ec'])]);

        // ── Transições e permanente ──────────────────────────────────────────────────────────────────────────
        $a15 = $this->p['art15'];
        $out['art15'] = $this->projetar('Transição por pontos', 'EC 103 art. 15', $s, function (DateTimeImmutable $d, int $dias) use ($a15, $sx, $nasc) {
            $pontos = min((int) $a15['pontos_max'][$sx], (int) $a15['pontos_2019'][$sx] + max(0, (int) $d->format('Y') - 2019));
            $tem = Tempo::idadeDecimal($nasc, $d) + Tempo::anos($dias);

            return [$dias >= (int) $a15['tempo_anos'][$sx] * 365 && $tem + 1e-9 >= $pontos, sprintf('tempo ≥ %d anos e pontos ≥ %d (%s); tinha %.2f pontos', $a15['tempo_anos'][$sx], $pontos, $d->format('Y'), $tem)];
        });

        $a16 = $this->p['art16'];
        $out['art16'] = $this->projetar('Transição por idade mínima progressiva', 'EC 103 art. 16', $s, function (DateTimeImmutable $d, int $dias) use ($a16, $sx, $nasc) {
            $idade = min((float) $a16['idade_max'][$sx], (float) $a16['idade_2019'][$sx] + 0.5 * max(0, (int) $d->format('Y') - 2019));

            return [$dias >= (int) $a16['tempo_anos'][$sx] * 365 && $d >= Tempo::dataDaIdade($nasc, $idade), sprintf('tempo ≥ %d anos e idade ≥ %s (%s)', $a16['tempo_anos'][$sx], self::anosMeses($idade), $d->format('Y'))];
        });

        $a17 = $this->p['art17'];
        $falta17 = max(0, (int) $a17['tempo_anos'][$sx] * 365 - $s['dias_ec']);
        $exige17 = (int) $a17['tempo_anos'][$sx] * 365 + (int) ceil($falta17 * (float) $a17['pedagio']);
        $elegivel17 = $s['dias_ec'] >= (int) $a17['tempo_minimo_ec'][$sx] * 365;
        $out['art17'] = $this->projetar('Transição com pedágio de 50% (com fator)', 'EC 103 art. 17', $s, function (DateTimeImmutable $d, int $dias) use ($elegivel17, $exige17, $falta17, $a17, $sx) {
            return [$elegivel17 && $dias >= $exige17, $elegivel17
                ? sprintf('faltavam %d dias em 13/11/2019; pedágio 50%% = %d; exige %d dias', $falta17, $exige17 - (int) $a17['tempo_anos'][$sx] * 365, $exige17)
                : sprintf('não se aplica: em 13/11/2019 tinha menos de %d anos', $a17['tempo_minimo_ec'][$sx])];
        }, ! $elegivel17);
        $out['art17']['pedagio_dias'] = $elegivel17 ? $exige17 - (int) $a17['tempo_anos'][$sx] * 365 : null;
        $out['art17']['faltavam_dias_ec'] = $falta17;

        $a18 = $this->p['art18'];
        $out['art18'] = $this->projetar('Transição da aposentadoria por idade', 'EC 103 art. 18', $s, function (DateTimeImmutable $d, int $dias, int $carencia) use ($a18, $sx, $nasc) {
            $idade = min((float) $a18['idade_max'][$sx], (float) $a18['idade_2019'][$sx] + ($sx === 'F' ? 0.5 * max(0, (int) $d->format('Y') - 2019) : 0));

            return [$dias >= (int) $a18['tempo_anos'][$sx] * 365 && $carencia >= 180 && $d >= Tempo::dataDaIdade($nasc, $idade), sprintf('idade ≥ %s, 15 anos de contribuição e 180 de carência', self::anosMeses($idade))];
        });

        $a19 = $this->p['art19'];
        $out['art19'] = $this->projetar('Regra permanente (idade)', 'EC 103 art. 19', $s, function (DateTimeImmutable $d, int $dias, int $carencia) use ($a19, $sx, $nasc) {
            return [$dias >= (int) $a19['tempo_anos'][$sx] * 365 && $carencia >= 180 && $d >= Tempo::dataDaIdade($nasc, (float) $a19['idade'][$sx]), sprintf('idade ≥ %s e %d anos de contribuição (homem filiado antes da EC: o art. 18 exige 15)', self::anosMeses((float) $a19['idade'][$sx]), $a19['tempo_anos'][$sx])];
        });

        $a20 = $this->p['art20'];
        $falta20 = max(0, (int) $a20['tempo_anos'][$sx] * 365 - $s['dias_ec']);
        $exige20 = (int) $a20['tempo_anos'][$sx] * 365 + (int) ceil($falta20 * (float) $a20['pedagio']);
        $out['art20'] = $this->projetar('Transição com pedágio de 100% (idade mínima)', 'EC 103 art. 20', $s, function (DateTimeImmutable $d, int $dias) use ($a20, $sx, $nasc, $exige20, $falta20) {
            return [$dias >= $exige20 && $d >= Tempo::dataDaIdade($nasc, (float) $a20['idade'][$sx]), sprintf('idade ≥ %d; faltavam %d dias em 13/11/2019; pedágio 100%%; exige %d dias', $a20['idade'][$sx], $falta20, $exige20)];
        });
        $out['art20']['pedagio_dias'] = $exige20 - (int) $a20['tempo_anos'][$sx] * 365;
        $out['art20']['faltavam_dias_ec'] = $falta20;

        return $out;
    }

    /** @param list<string> $requisitos @return array<string, mixed> */
    private function adquirido(string $nome, string $base, bool $cumpre, array $requisitos): array
    {
        return ['nome' => $nome, 'base_legal' => $base, 'cumpre' => $cumpre, 'data_cumprimento' => $cumpre ? (string) $this->p['data_ec103'] : null,
            'requisitos' => $requisitos, 'observacao' => $cumpre ? 'Direito adquirido até 13/11/2019 (cálculo com as regras daquela data).' : 'Não tinha os requisitos em 13/11/2019.'];
    }

    /**
     * @param  callable(DateTimeImmutable, int, int): array{0: bool, 1: string}  $teste
     * @return array<string, mixed>
     */
    private function projetar(string $nome, string $base, array $s, callable $teste, bool $naoSeAplica = false): array
    {
        $ref = $s['referencia'];
        [$hoje, $texto] = $teste($ref, $s['dias_ref'], $s['carencia_ref']);
        $data = $hoje ? $ref : null;
        if (! $hoje && ! $naoSeAplica) {
            $fim = $ref->modify('+'.self::LIMITE_PROJECAO_ANOS.' years');
            for ($d = $ref->modify('+1 day'), $k = 1; $d <= $fim; $d = $d->modify('+1 day'), $k++) {
                $carencia = $s['carencia_ref'] + self::mesesEntre($ref, $d);
                if ($teste($d, $s['dias_ref'] + $k, $carencia)[0]) {
                    $data = $d;
                    break;
                }
            }
        }

        return ['nome' => $nome, 'base_legal' => $base, 'cumpre' => $hoje, 'data_cumprimento' => $data?->format('Y-m-d'), 'requisitos' => [$texto],
            'observacao' => $hoje ? 'Cumpre na data de referência.' : ($data !== null ? 'Cumpre em '.$data->format('d/m/Y').' se mantiver a contribuição sem interrupção.' : ($naoSeAplica ? 'Não se aplica.' : 'Não cumpre no horizonte de 45 anos.'))];
    }

    private static function mesesEntre(DateTimeImmutable $a, DateTimeImmutable $b): int
    {
        return ((int) $b->format('Y') - (int) $a->format('Y')) * 12 + ((int) $b->format('n') - (int) $a->format('n'));
    }

    private static function anosMeses(float $idade): string
    {
        $a = (int) floor($idade);
        $m = (int) round(($idade - $a) * 12);

        return $m > 0 ? "{$a} anos e {$m} meses" : "{$a} anos";
    }
}
