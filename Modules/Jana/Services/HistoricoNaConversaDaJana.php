<?php

declare(strict_types=1);

namespace Modules\Jana\Services;

use App\Contracts\Motor\HistoricoDaConversa;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Jana\Entities\Conversa;
use Modules\Jana\Entities\Mensagem;

/**
 * O histórico único (UC-MOTOR-417): as trocas do motor entram na conversa aberta da pessoa, em
 * `jana_conversas` e `jana_mensagens`. O que só o motor precisa vai em `jana_mensagens.motor`.
 *
 * Tier 0: empresa e pessoa explícitas em toda consulta, porque a chamada pode vir sem sessão.
 */
final class HistoricoNaConversaDaJana implements HistoricoDaConversa
{
    public function guardar(int $businessId, int $userId, string $pergunta, string $resposta, array $fontes, string $redigidoPor, string $paraIa): array
    {
        return DB::transaction(function () use ($businessId, $userId, $pergunta, $resposta, $fontes, $redigidoPor, $paraIa): array {
            $conversa = Conversa::abertaDe($businessId, $userId) ?? Conversa::create([
                'business_id' => $businessId,
                'user_id'     => $userId,
                'titulo'      => Str::limit($pergunta, 60),
                'status'      => 'ativa',
                'iniciada_em' => now(),
            ]);
            Mensagem::create(['conversa_id' => $conversa->id, 'role' => 'user', 'content' => $pergunta]);
            $daJana = Mensagem::create([
                'conversa_id' => $conversa->id,
                'role'        => 'assistant',
                'content'     => $resposta,
                'motor'       => ['fontes' => $fontes, 'redigido_por' => $redigidoPor]
                    + ($paraIa !== $resposta ? ['para_ia' => $paraIa] : []),
            ]);

            return ['id' => (int) $daJana->id, 'criada_em' => $daJana->created_at?->toIso8601String()];
        });
    }

    public function ultimas(int $businessId, int $userId, int $limite): array
    {
        $conversa = Conversa::abertaDe($businessId, $userId);
        if ($conversa === null || $limite <= 0) {
            return [];
        }
        $mensagens = Mensagem::query()
            ->withoutGlobalScopes() // SUPERADMIN: a conversa acima já é a desta pessoa nesta empresa; a chamada pode vir sem sessão
            ->where('conversa_id', $conversa->id)
            ->whereIn('role', ['user', 'assistant'])
            ->orderByDesc('id')
            ->limit($limite * 2 + 1)
            ->get()
            ->reverse();

        $trocas = [];
        $pergunta = null;
        foreach ($mensagens as $m) {
            if ($m->role === 'user') {
                $pergunta = $m;
                continue;
            }
            // Resposta sem pergunta antes (as boas-vindas) não é uma troca.
            if ($pergunta !== null) {
                $trocas[] = [
                    'id'           => (int) $m->id,
                    'pergunta'     => (string) $pergunta->content,
                    'resposta'     => (string) $m->content,
                    'fontes'       => $m->motor['fontes'] ?? [],
                    // Resposta da conversa da Jana, sem passar pela tela do motor: foi a IA que escreveu.
                    'redigido_por' => $m->motor['redigido_por'] ?? 'ia',
                    'criada_em'    => $m->created_at?->toIso8601String(),
                ];
                $pergunta = null;
            }
        }

        return array_slice($trocas, -$limite);
    }
}
