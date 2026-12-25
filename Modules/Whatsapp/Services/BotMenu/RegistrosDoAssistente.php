<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\BotMenu;

use App\Contracts\Atendimento\AssistenteNoWhatsapp;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Whatsapp\Entities\Channel;

/** Canais e últimas respostas do assistente virtual, para a tela de ajuste (US-WA-333). Tier 0 (ADR 0093). */
final class RegistrosDoAssistente implements AssistenteNoWhatsapp
{
    /** Só os que o envio de texto sabe usar ({@see \Modules\Whatsapp\Services\Inbox\EnvioDeTextoNoCanal}). */
    private const CANAIS = [Channel::TYPE_WHATSAPP_BAILEYS, Channel::TYPE_WHATSAPP_WHATSMEOW];

    public function ligadoNoSistema(): bool
    {
        return (bool) config('robo_whatsapp.enabled', false);
    }

    public function canais(int $businessId): array
    {
        return DB::table('channels')->where('business_id', $businessId)->whereIn('type', self::CANAIS)->orderBy('label')->get(['id', 'label'])
            ->map(fn ($c) => ['id' => (int) $c->id, 'nome' => (string) $c->label])->values()->all();
    }

    public function ultimas(int $businessId, int $quantas = 30): array
    {
        return DB::table('whatsapp_robo_registros as r')->join('conversations as c', fn ($j) => $j->on('c.id', '=', 'r.conversation_id')->on('c.business_id', '=', 'r.business_id'))
            ->where('r.business_id', $businessId)->whereNotNull('r.resposta_id')->orderByDesc('r.id')->limit(max(1, min(100, $quantas)))
            ->get(['r.created_at', 'c.contact_name', 'r.desfecho', 'r.motivo', 'r.conversation_id'])
            ->map(fn ($r) => ['quando' => Carbon::parse($r->created_at)->toIso8601String(), 'contato' => (string) ($r->contact_name ?: 'Sem nome'), 'desfecho' => (string) $r->desfecho, 'motivo' => $r->motivo, 'conversa_id' => (int) $r->conversation_id])->values()->all();
    }
}
