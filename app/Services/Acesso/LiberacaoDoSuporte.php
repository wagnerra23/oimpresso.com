<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\SupportAccessLog;
use App\User;
use Carbon\CarbonImmutable;

/**
 * O lado do cliente no Modo Suporte: ver quando a equipe do sistema entrou e, se quiser, só deixar
 * entrar depois do próprio sim. Nasce desligado: sem a regra, o suporte entra como sempre.
 */
final class LiberacaoDoSuporte
{
    public const PRAZOS_HORAS = [1, 4, 24, 72];

    /** O que o cliente vê. Negação e leitura de lista não entram: só o que aconteceu na conta dele. */
    private const ACOES = [
        'entrou' => 'Abriu o resumo da empresa',
        'acessou_como' => 'Entrou na conta',
        'trocou_senha' => 'Trocou uma senha',
        'alterou_usuario' => 'Alterou um usuário',
        'alterou_empresa' => 'Alterou a empresa',
        'alterou_assinatura' => 'Alterou a assinatura',
    ];

    public function __construct(private readonly RegrasDaEmpresa $regras) {}

    /** A empresa pediu para autorizar cada entrada e não há autorização valendo agora. */
    public function fechada(int $businessId): bool
    {
        $r = $this->regras->de($businessId);

        return (bool) $r['suporte_pede_sim']
            && ($r['suporte_liberado_ate'] === null || CarbonImmutable::parse((string) $r['suporte_liberado_ate'])->isPast());
    }

    /** Zero horas encerra a autorização na hora, inclusive para quem já está dentro. */
    public function liberar(int $businessId, int $horas): ?string
    {
        $ate = $horas > 0 ? now()->addHours($horas)->toIso8601String() : null;
        $this->regras->salvar($businessId, ['suporte_liberado_ate' => $ate]);

        return $ate;
    }

    /** Conta aberta pelo suporte que passou do prazo ou perdeu a autorização; null enquanto pode seguir. */
    public function motivoParaSair(User $pessoa, ?int $abertaEm): ?string
    {
        $prazo = (int) config('acesso.suporte_prazo_minutos', 0);
        if ($prazo > 0 && $abertaEm !== null && $abertaEm + $prazo * 60 < now()->getTimestamp()) {
            return 'O tempo do acesso de suporte acabou. Entre de novo se ainda precisar.';
        }

        return $this->fechada((int) $pessoa->business_id) ? 'O cliente encerrou a autorização do suporte.' : null;
    }

    /** @return array<int, array{id: int, quando: ?string, quem: string, o_que: string, como: ?string, motivo: ?string}> */
    public function entradas(int $businessId, int $limite = 100): array
    {
        return SupportAccessLog::query()->from('support_access_logs as l')
            ->leftJoin('users as a', 'a.id', '=', 'l.support_user_id')->leftJoin('users as u', 'u.id', '=', 'l.target_user_id')
            ->where('l.business_id', $businessId)->whereIn('l.action', array_keys(self::ACOES))
            ->orderByDesc('l.id')->limit($limite)
            ->get(['l.id', 'l.action', 'l.motivo', 'l.created_at', 'a.first_name as agente', 'u.first_name as alvo', 'u.username as alvo_usuario'])
            ->map(fn (SupportAccessLog $l) => [
                'id' => (int) $l->getAttribute('id'),
                'quando' => $l->created_at?->toIso8601String(),
                'quem' => trim((string) $l->getAttribute('agente')) ?: 'Equipe de suporte',
                'o_que' => self::ACOES[(string) $l->getAttribute('action')],
                'como' => $l->getAttribute('alvo') ?? $l->getAttribute('alvo_usuario'),
                'motivo' => $l->getAttribute('motivo'),
            ])->all();
    }
}
