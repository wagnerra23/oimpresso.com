<?php

namespace Modules\Juridico\Services\Cnis;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Lê o texto do extrato do CNIS (Extrato Previdenciário do Meu INSS) e monta os vínculos e o tempo
 * (US-JURIDICO-004). Puro: não toca banco nem rede.
 *
 * Entrada: o texto copiado do PDF do CNIS, uma relação previdenciária por linha, como o Meu INSS mostra:
 *   Seq. NIT Código-Emp. Origem-do-Vínculo Tipo-Filiado Data-Início [Data-Fim] [Últ.-Remun.] [Indicadores]
 * Linha que começa com sequência e NIT mas não fecha nesse formato vai para `nao_lidas`, para o advogado
 * conferir no PDF. O que este leitor NÃO faz: valor do benefício, salário de contribuição, regra de
 * transição, conversão de tempo especial — isso é da ferramenta de cálculo do advogado.
 *
 * Tempo: soma dos dias corridos dos vínculos (sem benefício), com a concomitância contada uma vez só; vínculo
 * sem data de fim conta até a data de referência. Anos/meses/dias na convenção 365/30 — aproximado: a conta
 * oficial é a do advogado.
 */
final class LeitorCnis
{
    /** Tipos de filiado do CNIS, do mais longo ao mais curto (o rótulo mais específico casa primeiro). */
    private const TIPOS = [
        'Empregado ou Agente Público',
        'Contribuinte Individual',
        'Contribuinte em Dobro',
        'Empregado Doméstico',
        'Segurado Especial',
        'Trabalhador Avulso',
        'Agente Público',
        'Facultativo',
        'Benefício',
        'Empregado',
    ];

    private const NIT = '\d{3}\.\d{5}\.\d{2}-\d';

    private const DATA = '\d{2}\/\d{2}\/\d{4}';

    /**
     * @return array{vinculos: list<array<string, mixed>>, resumo: array<string, mixed>, nao_lidas: list<string>}
     */
    public function ler(string $texto, ?CarbonImmutable $referencia = null): array
    {
        $referencia = ($referencia ?? CarbonImmutable::today())->startOfDay();
        $texto = str_replace(["\r\n", "\r", "\u{00A0}", "\t"], ["\n", "\n", ' ', ' '], $texto);
        if (trim($texto) === '') {
            throw new InvalidArgumentException('Cole o texto do extrato do CNIS.');
        }

        $vinculos = [];
        $naoLidas = [];
        foreach (explode("\n", $texto) as $linha) {
            $linha = trim((string) preg_replace('/ {2,}/', ' ', $linha));
            if (! preg_match('/^\d{1,3} '.self::NIT.'\b/u', $linha)) {
                continue;
            }
            $vinculo = $this->vinculo($linha, $referencia);
            if ($vinculo === null) {
                $naoLidas[] = mb_substr($linha, 0, 160);

                continue;
            }
            $vinculos[] = $vinculo;
        }

        if ($vinculos === [] && $naoLidas === []) {
            throw new InvalidArgumentException('Nenhuma relação previdenciária encontrada. Confira se o texto é o do extrato do CNIS.');
        }

        return ['vinculos' => $vinculos, 'resumo' => $this->resumo($vinculos, $referencia, count($naoLidas)), 'nao_lidas' => $naoLidas];
    }

    /** @return array<string, mixed>|null */
    private function vinculo(string $linha, CarbonImmutable $referencia): ?array
    {
        $re = '/^(?<seq>\d{1,3}) (?<nit>'.self::NIT.') (?<meio>.+?) (?<inicio>'.self::DATA.')'
            .'(?: (?<fim>'.self::DATA.'))?(?: (?<remun>\d{2}\/\d{4}))?(?<ind>(?: [A-Z][A-Z0-9\-]+)*)$/u';
        if (! preg_match($re, $linha, $m, PREG_UNMATCHED_AS_NULL)) {
            return null;
        }
        $inicio = $this->data((string) $m['inicio']);
        $fim = $m['fim'] !== null ? $this->data($m['fim']) : null;
        if ($inicio === null || ($fim !== null && $fim->lessThan($inicio))) {
            return null;
        }

        [$codigo, $origem, $tipo] = $this->partesDoMeio(trim((string) $m['meio']));
        $indicadores = array_values(array_filter(explode(' ', trim((string) $m['ind']))));
        $beneficio = $tipo === 'Benefício';
        $ate = $fim ?? $referencia;

        return [
            'seq' => (int) $m['seq'],
            'nit' => $m['nit'],
            'codigo_emp' => $codigo,
            'origem' => $origem,
            'tipo' => $tipo,
            'inicio' => $inicio->toDateString(),
            'fim' => $fim?->toDateString(),
            'ultima_remuneracao' => $m['remun'],
            'indicadores' => $indicadores,
            // Indicador que começa com P é pendência no CNIS (ex.: PEXT, PREC-MENOR-MIN): precisa de acerto.
            'pendente' => array_filter($indicadores, static fn (string $i) => str_starts_with($i, 'P')) !== [],
            'sem_data_fim' => $fim === null,
            'beneficio' => $beneficio,
            'dias' => $ate->lessThan($inicio) ? 0 : (int) $inicio->diffInDays($ate) + 1,
        ];
    }

    /** @return array{0: ?string, 1: string, 2: string} código do empregador, origem do vínculo e tipo de filiado */
    private function partesDoMeio(string $meio): array
    {
        $codigo = null;
        if (preg_match('/^(\d{2}\.\d{3}\.\d{3}\/\d{4}-\d{2}|\d{2}\.\d{3}\.\d{5}\/\d{2}|'.self::NIT.'|-) (.+)$/u', $meio, $c)) {
            $codigo = $c[1] === '-' ? null : $c[1];
            $meio = $c[2];
        }
        foreach (self::TIPOS as $tipo) {
            $sufixo = ' '.$tipo;
            if (mb_strtolower(mb_substr($meio, -mb_strlen($sufixo))) === mb_strtolower($sufixo)) {
                return [$codigo, trim(mb_substr($meio, 0, -mb_strlen($sufixo))), $tipo];
            }
        }

        return [$codigo, $meio, ''];
    }

    /**
     * @param  list<array<string, mixed>>  $vinculos
     * @return array<string, mixed>
     */
    private function resumo(array $vinculos, CarbonImmutable $referencia, int $naoLidas): array
    {
        $periodos = [];
        foreach ($vinculos as $v) {
            if ($v['beneficio']) {
                continue;
            }
            $periodos[] = [CarbonImmutable::parse($v['inicio']), $v['fim'] !== null ? CarbonImmutable::parse($v['fim']) : $referencia];
        }
        usort($periodos, static fn ($a, $b) => $a[0] <=> $b[0]);

        $bruto = 0;
        foreach ($periodos as [$i, $f]) {
            $bruto += $f->lessThan($i) ? 0 : (int) $i->diffInDays($f) + 1;
        }
        $unidos = [];
        foreach ($periodos as [$i, $f]) {
            $n = count($unidos);
            if ($n > 0 && $i->lessThanOrEqualTo($unidos[$n - 1][1]->addDay())) {
                if ($f->greaterThan($unidos[$n - 1][1])) {
                    $unidos[$n - 1][1] = $f;
                }

                continue;
            }
            $unidos[] = [$i, $f];
        }
        $dias = 0;
        foreach ($unidos as [$i, $f]) {
            $dias += $f->lessThan($i) ? 0 : (int) $i->diffInDays($f) + 1;
        }

        return [
            'referencia' => $referencia->toDateString(),
            'vinculos' => count(array_filter($vinculos, static fn ($v) => ! $v['beneficio'])),
            'beneficios' => count(array_filter($vinculos, static fn ($v) => $v['beneficio'])),
            'pendencias' => count(array_filter($vinculos, static fn ($v) => $v['pendente'])),
            'sem_data_fim' => count(array_filter($vinculos, static fn ($v) => $v['sem_data_fim'] && ! $v['beneficio'])),
            'nao_lidas' => $naoLidas,
            'dias' => $dias,
            'concomitancia_dias' => $bruto - $dias,
            'anos' => intdiv($dias, 365),
            'meses' => intdiv($dias % 365, 30),
            'dias_resto' => ($dias % 365) % 30,
            'periodos' => array_map(static fn ($p) => ['inicio' => $p[0]->toDateString(), 'fim' => $p[1]->toDateString()], $unidos),
        ];
    }

    private function data(string $dmy): ?CarbonImmutable
    {
        [$d, $m, $a] = array_map('intval', explode('/', $dmy));
        if (! checkdate($m, $d, $a)) {
            return null;
        }

        return CarbonImmutable::create($a, $m, $d)?->startOfDay();
    }
}
