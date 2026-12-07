<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use Illuminate\Support\Facades\DB;
use Modules\Associacoes\Entities\Associacao;

/**
 * "Plano da associação" no computador da associação (US-ASSOC-046 · canvas AssocPlano · UC-AAPLANO).
 *
 * Diz o plano atual, quantos associados ativos e o que o Premium inclui. A oferta é só para a
 * associação, nesta tela; no app do associado nada disso aparece como compra (no plano Associação,
 * aulas em grupo simplesmente não existem para ele). Sem preço aqui: quem cobra é a plataforma
 * ({@see CobrancaVivaFibro}), e mudar de plano é falar com ela — a tela não tem botão de compra.
 */
final class PlanoDaAssociacao
{
    /** O que o Premium inclui (ADR 0483/0486; "Entender a dor" fica fora pela ADR 0487 item 7). */
    public const PREMIUM_INCLUI = [
        ['titulo' => 'Aulas ao vivo em grupo', 'detalhe' => 'Até 6 associados por aula, com fisioterapeuta. A câmera de cada um é vista só pela fisioterapeuta.'],
        ['titulo' => 'Avaliação antes da primeira aula', 'detalhe' => 'Cada associado passa por uma avaliação individual antes de entrar na turma.'],
        ['titulo' => 'Agenda das aulas', 'detalhe' => 'Vagas e inscritos por aula, sempre em número, sem nome.'],
        ['titulo' => 'Dossiê da associação', 'detalhe' => 'Liderança, oportunidades e pesquisa.'],
    ];

    /** O que vale nos dois planos, para a associação conferir. */
    public const TODOS_INCLUEM = [
        'Associadas, mensalidades e assembleias',
        'Pesquisa com os associados, só somada',
        'Exames com desconto dos parceiros que vocês cadastram',
        'Carteirinha com QR',
    ];

    /** @return array{plano: string, premium: bool, rotulo: string, associados_ativos: int, premium_inclui: list<array{titulo: string, detalhe: string}>, todos_incluem: list<string>, como_mudar: string} */
    public function estado(Associacao $a): array
    {
        $premium = $a->getAttribute('plano') === 'premium';
        $ativos = (int) DB::table('assoc_associadas')->where('business_id', (int) $a->business_id)
            ->where('associacao_id', (int) $a->id)->where('situacao', 'ativa')->count();

        return [
            'plano' => $premium ? 'premium' : 'associacao',
            'premium' => $premium,
            'rotulo' => $premium ? 'Associação Premium' : 'Associação',
            'associados_ativos' => $ativos,
            'premium_inclui' => self::PREMIUM_INCLUI,
            'todos_incluem' => self::TODOS_INCLUEM,
            'como_mudar' => $premium
                ? 'Para voltar ao plano Associação, fale com a plataforma.'
                : 'Para mudar para o Premium, fale com a plataforma. Nada disso aparece como oferta para os associados.',
        ];
    }
}
