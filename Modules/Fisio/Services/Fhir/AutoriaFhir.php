<?php

declare(strict_types=1);

namespace Modules\Fisio\Services\Fhir;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\NucleoPaciente\Contracts\FonteDeAutoria;

/**
 * Quem assinou cada atendimento do Fisio (E1-09 · ADR 0478), para o núcleo montar o `Provenance`
 * do prontuário que o PROFISSIONAL exporta. O `Encounter` continua sem nome de profissional (é o
 * mesmo do "Baixar meu histórico" do paciente); a autoria vem à parte, apontando para o mesmo id
 * que o {@see AtendimentoFhir} gerou.
 *
 * Assinatura no sistema: nome do usuário, CREFITO gravado na assinatura, hora e sha256 do corpo
 * assinado. O C3 (ADR 0472, já na main) trouxe a assinatura ICP-Brasil para o laudo conjunto
 * (ServicoSocial/LinhaCuidado); o atendimento do Fisio continua assinado no sistema, sem CMS guardado
 * em `fisio_records`, então `assinatura` segue `null`. Quando o registro do Fisio guardar o CMS, ele
 * entra aqui (fora do escopo do E1).
 */
final class AutoriaFhir implements FonteDeAutoria
{
    public function autoria(int $businessId, int $pacienteId): array
    {
        $saida = [];
        foreach ((new AtendimentoFhir)->registros($businessId, $pacienteId, null, null) as $r) {
            $linha = DB::table('fisio_records')->where('business_id', $businessId)->where('patient_id', $pacienteId)
                ->where('id', (int) $r['record_id'])->first(['body', 'signed_by', 'signed_crefito', 'signed_at']);
            if ($linha === null || $linha->signed_at === null) {
                continue;
            }
            $u = DB::table('users')->where('id', (int) $linha->signed_by)->first(['first_name', 'last_name']);
            $saida[] = [
                'alvo' => 'Encounter/'.$r['id'],
                'autor' => $u === null ? 'Profissional da clínica' : trim(((string) $u->first_name).' '.((string) $u->last_name)),
                'registro' => $linha->signed_crefito !== null && $linha->signed_crefito !== '' ? (string) $linha->signed_crefito : null,
                'assinado_em' => Carbon::parse((string) $linha->signed_at, (string) config('app.timezone'))->utc()->format('Y-m-d\TH:i:s\Z'),
                'sha256' => hash('sha256', (string) $linha->body),
                'assinatura' => null,
            ];
        }

        return $saida;
    }
}
