<?php

namespace Modules\Direitos\Services;

use Modules\LinhaCuidado\Entities\Plano;
use Modules\ServicoSocial\Entities\Laudo;

/**
 * Laudo biopsicossocial conjunto do plano, lido do ServicoSocial (dono) pelo Model dele — o Direitos não
 * tem laudo próprio nem copia o conteúdo (US-DIREITOS-003 · ADR 0461 D5). Mostra a situação e o link; o
 * conteúdo e as assinaturas continuam no ServicoSocial, com o sigilo de lá. Sem o módulo, lista vazia.
 */
class LaudosDoDossie
{
    /** @return list<array{id: int, situacao: string, situacao_rotulo: string, concluido_em: string|null, href: string}> */
    public function doPlano(Plano $plano): array
    {
        if (! class_exists(Laudo::class)) {
            return [];
        }

        return Laudo::query()->with('secoes')->where('business_id', $plano->business_id)->where('plano_id', $plano->id)
            ->orderByDesc('id')->get()
            ->map(static function (Laudo $l) {
                $sit = $l->situacao();

                return [
                    'id' => (int) $l->id,
                    'situacao' => $sit,
                    'situacao_rotulo' => Laudo::SITUACOES[$sit] ?? $sit,
                    'concluido_em' => $l->concluido_em?->toDateString(),
                    'href' => '/servico-social/laudos/'.$l->id,
                ];
            })->values()->all();
    }
}
