<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Atendimento;

use Illuminate\Support\Facades\DB;
use Modules\Whatsapp\Entities\Conversation;
use Modules\Whatsapp\Services\Recursos\RecursosDoAtendimento;

/**
 * Quem está em treinamento escreve, o supervisor lê, ajusta e manda. A resposta espera em
 * `whatsapp_mensagens_agendadas` com a situação `aprovar`: nada sai antes do sim.
 */
final class Aprovacao
{
    public function __construct(private readonly RecursosDoAtendimento $recursos, private readonly Filas $filas, private readonly Avisos $avisos) {}

    public function precisa(int $biz, int $userId): bool
    {
        return $this->recursos->ligado($biz, 'aprovacao') && in_array($userId, array_map('intval', (array) $this->recursos->ajuste($biz, 'em_treinamento')), true);
    }

    public function segurar(Conversation $c, int $userId, string $texto): void
    {
        $biz = (int) $c->business_id;
        DB::table('whatsapp_mensagens_agendadas')->insert([
            'business_id' => $biz, 'conversation_id' => $c->id, 'user_id' => $userId, 'texto' => $texto, 'enviar_em' => now(), 'situacao' => 'aprovar', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->avisos->avisar($biz, [$this->supervisor($biz, $c)], Avisos::APROVAR, 'Resposta para aprovar: '.($c->contact_name ?: 'cliente'), (int) $c->id);
    }

    public function supervisor(int $biz, Conversation $c): ?int
    {
        $regras = $this->filas->regras($biz, $this->filas->slugDaConversa($biz, (int) $c->id, $c->queue_override));

        return (int) ($regras['supervisor_id'] ?? $this->recursos->ajuste($biz, 'supervisor_id') ?? 0) ?: null;
    }
}
