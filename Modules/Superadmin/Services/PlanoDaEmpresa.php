<?php

declare(strict_types=1);

namespace Modules\Superadmin\Services;

use App\Contracts\Acesso\PlanoDaEmpresa as Contrato;
use App\Services\Acesso\RegrasDaEmpresa;
use App\Utils\ModuleUtil;
use Illuminate\Support\Facades\Cache;
use Modules\Superadmin\Entities\Subscription;

/** O plano da empresa: até quando vale, quanto dos limites já usou e o que avisar. Só lê. */
final class PlanoDaEmpresa implements Contrato
{
    private const AVISAR_DIAS = 7;

    private const AVISAR_USO = 90;

    /** @var array<int, bool> */
    private array $vencidas = [];

    public function __construct(private readonly ModuleUtil $modulos, private readonly RegrasDaEmpresa $regras) {}

    /**
     * Limites do plano vigente e o que já foi usado; teto 0 é sem limite.
     *
     * @return array<int, array{rotulo: string, usado: int, teto: int, pct: int}>
     */
    public function limites(int $businessId): array
    {
        $plano = $this->vigente($businessId);
        if ($plano === null) {
            return [];
        }
        $uso = $this->modulos->getResourceCount($businessId, $plano);
        $d = (array) $plano->package_details;

        return array_map(function (array $l) use ($uso, $d): array {
            $usado = (int) ($uso[$l[1]] ?? 0);
            $teto = (int) ($d[$l[2]] ?? 0);

            return ['rotulo' => $l[0], 'usado' => $usado, 'teto' => $teto, 'pct' => $teto > 0 ? (int) floor(100 * $usado / $teto) : 0];
        }, [['Usuários', 'users_created', 'user_count'], ['Lojas', 'locations_created', 'location_count'],
            ['Produtos', 'products_created', 'product_count'], ['Vendas no período', 'invoices_created', 'invoice_count']]);
    }

    /**
     * Aviso para quem administra: teste ou plano acabando, vencido, ou limite quase no fim.
     *
     * @return array{tom: string, titulo: string, detalhe: string}|null
     */
    public function aviso(int $businessId): ?array
    {
        return Cache::remember('acesso.plano.aviso.'.$businessId, 600, fn () => $this->calcularAviso($businessId) ?? false) ?: null;
    }

    /** @return array{tom: string, titulo: string, detalhe: string}|null */
    private function calcularAviso(int $businessId): ?array
    {
        if (! class_exists(Subscription::class) || ! $this->modulos->isSuperadminInstalled()) {
            return null;
        }
        $plano = $this->vigente($businessId);
        if ($plano === null) {
            return $this->jaTeve($businessId) ? ['tom' => 'vencido', 'titulo' => 'Plano vencido', 'detalhe' => 'Renove para continuar'] : null;
        }
        $hoje = now()->startOfDay();
        $renovado = Subscription::query()->where('business_id', $businessId)->approved()->whereDate('start_date', '>=', $plano->end_date->toDateString())->exists();
        $dias = (int) $hoje->diffInDays($plano->end_date->copy()->startOfDay());
        if (! $renovado && $plano->status === 'cancelled') {
            return ['tom' => 'atencao', 'titulo' => 'Assinatura cancelada', 'detalhe' => 'Vale até '.$plano->end_date->format('d/m/Y')];
        }
        if (! $renovado && $dias <= self::AVISAR_DIAS) {
            return ['tom' => 'atencao', 'titulo' => $this->emTeste($plano) ? 'Seu teste está acabando' : 'Seu plano está acabando',
                'detalhe' => match ($dias) { 0 => 'Termina hoje', 1 => 'Termina amanhã', default => "Termina em {$dias} dias" }];
        }
        foreach ($this->limites($businessId) as $l) {
            if ($l['teto'] > 0 && $l['pct'] >= self::AVISAR_USO) {
                return ['tom' => $l['usado'] >= $l['teto'] ? 'vencido' : 'atencao', 'titulo' => $l['usado'] >= $l['teto'] ? 'Limite do plano atingido' : 'Limite do plano perto do fim',
                    'detalhe' => "{$l['rotulo']}: {$l['usado']} de {$l['teto']}"];
            }
        }

        return null;
    }

    /** Plano vencido, com a regra ligada pela plataforma: a empresa lê tudo e não grava. */
    public function somenteLeitura(int $businessId): bool
    {
        return $this->vencidas[$businessId] ??= $this->regras->vale('somente_leitura_vencido', $businessId)
            && $this->modulos->isSuperadminInstalled() && $this->vigente($businessId) === null && $this->jaTeve($businessId);
    }

    /** A licença do pacote pago vale desde já: sem valor pago é teste. */
    private function emTeste(Subscription $s): bool
    {
        return (float) $s->getAttribute('package_price') <= 0 || $s->getAttribute('paid_via') === null;
    }

    public function temPlano(int $businessId): bool
    {
        return $this->vigente($businessId) !== null;
    }

    private function vigente(int $businessId): ?Subscription
    {
        return LicencaDaEmpresa::vigente($businessId);
    }

    private function jaTeve(int $businessId): bool
    {
        return Subscription::query()->where('business_id', $businessId)->whereIn('status', ['approved', 'expired', 'cancelled'])
            ->whereDate('end_date', '<', now()->toDateString())->exists();
    }
}
