<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Centrifugo;

use App\User;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Entities\ChannelUserAccess;

/**
 * A conexão de tempo real que o layout abre em toda tela (UC-SHELL-32 a UC-SHELL-34).
 *
 * O navegador só recebe os canais que o token lista. Aqui eles são os mesmos da Caixa (um por canal
 * de atendimento liberado para a pessoa, US-WA-069) mais o canal da própria pessoa, que existe mesmo
 * para quem não atende: é por ele que o sino fica sabendo de uma notificação nova.
 */
final class TempoRealDoLayout
{
    public const SINO = 'sino';

    public function __construct(
        private readonly CentrifugoTokenIssuer $tokens,
        private readonly CentrifugoPublisher $publicador,
    ) {}

    /**
     * Um canal de tempo real por canal de atendimento que a pessoa enxerga nesta empresa.
     *
     * @return list<string>
     */
    public function liberados(int $businessId, int $userId, bool $veTodos): array
    {
        $canais = Channel::query()->where('business_id', $businessId)->orderBy('id');
        if (! $veTodos) {
            $canais->whereIn('id', ChannelUserAccess::query()
                ->where('business_id', $businessId)
                ->where('user_id', $userId)
                ->whereNull('revoked_at')
                ->select('channel_id'));
        }

        return $canais->pluck('id')->map(fn ($id) => CanalDeTempoReal::nome($businessId, (int) $id))->values()->all();
    }

    /** @return list<string> */
    public function canais(User $pessoa, int $businessId): array
    {
        $veTodos = (bool) $pessoa->can('whatsapp.view-all-phones');
        $canais = $this->liberados($businessId, (int) $pessoa->id, $veTodos);
        $canais[] = CanalDeTempoReal::daPessoa($businessId, (int) $pessoa->id);
        // Quem avisa o sino usa a empresa do cadastro da pessoa; a sessão pode estar em outra (suporte).
        if ((int) $pessoa->business_id > 0) {
            $canais[] = CanalDeTempoReal::daPessoa((int) $pessoa->business_id, (int) $pessoa->id);
        }

        return array_values(array_unique($canais));
    }

    /** @return array{wsUrl: string, token: string}|null nulo sem pessoa, sem empresa ou com o tempo real desligado */
    public function paraATela(?User $pessoa, int $businessId): ?array
    {
        $wsUrl = (string) config('whatsapp.centrifugo.ws_url', '');
        if ($pessoa === null || $businessId <= 0 || $wsUrl === '' || ! $this->publicador->isEnabled()) {
            return null;
        }
        $token = $this->tokens->issue(
            (int) $pessoa->id,
            $this->canais($pessoa, $businessId),
            (int) config('whatsapp.centrifugo.token_ttl_seconds', 3600),
        );

        return $token === null ? null : ['wsUrl' => $wsUrl, 'token' => $token];
    }

    /** Diz ao sino da pessoa que há notificação nova. Não leva o texto: a tela busca o dela. */
    public function avisarSino(int $businessId, int $userId): void
    {
        if ($businessId <= 0 || $userId <= 0) {
            return;
        }
        try {
            $this->publicador->publish(CanalDeTempoReal::daPessoa($businessId, $userId), ['type' => self::SINO]);
        } catch (\Throwable $e) {
            // Sem tempo real o sino confere sozinho de minuto em minuto.
        }
    }
}
