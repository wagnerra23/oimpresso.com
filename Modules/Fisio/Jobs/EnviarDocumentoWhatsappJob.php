<?php

declare(strict_types=1);

namespace Modules\Fisio\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Modules\Fisio\Contracts\LinkDoPortal;
use Modules\Fisio\Entities\DocumentoEmitido;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Services\FisioAcesso;
use Modules\Fisio\Services\Whatsapp\EnvioWhatsappFisio;
use Modules\Fisio\Services\Whatsapp\MensagensFisio;
use Modules\Whatsapp\Jobs\SendWhatsappMessageJob;

/**
 * US-FISIO-090 · avisa o paciente pelo WhatsApp que há um documento da clínica no link dele.
 *
 * Mesmo desenho do `EnviarProgramaWhatsappJob` (link seguro do portal + PIN na mensagem seguinte,
 * nunca juntos): o documento não vai anexado nem como link aberto — ele fica no portal, atrás do PIN
 * e do consentimento de teleatendimento (`PortalDocumentoEmitidoController`). A mensagem não diz
 * qual documento é (dado de saúde, LGPD art. 11).
 *
 * Guardas, nesta ordem: pacote → documento da MESMA empresa → paciente não bloqueado →
 * consentimento de WhatsApp vigente → telefone com opt-in → canal ativo → reserva idempotente (um
 * envio por documento por dia). Só depois da reserva o link é emitido (emitir revoga o anterior).
 *
 * `businessId` no constructor: fila não tem sessão (ADR 0093).
 */
class EnviarDocumentoWhatsappJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(
        public readonly int $businessId,
        public readonly int $documentoId,
    ) {}

    public static function chave(int $documentoId, string $dia): string
    {
        return "doc{$documentoId}-{$dia}";
    }

    public function handle(): void
    {
        $envio = app(EnvioWhatsappFisio::class);
        $ctx = ['business_id' => $this->businessId, 'documento_id' => $this->documentoId];

        if (! app(FisioAcesso::class)->pacoteAtivo($this->businessId)) {
            Log::info('[fisio.whatsapp.documento] empresa sem o pacote fisio_module — skip', $ctx);

            return;
        }

        // SUPERADMIN: job sem sessão — filtro explícito por business_id (Tier 0, ADR 0093).
        $doc = DocumentoEmitido::query()->withoutGlobalScopes()
            ->where('business_id', $this->businessId)->where('id', $this->documentoId)->first();
        // SUPERADMIN: job sem sessão — paciente lido com o business_id do documento já conferido acima.
        $paciente = $doc !== null ? Patient::query()->withoutGlobalScopes()
            ->where('business_id', $this->businessId)->where('id', (int) $doc->patient_id)->first() : null;
        if ($doc === null || $paciente === null || $paciente->estaBloqueado()) {
            Log::info('[fisio.whatsapp.documento] documento de outra empresa ou paciente bloqueado — skip', $ctx);

            return;
        }
        if (! $envio->consentimentoVigente($paciente)) {
            Log::info('[fisio.whatsapp.documento] sem consentimento de WhatsApp vigente — skip (LGPD)', $ctx);

            return;
        }
        $para = $envio->telefoneDoPaciente($paciente);
        $telefone = $envio->canalAtivo($this->businessId);
        if ($para === null || $telefone === null) {
            Log::info('[fisio.whatsapp.documento] sem telefone ou sem canal ativo — envio manual (wa.me)', $ctx);

            return;
        }

        $nome = $envio->primeiroNome($paciente);
        $clinica = $envio->nomeDaClinica($this->businessId);
        $foneId = (int) $telefone->id;

        $reserva = $envio->reservar($paciente, EnvioWhatsappFisio::DOCUMENTO,
            fn () => app(LinkDoPortal::class)->emitir($paciente),
            ['documento_id' => (int) $doc->id],
            function ($saida, array $dados) use ($foneId, $para, $nome, $clinica): void {
                SendWhatsappMessageJob::dispatch($this->businessId, $foneId, $para, 'freeform',
                    ['body' => MensagensFisio::documento($nome, $clinica, $dados['url'].'?tela=progresso')])
                    ->delay($saida);
                SendWhatsappMessageJob::dispatch($this->businessId, $foneId, $para, 'freeform',
                    ['body' => MensagensFisio::pinDocumento($dados['pin'])])
                    ->delay($saida->copy()->addSeconds((int) config('fisio.whatsapp.pin_delay_segundos', 60)));
            },
            self::chave((int) $doc->id, $envio->hoje($this->businessId)));
        if ($reserva === null) {
            Log::info('[fisio.whatsapp.documento] já enviado hoje ou portal indisponível — skip', $ctx);

            return;
        }

        Log::info('[fisio.whatsapp.documento] link + PIN enfileirados', $ctx + ['patient_id' => (int) $paciente->id]);
    }

    /** @return list<string> */
    public function tags(): array
    {
        return ["business:{$this->businessId}", "fisio_documento:{$this->documentoId}", 'fisio:whatsapp_documento'];
    }
}
