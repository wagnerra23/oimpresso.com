<?php

namespace Modules\NucleoPaciente\Support;

/**
 * Cópia legível do histórico (ADR 0459 D7 · US-NP-010): transforma o MESMO `Bundle` do JSON em linhas de texto
 * para o PDF, uma por recurso e na mesma ordem. Função pura — não lê banco e não interpreta dado (D8): mostra o
 * que está no recurso, sem escore nem conclusão. O binário de documento não vai ao PDF; a linha diz que ele está
 * no arquivo JSON. Recurso de tipo desconhecido também vira linha (o PDF nunca esconde item do JSON).
 */
final class HistoricoLegivel
{
    public const SECOES = [
        'Patient' => 'Identificação', 'Encounter' => 'Atendimentos', 'Observation' => 'Dor registrada',
        'QuestionnaireResponse' => 'Questionários', 'Condition' => 'Diagnósticos registrados', 'DocumentReference' => 'Documentos',
    ];

    /**
     * @param  array<string, mixed>  $bundle
     * @return list<array{secao: string, texto: string}>
     */
    public static function itens(array $bundle): array
    {
        $itens = [];
        foreach ((array) ($bundle['entry'] ?? []) as $entrada) {
            $r = (array) ($entrada['resource'] ?? []);
            $tipo = (string) ($r['resourceType'] ?? '');
            $itens[] = ['secao' => self::SECOES[$tipo] ?? $tipo, 'texto' => self::texto($tipo, $r)];
        }

        return $itens;
    }

    /** @param array<string, mixed> $r */
    private static function texto(string $tipo, array $r): string
    {
        return match ($tipo) {
            'Patient' => self::juntar([$r['name'][0]['text'] ?? null, self::rotulo('nascimento', self::data($r['birthDate'] ?? null)),
                self::rotulo('CNS', $r['identifier'][0]['value'] ?? null)]),
            'Encounter' => self::juntar([self::data($r['period']['start'] ?? null), $r['type'][0]['text'] ?? null,
                ($r['class']['code'] ?? null) === 'VR' ? 'remoto' : 'presencial']),
            'Observation' => self::juntar([self::data($r['effectiveDateTime'] ?? null), $r['code']['text'] ?? null,
                isset($r['valueInteger']) ? 'valor '.$r['valueInteger'] : null]),
            'QuestionnaireResponse' => self::juntar([self::data($r['authored'] ?? null), self::instrumento((string) ($r['questionnaire'] ?? '')),
                self::respostas((array) ($r['item'] ?? []))]),
            'Condition' => self::juntar([self::data($r['recordedDate'] ?? null), 'CID '.($r['code']['text'] ?? ''), $r['category'][0]['text'] ?? null]),
            'DocumentReference' => self::juntar([self::data($r['content'][0]['attachment']['creation'] ?? null), $r['type']['text'] ?? null,
                $r['description'] ?? null, isset($r['content'][0]['attachment']['data']) ? 'arquivo incluído no JSON' : null]),
            default => self::juntar([$tipo, $r['id'] ?? null]),
        };
    }

    /** @param list<mixed> $itens */
    private static function respostas(array $itens): ?string
    {
        $partes = [];
        foreach ($itens as $i) {
            $resposta = (array) (($i['answer'] ?? [])[0] ?? []);
            $valor = reset($resposta);
            $partes[] = trim(($i['text'] ?? $i['linkId'] ?? '').': '.(is_scalar($valor) ? (string) $valor : ''));
        }

        return $partes === [] ? null : 'respostas — '.implode('; ', $partes);
    }

    private static function instrumento(string $url): string
    {
        [$nome, $versao] = array_pad(explode('|', substr($url, (int) strrpos($url, '/') + 1), 2), 2, null);

        return 'Questionário '.strtoupper((string) $nome).($versao === null ? '' : ' (versão '.$versao.')');
    }

    private static function data(mixed $iso): ?string
    {
        return is_string($iso) && preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $iso, $m) === 1 ? "{$m[3]}/{$m[2]}/{$m[1]}" : null;
    }

    private static function rotulo(string $rotulo, mixed $valor): ?string
    {
        return $valor === null || $valor === '' ? null : $rotulo.' '.$valor;
    }

    /** @param list<mixed> $partes */
    private static function juntar(array $partes): string
    {
        return implode(' · ', array_values(array_filter($partes, static fn ($p) => is_string($p) && $p !== '')));
    }
}
