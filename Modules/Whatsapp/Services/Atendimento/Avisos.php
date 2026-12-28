<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Atendimento;

use Illuminate\Support\Facades\DB;
use Modules\Whatsapp\Services\Centrifugo\CanalDeTempoReal;
use Modules\Whatsapp\Services\Centrifugo\CentrifugoPublisher;

/**
 * Aviso para uma pessoa da equipe, na própria caixa de atendimento: fica gravado até ela ler. Nunca
 * vai a cliente. O aviso em tempo real é só o empurrão; quem perdeu a conexão lê do banco.
 */
final class Avisos
{
    public const ATRIBUIDA = 'atribuida';

    public const CITADO = 'citado';

    public const PRAZO_PERTO = 'prazo_perto';

    public const PRAZO_ESTOURADO = 'prazo_estourado';

    public const LEMBRETE = 'lembrete';

    public const NOTA_BAIXA = 'nota_baixa';

    public const APROVAR = 'aprovar';

    public const REVER_ARTIGO = 'rever_artigo';

    public const SEM_QUEM_ATENDA = 'sem_quem_atenda';

    public function __construct(private readonly CentrifugoPublisher $tempoReal) {}

    /** @param iterable<int|null> $pessoas */
    public function avisar(int $biz, iterable $pessoas, string $tipo, string $texto, ?int $conversaId = null): void
    {
        $ids = collect($pessoas)->filter()->map(fn ($p) => (int) $p)->unique()->values();
        if ($ids->isEmpty()) {
            return;
        }
        // Só gente ativa desta empresa: id vindo de ajuste antigo não vaza aviso para outra (Tier 0).
        $ids = DB::table('users')->where('business_id', $biz)->whereNull('deleted_at')->whereIn('id', $ids->all())->pluck('id');
        $agora = now();
        DB::table('whatsapp_avisos')->insert($ids->map(fn ($id) => [
            'business_id' => $biz, 'user_id' => (int) $id, 'tipo' => $tipo, 'conversation_id' => $conversaId,
            'texto' => mb_substr($texto, 0, 240), 'created_at' => $agora, 'updated_at' => $agora,
        ])->all());
        foreach ($ids as $id) {
            $this->tempoReal->publish(CanalDeTempoReal::daPessoa($biz, (int) $id), ['type' => 'aviso', 'conversation_id' => $conversaId]);
        }
    }

    /** `@nome` na nota interna chama o colega. Só gente ativa da empresa que enxerga o canal; o próprio autor não. */
    public function citar(\Modules\Whatsapp\Entities\Conversation $c, string $texto, int $autor): void
    {
        preg_match_all('/@([\p{L}\d_.]{2,40})/u', $texto, $m);
        $nomes = array_unique(array_map(fn (string $n) => mb_strtolower(rtrim($n, '.')), $m[1]));
        if ($nomes === []) {
            return;
        }
        $biz = (int) $c->business_id;
        $gente = \App\User::query()->where('business_id', $biz)->whereNull('deleted_at')->where('status', 'active')->where('id', '<>', $autor)->get()
            ->filter(fn (\App\User $u) => (in_array(mb_strtolower((string) $u->first_name), $nomes, true) || in_array(mb_strtolower((string) $u->username), $nomes, true)) && AcessoAoCanal::enxerga($u, $biz, (int) $c->channel_id));
        $this->avisar($biz, $gente->pluck('id'), self::CITADO, 'Chamaram você em '.($c->contact_name ?: 'uma conversa').': '.$texto, (int) $c->id);
    }

    /** @return list<array<string, mixed>> */
    public function naoLidos(int $biz, int $userId): array
    {
        return DB::table('whatsapp_avisos')->where('business_id', $biz)->where('user_id', $userId)->whereNull('lido_em')
            ->orderByDesc('id')->limit(30)->get(['id', 'tipo', 'conversation_id', 'texto', 'created_at'])
            ->map(fn (object $a) => (array) $a)->all();
    }

    /** `$avisoId` nulo = todos. */
    public function ler(int $biz, int $userId, ?int $avisoId = null, ?int $conversaId = null): void
    {
        DB::table('whatsapp_avisos')->where('business_id', $biz)->where('user_id', $userId)->whereNull('lido_em')
            ->when($avisoId !== null, fn ($q) => $q->where('id', $avisoId))
            ->when($conversaId !== null, fn ($q) => $q->where('conversation_id', $conversaId))
            ->update(['lido_em' => now()]);
    }
}
