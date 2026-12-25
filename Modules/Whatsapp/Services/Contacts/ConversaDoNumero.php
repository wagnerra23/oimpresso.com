<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Contacts;

use Illuminate\Support\Facades\DB;
use Modules\Whatsapp\Entities\Conversation;

/**
 * Um número, uma conversa por canal. No WhatsMeow a conversa chega pelo LID e a que a equipe começa
 * nasce pelo telefone: sem isto o mesmo cliente ficava com duas (UC-CXU-43).
 */
final class ConversaDoNumero
{
    public static function achar(int $biz, int $canalId, string $telefone): ?Conversation
    {
        $id = self::procurar($biz, $canalId, $telefone, null)?->id;

        return $id === null ? null : Conversation::query()->where('business_id', $biz)->find($id);
    }

    /** A resposta do cliente chegou com o LID: a conversa começada pelo telefone passa a ser a dele. */
    public static function adotar(int $biz, int $canalId, string $telefone, string $externalId): ?object
    {
        $c = str_ends_with($externalId, '@lid') ? self::procurar($biz, $canalId, $telefone, '+%') : null;
        if ($c === null) {
            return null;
        }
        DB::table('conversations')->where('id', $c->id)->where('customer_external_id', $c->customer_external_id)
            ->update(['customer_external_id' => $externalId, 'phone_e164' => $telefone]);

        return DB::table('conversations')->where('id', $c->id)->first();
    }

    private static function procurar(int $biz, int $canalId, string $telefone, ?string $formatoDoId): ?object
    {
        $chave = ConversationContactLinker::chaveDdd8($telefone);
        $q = DB::table('conversations')->where('business_id', $biz)->where('channel_id', $canalId)
            ->when($formatoDoId !== null, fn ($w) => $w->where('customer_external_id', 'like', $formatoDoId));
        if ($chave === null) {
            return $q->where('customer_external_id', $telefone)->first();
        }
        $fim = '%'.substr($chave, -8);

        return $q->where(fn ($w) => $w->where('customer_external_id', 'like', $fim)->orWhere('phone_e164', 'like', $fim))
            ->orderByDesc('last_message_at')->limit(20)->get()
            ->first(fn (object $c) => in_array($chave, [ConversationContactLinker::chaveDdd8((string) $c->phone_e164), str_starts_with($c->customer_external_id, '+') ? ConversationContactLinker::chaveDdd8($c->customer_external_id) : null], true));
    }
}
