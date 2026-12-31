<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente\TrabalhoLongo;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Entities\Motor\Trabalho;
use Modules\Forja\Jobs\Motor\TrabalhoLongoJob;
use Modules\Forja\Services\Motor\Gerente\Passos;
use Modules\Forja\Services\Motor\Gerente\Receitas\ReceitaDeTrabalho;

/**
 * O trabalho longo como receita das tarefas do gerente (US-FORJA-017).
 *
 * Esta receita não faz o trabalho pesado: passo do gerente → põe o job na fila
 * ({@see TrabalhoLongoJob}, fila `trabalho_longo_fila`) e quem faz é o {@see TrabalhadorLongo}.
 * A rodada do gerente (de 15 em 15 minutos) passa aqui e:
 * - repõe na fila o trabalho que ficou "trabalhando" sem ninguém nele (job que morreu);
 * - para no limite de tempo o trabalho que passou de `trabalho_longo_max_minutos`;
 * - anda o passo "decidir" quando nenhum cartão do trabalho está mais esperando o dono.
 * Passo parado (limite, cancelado) fica como está: o dono vê o motivo e pede de novo se quiser.
 */
final class TrabalhoLongoReceita implements ReceitaDeTrabalho
{
    public const TIPO = 'trabalho_longo';

    public function tipo(): string
    {
        return self::TIPO;
    }

    public function avancar(Trabalho $trabalho, array $passos, CarbonImmutable $hoje): array
    {
        $i = Passos::atual($passos);
        if ($i === null || ($passos[$i]['estado'] ?? null) === Passos::PARADO || TrabalhosLongos::cancelado($trabalho)) {
            return $passos;
        }
        if (($passos[$i]['quem'] ?? null) === Passos::DONO) {
            return $this->decidir($trabalho, $passos, $i, $hoje);
        }

        $agora = CarbonImmutable::now();
        if (TrabalhadorLongo::passouDoTempo($trabalho, $agora)) {
            return TrabalhadorLongo::pararNoLimite($trabalho, $passos, $i, 'Passei do tempo máximo de '.TrabalhadorLongo::maxMinutos().' minutos por trabalho. O que consegui até aqui está no resultado.');
        }
        $dados = (array) ($trabalho->dados ?? []);
        $naFila = $dados['na_fila_em'] ?? null;
        if (is_string($naFila) && CarbonImmutable::parse($naFila)->addMinutes(TrabalhadorLongo::maxMinutos())->greaterThan($agora)) {
            return $passos; // já está na fila
        }

        $dados['na_fila_em'] = $agora->toIso8601String();
        $trabalho->dados = $dados;
        $trabalho->save();
        TrabalhoLongoJob::dispatch((int) $trabalho->business_id, (int) $trabalho->id)
            ->onQueue((string) config('projectmgmt.motor.trabalho_longo_fila', 'forja-motor'));

        // Com fila síncrona o job já rodou: devolve os passos que ele gravou (não grava por cima).
        $trabalho->refresh();

        return (array) $trabalho->passos;
    }

    /**
     * @param  list<array<string, mixed>>  $passos
     * @return list<array<string, mixed>>
     */
    private function decidir(Trabalho $trabalho, array $passos, int $i, CarbonImmutable $hoje): array
    {
        $ids = array_map('intval', (array) ($passos[$i]['cartoes'] ?? []));
        $cartoes = Tarefa::query()->where('business_id', (int) $trabalho->business_id)->whereIn('id', $ids === [] ? [0] : $ids)->get(['id', 'status']);
        $conta = [Tarefa::PROPOSTA => 0, Tarefa::APROVADA => 0, Tarefa::RECUSADA => 0, Tarefa::PARQUEADA => 0, 'outros' => 0];
        foreach ($cartoes as $c) {
            $conta[isset($conta[$c->status]) ? (string) $c->status : 'outros']++;
        }
        if ($conta[Tarefa::PROPOSTA] > 0) {
            return Passos::aFazer($passos, $i, 'faltam '.$conta[Tarefa::PROPOSTA].' de '.count($ids));
        }
        $frase = (string) ((((array) ($trabalho->dados ?? []))['relatorio'] ?? [])['frase'] ?? '');
        $resultado = sprintf(
            'Cartões: %s, %s, %s.',
            Formato::plural($conta[Tarefa::APROVADA], 'aprovado', 'aprovados'),
            Formato::plural($conta[Tarefa::RECUSADA], 'recusado', 'recusados'),
            Formato::plural($conta[Tarefa::PARQUEADA], 'deixado para depois', 'deixados para depois'),
        );

        return Passos::feito($passos, $i, trim($frase.' '.$resultado));
    }
}
