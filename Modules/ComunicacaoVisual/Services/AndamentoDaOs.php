<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\ComunicacaoVisual\Entities\Os;

/**
 * Link de andamento para o cliente (US-COMVIS-049): em que etapa está, o prazo e as peças. Nunca valor, nome do cliente,
 * endereço, telefone nem quem produz: o link pode ser repassado. Vale até 90 dias depois de entregue; com a função
 * desligada, 404. Tier 0 (ADR 0093): o código do link acha a empresa e tudo depois filtra por ela.
 */
final class AndamentoDaOs
{
    public const DIAS_DEPOIS_DE_ENTREGUE = 90;

    private const PASSOS = ['arte' => 'Arte', 'producao' => 'Impressão', 'finalizando' => 'Acabamento', 'entrega' => 'Pronto', 'instalacao' => 'Instalação', 'concluida' => 'Entregue'];

    public function __construct(private readonly RecursosDaGrafica $recursos) {}

    public function link(int $businessId, int $osId): string
    {
        return DB::transaction(function () use ($businessId, $osId) {
            $os = DB::table('comvis_os')->where('business_id', $businessId)->where('id', $osId)->whereNull('deleted_at')->lockForUpdate()->first(['andamento_token', 'status_etapa'])
                ?? throw (new ModelNotFoundException)->setModel(Os::class, [$osId]);
            if ($os->status_etapa === 'cancelada') {
                throw new \DomainException('A OS foi cancelada.');
            }
            if ($os->andamento_token !== null) {
                return (string) $os->andamento_token;
            }
            $token = Str::random(48);
            DB::table('comvis_os')->where('business_id', $businessId)->where('id', $osId)->update(['andamento_token' => $token, 'updated_at' => now()]);

            return $token;
        });
    }

    /** @return array<string, mixed>|null */
    public function paraCliente(string $token): ?array
    {
        $os = DB::table('comvis_os')->where('andamento_token', $token)->whereNull('deleted_at')->first(['id', 'business_id', 'numero', 'status_etapa', 'data_prazo', 'data_conclusao', 'parada_desde']);
        if ($os === null || $os->status_etapa === 'cancelada' || ! $this->recursos->ligado((int) $os->business_id, 'andamento_link')
            || ($os->data_conclusao !== null && Carbon::parse($os->data_conclusao)->addDays(self::DIAS_DEPOIS_DE_ENTREGUE)->isPast())) {
            return null;
        }
        $biz = (int) $os->business_id;
        $temInstalacao = $os->status_etapa === 'instalacao' || DB::table('cv_instalacoes')->where('business_id', $biz)->where('os_id', $os->id)->whereNull('deleted_at')->where('status', '!=', 'cancelada')->exists();
        $passos = $temInstalacao ? self::PASSOS : array_diff_key(self::PASSOS, ['instalacao' => 1]);
        $saiu = $os->status_etapa === 'concluida' ? [] : app(EntregasDaOs::class)->saldo($biz, (int) $os->id); // entrega em partes: o que já saiu
        $atual = array_search($os->status_etapa, array_keys($passos), true);

        return ['empresa' => (string) DB::table('business')->where('id', $biz)->value('name'), 'numero' => (string) $os->numero,
            'prazo' => $os->data_prazo === null ? null : Carbon::parse($os->data_prazo)->toDateString(),
            'entregue_em' => $os->data_conclusao === null ? null : Carbon::parse($os->data_conclusao)->toDateString(),
            'esperando_cliente' => $os->parada_desde !== null,
            'passos' => array_map(fn (string $nome, int $i) => ['nome' => $nome, 'situacao' => $i < $atual || $os->status_etapa === 'concluida' ? 'feito' : ($i === $atual ? 'agora' : 'depois')], array_values($passos), range(0, count($passos) - 1)),
            'pecas' => DB::table('comvis_os_itens')->where('business_id', $biz)->where('os_id', $os->id)->orderBy('ordem')->get(['id', 'descricao', 'quantidade'])
                ->map(fn ($i) => ['descricao' => (string) $i->descricao, 'quantidade' => (int) $i->quantidade, 'entregue' => max(0, (int) ($saiu[$i->id]['entregue'] ?? 0))])->all()];
    }
}
