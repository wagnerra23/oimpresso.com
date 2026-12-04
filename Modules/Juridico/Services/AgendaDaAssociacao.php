<?php

declare(strict_types=1);

namespace Modules\Juridico\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Juridico\Entities\Autorizacao;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\Prazo;

/**
 * Prazos e perícias do Jurídico na agenda da associação (US-JURIDICO-012) — o calendário da empresa (`/calendar`),
 * pelo gancho `calendarEvents` do DataController.
 *
 * Só a data e um título genérico ("Jurídico: perícia", "Jurídico: prazo"): nada do associado, do advogado, da
 * descrição do prazo ou do caso. Só casos da associação com a autorização do associado ativa e prazo não cumprido.
 * O link para a caixa de casos aparece só para quem é advogado — o caso continua abrindo só para o escolhido.
 */
class AgendaDaAssociacao
{
    public const TIPO = 'juridico_prazos';

    public const COR = '#7C3AED';

    public function __construct(private readonly JuridicoAcesso $acesso) {}

    /** @return array<string, array{label: string, color: string}> */
    public function tipos(): array
    {
        return [self::TIPO => ['label' => 'Jurídico: perícias e prazos', 'color' => self::COR]];
    }

    /**
     * @param  array{business_id?: mixed, start_date?: mixed, end_date?: mixed, events?: mixed}  $dados
     * @return list<array<string, mixed>>
     */
    public function eventos(array $dados, ?Authenticatable $user): array
    {
        $biz = (int) ($dados['business_id'] ?? 0);
        if ($biz <= 0 || ! in_array(self::TIPO, (array) ($dados['events'] ?? []), true)
            || ! $this->acesso->pacoteAtivo($biz) || $this->acesso->escritorioAtivo($biz)) {
            return [];
        }
        $inicio = substr((string) ($dados['start_date'] ?? ''), 0, 10);
        $fim = substr((string) ($dados['end_date'] ?? ''), 0, 10);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $inicio) !== 1 || preg_match('/^\d{4}-\d{2}-\d{2}$/', $fim) !== 1) {
            return [];
        }
        $prazos = Prazo::query()
            ->where('business_id', $biz)
            ->whereNull('cumprido_em')
            ->whereBetween('vence_em', [$inicio, $fim])
            ->whereIn('caso_id', Caso::query()->where('business_id', $biz)->where('origem', Caso::ORIGEM_ASSOCIACAO)
                ->whereIn('autorizacao_id', Autorizacao::query()->ativas()->where('business_id', $biz)->select('id'))
                ->select('id'))
            ->orderBy('vence_em')
            ->get(['id', 'vence_em', 'aviso_associado']);
        $url = $user !== null && $this->acesso->ehAdvogado($user) ? '/juridico' : null;

        return $prazos->map(fn (Prazo $p) => array_filter([
            'title' => 'Jurídico: '.mb_strtolower($p->aviso_associado !== null ? (string) config("juridico.avisos_associado.{$p->aviso_associado}", 'prazo') : 'prazo'),
            'start' => $p->vence_em->toDateString(),
            'allDay' => true,
            'url' => $url,
            'backgroundColor' => self::COR,
            'borderColor' => self::COR,
            'event_type' => self::TIPO,
        ], static fn ($v) => $v !== null))->values()->all();
    }
}
