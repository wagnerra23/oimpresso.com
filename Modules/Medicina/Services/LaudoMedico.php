<?php

declare(strict_types=1);

namespace Modules\Medicina\Services;

use Modules\Medicina\Entities\Documento;
use Modules\Medicina\Entities\Escore;

/**
 * Laudo médico da Lei 15.176 (US-MED-004 · ADR 0461 D7/D8): CID, critérios, escores e limitações
 * funcionais, escritos pelo médico. Os escores entram como foto do momento (último de cada
 * instrumento e o WPI/SSS da avaliação assinada, se houver); o laudo não interpreta nada.
 */
class LaudoMedico
{
    public function __construct(private readonly AvaliacaoAcrAssinada $acr) {}

    /** @return list<array{instrumento: string, escore: int, maximo: int|null, aplicado_em: string}> */
    public function fotoDosEscores(int $businessId, int $pacienteId): array
    {
        // business_id explícito além do HasBusinessScope (Tier 0 · ADR 0093).
        $foto = Escore::query()->where('business_id', $businessId)->where('paciente_id', $pacienteId)
            ->orderByDesc('aplicado_em')->orderByDesc('id')->get()->unique('instrumento')
            ->map(fn (Escore $e) => ['instrumento' => strtoupper($e->instrumento), 'escore' => $e->escore, 'maximo' => $e->maximo, 'aplicado_em' => $e->aplicado_em->toDateString()])
            ->values()->all();
        $acr = $this->acr->maisRecente($businessId, $pacienteId);
        if ($acr !== null) {
            $quando = substr($acr['assinado_em'], 0, 10);
            $foto[] = ['instrumento' => 'WPI (ACR 2016)', 'escore' => $acr['wpi'], 'maximo' => 19, 'aplicado_em' => $quando];
            $foto[] = ['instrumento' => 'SSS (ACR 2016)', 'escore' => $acr['sss'], 'maximo' => 12, 'aplicado_em' => $quando];
        }

        return $foto;
    }

    /**
     * Resumo do laudo mais recente do paciente, no formato da seção do laudo conjunto do
     * ServicoSocial (contrato FonteDaSecao, lido pelo Model deste módulo · ADR 0461 D5/D7).
     *
     * @return array{titulo: string, referencia: string, itens: list<array{rotulo: string, valor: string}>}|null
     */
    public function resumoParaSecao(int $businessId, int $pacienteId): ?array
    {
        $l = Documento::query()->where('business_id', $businessId)->where('paciente_id', $pacienteId)->where('tipo', 'laudo')->latest('id')->first();
        if ($l === null) {
            return null;
        }
        $c = $l->conteudo;
        $escores = collect($c['escores'] ?? [])->map(fn ($e) => "{$e['instrumento']} {$e['escore']}".($e['maximo'] ? "/{$e['maximo']}" : ''))->implode(' · ');

        return [
            'titulo' => 'Laudo médico',
            'referencia' => 'Laudo de '.$l->created_at->format('d/m/Y').' (código '.substr($l->codigo_verificacao, 0, 8).')',
            'itens' => array_values(array_filter([
                ['rotulo' => 'CID-10', 'valor' => trim(($c['cid_principal'] ?? '').' '.implode(' ', $c['cids_secundarios'] ?? []))],
                ['rotulo' => 'Critérios', 'valor' => (string) ($c['criterios'] ?? '')],
                $escores !== '' ? ['rotulo' => 'Escores calculados', 'valor' => $escores] : null,
                ['rotulo' => 'Limitações funcionais', 'valor' => (string) ($c['limitacoes'] ?? '')],
            ])),
        ];
    }
}
