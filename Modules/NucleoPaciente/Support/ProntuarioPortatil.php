<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\NucleoPaciente\Contracts\AdaptadorFhir;
use Modules\NucleoPaciente\Contracts\FonteDeAutoria;
use Modules\NucleoPaciente\Entities\Auditoria;
use Modules\NucleoPaciente\Entities\Importacao;

/**
 * Prontuário que vai e volta (E1-09 · ADR 0478): o profissional usa o oimpresso junto com o sistema
 * que já tem, sem precisar trocar.
 *
 *  - EXPORTAR: o mesmo `Bundle` FHIR R4 do paciente (ADR 0459 D7), mais um `Provenance` por
 *    registro assinado, com quem escreveu, o registro no conselho, quando assinou e o sha256 do
 *    conteúdo assinado (e o CMS ICP-Brasil quando a fonte de autoria o tiver — o Fisio ainda não
 *    guarda; o C3/ADR 0472 assina o laudo conjunto). A cópia em PDF traz as mesmas
 *    linhas, com a autoria. Nada é interpretado (D8).
 *  - IMPORTAR: Bundle FHIR (JSON) ou PDF de outro sistema. O arquivo fica exatamente como chegou
 *    (sha256 igual no download) e a autoria e as assinaturas que ele traz são listadas — nunca
 *    reescritas, nunca atribuídas a quem importou.
 */
final class ProntuarioPortatil
{
    public const MAX_KB = 20480;

    public const DISCO = 'local';

    /** Assinatura de autor (ASTM E1762-95), o tipo que o FHIR R4 usa em `Signature.type`. */
    private const TIPO_ASSINATURA = ['system' => 'urn:iso-astm:E1762-95:2013', 'code' => '1.2.840.10065.1.12.1.1', 'display' => "Author's Signature"];

    /**
     * @param  list<AdaptadorFhir>  $adaptadores
     * @return array<string, mixed>
     */
    public static function exportar(array $adaptadores, ?FonteDeAutoria $autoria, int $businessId, int $pacienteId): array
    {
        $bundle = MontadorBundle::montar($adaptadores, $businessId, $pacienteId);
        if ($autoria === null) {
            return $bundle;
        }
        $refs = array_map(static fn (array $e) => $e['resource']['resourceType'].'/'.$e['resource']['id'], $bundle['entry']);
        foreach ($autoria->autoria($businessId, $pacienteId) as $a) {
            if (! in_array($a['alvo'], $refs, true)) {
                continue; // autoria de recurso que não foi exportado não entra
            }
            $quem = ['display' => trim($a['autor'].($a['registro'] ? ' · '.$a['registro'] : ''))];
            $assinatura = ['type' => [self::TIPO_ASSINATURA], 'when' => $a['assinado_em'], 'who' => $quem];
            if (($a['assinatura'] ?? null) !== null) {
                $assinatura += ['sigFormat' => 'application/pkcs7-signature', 'data' => $a['assinatura']];
            }
            $bundle['entry'][] = ['resource' => [
                'resourceType' => 'Provenance',
                'id' => 'autoria-'.substr(hash('sha256', $a['alvo'].$a['sha256']), 0, 32),
                'target' => [['reference' => $a['alvo']]],
                'recorded' => $a['assinado_em'],
                'agent' => [['type' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/provenance-participant-type', 'code' => 'author']]], 'who' => $quem]],
                'entity' => [['role' => 'source', 'what' => ['display' => 'sha256:'.$a['sha256']]]],
                'signature' => [$assinatura],
            ]];
        }

        return $bundle;
    }

    /**
     * Linhas da cópia em PDF: as do {@see HistoricoLegivel} e, para cada `Provenance`, quem assinou.
     *
     * @param  array<string, mixed>  $bundle
     * @return list<array{secao: string, texto: string}>
     */
    public static function linhas(array $bundle): array
    {
        $semAutoria = $bundle;
        $semAutoria['entry'] = array_values(array_filter($bundle['entry'], static fn ($e) => ($e['resource']['resourceType'] ?? '') !== 'Provenance'));
        $linhas = HistoricoLegivel::itens($semAutoria);
        foreach ($bundle['entry'] as $e) {
            $r = (array) $e['resource'];
            if (($r['resourceType'] ?? '') !== 'Provenance') {
                continue;
            }
            $s = (array) ($r['signature'][0] ?? []);
            $linhas[] = ['secao' => 'Autoria e assinatura', 'texto' => implode(' · ', array_filter([
                (string) ($r['target'][0]['reference'] ?? ''),
                'assinado por '.($s['who']['display'] ?? $r['agent'][0]['who']['display'] ?? '—'),
                isset($s['when']) ? 'em '.substr((string) $s['when'], 0, 10) : null,
                (string) ($r['entity'][0]['what']['display'] ?? ''),
                isset($s['data']) ? 'assinatura digital incluída no JSON' : null,
            ]))];
        }

        return $linhas;
    }

    public static function importar(int $businessId, int $pacienteId, UploadedFile $arquivo, int $userId): Importacao
    {
        $bytes = (string) file_get_contents($arquivo->getRealPath());
        $nome = mb_substr($arquivo->getClientOriginalName() ?: 'prontuario', 0, 191);
        $sha = hash('sha256', $bytes);
        $ehPdf = str_starts_with($bytes, '%PDF-');
        if ($ehPdf) {
            $caminho = 'np/importados/'.$businessId.'/'.Str::uuid().'.pdf';
            Storage::disk(self::DISCO)->put($caminho, $bytes);
            $resumo = self::resumoPdf($bytes);
            $dados = ['formato' => 'pdf', 'caminho' => $caminho, 'conteudo' => null];
        } else {
            $bundle = json_decode($bytes, true);
            if (! is_array($bundle) || ($bundle['resourceType'] ?? null) !== 'Bundle' || ! is_array($bundle['entry'] ?? null)) {
                throw ValidationException::withMessages(['arquivo' => 'O arquivo não é um prontuário FHIR (Bundle em JSON) nem um PDF.']);
            }
            foreach ($bundle['entry'] as $e) {
                if (! is_string($e['resource']['resourceType'] ?? null) || ! is_string($e['resource']['id'] ?? null)) {
                    throw ValidationException::withMessages(['arquivo' => 'O prontuário FHIR tem item sem tipo ou sem id. Exporte de novo no outro sistema.']);
                }
            }
            $resumo = self::resumoFhir($bundle);
            $dados = ['formato' => 'fhir', 'caminho' => null, 'conteudo' => $bytes];
        }

        $imp = Importacao::query()->create($dados + [
            'business_id' => $businessId, 'paciente_id' => $pacienteId, 'nome_arquivo' => $nome, 'sha256' => $sha,
            'resumo' => $resumo, 'importado_por' => $userId,
        ]);
        Auditoria::query()->create([
            'business_id' => $businessId, 'evento' => 'importacao', 'ator' => 'usuario', 'user_id' => $userId, 'paciente_id' => $pacienteId,
            'referencia_tipo' => 'np_importacoes', 'referencia_id' => $imp->id,
            'detalhes' => ['formato' => $dados['formato'], 'sha256' => $sha, 'assinaturas' => count($resumo['assinaturas'])],
        ]);

        return $imp;
    }

    /** O arquivo exatamente como chegou. */
    public static function arquivo(Importacao $imp): string
    {
        return $imp->formato === 'pdf' ? (string) Storage::disk(self::DISCO)->get((string) $imp->caminho) : (string) $imp->conteudo;
    }

    /**
     * @param  array<string, mixed>  $bundle
     * @return array{recursos: int, tipos: array<string, int>, autores: list<string>, assinaturas: list<array{quem: string, quando: ?string, alvos: list<string>}>}
     */
    public static function resumoFhir(array $bundle): array
    {
        $tipos = [];
        $autores = [];
        $assinaturas = [];
        foreach ($bundle['entry'] as $e) {
            $r = (array) $e['resource'];
            $tipo = (string) $r['resourceType'];
            $tipos[$tipo] = ($tipos[$tipo] ?? 0) + 1;
            foreach (['author', 'performer', 'recorder', 'asserter', 'participant'] as $campo) {
                foreach (self::lista($r[$campo] ?? null) as $p) {
                    $autores[] = (string) ($p['display'] ?? $p['individual']['display'] ?? $p['actor']['display'] ?? '');
                }
            }
            if ($tipo === 'Provenance') {
                foreach ((array) ($r['agent'] ?? []) as $ag) {
                    $autores[] = (string) ($ag['who']['display'] ?? '');
                }
                foreach ((array) ($r['signature'] ?? []) as $s) {
                    $assinaturas[] = ['quem' => (string) ($s['who']['display'] ?? ''), 'quando' => isset($s['when']) ? (string) $s['when'] : null,
                        'alvos' => array_values(array_map(static fn ($t) => (string) ($t['reference'] ?? ''), (array) ($r['target'] ?? [])))];
                }
            }
        }

        return ['recursos' => count($bundle['entry']), 'tipos' => $tipos,
            'autores' => array_values(array_unique(array_filter($autores))), 'assinaturas' => $assinaturas];
    }

    /** @return array{recursos: int, tipos: array<string, int>, autores: list<string>, assinaturas: list<array{quem: string, quando: ?string, alvos: list<string>}>, assinado_digitalmente: bool} */
    public static function resumoPdf(string $bytes): array
    {
        $assinado = str_contains($bytes, '/ByteRange') && (str_contains($bytes, '/Sig') || str_contains($bytes, 'adbe.pkcs7'));

        return ['recursos' => 1, 'tipos' => ['PDF' => 1], 'autores' => [],
            'assinaturas' => $assinado ? [['quem' => 'assinatura digital no PDF', 'quando' => null, 'alvos' => []]] : [],
            'assinado_digitalmente' => $assinado];
    }

    /** @return list<array<string, mixed>> */
    private static function lista(mixed $v): array
    {
        if (! is_array($v)) {
            return [];
        }

        return array_is_list($v) ? array_values(array_filter($v, 'is_array')) : [$v];
    }
}
