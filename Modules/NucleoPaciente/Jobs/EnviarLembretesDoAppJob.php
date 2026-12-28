<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Jobs;

use App\Contracts\Atendimento\AvisaClienteWhatsapp;
use App\Services\Envio\TravaDeEnvioAoCliente;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Modules\NucleoPaciente\Entities\LembreteDoApp;
use Modules\NucleoPaciente\Entities\Paciente;
use Modules\NucleoPaciente\Services\Portal\DiarioDoApp;
use Modules\NucleoPaciente\Services\Portal\LembretesDoApp;

/**
 * Lembretes do app de UMA empresa (US-ASSOC-047 · UC-AACONTA-02/03). Mesmo desenho do lembrete diário do
 * Fisio (`Modules\Fisio\Jobs\EnviarLembreteDiarioJob`): uma empresa por job, um envio por pessoa e dia,
 * rodar de novo não repete. Aqui o público é quem LIGOU o lembrete no app, com ou sem clínica.
 *
 * Quem recebe é relido no momento do envio ({@see LembretesDoApp::quemRecebe()}): desligar vale na hora.
 * O texto vem da config e não leva nome de remédio nem dose. O envio é do Modules/Whatsapp pelo contrato
 * do núcleo {@see AvisaClienteWhatsapp} (canal, contato da mesma empresa e celular são conferidos lá).
 * Sem a ligação, ou com `nucleopaciente.lembretes.ligado` falso, nada sai. Nenhum dado pessoal vai ao log.
 */
class EnviarLembretesDoAppJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $backoff = 120;

    public function __construct(public readonly int $businessId) {}

    public function handle(LembretesDoApp $lembretes): void
    {
        $ctx = ['business_id' => $this->businessId];
        if (! (bool) config('nucleopaciente.lembretes.ligado', false) || ! app()->bound(AvisaClienteWhatsapp::class)) {
            return;
        }
        $hoje = DiarioDoApp::hoje();
        // Cada lembrete sai no horário que a pessoa escolheu (UC-AACONTA-04): a varredura roda de meia em meia hora.
        $agora = now()->setTimezone(DiarioDoApp::FUSO)->format('H:i');
        $whatsapp = app(AvisaClienteWhatsapp::class);
        $enviados = 0;
        foreach (LembreteDoApp::TIPOS as $tipo) {
            $texto = (string) config("nucleopaciente.lembretes.textos.{$tipo}", '');
            if ($texto === '') {
                continue;
            }
            foreach ($lembretes->quemRecebe($this->businessId, $tipo, $hoje, $agora) as $lembrete) {
                $contato = Paciente::withoutGlobalScopes() // SUPERADMIN: job sem sessão — empresa explícita (ADR 0093).
                    ->where('business_id', $this->businessId)->whereKey((int) $lembrete->paciente_id)->value('contact_id');
                if ($contato === null) {
                    continue;
                }
                // Fora da trava do envio automático (exceção do [W] 2026-12-23: saúde, perícia e prazos).
                $r = app(TravaDeEnvioAoCliente::class)->foraDaTrava(fn () => $whatsapp->avisar($this->businessId, (int) $contato, $texto));
                if ($r['enviado']) {
                    $lembretes->marcarEnviado($lembrete, $hoje);
                    $enviados++;
                }
            }
        }
        Log::info('[nucleopaciente.lembretes] lembretes enfileirados', $ctx + ['enviados' => $enviados, 'dia' => $hoje]);
    }

    /** @return list<string> */
    public function tags(): array
    {
        return ["business:{$this->businessId}", 'nucleopaciente:lembretes'];
    }
}
