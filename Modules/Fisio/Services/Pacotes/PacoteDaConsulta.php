<?php

declare(strict_types=1);

namespace Modules\Fisio\Services\Pacotes;

use App\Services\Funcoes\FuncoesDaEmpresa;
use Illuminate\Support\Carbon;
use Modules\Fisio\Entities\Appointment;
use Modules\Fisio\Entities\Pacote;
use Modules\Fisio\Entities\PacoteLancamento;
use Modules\Fisio\Exceptions\PacoteIndisponivelException;

/**
 * A agenda gasta a sessão do pacote: atendimento realizado gasta uma; falta sem aviso e cancelamento
 * em cima da hora seguem a regra da clínica; cancelamento com aviso nunca gasta. Uma sessão por
 * atendimento, pela `ref` do ledger. Sem pacote com saldo, o atendimento segue e nada é gasto.
 */
final class PacoteDaConsulta
{
    public function __construct(private readonly FuncoesDaEmpresa $funcoes, private readonly SaldoDoPacote $saldo) {}

    public function aoMudar(Appointment $a): ?PacoteLancamento
    {
        $biz = (int) $a->business_id;
        if (! $this->funcoes->ligada($biz, 'fisio', 'pacote_automatico')) {
            return null;
        }
        $gasta = match ((string) $a->status) {
            'realizado' => true,
            'faltou' => (bool) $this->funcoes->ajuste($biz, 'fisio', 'pacote_automatico', 'falta_gasta'),
            'cancelado' => (bool) $a->late_cancel && $a->cancelled_by === 'paciente' && (bool) $this->funcoes->ajuste($biz, 'fisio', 'pacote_automatico', 'tardio_gasta'),
            default => false,
        };
        if (! $gasta) {
            return null;
        }
        $nota = ['realizado' => 'atendimento realizado', 'faltou' => 'falta sem aviso', 'cancelado' => 'cancelado em cima da hora'][$a->status];
        // SUPERADMIN: o portal cancela sem sessão; empresa e paciente explícitos. O pacote mais antigo gasta primeiro.
        $pacotes = Pacote::withoutGlobalScopes()->where('business_id', $biz)->where('patient_id', $a->patient_id)->where('status', Pacote::STATUS_ATIVO)->orderBy('id')->get();
        foreach ($pacotes as $p) {
            try {
                return $this->saldo->consumir($p, (int) ($a->professional_id ?? $a->created_by), 'agendamento:'.$a->id, $nota.' em '.$a->starts_at->format('d/m/Y'));
            } catch (PacoteIndisponivelException) {
                continue; // vencido ou sem saldo: tenta o próximo
            }
        }

        return null;
    }

    /**
     * Pacotes que pedem atenção: vencem logo, já venceram com sessão sobrando ou estão no fim.
     *
     * @return list<array{id: int, paciente_id: int, paciente: string, titulo: string, saldo: int, validade: ?string, motivo: string}>
     */
    public function avisos(int $businessId, ?Carbon $hoje = null): array
    {
        $hoje = ($hoje ?? now())->copy()->startOfDay();
        $dias = (int) $this->funcoes->ajuste($businessId, 'fisio', 'aviso_pacote', 'dias');
        $min = (int) $this->funcoes->ajuste($businessId, 'fisio', 'aviso_pacote', 'sessoes');
        $out = [];
        // SUPERADMIN: filtro de empresa explícito; roda também fora da tela.
        $lista = Pacote::withoutGlobalScopes()->where('business_id', $businessId)->where('status', Pacote::STATUS_ATIVO)->with(['patient' => fn ($q) => $q->withoutGlobalScopes(), 'patient.contact:id,name'])->get();
        foreach ($lista as $p) {
            $s = $this->saldo->saldo($p);
            $v = $this->saldo->validade($p);
            $motivo = match (true) {
                $v !== null && $v->copy()->startOfDay()->lt($hoje) && $s > 0 => 'venceu com '.$s.($s === 1 ? ' sessão sobrando' : ' sessões sobrando'),
                $s <= 0 => 'acabou',
                $v !== null && $v->copy()->startOfDay()->lte($hoje->copy()->addDays($dias)) => 'vence em '.$v->format('d/m/Y'),
                $s <= $min => $s === 1 ? 'falta 1 sessão' : 'faltam '.$s.' sessões',
                default => null,
            };
            if ($motivo !== null) {
                $out[] = ['id' => (int) $p->id, 'paciente_id' => (int) $p->patient_id, 'paciente' => (string) ($p->patient?->contact?->name ?? ''), 'titulo' => (string) $p->title, 'saldo' => $s, 'validade' => $v?->toDateString(), 'motivo' => $motivo];
            }
        }
        usort($out, fn ($a, $b) => ($a['validade'] ?? '9999') <=> ($b['validade'] ?? '9999'));

        return $out;
    }
}
