<?php

namespace Modules\TerapiaOcupacional\Services\Telessaude;

use Illuminate\Http\Request;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\TerapiaOcupacional\Entities\Termo;
use Modules\TerapiaOcupacional\Entities\TermoEvento;

/**
 * Termo de telessaúde da TO (US-TO-005 · Res. COFFITO 619/2025, art. 1º, II e IV; art. 5º).
 *
 *  - a TO emite o termo do plano com as modalidades remotas (síncrona e/ou assíncrona); o texto e o hash
 *    da versão vigente da config ficam gravados no termo;
 *  - o paciente (ou o representante legal) aceita ou revoga no app; cada evento guarda nome, papel, IP,
 *    navegador e o hash do texto aceito (assinatura eletrônica simples, Lei 14.063/2020, art. 4º, I);
 *  - o termo vigente do plano é o mais recente; atendimento remoto só se registra com ele aceito e
 *    cobrindo a modalidade.
 *
 * Tudo filtrado pelo business do plano (o app do paciente não tem sessão de empresa).
 */
class TermosDeTelessaude
{
    public const REFERENCIA_NORMA = 'Res. COFFITO nº 619/2025';

    /** @param  list<string>  $modalidades */
    public function emitir(Plano $plano, Membro $membro, array $modalidades): Termo
    {
        $versao = (string) config('terapiaocupacional.termo_telessaude.versao');
        $texto = (string) config('terapiaocupacional.termo_telessaude.texto');

        return Termo::query()->create([
            'business_id' => $plano->business_id,
            'plano_id' => $plano->id,
            'paciente_id' => $plano->paciente_id,
            'versao' => $versao,
            'modalidades' => array_values(array_intersect(Termo::MODALIDADES_TELE, $modalidades)),
            'texto' => $texto,
            'texto_hash' => hash('sha256', $versao."\n".$texto),
            'autor_id' => (int) $membro->user_id,
            'crefito_registro' => (string) $membro->registro,
            'crefito_uf' => strtoupper((string) $membro->uf),
        ]);
    }

    /** Termo mais recente do plano (aceito, pendente ou revogado), ou null se nunca houve. */
    public function doPlano(int $businessId, int $planoId): ?Termo
    {
        // SUPERADMIN: chamado também do app do paciente, sem sessão — filtro explícito pelo business do plano (ADR 0093).
        return Termo::withoutGlobalScopes()->with('eventos')
            ->where('business_id', $businessId)->where('plano_id', $planoId)
            ->latest('created_at')->latest('id')->first();
    }

    /** Termo do plano aceito e cobrindo a modalidade, ou null. */
    public function vigentePara(int $businessId, int $planoId, string $modalidade): ?Termo
    {
        $termo = $this->doPlano($businessId, $planoId);

        return $termo !== null && $termo->cobre($modalidade) ? $termo : null;
    }

    public function registrarEvento(Termo $termo, string $tipo, string $nome, string $papel, Request $request): TermoEvento
    {
        $agora = now()->startOfSecond();
        $evento = new TermoEvento([
            'business_id' => $termo->business_id,
            'termo_id' => $termo->id,
            'tipo' => $tipo,
            'nome' => trim($nome),
            'papel' => $papel,
            'ip' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
            'hash' => hash('sha256', implode('|', [$termo->texto_hash, $tipo, trim($nome), $papel, $agora->format('Y-m-d H:i:s')])),
        ]);
        $evento->created_at = $agora;
        $evento->save();
        $termo->unsetRelation('eventos');

        return $evento;
    }
}