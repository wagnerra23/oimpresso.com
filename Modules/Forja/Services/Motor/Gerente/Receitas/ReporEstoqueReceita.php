<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente\Receitas;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Entities\Motor\Trabalho;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;
use Modules\Forja\Services\Motor\Fontes\EstoqueMinimoFonte;
use Modules\Forja\Services\Motor\Gerente\Passos;

/**
 * Cartão "Repor estoque" aprovado vira trabalho de vários passos: a aprovação é o começo, não o
 * fim. O gerente acompanha o rascunho de compra, lembra o dono de mandar o pedido e mede o
 * estoque voltar ao mínimo.
 *
 * Passos:
 * 1. aprovado (dono) — já nasce feito: o dono aprovou o cartão.
 * 2. rascunho (gerente) — espera o executor criar o rascunho em Compras (a rodada de 15 min).
 *    Dispensado (nada mais abaixo do mínimo) encerra; sem módulo de compras para o trabalho.
 * 3. conferir (dono) — conferir o rascunho e mandar o pedido ao fornecedor. É fora do motor:
 *    o dono marca "Feito" na tela. Se o estoque já voltou todo, o passo fecha sozinho.
 * 4. estoque (gerente) — {@see EstoqueMinimoFonte::medir}: termina quando todos os itens voltam
 *    ao mínimo ou passa `gerente_acompanhar_dias` da aprovação.
 */
final class ReporEstoqueReceita implements ReceitaDeTrabalho
{
    public const TIPO = 'repor_estoque';

    public function __construct(private readonly EstoqueMinimoFonte $estoque) {}

    public function tipo(): string
    {
        return self::TIPO;
    }

    /** @return list<array<string, mixed>> */
    public static function passosIniciais(Tarefa $cartao, CarbonImmutable $quando): array
    {
        $passos = [
            Passos::novo('aprovado', 'Aprovar o cartão de reposição', Passos::DONO),
            Passos::novo('rascunho', 'Criar o rascunho de compra', Passos::GERENTE),
            Passos::novo('conferir', 'Conferir o rascunho em Compras e mandar o pedido ao fornecedor', Passos::DONO),
            Passos::novo('estoque', 'Acompanhar o estoque voltar ao mínimo', Passos::GERENTE),
        ];

        return Passos::feito($passos, 0, 'Você aprovou o cartão.', [(int) $cartao->id], $quando);
    }

    public function avancar(Trabalho $trabalho, array $passos, CarbonImmutable $hoje): array
    {
        $i = Passos::atual($passos);
        if ($i === null) {
            return $passos;
        }
        $cartao = Tarefa::query()->where('business_id', (int) $trabalho->business_id)->whereKey((int) $trabalho->origem_id)->first();
        if ($cartao === null) {
            return Passos::parado($passos, $i, 'O cartão de reposição não existe mais.');
        }

        return match ($passos[$i]['chave'] ?? '') {
            'rascunho' => $this->rascunho($passos, $i, $cartao),
            'conferir' => $this->conferir($trabalho, $passos, $i, $cartao, $hoje),
            'estoque'  => $this->medir($trabalho, $passos, $i, $cartao, $hoje),
            default    => $passos,
        };
    }

    /**
     * @param  list<array<string, mixed>>  $passos
     * @return list<array<string, mixed>>
     */
    private function rascunho(array $passos, int $i, Tarefa $cartao): array
    {
        if ($cartao->getAttribute('executada_em') === null) {
            return Passos::aFazer($passos, $i, 'sai na próxima rodada, a cada 15 minutos');
        }
        $exec = ExecutorDeAcoes::json($cartao->getAttribute('execucao'));

        return match ((string) ($exec['status'] ?? '')) {
            'rascunho_criado' => Passos::feito($passos, $i, 'Rascunho criado em Compras.'),
            'dispensada'      => Passos::encerrar($passos, $i, 'Nada a repor: '.mb_strtolower((string) ($exec['motivo'] ?? 'os itens já voltaram ao mínimo.'))),
            default           => Passos::parado($passos, $i, 'O rascunho não foi criado: '.(string) ($exec['motivo'] ?? 'falha ao criar.')),
        };
    }

    /**
     * @param  list<array<string, mixed>>  $passos
     * @return list<array<string, mixed>>
     */
    private function conferir(Trabalho $trabalho, array $passos, int $i, Tarefa $cartao, CarbonImmutable $hoje): array
    {
        $m = $this->estoque->medir((int) $trabalho->business_id, $cartao, $hoje);
        if ($m !== null && (float) ($m['dados']['parcela'] ?? 0) >= 1.0) {
            return Passos::feito($passos, $i, 'O estoque voltou: o pedido chegou.');
        }

        return $passos;
    }

    /**
     * @param  list<array<string, mixed>>  $passos
     * @return list<array<string, mixed>>
     */
    private function medir(Trabalho $trabalho, array $passos, int $i, Tarefa $cartao, CarbonImmutable $hoje): array
    {
        $m = $this->estoque->medir((int) $trabalho->business_id, $cartao, $hoje);
        if ($m === null) {
            return Passos::feito($passos, $i, 'Nada a medir.');
        }
        $n = (int) ($m['dados']['listados'] ?? 0);
        $voltaram = count((array) ($m['dados']['voltaram'] ?? []));
        if ($voltaram >= $n) {
            return Passos::feito($passos, $i, $n === 1 ? 'O item voltou ao mínimo.' : 'Os '.$n.' itens voltaram ao mínimo.');
        }
        $prazo = max(1, (int) config('projectmgmt.motor.gerente_acompanhar_dias', 14));
        $desde = $cartao->decidida_em !== null ? CarbonImmutable::parse((string) $cartao->decidida_em) : CarbonImmutable::parse((string) $trabalho->created_at);
        if ($hoje->startOfDay()->greaterThanOrEqualTo($desde->startOfDay()->addDays($prazo))) {
            return Passos::feito($passos, $i, $voltaram.' de '.$n.' itens voltaram ao mínimo em '.$prazo.' dias.');
        }

        return Passos::aFazer($passos, $i, $voltaram.' de '.$n.' '.($n === 1 ? 'item já voltou' : 'itens já voltaram'));
    }
}
