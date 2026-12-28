<?php

namespace Modules\Ponto\Services;

use App\Util\OtelHelper;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Ponto\Entities\ApuracaoDia;
use Modules\Ponto\Entities\Colaborador;
use Modules\Ponto\Entities\Intercorrencia;
use Modules\Ponto\Entities\Marcacao;

/**
 * A conta do dia como era antes de 2026-12-24, para a empresa que não ligou a conta nova
 * (`apuracao.conta_nova`). Nada aqui se corrige: publicar não pode mudar o resultado de ninguém. Os
 * consertos estão no `ApuracaoService`; quando todas as empresas usarem a conta nova, este arquivo sai.
 *
 * O que não mudou (DSR, feriado, licença e a divisão da noite) vem da classe mãe.
 */
class ApuracaoAnterior extends ApuracaoService
{
    /**
     * Apura um dia específico para um colaborador.
     */
    public function apurar(Colaborador $colaborador, Carbon $data)
    {
        $self = $this;

        // D9.a OTel — apuração diária aplica regras CLT (Art. 58/59/66/71/73).
        // Cria/atualiza ApuracaoDia (NÃO toca Marcacao — só lê). Hot-path mensal.
        return OtelHelper::span('ponto.apuracao.apurar', [
            'module'      => 'Ponto',
            'business_id' => (int) $colaborador->business_id,
            'employee_id' => (int) $colaborador->id,
            'data'        => $data->toDateString(),
        ], function () use ($colaborador, $data, $self) {
        return DB::transaction(function () use ($colaborador, $data, $self) {
            $apuracao = ApuracaoDia::firstOrNew([
                'colaborador_config_id' => $colaborador->id,
                'data'                  => $data->toDateString(),
            ]);

            $apuracao->business_id = $colaborador->business_id;
            $apuracao->escala_id   = $colaborador->escala_atual_id;
            $apuracao->estado      = ApuracaoDia::ESTADO_PENDENTE;
            $apuracao->divergencias = [];
            $apuracao->feriado_id   = null;

            // Zerar campos calculáveis antes da reapuração
            foreach ([
                'realizada_trabalhada_minutos', 'realizada_intrajornada_minutos',
                'atraso_minutos', 'saida_antecipada_minutos', 'falta_minutos',
                'he_diurna_minutos', 'he_noturna_minutos', 'adicional_noturno_minutos',
                'dsr_repercussao_minutos', 'he_feriado_minutos',
                'interjornada_violacao_minutos', 'intrajornada_violacao_minutos',
                'banco_horas_credito_minutos', 'banco_horas_debito_minutos',
                'qtd_intercorrencias',
            ] as $campo) {
                $apuracao->{$campo} = 0;
            }

            $self->carregarHorariosPrevistos($apuracao, $colaborador, $data);
            $self->carregarMarcacoes($apuracao, $colaborador, $data);
            $self->aplicarIntercorrencias($apuracao, $colaborador, $data);
            $self->aplicarRegraTolerancia($apuracao);
            $self->aplicarRegraIntrajornada($apuracao);
            $self->aplicarRegraInterjornada($apuracao, $colaborador, $data);
            $self->aplicarRegraHoraExtra($apuracao, $colaborador, $data);
            $self->aplicarRegraAdicionalNoturno($apuracao, $colaborador, $data);
            $self->aplicarRegraDsr($apuracao, $colaborador, $data);
            // Feriado do HRM (D5, issue #8200). Roda DEPOIS da tolerância (que seta a falta) e
            // das regras de HE/DSR (cujo resultado ele reclassifica), e ANTES do banco de horas,
            // que converteria falta em débito e HE em crédito. Ver FeriadoApuracaoContratoTest.
            $self->aplicarFeriado($apuracao, $colaborador, $data);
            // Licença aprovada abona o dia — HRM-O6 PR-7 / Onda 2 do plano de integração.
            // POSIÇÃO MEDIDA, não escolhida: tem de vir DEPOIS de aplicarRegraTolerancia()
            // (que é quem SETA `falta_minutos = prevista_carga` quando qtd_marcacoes === 0,
            // linha ~206) e ANTES de calcularBancoHoras() (que converte falta em DÉBITO de
            // banco, linha ~420). O plano de integração pedia "antes de aplicarIntercorrencias";
            // ali o zero seria desfeito pela tolerância logo em seguida, justamente no caso
            // principal — licença sem batida nenhuma. Ver LicencaAbonaDiaContratoTest::UC-LIC-06.
            $self->aplicarLicencas($apuracao, $colaborador, $data);
            $self->calcularBancoHoras($apuracao, $colaborador);

            $temDivergencia = is_array($apuracao->divergencias) && count($apuracao->divergencias) > 0;
            $apuracao->estado = $temDivergencia
                ? ApuracaoDia::ESTADO_DIVERGENCIA
                : ApuracaoDia::ESTADO_CALCULADO;
            $apuracao->calculado_em = now();
            $apuracao->save();

            return $apuracao;
        });
        }); // fecha OtelHelper::span outer
    }

    public function carregarHorariosPrevistos(ApuracaoDia $a, Colaborador $c, Carbon $data)
    {
        /** @var \Modules\Ponto\Entities\Escala|null $escala */
        $escala = $c->escalaAtual;
        if (!$escala) {
            return;
        }

        $turno = $escala->turnos()
            ->where('dia_semana', $data->dayOfWeek)
            ->first();

        if ($turno) {
            $a->prevista_entrada       = $turno->hora_entrada;
            $a->prevista_saida         = $turno->hora_saida;
            $a->prevista_carga_minutos = $escala->carga_diaria_minutos;
        }
    }

    public function carregarMarcacoes(ApuracaoDia $a, Colaborador $c, Carbon $data)
    {
        // Ficam de fora a linha de anulação E a batida que ela anulou (apontada por
        // `marcacao_anulada_id`) — a mesma escolha do `PresencaDoDiaService` (SPEC
        // US-PONTO-017). A anulação é gravada com `momento = now()`, quase sempre em OUTRO
        // dia, então o filtro por data não a alcança: tem de ser pelo id anulado.
        // `business_id` explícito: na fila o global scope não filtra (ADR 0093).
        $marcacoes = Marcacao::where('business_id', $c->business_id)
            ->where('colaborador_config_id', $c->id)
            ->whereDate('momento', $data)
            ->whereNotIn('origem', [Marcacao::ORIGEM_ANULACAO])
            ->whereNotIn('id', Marcacao::idsAnuladas((int) $c->business_id))
            ->orderBy('momento')
            ->get();

        $a->qtd_marcacoes = $marcacoes->count();

        $entrada = $marcacoes->firstWhere('tipo', Marcacao::TIPO_ENTRADA);
        $saida   = $marcacoes->where('tipo', Marcacao::TIPO_SAIDA)->last();

        if ($entrada) {
            $a->realizada_entrada = $entrada->momento->format('H:i:s');
        }
        if ($saida) {
            $a->realizada_saida = $saida->momento->format('H:i:s');
        }

        if ($entrada && $saida) {
            $trabalhado = $entrada->momento->diffInMinutes($saida->momento);
            $a->setAttribute('realizada_trabalhada_minutos', $trabalhado); // com segundos, como sempre foi
        }

        $almocoInicio = $marcacoes->firstWhere('tipo', Marcacao::TIPO_ALMOCO_INICIO);
        $almocoFim    = $marcacoes->firstWhere('tipo', Marcacao::TIPO_ALMOCO_FIM);
        if ($almocoInicio && $almocoFim) {
            $intra = $almocoInicio->momento->diffInMinutes($almocoFim->momento);
            $a->setAttribute('realizada_intrajornada_minutos', $intra);
            $a->setAttribute('realizada_trabalhada_minutos', max(0, $a->realizada_trabalhada_minutos - $intra));
        }

        // Divergência: qtd ímpar (marcação faltando)
        if ($a->qtd_marcacoes > 0 && ($a->qtd_marcacoes % 2) !== 0) {
            $this->addDivergencia($a, 'marcacoes_impares', 'Número ímpar de marcações no dia.');
        }
    }

    /**
     * RN-001: Tolerância Art. 58 §1º CLT — 5 min por marcação, 10 min/dia.
     */
    public function aplicarRegraTolerancia(ApuracaoDia $a)
    {
        if (!$a->prevista_entrada || !$a->realizada_entrada) {
            return;
        }

        $toleranciaMinutos = (int) app(ParametrosDaEmpresa::class)->valor((int) $a->business_id, 'clt.tolerancia_minutos_por_marcacao', 5);
        $toleranciaMaxDia  = (int) app(ParametrosDaEmpresa::class)->valor((int) $a->business_id, 'clt.tolerancia_maxima_diaria_minutos', 10);

        $prevista = Carbon::parse($a->data->toDateString() . ' ' . $a->prevista_entrada);
        $real     = Carbon::parse($a->data->toDateString() . ' ' . $a->realizada_entrada);

        // Carbon 3 / timezone edge-cases: usar diff "signed" e clamp para >= 0
        $atraso = max(0, $prevista->diffInMinutes($real, false));

        if ($atraso > $toleranciaMinutos) {
            $a->atraso_minutos = $atraso;
            if ($atraso > $toleranciaMaxDia) {
                $this->addDivergencia($a, 'atraso_acima_tolerancia',
                    "Atraso de {$atraso}min excede tolerância diária de {$toleranciaMaxDia}min.");
            }
        }

        // Saída antecipada
        if ($a->prevista_saida && $a->realizada_saida) {
            $prevSaida = Carbon::parse($a->data->toDateString() . ' ' . $a->prevista_saida);
            $realSaida = Carbon::parse($a->data->toDateString() . ' ' . $a->realizada_saida);
            $antecipada = max(0, $realSaida->diffInMinutes($prevSaida, false));
            if ($antecipada > $toleranciaMinutos) {
                $a->saida_antecipada_minutos = $antecipada;
            }
        }

        // Falta: sem nenhuma marcação em dia previsto
        if ($a->prevista_carga_minutos > 0 && $a->qtd_marcacoes === 0) {
            $a->falta_minutos = $a->prevista_carga_minutos;
            $this->addDivergencia($a, 'falta', 'Sem marcações em dia previsto de trabalho.');
        }
    }

    /**
     * RN-003: Intrajornada mínima Art. 71 CLT (60min se jornada > 6h).
     */
    public function aplicarRegraIntrajornada(ApuracaoDia $a)
    {
        $minimoMinutos = (int) app(ParametrosDaEmpresa::class)->valor((int) $a->business_id, 'clt.intrajornada_minima_minutos', 60);

        if ($a->realizada_trabalhada_minutos > 360 &&
            $a->realizada_intrajornada_minutos < $minimoMinutos) {
            $a->intrajornada_violacao_minutos = $minimoMinutos - $a->realizada_intrajornada_minutos;
            $this->addDivergencia($a, 'intrajornada_insuficiente',
                "Intrajornada de {$a->realizada_intrajornada_minutos}min abaixo do mínimo de {$minimoMinutos}min (Art. 71 CLT).");
        }
    }

    /**
     * RN-004: Interjornada mínima Art. 66 CLT (11h entre jornadas).
     */
    public function aplicarRegraInterjornada(ApuracaoDia $a, Colaborador $c, Carbon $data)
    {
        $minimoHoras = (int) app(ParametrosDaEmpresa::class)->valor((int) $a->business_id, 'clt.interjornada_minima_horas', 11);

        $ultimaSaidaOntem = Marcacao::where('colaborador_config_id', $c->id)
            ->whereDate('momento', $data->copy()->subDay())
            ->where('tipo', Marcacao::TIPO_SAIDA)
            ->whereNotIn('origem', [Marcacao::ORIGEM_ANULACAO])
            ->whereNotIn('id', Marcacao::idsAnuladas((int) $c->business_id)) // saída anulada não conta
            ->orderByDesc('momento')
            ->first();

        if (!$ultimaSaidaOntem || !$a->realizada_entrada) {
            return;
        }

        $entradaHoje = Carbon::parse($data->toDateString() . ' ' . $a->realizada_entrada);
        $minutosInter = $ultimaSaidaOntem->momento->diffInMinutes($entradaHoje);
        $minimoMinutos = $minimoHoras * 60;

        if ($minutosInter < $minimoMinutos) {
            $a->setAttribute('interjornada_violacao_minutos', $minimoMinutos - $minutosInter);
            $this->addDivergencia($a, 'interjornada_insuficiente',
                "Interjornada de " . intdiv((int) $minutosInter, 60) . "h abaixo do mínimo de {$minimoHoras}h (Art. 66 CLT).");
        }
    }

    /**
     * RN-006: Hora extra Art. 59 CLT — até 2h/dia; separa diurna e noturna.
     */
    public function aplicarRegraHoraExtra(ApuracaoDia $a, Colaborador $c, Carbon $data)
    {
        if (!$a->prevista_carga_minutos) {
            return;
        }

        $excedente = $a->realizada_trabalhada_minutos - $a->prevista_carga_minutos;
        if ($excedente <= 0) {
            return;
        }

        // Obter janela efetivamente trabalhada (entrada real → saída real)
        if (!$a->realizada_entrada || !$a->realizada_saida) {
            $a->he_diurna_minutos = $excedente;
            return;
        }

        $entrada = Carbon::parse($data->toDateString() . ' ' . $a->realizada_entrada);
        $saida   = Carbon::parse($data->toDateString() . ' ' . $a->realizada_saida);
        if ($saida->lt($entrada)) {
            $saida->addDay();
        }

        // O excedente é na "cauda" da jornada (parte final após cumprimento da carga)
        $inicioHe = $entrada->copy()->addMinutes($a->prevista_carga_minutos + $a->realizada_intrajornada_minutos);
        if ($inicioHe->gt($saida)) {
            $inicioHe = $saida->copy()->subMinutes($excedente);
        }

        $divisao = $this->dividirDiurnoNoturno($inicioHe, $saida);
        $a->he_diurna_minutos  = (int) $divisao['diurno_minutos'];
        $a->he_noturna_minutos = (int) $divisao['noturno_minutos'];

        $limiteHeHoras = (int) app(ParametrosDaEmpresa::class)->valor((int) $a->business_id, 'clt.limite_he_diaria_horas', 2);
        if ($excedente > $limiteHeHoras * 60) {
            $this->addDivergencia($a, 'he_acima_limite',
                "Hora extra de " . intdiv($excedente, 60) . "h excede limite diário de {$limiteHeHoras}h (Art. 59 CLT).");
        }
    }

    /**
     * RN-005: Adicional noturno Art. 73 CLT — 20% sobre minutos entre 22h e 5h.
     * A "hora ficta" de 52'30'' não altera quantidade de minutos legais;
     * afeta cálculo de remuneração na folha (conversão na camada financeira).
     */
    public function aplicarRegraAdicionalNoturno(ApuracaoDia $a, Colaborador $c, Carbon $data)
    {
        if (!$a->realizada_entrada || !$a->realizada_saida) {
            return;
        }

        $entrada = Carbon::parse($data->toDateString() . ' ' . $a->realizada_entrada);
        $saida   = Carbon::parse($data->toDateString() . ' ' . $a->realizada_saida);
        if ($saida->lt($entrada)) {
            $saida->addDay();
        }

        $divisao = $this->dividirDiurnoNoturno($entrada, $saida);
        $noturnoBruto = (int) $divisao['noturno_minutos'];

        // Desconta intrajornada proporcional (assumindo almoço no período diurno quando aplicável)
        // Caso simplificado: se intrajornada < 60min ou totalmente diurna, não desconta do noturno.
        $a->adicional_noturno_minutos = $noturnoBruto;
    }

    /**
     * Aplica intercorrências APROVADAS do dia, ajustando trabalhado/falta/atraso conforme tipo.
     */
    public function aplicarIntercorrencias(ApuracaoDia $a, Colaborador $c, Carbon $data)
    {
        $intercorrencias = Intercorrencia::where('colaborador_config_id', $c->id)
            ->whereDate('data', $data)
            ->whereIn('estado', [Intercorrencia::ESTADO_APROVADA, Intercorrencia::ESTADO_APLICADA])
            ->get();

        $a->qtd_intercorrencias = $intercorrencias->count();
        if ($a->qtd_intercorrencias === 0) {
            return;
        }

        foreach ($intercorrencias as $inc) {
            if (!$inc->impacta_apuracao) {
                continue;
            }

            $minutos = $inc->duracaoMinutos();

            switch ($inc->tipo) {
                case 'ATESTADO_MEDICO':
                case 'CONSULTA_MEDICA':
                    // Considera como trabalhado (abona)
                    $a->realizada_trabalhada_minutos += $minutos;
                    $a->falta_minutos = max(0, $a->falta_minutos - $minutos);
                    $a->atraso_minutos = 0;
                    break;

                case 'REUNIAO_EXTERNA':
                case 'VISITA_CLIENTE':
                    // Trabalho externo — conta como trabalhado
                    $a->realizada_trabalhada_minutos += $minutos;
                    break;

                case 'HORA_EXTRA_AUTORIZADA':
                    // Já deve estar refletida nas marcações; marca flag
                    // (HE será calculada pela regra padrão; aqui apenas marca)
                    break;

                case 'ESQUECIMENTO_MARCACAO':
                case 'PROBLEMA_EQUIPAMENTO':
                    // Ajusta trabalhado pelo intervalo informado
                    if ($inc->intervalo_inicio && $inc->intervalo_fim) {
                        $a->realizada_trabalhada_minutos += $minutos;
                        $a->atraso_minutos = 0;
                    }
                    break;

                case 'OUTRO':
                default:
                    // Sem ajuste automático — operador revisa
                    $this->addDivergencia($a, 'intercorrencia_outro',
                        "Intercorrência código {$inc->codigo} do tipo OUTRO requer revisão manual.");
                    break;
            }

            if ($inc->descontar_banco_horas && $a->prevista_carga_minutos > 0) {
                $a->banco_horas_debito_minutos += $minutos;
            }
        }
    }

    public function calcularBancoHoras(ApuracaoDia $a, Colaborador $c)
    {
        if (!$c->usa_banco_horas) {
            return;
        }

        $multCredito = (float) app(ParametrosDaEmpresa::class)->valor((int) $a->business_id, 'banco_horas.multiplicador_credito', 1.0);

        // Crédito: HE convertida em BH (diurna + noturna se config permitir)
        $heTotal = $a->he_diurna_minutos + $a->he_noturna_minutos;
        if ($heTotal > 0 && app(ParametrosDaEmpresa::class)->valor((int) $a->business_id, 'banco_horas.converter_he_em_bh_default', true)) {
            $a->banco_horas_credito_minutos = (int) round($heTotal * $multCredito);
        }

        // Débito: falta ou saída antecipada
        if ($a->falta_minutos > 0 || $a->saida_antecipada_minutos > 0) {
            $a->banco_horas_debito_minutos += $a->falta_minutos + $a->saida_antecipada_minutos;
        }
    }
}
