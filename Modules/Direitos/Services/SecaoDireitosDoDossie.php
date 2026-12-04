<?php

declare(strict_types=1);

namespace Modules\Direitos\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Direitos\Entities\Pedido;
use Modules\LinhaCuidado\Contracts\SecaoDoDossie;

/**
 * Pedidos e prazos do Direitos como seção do Dossiê do paciente (ADR 0485 D2).
 *
 * O dossiê é do LinhaCuidado; o Direitos entrega a seção pelo contrato do dono e se registra em
 * `linhacuidado.dossie_secoes` pelo {@see \Modules\Direitos\Providers\DireitosServiceProvider}.
 * Acesso = o do Direitos ({@see DireitosAcesso}): pacote premium + o do LinhaCuidado + permissão, e o
 * alcance de planos do LinhaCuidado. `business_id` explícito além do escopo do Model (ADR 0093).
 */
final class SecaoDireitosDoDossie implements SecaoDoDossie
{
    /** Quantos pedidos a seção mostra (os mais recentes). */
    public const LIMITE = 20;

    public function __construct(private readonly DireitosAcesso $acesso) {}

    public function chave(): string
    {
        return 'direitos';
    }

    public function liberada(Authenticatable $user, int $businessId): bool
    {
        return $this->acesso->liberado($user, $businessId);
    }

    public function doPaciente(int $pacienteId, Authenticatable $user, int $businessId): array
    {
        $planos = $this->acesso->planos($user)->where('paciente_id', $pacienteId)->pluck('id')
            ->map(static fn ($v) => (int) $v)->values()->all();
        if ($planos === []) {
            return ['planos' => [], 'itens' => []];
        }

        $itens = Pedido::query()->where('business_id', $businessId)->whereIn('plano_id', $planos)
            ->latest('id')->limit(self::LIMITE)->get()
            ->map(static fn (Pedido $p) => self::item($p))->values()->all();

        return ['planos' => $planos, 'itens' => $itens];
    }

    /** @return array<string, mixed> */
    public static function item(Pedido $p): array
    {
        return [
            'id' => (int) $p->id,
            'tipo' => Pedido::rotuloDoTipo((string) $p->tipo),
            'orgao' => $p->orgao,
            'situacao' => (string) $p->situacao,
            'situacao_rotulo' => Pedido::rotuloDaSituacao((string) $p->situacao),
            'pericia_em' => $p->pericia_em?->toDateString(),
            'prazo_recurso_ate' => $p->prazo_recurso_ate?->toDateString(),
            'plano_id' => (int) $p->plano_id,
            'url' => "/meus-direitos/planos/{$p->plano_id}",
        ];
    }
}
