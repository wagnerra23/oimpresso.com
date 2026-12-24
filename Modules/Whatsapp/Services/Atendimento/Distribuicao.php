<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Atendimento;

use Illuminate\Support\Facades\DB;
use Modules\Whatsapp\Entities\Conversation;
use Modules\Whatsapp\Services\Recursos\RecursosDoAtendimento;

/**
 * Quem recebe a conversa nova: gente da fila, que enxerga o canal, está presente e tem vaga. A fila
 * escolhe como: a vez de cada um, quem tem menos conversas abertas ou quem conhece o assunto.
 * Ninguém disponível = fica na fila, como hoje.
 */
final class Distribuicao
{
    public function __construct(
        private readonly RecursosDoAtendimento $recursos,
        private readonly Filas $filas,
    ) {}

    public function distribuir(int $biz, int $conversaId): ?int
    {
        if (! $this->recursos->ligado($biz, 'distribuicao')) {
            return null;
        }

        return DB::transaction(function () use ($biz, $conversaId) {
            // Primeira leitura da transação: uma conversa da empresa é distribuída por vez, e quem vem depois já conta
            // a anterior. Travar mais tarde deixava passar do limite da pessoa.
            DB::table('whatsapp_queues')->where('business_id', $biz)->orderBy('id')->lockForUpdate()->pluck('id');
            $c = DB::table('conversations')->where('business_id', $biz)->where('id', $conversaId)->lockForUpdate()->first();
            if ($c === null || $c->assigned_user_id !== null || $c->bot_handling) {
                return null;
            }
            $slug = $this->filas->slugDaConversa($biz, $conversaId, $c->queue_override);
            $fila = $this->filas->daEmpresa($biz)[$slug] ?? null;
            if ($fila === null || in_array($fila->dist, ['manual', 'sticky'], true)) {
                return null;
            }
            $escolhido = $this->escolher($biz, $fila, (int) $c->channel_id, $conversaId);
            if ($escolhido === null) {
                return null;
            }
            // SUPERADMIN: roda na fila, sem sessão; empresa explícita.
            Conversation::query()->withoutGlobalScopes()->where('business_id', $biz)->findOrFail($conversaId)->forceFill(['assigned_user_id' => $escolhido])->save();

            return $escolhido;
        });
    }

    private function escolher(int $biz, object $fila, int $canalId, int $conversaId): ?int
    {
        $gente = $this->quePodem($biz, $fila->members, $canalId);
        if ($fila->dist === 'conhecimento') {
            $tags = DB::table('whatsapp_conversation_tags as ct')->join('whatsapp_tags as t', 't.id', '=', 'ct.tag_id')
                ->where('ct.conversation_id', $conversaId)->where('t.business_id', $biz)->pluck('t.slug')->all();
            $sabem = array_filter($gente, fn (int $u) => array_intersect($tags, (array) ($fila->regras['conhecimento'][$u] ?? [])) !== []);
            $gente = $sabem ?: $gente; // ninguém conhece o assunto: qualquer um da fila atende
        }
        if ($gente === []) {
            return null;
        }
        $abertas = DB::table('conversations')->where('business_id', $biz)->whereIn('assigned_user_id', $gente)
            ->whereIn('status', [Conversation::STATUS_OPEN, Conversation::STATUS_AWAITING_HUMAN])->groupBy('assigned_user_id')
            ->selectRaw('assigned_user_id, COUNT(*) as n')->pluck('n', 'assigned_user_id');
        $limite = (int) ($fila->regras['limite'] ?? 0);
        if ($limite > 0) {
            $gente = array_values(array_filter($gente, fn (int $u) => (int) ($abertas[$u] ?? 0) < $limite));
        }
        // A vez é de quem recebeu há mais tempo (ou nunca), pela própria história.
        $ultima = DB::table('whatsapp_atendimentos')->where('business_id', $biz)->whereIn('responsavel_id', $gente)
            ->groupBy('responsavel_id')->selectRaw('responsavel_id, MAX(id) as ultimo')->pluck('ultimo', 'responsavel_id');
        $peso = fn (int $u) => $fila->dist === 'round_robin' ? [(int) ($ultima[$u] ?? 0), $u] : [(int) ($abertas[$u] ?? 0), (int) ($ultima[$u] ?? 0), $u];
        usort($gente, fn (int $a, int $b) => $peso($a) <=> $peso($b));

        return $gente[0] ?? null;
    }

    /** @param list<int> $membros @return list<int> ativos, com acesso ao canal e presentes */
    public function quePodem(int $biz, array $membros, int $canalId): array
    {
        if ($membros === []) {
            return [];
        }
        $ausentes = DB::table('whatsapp_presencas')->where('business_id', $biz)->where('ausente', true)->pluck('user_id')->map(fn ($u) => (int) $u)->all();

        return \App\User::query()->where('business_id', $biz)->whereNull('deleted_at')->where('status', 'active')->whereIn('id', array_diff($membros, $ausentes))->get()
            ->filter(fn (\App\User $u) => AcessoAoCanal::enxerga($u, $biz, $canalId))->map(fn (\App\User $u) => (int) $u->id)->values()->all();
    }
}
