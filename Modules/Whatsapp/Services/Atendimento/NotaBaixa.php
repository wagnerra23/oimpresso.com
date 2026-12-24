<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Atendimento;

use Modules\Whatsapp\Entities\Conversation;
use Modules\Whatsapp\Entities\CsatResponse;
use Modules\Whatsapp\Services\Recursos\RecursosDoAtendimento;

/** Nota baixa na pesquisa: quem atendeu e o supervisor ficam sabendo na hora, dentro do sistema. */
final class NotaBaixa
{
    public function __construct(private readonly RecursosDoAtendimento $recursos, private readonly Avisos $avisos) {}

    public function avisar(CsatResponse $r): void
    {
        $biz = (int) $r->business_id;
        if (! CicloDoAtendimento::pronto() || (int) $r->score > (int) $this->recursos->ajuste($biz, 'nota_baixa')) {
            return;
        }
        // SUPERADMIN: chega pelo webhook, sem sessão; empresa explícita.
        $quem = Conversation::query()->withoutGlobalScopes()->where('business_id', $biz)->where('id', $r->conversation_id)->value('contact_name');
        $this->avisos->avisar($biz, [$r->resolved_by_user_id, $this->recursos->ajuste($biz, 'supervisor_id')], Avisos::NOTA_BAIXA,
            'Nota '.$r->score.' de '.($quem ?: 'um cliente').($r->comment ? ': '.$r->comment : ''), (int) $r->conversation_id);
    }
}
