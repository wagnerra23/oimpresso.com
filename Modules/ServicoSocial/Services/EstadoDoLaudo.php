<?php

declare(strict_types=1);

namespace Modules\ServicoSocial\Services;

use Modules\ServicoSocial\Entities\Assinatura;
use Modules\ServicoSocial\Entities\Laudo;
use Modules\ServicoSocial\Entities\Secao;

/**
 * Estado de cada seção do laudo conjunto, numa linha só para a equipe (E1-05 · ADR 0478).
 *
 * Seção: `a_fazer` (nada escrito) → `rascunho_ia` (a Jana escreveu, ninguém usou) →
 * `em_revisao` (texto da IA na seção, falta o "Revisei") → `escrevendo` (texto do profissional,
 * falta assinar) → `assinada`. Conclusão: `aguardando_secoes` → `em_assinatura` (n de m) →
 * `concluido`. Só leitura; nada aqui decide pela equipe.
 */
final class EstadoDoLaudo
{
    public const ROTULOS = [
        'a_fazer' => 'A fazer',
        'rascunho_ia' => 'Rascunho da Jana',
        'em_revisao' => 'Revisar texto da Jana',
        'escrevendo' => 'Falta assinar',
        'assinada' => 'Assinada',
    ];

    /**
     * @param  array<int, array{situacao: string}>  $rascunhos  {@see RascunhoDaJana::daTela()}
     * @return array{secoes: list<array{secao_id: int, profissao: string, rotulo: string, estado: string, rotulo_estado: string}>,
     *   assinadas: int, total: int, conclusao: array{estado: string, assinaram: int, total: int}, pronto: bool}
     */
    public function de(Laudo $laudo, array $rascunhos): array
    {
        $laudo->loadMissing('secoes');
        $secoes = $laudo->secoes->sortBy(fn (Secao $s) => array_search($s->profissao, Secao::profissoes(), true))->values();
        $linhas = $secoes->map(function (Secao $s) use ($rascunhos) {
            $r = $rascunhos[(int) $s->id]['situacao'] ?? null;
            $estado = match (true) {
                $s->assinada() => 'assinada',
                $r === 'em_revisao' => 'em_revisao',
                trim((string) $s->texto) !== '' => 'escrevendo',
                $r === 'pendente' => 'rascunho_ia',
                default => 'a_fazer',
            };

            return ['secao_id' => (int) $s->id, 'profissao' => $s->profissao, 'rotulo' => (string) (Secao::config($s->profissao)['rotulo'] ?? $s->profissao),
                'estado' => $estado, 'rotulo_estado' => self::ROTULOS[$estado]];
        })->values()->all();
        $assinaram = Assinatura::query()->where('business_id', $laudo->business_id)->where('alvo', 'conclusao')->where('alvo_id', $laudo->id)
            ->pluck('profissao')->filter()->unique()->count();
        $total = count($linhas);
        $assinadas = count(array_filter($linhas, static fn (array $l) => $l['estado'] === 'assinada'));

        return [
            'secoes' => $linhas,
            'assinadas' => $assinadas,
            'total' => $total,
            'conclusao' => [
                'estado' => match (true) {
                    $laudo->concluido_em !== null => 'concluido',
                    $assinadas < $total || $total === 0 => 'aguardando_secoes',
                    default => 'em_assinatura',
                },
                'assinaram' => $assinaram,
                'total' => $total,
            ],
            'pronto' => $laudo->concluido_em !== null,
        ];
    }
}
