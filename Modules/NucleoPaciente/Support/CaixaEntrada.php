<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\NucleoPaciente\Entities\Auditoria;
use Modules\NucleoPaciente\Entities\Recebimento;
use Modules\NucleoPaciente\Entities\RecursoFhir;

/**
 * Caixa de entrada do destino (ADR 0459 D2 · US-NP-008). Tudo na empresa da sessão: lista os pacotes
 * pendentes, recusa, ou aceita vinculando a um paciente LOCAL (contact da própria empresa, escolhido
 * por quem decide — nunca casado por CPF, CNS ou nome) e materializa em np_recursos_fhir + `Provenance`.
 * Antes de materializar, recalcula o sha256 do pacote; divergente = recusa com auditoria.
 */
final class CaixaEntrada
{
    public const ACEITO = 'aceito';

    public const ADULTERADO = 'adulterado';

    public const JA_DECIDIDO = 'ja_decidido';

    /** @return list<array<string, mixed>> resumo de cada pendente: origem, tipos, quantos itens e a pessoa do `Patient` */
    public function pendentes(int $biz): array
    {
        $linhas = Recebimento::query()->where('business_id', $biz)->where('situacao', 'pendente')
            ->orderByDesc('created_at')->limit(100)->get();

        return $linhas->map(function (Recebimento $r) {
            $bundle = json_decode($r->pacote, true);
            $entradas = is_array($bundle) && is_array($bundle['entry'] ?? null) ? $bundle['entry'] : [];
            $paciente = collect($entradas)->first(fn ($e) => ($e['resource']['resourceType'] ?? null) === 'Patient')['resource'] ?? [];

            return [
                'id' => $r->id,
                'origem' => $this->nomeEmpresa((int) $r->business_origem_id),
                'tipos' => $r->tipos,
                'itens' => count($entradas),
                'paciente_nome' => (string) ($paciente['name'][0]['text'] ?? ''),
                'paciente_nascimento' => isset($paciente['birthDate']) ? (string) $paciente['birthDate'] : null,
                'recebido_em' => $r->created_at->toIso8601String(),
            ];
        })->values()->all();
    }

    /** Paciente local = contact não apagado da própria empresa. */
    public function pacienteLocal(int $biz, int $pacienteId): bool
    {
        return DB::table('contacts')->where('business_id', $biz)->where('id', $pacienteId)->whereNull('deleted_at')->exists();
    }

    /** @return list<array{id: int, nome: string}> contatos da empresa pelo nome (mínimo para escolher) */
    public function buscarPacientes(int $biz, string $termo): array
    {
        $termo = trim($termo);
        if (mb_strlen($termo) < 2) {
            return [];
        }

        return DB::table('contacts')->where('business_id', $biz)->whereNull('deleted_at')
            ->where('name', 'like', '%'.addcslashes($termo, '%_\\').'%')->orderBy('name')->limit(20)->get(['id', 'name'])
            ->map(static fn ($c) => ['id' => (int) $c->id, 'nome' => (string) $c->name])->values()->all();
    }

    public function recusar(int $biz, int $recebimentoId, int $userId): bool
    {
        return DB::transaction(function () use ($biz, $recebimentoId, $userId) {
            $r = $this->travar($biz, $recebimentoId);
            if ($r->situacao !== 'pendente') {
                return false;
            }
            $this->decidir($r, 'recusado', null, $userId);
            $this->auditar($r, 'recusa', $userId, null, ['motivo' => 'usuario']);

            return true;
        });
    }

    /** @return self::ACEITO|self::ADULTERADO|self::JA_DECIDIDO */
    public function aceitar(int $biz, int $recebimentoId, int $pacienteId, int $userId): string
    {
        return DB::transaction(function () use ($biz, $recebimentoId, $pacienteId, $userId) {
            $r = $this->travar($biz, $recebimentoId);
            if ($r->situacao !== 'pendente') {
                return self::JA_DECIDIDO;
            }
            $bundle = json_decode($r->pacote, true);
            $entradas = is_array($bundle) && ($bundle['resourceType'] ?? null) === 'Bundle' && is_array($bundle['entry'] ?? null) ? $bundle['entry'] : null;
            if (! hash_equals($r->sha256, hash('sha256', $r->pacote)) || $entradas === null || ! $this->entradasValidas($entradas)) {
                $this->decidir($r, 'recusado', null, $userId);
                $this->auditar($r, 'recusa', $userId, null, ['motivo' => 'pacote_adulterado', 'sha256_esperado' => $r->sha256]);

                return self::ADULTERADO;
            }

            $alvos = [];
            foreach ($entradas as $e) {
                $recurso = $e['resource'];
                $this->gravar($r, $pacienteId, (string) $recurso['resourceType'], (string) $recurso['id'], $recurso);
                $alvos[] = ['reference' => $recurso['resourceType'].'/'.$recurso['id']];
            }
            $prov = $this->provenance($r, $alvos);
            $this->gravar($r, $pacienteId, 'Provenance', (string) $prov['id'], $prov);

            $this->decidir($r, 'aceito', $pacienteId, $userId);
            $this->auditar($r, 'aceite', $userId, $pacienteId, ['recursos' => count($entradas), 'provenance' => $prov['id']]);

            return self::ACEITO;
        });
    }

    private function travar(int $biz, int $id): Recebimento
    {
        return Recebimento::query()->where('business_id', $biz)->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    /** @param array<int, mixed> $entradas */
    private function entradasValidas(array $entradas): bool
    {
        foreach ($entradas as $e) {
            $tipo = $e['resource']['resourceType'] ?? null;
            $id = $e['resource']['id'] ?? null;
            if (! is_string($tipo) || $tipo === '' || ! is_string($id) || $id === '' || strlen($id) > 64) {
                return false;
            }
        }

        return true;
    }

    /** @param array<string, mixed> $recurso */
    private function gravar(Recebimento $r, int $pacienteId, string $tipo, string $fhirId, array $recurso): void
    {
        // Correção chega como versão nova do mesmo recurso da mesma origem (D2), nunca UPDATE.
        $versao = (int) RecursoFhir::query()->where('business_id', $r->business_id)->where('business_origem_id', $r->business_origem_id)
            ->where('resource_type', $tipo)->where('fhir_id', $fhirId)->max('versao') + 1;
        RecursoFhir::query()->create(['business_id' => $r->business_id, 'paciente_id' => $pacienteId, 'recebimento_id' => $r->id,
            'origem_envio_uuid' => $r->envio_uuid, 'business_origem_id' => $r->business_origem_id, 'resource_type' => $tipo,
            'fhir_id' => $fhirId, 'versao' => $versao, 'recurso' => (string) json_encode($recurso, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'pacote_sha256' => $r->sha256]);
    }

    /**
     * `Provenance` FHIR R4 do aceite: o que veio, de onde, quando e o sha256 do pacote (ADR 0459 D4).
     *
     * @param  list<array{reference: string}>  $alvos
     * @return array<string, mixed>
     */
    private function provenance(Recebimento $r, array $alvos): array
    {
        $tipo = static fn (string $code) => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/provenance-participant-type', 'code' => $code]]];

        return [
            'resourceType' => 'Provenance',
            'id' => (string) Str::uuid(),
            'target' => $alvos,
            'occurredDateTime' => $r->created_at->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
            'recorded' => Carbon::now()->utc()->format('Y-m-d\TH:i:s\Z'),
            'activity' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/v3-DataOperation', 'code' => 'CREATE']]],
            'agent' => [
                ['type' => $tipo('author'), 'who' => ['display' => $this->nomeEmpresa((int) $r->business_origem_id)]],
                ['type' => $tipo('custodian'), 'who' => ['display' => $this->nomeEmpresa((int) $r->business_id)]],
            ],
            'entity' => [['role' => 'source', 'what' => [
                'identifier' => ['system' => 'urn:oimpresso:np:envio', 'value' => $r->envio_uuid],
                'display' => 'sha256:'.$r->sha256,
            ]]],
        ];
    }

    private function decidir(Recebimento $r, string $situacao, ?int $pacienteId, int $userId): void
    {
        $r->forceFill(['situacao' => $situacao, 'paciente_id' => $pacienteId, 'decidido_por' => $userId, 'decidido_em' => Carbon::now()])->save();
    }

    /** @param array<string, mixed> $extra */
    private function auditar(Recebimento $r, string $evento, int $userId, ?int $pacienteId, array $extra): void
    {
        Auditoria::query()->create(['business_id' => $r->business_id, 'evento' => $evento, 'ator' => 'usuario', 'user_id' => $userId,
            'paciente_id' => $pacienteId, 'referencia_tipo' => 'np_recebimentos', 'referencia_id' => $r->id,
            'detalhes' => ['envio_uuid' => $r->envio_uuid, 'sha256' => $r->sha256] + $extra]);
    }

    /** Só o nome da empresa, para mostrar a origem de cada pacote (ADR 0459, risco "dado adulterado"). */
    private function nomeEmpresa(int $biz): string
    {
        return (string) DB::table('business')->where('id', $biz)->value('name');
    }
}
