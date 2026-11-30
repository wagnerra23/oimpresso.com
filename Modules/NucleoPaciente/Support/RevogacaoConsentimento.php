<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\NucleoPaciente\Entities\Auditoria;
use Modules\NucleoPaciente\Entities\Consentimento;
use Modules\NucleoPaciente\Entities\Envio;
use Modules\NucleoPaciente\Entities\Recebimento;

/**
 * "Quem recebeu meus dados" e a revogação pelo paciente (ADR 0459 D6 · US-NP-009). Único ponto que
 * revoga um consentimento de envio.
 *
 * Revogar vale para os PRÓXIMOS envios: preenche `revoked_at` (o job TransferenciaPorConsentimento já
 * recusa consentimento revogado) e cancela, no destino, só os pacotes deste consentimento ainda
 * `pendente`. O que o destino já aceitou fica com ele (D6: quem aceitou vira controlador do que aceitou).
 *
 * Empresa e paciente vêm do chamador (no portal, só do token); o consentimento tem de ser do mesmo
 * paciente na mesma empresa — senão `null`, sem gravar nada. O destino é sempre o do consentimento.
 */
class RevogacaoConsentimento
{
    /**
     * Consentimentos de envio do paciente, mais novo primeiro, com o que saiu e a situação no destino.
     *
     * @return list<array<string, mixed>>
     */
    public function quemRecebeu(int $businessId, int $pacienteId): array
    {
        // SUPERADMIN: portal do paciente não tem sessão de empresa (um usuário logado em outra empresa no mesmo navegador esconderia a linha) — empresa e paciente do token, filtro explícito.
        $consentimentos = Consentimento::withoutGlobalScopes()->where('business_id', $businessId)->where('paciente_id', $pacienteId)
            ->orderByDesc('id')->get();
        if ($consentimentos->isEmpty()) {
            return [];
        }
        // SUPERADMIN: idem — envios só desta origem e deste paciente.
        $envios = Envio::withoutGlobalScopes()->where('business_id', $businessId)->where('paciente_id', $pacienteId)
            ->whereIn('consentimento_id', $consentimentos->pluck('id'))->orderBy('id')->get();
        $destinos = $consentimentos->pluck('business_destino_id')->unique()->values();
        // Nome da empresa que o próprio paciente escolheu (via convite); só id e nome.
        $nomes = DB::table('business')->whereIn('id', $destinos)->pluck('name', 'id');
        // SUPERADMIN: o paciente vê a situação dos próprios pacotes no destino (ADR 0459 D6) — só envio_uuid, empresa e situação, filtrados pelos envios desta origem.
        $situacoes = Recebimento::withoutGlobalScopes()->where('business_origem_id', $businessId)
            ->whereIn('business_id', $destinos)->whereIn('envio_uuid', $envios->pluck('envio_uuid'))
            ->get(['envio_uuid', 'business_id', 'situacao'])
            ->mapWithKeys(fn (Recebimento $r) => [$r->business_id.'|'.$r->envio_uuid => $r->situacao]);
        $data = static fn (?Carbon $d) => $d?->format('Y-m-d');

        return $consentimentos->map(fn (Consentimento $c) => [
            'id' => $c->id,
            'destino' => (string) ($nomes[$c->business_destino_id] ?? 'Clínica de destino'),
            'finalidade' => $c->finalidade,
            'tipos' => $c->tipos,
            'periodo_inicio' => $data($c->periodo_inicio),
            'periodo_fim' => $data($c->periodo_fim),
            'validade' => $c->validade,
            'valido_ate' => $data($c->valido_ate),
            'autorizado_em' => $c->created_at->toIso8601String(),
            'revogado_em' => $c->revoked_at?->toIso8601String(),
            'envios' => $envios->where('consentimento_id', $c->id)->values()->map(fn (Envio $e) => [
                'enviado_em' => $e->created_at->toIso8601String(),
                'tipos' => $e->tipos,
                'situacao' => (string) ($situacoes[$c->business_destino_id.'|'.$e->envio_uuid] ?? 'desconhecida'),
            ])->all(),
        ])->values()->all();
    }

    /**
     * @return array{cancelados: int, mantidos: int, ja_revogado: bool}|null `null` = não é deste paciente nesta empresa
     */
    public function revogar(int $businessId, int $pacienteId, int $consentimentoId): ?array
    {
        return DB::transaction(function () use ($businessId, $pacienteId, $consentimentoId) {
            // Mesma trava do job: quem chegar depois vê o estado do outro.
            // SUPERADMIN: portal do paciente não tem sessão de empresa (um usuário logado em outra empresa no mesmo navegador esconderia a linha) — empresa e paciente do token, filtro explícito.
            $c = Consentimento::withoutGlobalScopes()->where('business_id', $businessId)->where('paciente_id', $pacienteId)
                ->whereKey($consentimentoId)->lockForUpdate()->first();
            if ($c === null) {
                return null;
            }
            if ($c->revoked_at !== null) {
                return ['cancelados' => 0, 'mantidos' => 0, 'ja_revogado' => true];
            }
            $c->forceFill(['revoked_at' => Carbon::now()])->save();

            // SUPERADMIN: idem — envios só desta origem.
            $uuids = Envio::withoutGlobalScopes()->where('business_id', $businessId)->where('consentimento_id', $c->id)->pluck('envio_uuid');
            // SUPERADMIN: revogação ordenada pelo titular (ADR 0459 D3/D6) — escrita no destino do consentimento, só nos pacotes deste consentimento vindos desta origem.
            $recebimentos = Recebimento::withoutGlobalScopes()->where('business_id', $c->business_destino_id)
                ->where('business_origem_id', $businessId)->whereIn('envio_uuid', $uuids)->lockForUpdate()->get();
            $cancelados = 0;
            foreach ($recebimentos->where('situacao', 'pendente') as $r) {
                $r->forceFill(['situacao' => 'cancelado', 'decidido_em' => Carbon::now()])->save();
                $cancelados++;
            }
            $mantidos = $recebimentos->count() - $cancelados;

            // SUPERADMIN: auditoria na origem do token, sem sessão de empresa.
            Auditoria::withoutGlobalScopes()->create([
                'business_id' => $businessId, 'evento' => 'consentimento_revogado', 'ator' => 'paciente', 'paciente_id' => $pacienteId,
                'referencia_tipo' => 'np_consentimentos', 'referencia_id' => $c->id,
                'detalhes' => ['pacotes_cancelados' => $cancelados, 'pacotes_ja_decididos' => $mantidos],
            ]);

            return ['cancelados' => $cancelados, 'mantidos' => $mantidos, 'ja_revogado' => false];
        });
    }
}
