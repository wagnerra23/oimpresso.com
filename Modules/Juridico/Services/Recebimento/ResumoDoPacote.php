<?php

declare(strict_types=1);

namespace Modules\Juridico\Services\Recebimento;

use Modules\NucleoPaciente\Support\HistoricoLegivel;

/**
 * Lê o `Bundle` FHIR que o cliente enviou pelo NucleoPaciente e diz o que há nele (US-JURIDICO-015 · ADR 0459 D4/D8).
 * Função pura: não lê banco e não interpreta o dado clínico — conta, data e repete o texto do recurso, pelo mesmo
 * `HistoricoLegivel` que o NucleoPaciente usa na cópia em PDF.
 *
 * O que cada tipo vira no caso do escritório:
 *  - Observation (diário de dor e função)  → uma prova `diario` com as linhas do diário + um evento funcional do período;
 *  - QuestionnaireResponse (escala)         → uma prova `escala` por aplicação;
 *  - DocumentReference (laudo, exame...)    → uma prova do tipo do documento (sem o arquivo: o binário fica no NucleoPaciente);
 *  - Encounter e Condition                  → um evento clínico na linha do tempo;
 *  - Patient e Provenance                   → não viram prova: identificam a pessoa e a origem do pacote.
 */
final class ResumoDoPacote
{
    /** Categorias que a tela mostra como liberadas ou não, na ordem do protótipo. */
    public const CATEGORIAS = [
        'Observation' => 'Diário de dor e função',
        'QuestionnaireResponse' => 'Escalas',
        'DocumentReference' => 'Laudos e exames',
        'Encounter' => 'Atendimentos',
        'Condition' => 'Diagnósticos registrados',
    ];

    private const MESES = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];

    /**
     * Recursos do bundle (o `resource` de cada `entry`), sem Patient nem Provenance.
     *
     * @param  array<string, mixed>  $bundle
     * @return list<array<string, mixed>>
     */
    public static function recursos(array $bundle): array
    {
        $saida = [];
        foreach ((array) ($bundle['entry'] ?? []) as $entrada) {
            $r = (array) ($entrada['resource'] ?? []);
            if (! in_array($r['resourceType'] ?? null, ['Patient', 'Provenance', null], true)) {
                $saida[] = $r;
            }
        }

        return $saida;
    }

    /** @param array<string, mixed> $bundle */
    public static function titular(array $bundle): string
    {
        foreach ((array) ($bundle['entry'] ?? []) as $entrada) {
            $r = (array) ($entrada['resource'] ?? []);
            if (($r['resourceType'] ?? null) === 'Patient') {
                return (string) ($r['name'][0]['text'] ?? '');
            }
        }

        return '';
    }

    /**
     * O que a tela mostra antes de importar: período, registros funcionais, documentos e escalas, e cada categoria
     * liberada ou não pelo cliente. Sem data em nenhum recurso, o período fica nulo (não se inventa).
     *
     * @param  array<string, mixed>  $bundle
     * @return array{periodo: array{de: string, ate: string, meses: int, rotulo: string}|null, registros: int, documentos: int, escalas: int, clinicos: int, itens: list<array{rotulo: string, sub: string, liberado: bool}>}
     */
    public static function resumo(array $bundle): array
    {
        $contagem = array_fill_keys(array_keys(self::CATEGORIAS), 0);
        $datas = [];
        foreach (self::recursos($bundle) as $r) {
            $tipo = (string) ($r['resourceType'] ?? '');
            if (array_key_exists($tipo, $contagem)) {
                $contagem[$tipo]++;
            }
            if (($d = self::data($r)) !== null) {
                $datas[] = $d;
            }
        }
        sort($datas);

        $itens = [];
        foreach (self::CATEGORIAS as $tipo => $rotulo) {
            $n = $contagem[$tipo];
            $itens[] = ['rotulo' => $rotulo, 'sub' => $n === 0 ? 'Não veio no pacote' : self::sub($tipo, $n), 'liberado' => $n > 0];
        }

        return [
            'periodo' => $datas === [] ? null : self::periodo($datas[0], $datas[count($datas) - 1]),
            'registros' => $contagem['Observation'],
            'documentos' => $contagem['DocumentReference'],
            'escalas' => $contagem['QuestionnaireResponse'],
            'clinicos' => $contagem['Encounter'] + $contagem['Condition'],
            'itens' => $itens,
        ];
    }

    /**
     * Data do recurso (AAAA-MM-DD), pelo campo que cada tipo usa. Sem data, nulo.
     *
     * @param  array<string, mixed>  $r
     */
    public static function data(array $r): ?string
    {
        $bruta = match ((string) ($r['resourceType'] ?? '')) {
            'Observation' => $r['effectiveDateTime'] ?? null,
            'QuestionnaireResponse' => $r['authored'] ?? null,
            'DocumentReference' => $r['content'][0]['attachment']['creation'] ?? ($r['date'] ?? null),
            'Encounter' => $r['period']['start'] ?? null,
            'Condition' => $r['recordedDate'] ?? ($r['onsetDateTime'] ?? null),
            default => null,
        };

        return is_string($bruta) && preg_match('/^(\d{4}-\d{2}-\d{2})/', $bruta, $m) === 1 ? $m[1] : null;
    }

    /**
     * Linha legível do recurso — a mesma do PDF do NucleoPaciente.
     *
     * @param  array<string, mixed>  $r
     */
    public static function texto(array $r): string
    {
        $itens = HistoricoLegivel::itens(['entry' => [['resource' => $r]]]);

        return (string) ($itens[0]['texto'] ?? '');
    }

    /**
     * Tipo de prova do Juridico para um documento recebido, pelo texto do tipo do documento. Sem casar, `outro`.
     *
     * @param  array<string, mixed>  $r
     */
    public static function tipoDoDocumento(array $r): string
    {
        $texto = mb_strtolower((string) ($r['type']['text'] ?? ($r['type']['coding'][0]['display'] ?? '')));
        foreach (['laudo' => 'laudo', 'atestado' => 'atestado', 'exame' => 'exame', 'receita' => 'receita', 'relat' => 'relatorio'] as $trecho => $tipo) {
            if (str_contains($texto, $trecho)) {
                return $tipo;
            }
        }

        return 'outro';
    }

    /** "jun a nov de 2026" (ou "nov de 2025 a fev de 2026"), com a quantidade de meses cobertos. */
    public static function periodo(string $de, string $ate): array
    {
        [$y1, $m1] = array_map('intval', explode('-', substr($de, 0, 7)));
        [$y2, $m2] = array_map('intval', explode('-', substr($ate, 0, 7)));
        $meses = ($y2 - $y1) * 12 + ($m2 - $m1) + 1;
        $rotulo = $y1 === $y2
            ? ($m1 === $m2 ? self::MESES[$m1 - 1]." de {$y1}" : self::MESES[$m1 - 1].' a '.self::MESES[$m2 - 1]." de {$y2}")
            : self::MESES[$m1 - 1]." de {$y1} a ".self::MESES[$m2 - 1]." de {$y2}";

        return ['de' => $de, 'ate' => $ate, 'meses' => max(1, $meses), 'rotulo' => $rotulo];
    }

    private static function sub(string $tipo, int $n): string
    {
        return match ($tipo) {
            'Observation' => $n === 1 ? '1 registro' : "{$n} registros",
            'QuestionnaireResponse' => $n === 1 ? '1 aplicação' : "{$n} aplicações",
            'DocumentReference' => $n === 1 ? '1 documento' : "{$n} documentos",
            default => $n === 1 ? '1 registro' : "{$n} registros",
        };
    }
}
