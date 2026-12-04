<?php

namespace Modules\TerapiaOcupacional\Services\Pacing;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Fisio\Entities\Patient;
use Modules\NucleoPaciente\Entities\Paciente;
use Modules\Fisio\Services\Whatsapp\EnvioWhatsappFisio;
use Modules\TerapiaOcupacional\Entities\PacingAlerta;
use Modules\TerapiaOcupacional\Entities\PacingCota;
use Modules\TerapiaOcupacional\Entities\PacingRegistro;
use Modules\Whatsapp\Jobs\SendWhatsappMessageJob;

/**
 * Diário de pacing (US-TO-004 · ADR 0461): o paciente lança energia, dor (0 a 10) e blocos de atividade por
 * período do dia no app (o portal do Fisio); a TO combina a cota diária de blocos. A cada lançamento, o par
 * (ontem, hoje) e (hoje, amanhã já lançado) é conferido pelo {@see DetectorPicoQueda}: pico seguido de queda
 * vira um alerta no prontuário da TO e, se der, um aviso pelo WhatsApp ao paciente.
 *
 * WhatsApp: pelas regras do Fisio (canal da empresa, consentimento `whatsapp` vigente, telefone com opt-in,
 * teto por hora e silêncio — {@see EnvioWhatsappFisio}); o envio é o job do módulo Whatsapp. Sem canal,
 * consentimento ou telefone, o alerta fica só no prontuário e diz por quê.
 *
 * Tudo filtrado pelo business do plano (o app não tem sessão de empresa · ADR 0093).
 */
class DiarioDePacing
{
    public const TIPO_WHATSAPP = 'to_pacing';

    public function cotaVigente(int $businessId, int $planoId): ?PacingCota
    {
        // SUPERADMIN: app do paciente sem sessão — filtro explícito pelo business do plano (ADR 0093).
        return PacingCota::withoutGlobalScopes()->where('business_id', $businessId)->where('plano_id', $planoId)
            ->latest('created_at')->latest('id')->first();
    }

    /**
     * Grava (ou corrige) o lançamento do período e confere o pico seguido de queda.
     *
     * @param  array{energia: int, dor: int, blocos: int, nota?: string|null}  $dados
     */
    public function lancar(Paciente|Patient $paciente, int $planoId, Carbon $dia, string $periodo, array $dados): ?PacingAlerta
    {
        $biz = (int) $paciente->business_id;
        // SUPERADMIN: idem — o business vem do token do app.
        PacingRegistro::withoutGlobalScopes()->updateOrCreate(
            ['business_id' => $biz, 'plano_id' => $planoId, 'dia' => $dia->toDateString(), 'periodo' => $periodo],
            ['paciente_id' => (int) $paciente->id, 'energia' => $dados['energia'], 'dor' => $dados['dor'], 'blocos' => $dados['blocos'], 'nota' => $dados['nota'] ?? null],
        );

        $alerta = $this->conferir($paciente, $planoId, $dia->copy()->subDay(), $dia);

        return $alerta ?? $this->conferir($paciente, $planoId, $dia, $dia->copy()->addDay());
    }

    /** @return array<string, array{blocos: int, energia: float, dor: float}> dia (Y-m-d) => agregado */
    public function agregadosPorDia(int $businessId, int $planoId, Carbon $de, Carbon $ate): array
    {
        // SUPERADMIN: idem.
        return PacingRegistro::withoutGlobalScopes()->where('business_id', $businessId)->where('plano_id', $planoId)
            ->whereBetween('dia', [$de->toDateString(), $ate->toDateString()])
            ->orderBy('dia')->get(['dia', 'energia', 'dor', 'blocos'])
            ->groupBy(fn (PacingRegistro $r) => $r->dia->toDateString())
            ->map(fn ($dia) => DetectorPicoQueda::agregado($dia->map(fn (PacingRegistro $r) => ['energia' => $r->energia, 'dor' => $r->dor, 'blocos' => $r->blocos])))
            ->filter()
            ->all();
    }

    private function conferir(Paciente|Patient $paciente, int $planoId, Carbon $diaPico, Carbon $diaQueda): ?PacingAlerta
    {
        $biz = (int) $paciente->business_id;
        $agregados = $this->agregadosPorDia($biz, $planoId, $diaPico, $diaQueda);
        $pico = $agregados[$diaPico->toDateString()] ?? null;
        $queda = $agregados[$diaQueda->toDateString()] ?? null;
        $cota = $this->cotaVigente($biz, $planoId)?->blocos_dia;
        if (! DetectorPicoQueda::houve($pico, $queda, $cota, DetectorPicoQueda::regra())) {
            return null;
        }

        return DB::transaction(function () use ($paciente, $biz, $planoId, $diaPico, $diaQueda, $pico, $queda, $cota) {
            // SUPERADMIN: idem — um alerta por plano e dia da queda.
            if (PacingAlerta::withoutGlobalScopes()->where('business_id', $biz)->where('plano_id', $planoId)->whereDate('dia_queda', $diaQueda->toDateString())->exists()) {
                return null;
            }

            return PacingAlerta::query()->create([
                'business_id' => $biz,
                'plano_id' => $planoId,
                'paciente_id' => (int) $paciente->id,
                'dia_pico' => $diaPico->toDateString(),
                'dia_queda' => $diaQueda->toDateString(),
                'blocos_pico' => $pico['blocos'],
                'cota' => (int) $cota,
                'energia_pico' => $pico['energia'],
                'energia_queda' => $queda['energia'],
                'dor_pico' => $pico['dor'],
                'dor_queda' => $queda['dor'],
                'whatsapp' => $this->avisar($paciente, $diaQueda),
            ]);
        });
    }

    /** Enfileira o aviso ao paciente; devolve o destino (enfileirado ou o motivo de não ter saído). */
    private function avisar(Paciente|Patient $quem, Carbon $diaQueda): string
    {
        $biz = (int) $quem->business_id;
        // O envio pelo WhatsApp é do Fisio e usa a ficha, que tem o mesmo id do paciente do núcleo
        // (ADR 0466 item 3). Paciente só da TO, sem ficha, não recebe o aviso: fica registrado como `sem_ficha`.
        $paciente = $quem instanceof Patient ? $quem : Patient::withoutGlobalScopes() // SUPERADMIN: app do paciente sem sessão; empresa do token.
            ->where('business_id', $biz)->whereKey((int) $quem->id)->whereNull('blocked_at')->first();
        if ($paciente === null) {
            return 'sem_ficha';
        }
        $envio = app(EnvioWhatsappFisio::class);
        $telefone = $envio->canalAtivo($biz);
        if ($telefone === null) {
            return 'sem_canal';
        }
        if (! $envio->consentimentoVigente($paciente)) {
            return 'sem_consentimento';
        }
        $para = $envio->telefoneDoPaciente($paciente);
        if ($para === null) {
            return 'sem_telefone';
        }
        $texto = self::mensagem($envio->primeiroNome($paciente), $envio->nomeDaClinica($biz));
        $reserva = $envio->reservar($paciente, self::TIPO_WHATSAPP, fn () => true, ['dia_queda' => $diaQueda->toDateString()], null, 'pacing-'.$diaQueda->toDateString());
        if ($reserva === null) {
            return 'enfileirado'; // já saiu o aviso deste dia
        }
        SendWhatsappMessageJob::dispatch($biz, (int) $telefone->id, $para, 'freeform', ['body' => $texto])->delay($reserva['saida']);
        Log::info('[to.pacing] aviso de pico seguido de queda enfileirado', ['business_id' => $biz, 'patient_id' => (int) $paciente->id]);

        return 'enfileirado';
    }

    /** Texto do aviso: lembra o combinado, sem diagnóstico nem conduta nova. */
    public static function mensagem(string $primeiroNome, string $clinica): string
    {
        return "Oi, {$primeiroNome}. Pelo seu diário, ontem a atividade passou da cota combinada com a sua terapeuta ocupacional e hoje a energia caiu ou a dor subiu. "
            .'Lembre do ritmo que vocês combinaram. Ela vai ver este registro no seu acompanhamento. — '.$clinica;
    }
}