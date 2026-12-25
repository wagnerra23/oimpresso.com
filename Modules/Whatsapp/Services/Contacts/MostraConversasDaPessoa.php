<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Contacts;

use App\Contracts\Privacidade\MostraDadosDaPessoa;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** As mensagens trocadas nas conversas ligadas à ficha, da caixa e dos envios automáticos. Recado interno da equipe não é conversa com a pessoa e fica fora. */
final class MostraConversasDaPessoa implements MostraDadosDaPessoa
{
    public function quemVe(): array
    {
        return ['whatsapp.view-all-phones'];
    }

    public function mostrar(int $businessId, int $contactId): array
    {
        return $this->de('Conversas', 'conversations', 'messages', $businessId, $contactId) + $this->de('Envios do WhatsApp', 'whatsapp_conversations', 'whatsapp_messages', $businessId, $contactId);
    }

    /** @return array<string, array{colunas: list<string>, linhas: iterable<int, list<mixed>>}> */
    private function de(string $assunto, string $conversas, string $mensagens, int $businessId, int $contactId): array
    {
        if (! Schema::hasTable($conversas) || ! Schema::hasTable($mensagens)) {
            return [];
        }
        $linhas = DB::table($mensagens.' as m')->join($conversas.' as c', 'c.id', '=', 'm.conversation_id')->where('m.business_id', $businessId)->where('c.business_id', $businessId)
            ->where('c.contact_id', $contactId)->where('m.is_internal_note', false)->orderBy('m.id')->select(['m.created_at', 'm.direction', 'm.type', 'm.body', 'm.media_transcription', 'm.media_filename'])->cursor()
            ->map(fn ($m) => [$m->created_at, $m->direction === 'inbound' ? 'Da pessoa' : 'Da empresa', $m->type, $m->body, $m->media_transcription, $m->media_filename]);

        return [$assunto => ['colunas' => ['Quando', 'De quem', 'Tipo', 'Texto', 'Áudio em texto', 'Arquivo'], 'linhas' => $linhas]];
    }
}
