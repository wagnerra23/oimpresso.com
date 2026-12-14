<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\ConferenciaDoLaudo;

/**
 * Conferência dos 7 itens do laudo (US-ASSOC-013 · Manual nº 1, "Como conseguir um laudo médico que
 * funcione"). A pessoa da associação marca o que o laudo cumpre; o laudo em si mora no núcleo do paciente
 * (ADR 0463 D3) e só abre com autorização do titular. Aqui fica só o resultado: "6 de 7" e, quando falta
 * item, a recusa com o motivo que a associada vê na área dela.
 *
 * Cada conferência é uma linha nova; vale a mais recente. Empresa explícita em toda leitura (ADR 0093).
 */
final class ConferenciaDoLaudoDaAssociada
{
    public const ITENS = [
        'cid' => 'Diagnóstico com o CID e o nome da doença por extenso',
        'inicio' => 'Desde quando, com o documento que prova',
        'longo_prazo' => 'Diz que é de longo prazo',
        'tratamento' => 'Tratamentos já feitos e o resultado',
        'limitacoes' => 'Limitações com números (tempo sentada, em pé, andando, peso)',
        'efeitos' => 'Efeitos dos remédios',
        'assinatura' => 'Assinatura com CRM e data recente',
    ];

    /** @param array<string, mixed> $itens chave => cumpre */
    public function conferir(Associada $associada, array $itens, ?int $autor): ConferenciaDoLaudo
    {
        $marcados = [];
        foreach (array_keys(self::ITENS) as $chave) {
            $marcados[$chave] = (bool) ($itens[$chave] ?? false);
        }
        $faltam = array_keys(array_filter($marcados, static fn (bool $ok) => ! $ok));
        $c = new ConferenciaDoLaudo;
        $c->forceFill([
            'business_id' => (int) $associada->business_id,
            'associada_id' => (int) $associada->id,
            'itens' => $marcados,
            'conferidos' => count($marcados) - count($faltam),
            'motivo' => $faltam === [] ? null : 'Falta no laudo: '.implode('; ', array_map(static fn ($k) => self::ITENS[$k], $faltam)).'.',
            'user_id' => $autor,
            'conferido_em' => now(),
        ])->save();

        return $c;
    }

    /**
     * Situação para a ficha e para a área da associada: só o resumo, nunca conteúdo do laudo.
     *
     * @return array{conferidos: int, total: int, situacao: string, motivo: string|null, itens: array<string, bool>, em: string}|null
     */
    public function situacao(int $biz, int $associadaId): ?array
    {
        /** @var ?ConferenciaDoLaudo $c */
        $c = ConferenciaDoLaudo::withoutGlobalScopes() // SUPERADMIN: empresa explícita (também serve à área pública).
            ->where('business_id', $biz)->where('associada_id', $associadaId)
            ->orderByDesc('conferido_em')->orderByDesc('id')->first();
        if ($c === null) {
            return null;
        }
        $total = count(self::ITENS);

        return [
            'conferidos' => (int) $c->conferidos,
            'total' => $total,
            'situacao' => (int) $c->conferidos === $total ? 'aceito' : 'recusado',
            'motivo' => $c->motivo,
            'itens' => (array) $c->itens,
            'em' => $c->conferido_em->toDateString(),
        ];
    }
}
