<?php

declare(strict_types=1);

namespace Modules\Cms\Services;

use App\Contracts\Crm\RecebeContatoDoSite;
use App\Util\OtelHelper;
use Illuminate\Support\Facades\Log;
use Modules\Cms\Console\Commands\CmsHealthCommand;
use Modules\Cms\Entities\CmsSiteDetail;
use Modules\Cms\Notifications\NewLeadGeneratedNotification;
use App\Support\Privacy\PiiRedactor;
use Notification;

/**
 * CmsLeadService — captura + notificação de leads via formulário público de contato.
 *
 * Extraído de `CmsController@postContactForm` (Wave 18 D4 saturação).
 *
 * SoC brutal (ADR 0094 §5):
 *  - Controller só faz HTTP (validate + return response).
 *  - Service orquestra notificação + log com PII redactada (D7.a LGPD).
 *
 * Multi-tenant: endpoint público (sem auth), notifiable_email vem de CmsSiteDetail
 * — quando cms_site_details ganhar `business_id` (US-CMS-003), Service recebe
 * `$businessId` no método e propaga sem mudar Controller.
 *
 * @see Modules\Cms\Http\Controllers\CmsController::postContactForm
 * @see Modules\Cms\Notifications\NewLeadGeneratedNotification
 * @see Modules/Cms/Tests/Feature/ContatoFalhaDeEnvioTest.php
 */
class CmsLeadService
{
    public function __construct(protected PiiRedactor $piiRedactor) {}

    /**
     * Grava o contato no funil (quando ligado), avisa por e-mail e registra no log sem PII.
     *
     * Um caminho não derruba o outro: com o contato no funil, a falha do e-mail só vai para o log; sem o
     * funil, ela sobe e o visitante fica sabendo.
     *
     * @param  array<string, mixed>  $leadDetails  payload validado (sem _gotcha)
     * @return bool true se o contato chegou ao funil ou ao e-mail; false se não chegou a lugar nenhum
     */
    public function capturar(array $leadDetails): bool
    {
        return OtelHelper::spanBiz('cms.service.lead.capturar', function () use ($leadDetails) {
            $noFunil = $this->gravarNoFunil($leadDetails);
            $sent = false;
            try {
                $sent = $this->avisarPorEmail($leadDetails);
            } catch (\Throwable $e) {
                if (! $noFunil) {
                    throw $e;
                }
                Log::error('[cms.lead.email_falhou] '.$this->piiRedactor->redact($e->getMessage()));
            }

            // D7.a LGPD — log com PII redactada (CPF/CNPJ/email/telefone)
            Log::info('[cms.lead.captured] novo lead via formulario publico', [
                'lead' => $this->piiRedactor->redactArray($leadDetails),
                'sent' => $sent,
                'no_funil' => $noFunil,
            ]);

            return $noFunil || $sent;
        }, ['has_message' => ! empty($leadDetails['message'])]);
    }

    /** @param  array<string, mixed>  $leadDetails */
    private function gravarNoFunil(array $leadDetails): bool
    {
        if (! app()->bound(RecebeContatoDoSite::class)) {
            return false;
        }
        try {
            return app(RecebeContatoDoSite::class)->receber($leadDetails);
        } catch (\Throwable $e) {
            Log::error('[cms.lead.funil_falhou] '.$this->piiRedactor->redact($e->getMessage()));

            return false;
        }
    }

    /** @param  array<string, mixed>  $leadDetails */
    private function avisarPorEmail(array $leadDetails): bool
    {
        $recipient = trim((string) CmsSiteDetail::getValue('notifiable_email'));
        // O endereço de fábrica não é de ninguém: mandar para ele é perder o contato (cms:health avisa).
        if ($recipient === '' || strcasecmp($recipient, CmsHealthCommand::EMAIL_DE_FABRICA) === 0 || empty($leadDetails['message'])) {
            return false;
        }
        OtelHelper::spanBiz('cms.lead.notify', function () use ($recipient, $leadDetails) {
            Notification::route('mail', $recipient)
                ->notify(new NewLeadGeneratedNotification($leadDetails));
        }, ['has_recipient' => true]);

        return true;
    }
}
