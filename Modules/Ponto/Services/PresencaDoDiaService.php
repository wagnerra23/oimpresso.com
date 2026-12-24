<?php

namespace Modules\Ponto\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Modules\Ponto\Entities\Marcacao;

/**
 * Presença do dia de um usuário, SÓ LEITURA, para outro módulo consultar o ponto.
 *
 * Quem consome: o apontamento da Produção (Modules/Producao, thread 04 + E04 do playbook
 * PCP). Pela D-PONTO, confirmada por [W] em 2026-10-15, o ponto é a fonte legal e nunca é
 * alterado pelo apontamento: a saída do ponto fecha o cronômetro de pessoa, e as horas de
 * pessoa no dia não passam da presença. Este Service é a única porta da Produção para isso.
 *
 * Garantias:
 *  - Nada é escrito. `ponto_marcacoes` é append-only por força de lei (Portaria MTP 671/2021).
 *  - `business_id` vem explícito e entra em toda consulta: funciona com token (sem sessão)
 *    e nunca atravessa empresas (ADR 0093). Por isso `DB::table` e não o Model, cujo global
 *    scope lê a sessão.
 *  - Marcação anulada (há linha `ANULACAO` apontando para ela) não conta, nem a própria
 *    linha de anulação.
 *  - Quais batidas são do dia e que períodos elas formam vem de `JornadaDoDia`, a mesma leitura
 *    da apuração: turno que passa da meia-noite e mais de um intervalo contam igual nos dois.
 */
class PresencaDoDiaService
{
    public function __construct(private readonly JornadaDoDia $jornada)
    {
    }

    /**
     * @return array{entrada: ?CarbonImmutable, saida: ?CarbonImmutable, almoco_minutos: int, presenca_minutos: ?int}|null
     *         null = o usuário não tem cadastro no ponto desta empresa (não controla ponto aqui).
     *         `presenca_minutos` só vem quando há entrada e saída.
     */
    public function doUsuario(int $businessId, int $userId, CarbonInterface $dia): ?array
    {
        $colaborador = DB::table('ponto_colaborador_config')
            ->where('business_id', $businessId)
            ->where('user_id', $userId)
            ->first(['id', 'escala_atual_id']);

        if ($colaborador === null) {
            return null;
        }

        $marcacoes = $this->jornada->marcacoes(
            $businessId,
            (int) $colaborador->id,
            $dia,
            $colaborador->escala_atual_id ? (int) $colaborador->escala_atual_id : null
        );

        $entrada  = $marcacoes->firstWhere('tipo', Marcacao::TIPO_ENTRADA)?->momento;
        $saida    = $marcacoes->where('tipo', Marcacao::TIPO_SAIDA)->last()?->momento;
        $periodos = JornadaDoDia::periodos($marcacoes);

        return [
            'entrada' => $entrada,
            'saida' => $saida,
            'almoco_minutos' => array_sum(JornadaDoDia::intervalos($periodos)),
            'presenca_minutos' => ($entrada && $saida) ? JornadaDoDia::minutos($periodos) : null,
        ];
    }
}
