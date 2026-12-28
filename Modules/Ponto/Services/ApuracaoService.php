<?php

namespace Modules\Ponto\Services;

use App\Util\OtelHelper;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Essentials\Entities\EssentialsHoliday;
use Modules\Essentials\Entities\EssentialsLeave;
use Modules\Ponto\Entities\ApuracaoDia;
use Modules\Ponto\Entities\Colaborador;
use Modules\Ponto\Entities\Escala;
use Modules\Ponto\Entities\Intercorrencia;
use Modules\Ponto\Entities\Marcacao;
use Modules\Ponto\Services\ParametrosDaEmpresa;

/**
 * Serviço de apuração diária.
 * Aplica regras CLT (Art. 58, 59, 66, 71, 73), intercorrências e banco de horas.
 *
 * Pattern: Chain of Responsibility — cada regra aplicada em sequência
 * sobre o objeto ApuracaoDia sendo montado.
 */
class ApuracaoService
{
    /** @var BancoHorasService */
    protected $bancoHoras;

    /** Hora noturna urbana: 22h00 até 05h00 (Art. 73 CLT). */
    const NOTURNO_INICIO_H = 22;
    const NOTURNO_FIM_H    = 5;

    public function __construct(BancoHorasService $bancoHoras)
    {
        $this->bancoHoras = $bancoHoras;
    }

    /**
     * O que a apuração em curso sabe do dia, com data e hora completas. As colunas do dia guardam
     * só a hora, e com elas não dá para contar turno que passa da meia-noite nem segundo intervalo.
     * `null` fora do `apurar()`: a regra chamada sozinha usa as colunas do próprio registro.
     *
     * @var array{previsto:?array, almoco:?array, periodos:array, carga:int, encerrado:bool, tolerado:bool,
     *            dispensado:bool, folga:?string, tipo:?string, do_banco:int}|null
     */
    protected $jornada;

    /** Divergências que só informam: o dia está certo e não espera decisão de ninguém. */
    private const SO_INFORMAM = ['licenca_abonou_dia', 'atraso_compensado'];

    /** @var EssentialsDisponivel|null resolvido na 1ª consulta e reaproveitado (o ApuracaoService é singleton) */
    protected $essentials;

    protected function essentials(): EssentialsDisponivel
    {
        return $this->essentials ??= app(EssentialsDisponivel::class);
    }

    /**
     * Apura um dia específico para um colaborador, pela conta que a empresa usa: a de sempre, ou a
     * nova (`apuracao.conta_nova`), que cada empresa liga nas Configurações do Ponto.
     */
    public function apurar(Colaborador $colaborador, Carbon $data)
    {
        return app(ParametrosDaEmpresa::class)->valor((int) $colaborador->business_id, 'apuracao.conta_nova', false)
            ? $this->apurarContaNova($colaborador, $data)
            : app(ApuracaoAnterior::class)->apurar($colaborador, $data);
    }

    /** A conta nova do dia, ligada ou não: é o que o comando de comparação mostra antes de ligar. */
    public function apurarContaNova(Colaborador $colaborador, Carbon $data): ApuracaoDia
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
        // Regra da loja onde a pessoa trabalha; sem ajuste da loja, vale a da empresa.
        $loja = DB::table('users')->where('business_id', $colaborador->business_id)->where('id', $colaborador->user_id)->value('location_id');

        return app(ParametrosDaEmpresa::class)->naLoja($loja ? (int) $loja : null, fn () => DB::transaction(function () use ($colaborador, $data, $self) {
            $apuracao = ApuracaoDia::firstOrNew([
                'colaborador_config_id' => $colaborador->id,
                'data'                  => $data->toDateString(),
            ]);

            // Mês fechado não muda (ADR 0413 D1). A batida que chega depois continua gravada, porque
            // a marcação é registro legal; o que não muda é a conta que já foi para a folha.
            if (FechamentoService::mesFechadoParaGravar((int) $colaborador->business_id, $data)) {
                if (! $apuracao->exists) {
                    $apuracao->business_id = $colaborador->business_id;
                    $apuracao->estado = ApuracaoDia::ESTADO_FECHADO;
                }

                return $apuracao;
            }

            $self->jornada = [
                'previsto' => null, 'almoco' => null, 'periodos' => [], 'carga' => 0, 'tolerado' => false,
                'encerrado' => $data->toDateString() < now()->toDateString(),
                'dispensado' => false, 'folga' => null, 'tipo' => null, 'do_banco' => 0,
            ];

            $apuracao->business_id = $colaborador->business_id;
            $apuracao->escala_id   = $colaborador->escala_atual_id;
            $apuracao->estado      = ApuracaoDia::ESTADO_PENDENTE;
            $apuracao->divergencias = [];
            $apuracao->feriado_id   = null;

            // Horário velho de uma apuração anterior não sobrevive (batida anulada, escala trocada).
            foreach (['prevista_entrada', 'prevista_saida', 'realizada_entrada', 'realizada_saida'] as $campo) {
                $apuracao->{$campo} = null;
            }

            // Zerar campos calculáveis antes da reapuração
            foreach ([
                'realizada_trabalhada_minutos', 'realizada_intrajornada_minutos',
                'atraso_minutos', 'saida_antecipada_minutos', 'falta_minutos',
                'he_diurna_minutos', 'he_noturna_minutos', 'adicional_noturno_minutos',
                'dsr_repercussao_minutos', 'he_feriado_minutos',
                'interjornada_violacao_minutos', 'intrajornada_violacao_minutos',
                'banco_horas_credito_minutos', 'banco_horas_debito_minutos',
                'qtd_intercorrencias', 'prevista_carga_minutos', 'qtd_marcacoes',
            ] as $campo) {
                $apuracao->{$campo} = 0;
            }

            $self->carregarHorariosPrevistos($apuracao, $colaborador, $data);
            $self->carregarMarcacoes($apuracao, $colaborador, $data);
            // Trabalho sem batida já aprovado (esquecimento, visita) entra antes das regras; o abono
            // (atestado, consulta) entra depois da tolerância, que é quem marca a falta que ele tira.
            $self->incluirTrabalhoAprovado($apuracao, $colaborador, $data);
            $self->aplicarRegraTolerancia($apuracao);
            $self->aplicarIntercorrencias($apuracao, $colaborador, $data);
            $self->compensarNoMesmoDia($apuracao);
            $self->aplicarRegraIntrajornada($apuracao);
            $self->aplicarIntervaloCurto($apuracao);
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

            $temDivergencia = collect($apuracao->divergencias)
                ->contains(fn ($d) => ! in_array($d['chave'] ?? null, self::SO_INFORMAM, true));
            $apuracao->estado = $temDivergencia
                ? ApuracaoDia::ESTADO_DIVERGENCIA
                : ApuracaoDia::ESTADO_CALCULADO;
            $apuracao->calculado_em = now();
            $apuracao->save();

            if ($self->jornada['encerrado']) {
                $self->bancoHoras->lancarDia($apuracao, $colaborador);
            }
            $self->jornada = null;

            return $apuracao;
        }));
        }); // fecha OtelHelper::span outer
    }

    /**
     * Reapuração em lote (período).
     */
    public function reapurarPeriodo(Colaborador $colaborador, Carbon $inicio, Carbon $fim)
    {
        $count = 0;
        $cursor = $inicio->copy();
        while ($cursor <= $fim) {
            $this->apurar($colaborador, $cursor->copy());
            $cursor->addDay();
            $count++;
        }
        return $count;
    }

    /**
     * Horário e carga previstos do dia, pelo turno. A carga sai do próprio turno (sábado de meio
     * período tem a carga do sábado); a carga diária da escala vale quando o turno não diz o
     * intervalo, e na escala flexível, que não tem horário.
     */
    public function carregarHorariosPrevistos(ApuracaoDia $a, Colaborador $c, Carbon $data)
    {
        $escala = $c->escalaAtual;
        if (!$escala || $data->toDateString() < $c->admissao->toDateString()
            || ($c->desligamento && $data->toDateString() > $c->desligamento->toDateString())) {
            return;
        }

        $turnos = $escala->turnos()->orderBy('id')->get();
        $tipo   = $escala->getAttribute('tipo');
        $carga  = (int) $escala->getAttribute('carga_diaria_minutos');
        $turno  = $turnos->firstWhere('dia_semana', $data->dayOfWeek);
        $folga  = null;

        if ($tipo === Escala::TIPO_ESCALA_12X36) {
            // CLT art. 59-A: um dia de 12 h por 36 h de descanso, contado do primeiro dia de trabalho
            // informado no cadastro. Sem essa data não dá para saber a folga, então não há falta.
            $turno = $turnos->first();
            if (! $c->escala_inicio) {
                $this->addDivergencia($a, 'escala_sem_inicio', 'Escala 12x36 sem o primeiro dia de trabalho no cadastro: falta e folga não são calculadas.');
                $turno = null;
            } elseif ((int) CarbonImmutable::parse($c->escala_inicio->toDateString(), 'UTC')->diffInDays(CarbonImmutable::parse($data->toDateString(), 'UTC'), false) % 2 !== 0) {
                $turno = null;
                $folga = 'folga';
            }
        } elseif (! $turno && $turnos->isNotEmpty()) {
            $folga = $data->dayOfWeek === $this->diaDoDescanso($turnos->pluck('dia_semana')->map(fn ($d) => (int) $d)->all())
                ? 'dsr' : 'folga';
        }

        if ($this->jornada !== null) {
            $this->jornada['tipo']  = $tipo;
            $this->jornada['folga'] = $folga;
        }
        if (! $turno) {
            return;
        }

        [$ini, $fim] = JornadaDoDia::janelaDoTurno($data, $turno->hora_entrada, $turno->hora_saida);
        $almoco = null;
        if ($turno->hora_almoco_inicio && $turno->hora_almoco_fim) {
            [$ai, $af] = JornadaDoDia::janelaDoTurno($data, $turno->hora_almoco_inicio, $turno->hora_almoco_fim);
            $almoco = $ai->lt($ini) ? [$ai->addDay(), $af->addDay()] : [$ai, $af];
        }
        $duracao = (int) $ini->diffInMinutes($fim);
        $carga = match (true) {
            $tipo === Escala::TIPO_FLEXIVEL => $carga,
            $almoco !== null                => $duracao - (int) $almoco[0]->diffInMinutes($almoco[1]),
            default                         => min($duracao, $carga ?: $duracao),
        };

        $a->prevista_entrada       = $turno->hora_entrada;
        $a->prevista_saida         = $turno->hora_saida;
        $a->prevista_carga_minutos = $carga;

        if ($this->jornada !== null) {
            $this->jornada['previsto']  = [$ini, $fim];
            $this->jornada['almoco']    = $almoco;
            $this->jornada['carga']     = $carga;
            $this->jornada['encerrado'] = $fim->lt(now()) && $data->toDateString() <= now()->toDateString();
        }
    }

    /**
     * Descanso semanal da escala: domingo, quando ele não tem turno (CLT art. 67). Se a escala
     * trabalha aos domingos, é o último dia da semana sem turno.
     */
    private function diaDoDescanso(array $diasComTurno): ?int
    {
        $semTurno = array_values(array_diff(range(0, 6), $diasComTurno));

        return in_array(0, $semTurno, true) ? 0 : (end($semTurno) ?: null);
    }

    public function carregarMarcacoes(ApuracaoDia $a, Colaborador $c, Carbon $data)
    {
        // Quais batidas são deste dia (turno que passa da meia-noite, batida anulada fora) e que
        // períodos elas formam: `JornadaDoDia`, a mesma leitura do `PresencaDoDiaService`.
        $marcacoes = app(JornadaDoDia::class)
            ->marcacoes((int) $c->business_id, (int) $c->id, $data, $c->escala_atual_id ? (int) $c->escala_atual_id : null);

        $a->qtd_marcacoes = $marcacoes->count();
        if ($a->qtd_marcacoes === 0) {
            return;
        }

        $entrada = $marcacoes->firstWhere('tipo', Marcacao::TIPO_ENTRADA);
        $saida   = $marcacoes->where('tipo', Marcacao::TIPO_SAIDA)->last();
        $a->realizada_entrada = $entrada?->momento->format('H:i:s');
        $a->realizada_saida   = $saida?->momento->format('H:i:s');

        $this->usarPeriodos($a, JornadaDoDia::periodos($marcacoes));

        // Divergência: qtd ímpar (marcação faltando). Com o turno em andamento ainda não falta nada.
        if ($a->qtd_marcacoes % 2 !== 0 && ($this->jornada === null || $this->jornada['encerrado'])) {
            $this->addDivergencia($a, 'marcacoes_impares', 'Número ímpar de marcações no dia.');
        }
    }

    /** Grava os períodos trabalhados do dia e o que sai deles: horas e intervalo. */
    private function usarPeriodos(ApuracaoDia $a, array $periodos): void
    {
        if ($this->jornada !== null) {
            $this->jornada['periodos'] = $periodos;
        }
        $a->realizada_trabalhada_minutos   = JornadaDoDia::minutos($periodos);
        $a->realizada_intrajornada_minutos = array_sum(JornadaDoDia::intervalos($periodos));
    }

    /**
     * Trabalho aprovado sem batida: marcação esquecida, relógio com defeito, reunião fora e visita.
     * Entra como período de trabalho, unido às batidas, para nenhum minuto contar duas vezes.
     */
    public function incluirTrabalhoAprovado(ApuracaoDia $a, Colaborador $c, Carbon $data)
    {
        $periodos = $this->jornada['periodos'] ?? [];
        $corrigiu = false;
        $incluiu  = false;
        foreach ($this->intercorrenciasDoDia($c, $data) as $inc) {
            $externo   = in_array($inc->tipo, ['REUNIAO_EXTERNA', 'VISITA_CLIENTE'], true);
            $esquecida = in_array($inc->tipo, ['ESQUECIMENTO_MARCACAO', 'PROBLEMA_EQUIPAMENTO'], true);
            if (! $inc->impacta_apuracao || (! $externo && ! $esquecida)) {
                continue;
            }
            $novos = $this->periodosDaIntercorrencia($inc, $data);
            if ($novos === []) {
                continue;
            }
            $periodos = array_merge($periodos, $novos);
            $incluiu  = true;
            $corrigiu = $corrigiu || $esquecida;
        }
        if (! $incluiu) {
            return;
        }

        $this->usarPeriodos($a, JornadaDoDia::unir($periodos));
        if ($corrigiu) {
            $this->tirarDivergencias($a, ['marcacoes_impares']);
        }
    }

    /** @return array<int, array{0:CarbonImmutable, 1:CarbonImmutable}> */
    private function periodosDaIntercorrencia(Intercorrencia $inc, Carbon $data): array
    {
        if ($inc->dia_todo) {
            $previsto = $this->jornada['previsto'] ?? null;
            if (! $previsto) {
                return [];
            }
            $almoco = $this->jornada['almoco'];

            return $almoco ? [[$previsto[0], $almoco[0]], [$almoco[1], $previsto[1]]] : [$previsto];
        }
        if (! $inc->intervalo_inicio || ! $inc->intervalo_fim) {
            return [];
        }
        [$ini, $fim] = JornadaDoDia::janelaDoTurno($data, (string) $inc->intervalo_inicio, (string) $inc->intervalo_fim);
        // Turno noturno: o horário da madrugada é do dia seguinte.
        $previsto = $this->jornada['previsto'] ?? null;
        if ($previsto && $fim->lte($previsto[0]) && ! $previsto[1]->isSameDay($previsto[0])) {
            [$ini, $fim] = [$ini->addDay(), $fim->addDay()];
        }

        return [[$ini, $fim]];
    }

    /** Intercorrências aprovadas do dia, da empresa do colaborador. */
    private function intercorrenciasDoDia(Colaborador $c, Carbon $data)
    {
        return Intercorrencia::where('business_id', $c->business_id)
            ->where('colaborador_config_id', $c->id)
            ->whereDate('data', $data)
            ->whereIn('estado', [Intercorrencia::ESTADO_APROVADA, Intercorrencia::ESTADO_APLICADA])
            ->orderBy('id')
            ->get();
    }

    private function tirarDivergencias(ApuracaoDia $a, array $chaves): void
    {
        $a->divergencias = array_values(array_filter(
            is_array($a->divergencias) ? $a->divergencias : [],
            static fn ($d) => ! in_array(is_array($d) ? ($d['chave'] ?? null) : null, $chaves, true)
        ));
    }

    /**
     * RN-001: Tolerância Art. 58 §1º CLT — até 5 min por marcação e 10 min no dia não são
     * descontados nem contam como extra. Passou de um dos dois limites, conta o tempo todo
     * (Súmula 366 TST).
     */
    public function aplicarRegraTolerancia(ApuracaoDia $a)
    {
        // Falta: nenhuma marcação (nem trabalho aprovado) em dia previsto que já terminou.
        $j = $this->jornada;
        if ($a->prevista_carga_minutos > 0 && $a->qtd_marcacoes === 0 && (int) $a->realizada_trabalhada_minutos === 0
            && ($j === null || $j['encerrado'])) {
            $a->falta_minutos = $a->prevista_carga_minutos;
            $this->addDivergencia($a, 'falta', 'Sem marcações em dia previsto de trabalho.');

            return;
        }

        $parametros = app(ParametrosDaEmpresa::class);
        $porMarcacao = (int) $parametros->valor((int) $a->business_id, 'clt.tolerancia_minutos_por_marcacao', 5);
        $noDia       = (int) $parametros->valor((int) $a->business_id, 'clt.tolerancia_maxima_diaria_minutos', 10);

        [$previsto, $real] = $this->pontasDoDia($a);
        if (! $previsto || ! $real[0]) {
            return;
        }

        if (($j['tipo'] ?? null) === Escala::TIPO_FLEXIVEL) {
            $this->jornada['tolerado'] = abs($a->realizada_trabalhada_minutos - $a->prevista_carga_minutos) <= $noDia;

            return; // sem horário combinado não há atraso nem saída antecipada: vale a carga do dia
        }

        // Variação de cada marcação contra o previsto: positiva é tempo a menos.
        $variacoes = ['entrada' => (int) $previsto[0]->diffInMinutes($real[0], false)];
        if ($real[1]) {
            $variacoes['saida'] = (int) $real[1]->diffInMinutes($previsto[1], false);
        }
        foreach ($this->variacoesDoAlmoco() as $k => $v) {
            $variacoes[$k] = $v;
        }
        $soma     = array_sum(array_map('abs', $variacoes));
        $tolerado = max(array_map('abs', $variacoes)) <= $porMarcacao && $soma <= $noDia;
        if ($this->jornada !== null) {
            $this->jornada['tolerado'] = $tolerado && $real[1] !== null;
        }
        if ($tolerado) {
            return;
        }

        // Atraso é na entrada e na volta do almoço: intervalo mais longo que o previsto.
        $almoco = max(0, $variacoes['almoco'] ?? 0);
        $almoco = $almoco > $porMarcacao || $soma > $noDia ? $almoco : 0;
        $entrada = max(0, $variacoes['entrada']);
        $entrada = $entrada > $porMarcacao || $soma > $noDia ? $entrada : 0;
        $atraso = $a->atraso_minutos = $entrada + $almoco;
        if ($atraso > $noDia) {
            $this->addDivergencia($a, 'atraso_acima_tolerancia',
                "Atraso de {$atraso}min excede tolerância diária de {$noDia}min."
                . ($almoco > 0 ? " Na volta do almoço: {$almoco}min." : ''));
        }

        $antecipada = max(0, $variacoes['saida'] ?? 0);
        if (($antecipada > $porMarcacao || $soma > $noDia) && ($j === null || $j['encerrado'])) {
            $a->saida_antecipada_minutos = $antecipada;
        }
    }

    /**
     * Quem chegou atrasado e ficou até completar a carga não deve hora nenhuma: o atraso que o dia já
     * cobriu sai da conta (é ela que vai para a folha) e fica só como aviso.
     */
    public function compensarNoMesmoDia(ApuracaoDia $a): void
    {
        $j = $this->jornada;
        if ($j === null || ! $j['encerrado'] || (int) $a->falta_minutos > 0) {
            return;
        }
        $faltou = max(0, (int) $a->prevista_carga_minutos - (int) $a->realizada_trabalhada_minutos - $j['do_banco']);
        $sobra = (int) $a->atraso_minutos + (int) $a->saida_antecipada_minutos - $faltou;
        if ($sobra <= 0) {
            return;
        }
        $doAtraso = min($sobra, (int) $a->atraso_minutos);
        $a->atraso_minutos -= $doAtraso;
        $a->saida_antecipada_minutos -= $sobra - $doAtraso;
        $this->tirarDivergencias($a, ['atraso_acima_tolerancia']);
        $this->addDivergencia($a, 'atraso_compensado', "{$sobra}min de atraso ou saída antecipada compensados no mesmo dia.");
        if ((int) $a->atraso_minutos > 0) {
            $this->addDivergencia($a, 'atraso_acima_tolerancia', "Atraso de {$a->atraso_minutos}min que o dia não compensou.");
        }
    }

    /**
     * Início e fim previstos e reais, com data. Fora do `apurar()`, monta pelas colunas do dia.
     *
     * @return array{0:?array, 1:array{0:mixed, 1:mixed}}
     */
    private function pontasDoDia(ApuracaoDia $a): array
    {
        if ($this->jornada !== null) {
            $p = $this->jornada['periodos'];
            $inicio = $p[0][0] ?? null;
            if ($inicio === null && $a->realizada_entrada) {
                $inicio = JornadaDoDia::janelaDoTurno($a->data, $a->realizada_entrada, $a->realizada_entrada)[0];
            }

            return [$this->jornada['previsto'], [$inicio, $p === [] ? null : end($p)[1]]];
        }
        if (! $a->prevista_entrada || ! $a->realizada_entrada) {
            return [null, [null, null]];
        }
        $dia = $a->data->toDateString();
        $em  = fn ($h) => $h ? Carbon::parse("{$dia} {$h}")->startOfMinute() : null;
        $prevSaida = $em($a->prevista_saida);

        return [[$em($a->prevista_entrada), $prevSaida], [$em($a->realizada_entrada), $prevSaida ? $em($a->realizada_saida) : null]];
    }

    /** Diferença do intervalo principal contra o previsto (positiva: intervalo mais longo). */
    private function variacoesDoAlmoco(): array
    {
        $almoco = $this->jornada['almoco'] ?? null;
        $feitos = JornadaDoDia::intervalos($this->jornada['periodos'] ?? []);
        if (! $almoco) {
            return [];
        }
        if ($feitos === []) {
            // Trabalhou direto pelo almoço: o tempo a mais não é tolerância de marcação, é hora trabalhada.
            $direto = array_filter($this->jornada['periodos'] ?? [], fn ($p) => $p[0]->lte($almoco[0]) && $p[1]->gte($almoco[1]));

            return $direto === [] ? [] : ['almoco' => -(int) $almoco[0]->diffInMinutes($almoco[1])];
        }

        return ['almoco' => max($feitos) - (int) $almoco[0]->diffInMinutes($almoco[1])];
    }

    /** O pedaço do intervalo principal que passou do previsto: [quando devia voltar, quando voltou]. */
    private function atrasoNoAlmoco(): array
    {
        $demora = $this->variacoesDoAlmoco()['almoco'] ?? 0;
        if ($demora <= 0) {
            return [];
        }
        $p = $this->jornada['periodos'];
        $feitos = JornadaDoDia::intervalos($p);
        $volta = CarbonImmutable::parse($p[array_search(max($feitos), $feitos, true) + 1][0]);

        return [[$volta->subMinutes($demora), $volta]];
    }

    /**
     * RN-003: Intrajornada mínima Art. 71 CLT (60min se jornada > 6h). Vale o maior intervalo do
     * dia: dois de 30 min não fazem um de 1 h.
     */
    public function aplicarRegraIntrajornada(ApuracaoDia $a)
    {
        $minimoMinutos = (int) app(ParametrosDaEmpresa::class)->valor((int) $a->business_id, 'clt.intrajornada_minima_minutos', 60);
        [$trabalhado, $intervalo] = $this->trabalhadoEIntervalo($a);

        if ($trabalhado > 360 && $intervalo < $minimoMinutos) {
            $a->intrajornada_violacao_minutos = $minimoMinutos - $intervalo;
            $this->addDivergencia($a, 'intrajornada_insuficiente',
                "Intrajornada de {$intervalo}min abaixo do mínimo de {$minimoMinutos}min (Art. 71 CLT).");
        }
    }

    /** Art. 71 §1º CLT: jornada de mais de 4 h e até 6 h pede intervalo de 15 min. */
    public function aplicarIntervaloCurto(ApuracaoDia $a)
    {
        [$trabalhado, $intervalo] = $this->trabalhadoEIntervalo($a);
        if ($trabalhado > 240 && $trabalhado <= 360 && $intervalo < 15) {
            $a->intrajornada_violacao_minutos = 15 - $intervalo;
            $this->addDivergencia($a, 'intrajornada_insuficiente',
                "Intervalo de {$intervalo}min abaixo do mínimo de 15min para jornada de 4 a 6 horas (Art. 71 §1º CLT).");
        }
    }

    /** Horas de trabalho de fato (sem abono) e o maior intervalo do dia, em minutos. */
    private function trabalhadoEIntervalo(ApuracaoDia $a): array
    {
        if ($this->jornada === null) {
            return [(int) $a->realizada_trabalhada_minutos, (int) $a->realizada_intrajornada_minutos];
        }

        return [
            JornadaDoDia::minutos($this->jornada['periodos']),
            max([0, ...JornadaDoDia::intervalos($this->jornada['periodos'])]),
        ];
    }

    /**
     * RN-004: Interjornada mínima Art. 66 CLT (11h entre jornadas).
     */
    public function aplicarRegraInterjornada(ApuracaoDia $a, Colaborador $c, Carbon $data)
    {
        $minimoHoras = (int) app(ParametrosDaEmpresa::class)->valor((int) $a->business_id, 'clt.interjornada_minima_horas', 11);

        $entrada = $this->jornada['periodos'][0][0] ?? null;
        if (! $entrada) {
            return;
        }
        $ultimaSaida = app(JornadaDoDia::class)
            ->marcacoes((int) $c->business_id, (int) $c->id, $data->copy()->subDay(), $c->escala_atual_id ? (int) $c->escala_atual_id : null)
            ->where('tipo', Marcacao::TIPO_SAIDA)
            ->last();
        if (! $ultimaSaida || $ultimaSaida->momento->gt($entrada)) {
            return;
        }

        $minutosInter  = (int) $ultimaSaida->momento->startOfMinute()->diffInMinutes($entrada);
        $minimoMinutos = $minimoHoras * 60;

        if ($minutosInter < $minimoMinutos) {
            $a->interjornada_violacao_minutos = $minimoMinutos - $minutosInter;
            $this->addDivergencia($a, 'interjornada_insuficiente',
                "Interjornada de " . intdiv($minutosInter, 60) . "h abaixo do mínimo de {$minimoHoras}h (Art. 66 CLT).");
        }
    }

    /**
     * RN-006: Hora extra Art. 59 CLT — até 2h/dia; separa diurna e noturna.
     *
     * Em dia sem turno na escala, tudo o que foi trabalhado é extra: no descanso semanal, em dobro
     * (Súmula 146 TST); nos outros dias de folga, hora extra comum.
     */
    public function aplicarRegraHoraExtra(ApuracaoDia $a, Colaborador $c, Carbon $data)
    {
        $folga = $this->jornada['folga'] ?? null;
        if (! $a->prevista_carga_minutos && ! $folga) {
            return;
        }

        $excedente = (int) $a->realizada_trabalhada_minutos - (int) $a->prevista_carga_minutos;
        if ($excedente <= 0 || ($this->jornada['tolerado'] ?? false)) {
            return;
        }

        if ($folga === 'dsr') {
            $a->he_feriado_minutos = $excedente;
            $this->addDivergencia($a, 'trabalho_no_descanso',
                "Trabalho no descanso semanal: {$excedente}min a pagar em dobro ou a compensar com outro dia de folga (Súmula 146 TST).");

            return;
        }
        if ($folga) {
            $this->addDivergencia($a, 'trabalho_em_folga', "Trabalho em dia de folga: {$excedente}min de hora extra.");
        }

        $divisao = $this->dividirExtra($a, $data, $excedente);
        $a->he_diurna_minutos  = (int) $divisao['diurno_minutos'];
        $a->he_noturna_minutos = (int) $divisao['noturno_minutos'];

        $limiteHeHoras = (int) app(ParametrosDaEmpresa::class)->valor((int) $a->business_id, 'clt.limite_he_diaria_horas', 2);
        if ($excedente > $limiteHeHoras * 60) {
            $this->addDivergencia($a, 'he_acima_limite',
                "Hora extra de " . intdiv($excedente, 60) . "h excede limite diário de {$limiteHeHoras}h (Art. 59 CLT).");
        }
    }

    /** O extra é o fim da jornada: anda para trás nos períodos até somar o excedente. */
    private function dividirExtra(ApuracaoDia $a, Carbon $data, int $excedente): array
    {
        if ($this->jornada === null) {
            if (! $a->realizada_entrada || ! $a->realizada_saida) {
                return ['diurno_minutos' => $excedente, 'noturno_minutos' => 0];
            }
            [, $saida] = JornadaDoDia::janelaDoTurno($data, $a->realizada_entrada, $a->realizada_saida);

            return $this->dividirDiurnoNoturno(Carbon::parse($saida->subMinutes($excedente)), Carbon::parse($saida));
        }

        $soma = ['diurno_minutos' => 0, 'noturno_minutos' => 0];
        $resta = $excedente;
        foreach (array_reverse($this->jornada['periodos']) as [$ini, $fim]) {
            if ($resta <= 0) {
                break;
            }
            $usa = min($resta, (int) $ini->diffInMinutes($fim));
            $d = $this->dividirComProrrogacao($fim->subMinutes($usa), $fim);
            $soma['diurno_minutos']  += (int) $d['diurno_minutos'];
            $soma['noturno_minutos'] += (int) $d['noturno_minutos'];
            $resta -= $usa;
        }
        $soma['diurno_minutos'] += max(0, $resta);

        return $soma;
    }

    /**
     * RN-005: Adicional noturno Art. 73 CLT — minutos trabalhados entre 22h e 5h, já sem o
     * intervalo que caiu na noite. Aqui são minutos de relógio; a hora reduzida de 52min30s
     * (§1º) entra na exportação para a folha (`ExportacaoFolhaService`).
     *
     * Quem trabalhou a noite toda e continuou depois das 5h segue recebendo o adicional até sair
     * (§5º; Súmula 60, II, do TST). Na 12x36 a prorrogação já está paga (art. 59-A, parágrafo único).
     */
    public function aplicarRegraAdicionalNoturno(ApuracaoDia $a, Colaborador $c, Carbon $data)
    {
        $periodos = $this->jornada['periodos'] ?? null;
        if ($periodos === null) {
            if (! $a->realizada_entrada || ! $a->realizada_saida) {
                return;
            }
            $periodos = [JornadaDoDia::janelaDoTurno($data, $a->realizada_entrada, $a->realizada_saida)];
        }

        $noturno = 0;
        foreach ($periodos as [$ini, $fim]) {
            $noturno += (int) $this->dividirComProrrogacao($ini, $fim)['noturno_minutos'];
        }
        $a->adicional_noturno_minutos = $noturno;
    }

    /** Divide em diurno e noturno, com as horas depois das 5h que seguem a noite inteira trabalhada. */
    private function dividirComProrrogacao(\Carbon\CarbonInterface $ini, \Carbon\CarbonInterface $fim): array
    {
        $d = $this->dividirDiurnoNoturno(Carbon::parse($ini), Carbon::parse($fim));
        $cinco = $this->prorrogaDesde();
        if ($cinco === null) {
            return $d;
        }
        $mais = (int) $this->intersecaoMinutos(Carbon::parse($ini), Carbon::parse($fim), Carbon::parse($cinco), Carbon::parse($cinco)->setTime(self::NOTURNO_INICIO_H, 0));

        return ['diurno_minutos' => $d['diurno_minutos'] - $mais, 'noturno_minutos' => $d['noturno_minutos'] + $mais];
    }

    /** As 5h em que a noite trabalhada por inteiro (das 22h às 5h, fora o intervalo) terminou; null se não houve. */
    private function prorrogaDesde(): ?CarbonImmutable
    {
        $periodos = $this->jornada['periodos'] ?? [];
        if ($periodos === [] || $this->jornada['tipo'] === Escala::TIPO_ESCALA_12X36) {
            return null;
        }
        $inicio = CarbonImmutable::parse($periodos[0][0]);
        // Começa depois da meia-noite: a noite não foi cumprida desde as 22h.
        $dez = $inicio->setTime(self::NOTURNO_INICIO_H, 0);
        $cinco = $dez->addDay()->setTime(self::NOTURNO_FIM_H, 0);
        // Até 5 min depois das 22h ainda é a noite inteira (art. 58, §1º).
        if ($inicio->gt($dez->addMinutes(5)) || CarbonImmutable::parse(end($periodos)[1])->lte($cinco)) {
            return null;
        }
        $anterior = null;
        foreach ($periodos as [$ini, $fim]) {
            // Parada maior que um intervalo (art. 71: até 2 h) dentro da noite quebra a jornada noturna.
            if ($anterior !== null && $ini->gt($dez) && $anterior->lt($cinco) && $anterior->diffInMinutes($ini) > 120) {
                return null;
            }
            $anterior = $fim;
        }

        return $cinco;
    }

    /**
     * RN-008: DSR Art. 9º Lei 605/49 — repercussão de HE sobre repouso semanal remunerado.
     * Cálculo proporcional: (HE_semana * DSRs_mes / dias_úteis_mes).
     * Aqui guardamos apenas o componente do dia — consolidação mensal acontece em ReportService.
     */
    public function aplicarRegraDsr(ApuracaoDia $a, Colaborador $c, Carbon $data)
    {
        // Domingos e feriados não geram DSR sobre si mesmos
        if ($data->isSunday()) {
            return;
        }

        // Componente diário = HE do dia (diurna + noturna). A repercussão real é calculada
        // em base mensal pelo ReportService (divide soma pelo número de dias úteis do mês).
        $a->dsr_repercussao_minutos = $a->he_diurna_minutos + $a->he_noturna_minutos;
    }

    /**
     * Abonos APROVADOS do dia (atestado, consulta) e o que pede revisão. Roda depois da tolerância,
     * que é quem marca a falta e o atraso que o abono tira. Abono nunca vira hora extra: cobre só
     * o que faltou para a carga do dia.
     */
    public function aplicarIntercorrencias(ApuracaoDia $a, Colaborador $c, Carbon $data)
    {
        $intercorrencias = $this->intercorrenciasDoDia($c, $data);
        $a->qtd_intercorrencias = $intercorrencias->count();

        foreach ($intercorrencias as $inc) {
            if (!$inc->impacta_apuracao) {
                continue;
            }

            $minutos = $inc->dia_todo ? (int) $a->prevista_carga_minutos : $inc->duracaoMinutos();

            $abono = in_array($inc->tipo, ['ATESTADO_MEDICO', 'CONSULTA_MEDICA'], true);
            if ($abono) {
                $this->abonar($a, $inc, $data, $minutos);
            } elseif ($inc->tipo === 'OUTRO') {
                // Sem ajuste automático — operador revisa
                $this->addDivergencia($a, 'intercorrencia_outro',
                    "Intercorrência código {$inc->codigo} do tipo OUTRO requer revisão manual.");
            }

            if ($inc->descontar_banco_horas && $a->prevista_carga_minutos > 0 && $this->usaBanco($a, $c)) {
                $this->sairDoBanco($a, $inc, $data, $minutos, $abono);
            }
        }
    }

    /**
     * Folga ou saída combinada para sair do banco de horas: debita as horas pedidas uma vez só, e o que
     * elas cobrem deixa de ser falta ou atraso. Sem isto, o dia de folga saía em dobro do saldo.
     */
    private function sairDoBanco(ApuracaoDia $a, Intercorrencia $inc, Carbon $data, int $minutos, bool $jaAbonou): void
    {
        $a->banco_horas_debito_minutos += $minutos;
        if ($jaAbonou || $this->jornada === null) {
            return;
        }
        $faltou = max(0, (int) $a->prevista_carga_minutos - (int) $a->realizada_trabalhada_minutos - $this->jornada['do_banco']);
        $this->jornada['do_banco'] += min($minutos, $faltou);
        $this->cobrirAusencia($a, $inc, $data, $minutos);
    }

    private function usaBanco(ApuracaoDia $a, Colaborador $c): bool
    {
        return $c->usa_banco_horas && app(ParametrosDaEmpresa::class)->valor((int) $a->business_id, 'banco_horas.habilitado', true);
    }

    private function abonar(ApuracaoDia $a, Intercorrencia $inc, Carbon $data, int $minutos): void
    {
        $faltaParaCarga = max(0, (int) $a->prevista_carga_minutos - (int) $a->realizada_trabalhada_minutos);
        $a->realizada_trabalhada_minutos += min($minutos, $faltaParaCarga);
        $this->cobrirAusencia($a, $inc, $data, $minutos);
    }

    /** Tira da falta, do atraso e da saída antecipada a parte que o pedido aprovado cobre. */
    private function cobrirAusencia(ApuracaoDia $a, Intercorrencia $inc, Carbon $data, int $minutos): void
    {
        $a->falta_minutos = max(0, $a->falta_minutos - $minutos);

        // Atraso e saída antecipada só somem na parte que o atestado cobre.
        [$previsto, $real] = $this->pontasDoDia($a);
        if ($inc->dia_todo || ! $previsto || ! $real[0]) {
            $a->atraso_minutos = $inc->dia_todo ? 0 : $a->atraso_minutos;
            $a->saida_antecipada_minutos = $inc->dia_todo ? 0 : $a->saida_antecipada_minutos;
        } else {
            foreach ($this->periodosDaIntercorrencia($inc, $data) as $p) {
                $cobre = fn ($ini, $fim) => $fim->gt($ini)
                    ? $this->intersecaoMinutos(Carbon::parse($ini), Carbon::parse($fim), Carbon::parse($p[0]), Carbon::parse($p[1])) : 0;
                $noAlmoco = array_sum(array_map(fn ($i) => (int) $cobre($i[0], $i[1]), $this->atrasoNoAlmoco()));
                $a->atraso_minutos = max(0, $a->atraso_minutos - (int) $cobre($previsto[0], $real[0]) - $noAlmoco);
                if ($real[1]) {
                    $a->saida_antecipada_minutos = max(0, $a->saida_antecipada_minutos - (int) $cobre($real[1], $previsto[1]));
                }
            }
        }

        if ((int) $a->falta_minutos === 0) {
            $this->tirarDivergencias($a, ['falta']);
        }
        if ((int) $a->atraso_minutos === 0) {
            $this->tirarDivergencias($a, ['atraso_acima_tolerancia']);
        }
    }

    public function calcularBancoHoras(ApuracaoDia $a, Colaborador $c)
    {
        $parametros = app(ParametrosDaEmpresa::class);
        $biz = (int) $a->business_id;
        if (! $this->usaBanco($a, $c)) {
            return;
        }

        // Crédito: HE convertida em BH (diurna + noturna se config permitir)
        $multCredito = (float) $parametros->valor($biz, 'banco_horas.multiplicador_credito', 1.0);
        $heTotal = $a->he_diurna_minutos + $a->he_noturna_minutos;
        if ($heTotal > 0 && $parametros->valor($biz, 'banco_horas.converter_he_em_bh_default', true)) {
            $a->banco_horas_credito_minutos = (int) round($heTotal * $multCredito);
        }
        // Feriado e descanso trabalhados: pagos em dobro, ou compensados com folga se a empresa escolheu.
        if ($a->he_feriado_minutos > 0 && $parametros->valor($biz, 'banco_horas.feriado_vira_folga', false)) {
            $a->banco_horas_credito_minutos += $a->he_feriado_minutos;
        }

        // Débito: o que faltou para a carga do dia. Dentro da tolerância, com o turno em andamento,
        // em feriado ou licença, não falta nada. Quem chegou atrasado e compensou no fim não deve.
        $j = $this->jornada;
        if ($j === null) {
            $debito = $a->falta_minutos + $a->saida_antecipada_minutos;
        } else {
            $debito = (! $j['encerrado'] || $j['dispensado'] || $j['tolerado'])
                ? 0 : max(0, (int) $a->prevista_carga_minutos - (int) $a->realizada_trabalhada_minutos - $j['do_banco']);
        }
        if ($debito > 0) {
            $a->banco_horas_debito_minutos += (int) round($debito * (float) $parametros->valor($biz, 'banco_horas.multiplicador_debito', 1.0));
        }
    }

    /**
     * Divide um intervalo [inicio, fim] em minutos diurnos e noturnos (22h-5h).
     * Suporta intervalos que cruzam a meia-noite.
     *
     * @return array ['diurno_minutos' => int, 'noturno_minutos' => int]
     */
    public function dividirDiurnoNoturno(Carbon $inicio, Carbon $fim)
    {
        if ($fim->lte($inicio)) {
            return ['diurno_minutos' => 0, 'noturno_minutos' => 0];
        }

        $noturno = 0;
        $total = $inicio->diffInMinutes($fim);

        // Percorre minuto a minuto seria caro — dividimos por janelas.
        $cursor = $inicio->copy();
        while ($cursor->lt($fim)) {
            $fimJanela = $cursor->copy()->addDay()->startOfDay();
            if ($fimJanela->gt($fim)) {
                $fimJanela = $fim->copy();
            }

            // Dentro desse dia: noturno é [00:00..05:00] ∪ [22:00..24:00]
            $dia = $cursor->copy()->startOfDay();
            $madrugadaIni = $dia->copy();                 // 00:00
            $madrugadaFim = $dia->copy()->setTime(5, 0);  // 05:00
            $noiteIni     = $dia->copy()->setTime(22, 0); // 22:00
            $noiteFim     = $dia->copy()->addDay();       // 24:00

            $noturno += $this->intersecaoMinutos($cursor, $fimJanela, $madrugadaIni, $madrugadaFim);
            $noturno += $this->intersecaoMinutos($cursor, $fimJanela, $noiteIni, $noiteFim);

            $cursor = $fimJanela;
        }

        $diurno = max(0, $total - $noturno);
        return ['diurno_minutos' => $diurno, 'noturno_minutos' => $noturno];
    }

    protected function intersecaoMinutos(Carbon $aIni, Carbon $aFim, Carbon $bIni, Carbon $bFim)
    {
        $ini = $aIni->gt($bIni) ? $aIni : $bIni;
        $fim = $aFim->lt($bFim) ? $aFim : $bFim;
        if ($fim->lte($ini)) {
            return 0;
        }
        return $ini->diffInMinutes($fim);
    }

    protected function addDivergencia(ApuracaoDia $a, $chave, $mensagem)
    {
        $lista = is_array($a->divergencias) ? $a->divergencias : [];
        $lista[] = ['chave' => $chave, 'mensagem' => $mensagem];
        $a->divergencias = $lista;
    }

    /**
     * Feriado cadastrado no HRM (D5 de [W] em 2026-09-29, emenda da ADR 0014 · issue #8200).
     *
     * O HRM é dono do cadastro (`essentials_holidays`, tela Essentials/Holidays); o Ponto só lê.
     * Vale o feriado da empresa que não tem local (vale para todos) ou cujo local é o local de
     * trabalho do usuário (`users.location_id`, a mesma coluna que a tela de feriados filtra).
     * Colaborador sem usuário vinculado só pega feriado sem local.
     *
     * Num dia de feriado:
     *  - não há jornada prevista, então não há falta, atraso nem saída antecipada — as divergências
     *    `falta`/`atraso_acima_tolerancia` que a tolerância criou são falso-positivo e saem;
     *  - o que foi trabalhado é HE de feriado, paga em dobro (Lei 605/49 Art. 9 + Súmula 146 TST):
     *    vai para `he_feriado_minutos` e sai de `he_diurna`/`he_noturna` (que são HE de 50%) e da
     *    repercussão de DSR (feriado não gera DSR sobre si mesmo);
     *  - por isso também não vira crédito de banco de horas: `calcularBancoHoras()` só converte
     *    HE de 50%. Trabalho em feriado é pago, não compensado;
     *  - o adicional noturno fica como está: hora noturna em feriado continua noturna (Art. 73).
     *  - trabalhou no feriado → divergência `trabalho_em_feriado`, para o RH conferir o pagamento.
     *    Feriado sem trabalho não gera divergência: é um dia normal de folga.
     *
     * Tier 0 (ADR 0093): a query filtra por `business_id` do colaborador (e a Entity do dono tem
     * `HasBusinessScope`). O `where` explícito é defesa em profundidade, igual a `aplicarLicencas`.
     */
    public function aplicarFeriado(ApuracaoDia $a, Colaborador $c, Carbon $data)
    {
        if (! $this->essentials()->tem('essentials_holidays')) {
            return; // sem o HRM instalado: apura sem feriado, não quebra o dia
        }

        $localId = null;
        if (! empty($c->user_id)) {
            $localId = DB::table('users')
                ->where('id', $c->user_id)
                ->where('business_id', $c->business_id)
                ->value('location_id');
        }

        $feriado = EssentialsHoliday::where('business_id', $c->business_id)
            ->whereDate('start_date', '<=', $data->toDateString())
            ->whereDate('end_date', '>=', $data->toDateString())
            ->where(function ($q) use ($localId) {
                $q->whereNull('location_id');
                if (! empty($localId)) {
                    $q->orWhere('location_id', (int) $localId);
                }
            })
            ->orderBy('id')
            ->first();

        if ($feriado === null) {
            return;
        }

        $a->feriado_id = (int) $feriado->id;

        // 12x36: o feriado já está compensado na própria escala (CLT art. 59-A, parágrafo único).
        if (($this->jornada['tipo'] ?? null) === Escala::TIPO_ESCALA_12X36) {
            return;
        }
        if ($this->jornada !== null) {
            $this->jornada['dispensado'] = true;
        }

        $a->divergencias = array_values(array_filter(
            is_array($a->divergencias) ? $a->divergencias : [],
            static function ($d) {
                $chave = is_array($d) ? ($d['chave'] ?? null) : null;

                return ! in_array($chave, ['falta', 'atraso_acima_tolerancia', 'he_acima_limite', 'trabalho_no_descanso', 'trabalho_em_folga'], true);
            }
        ));

        $a->falta_minutos            = 0;
        $a->atraso_minutos           = 0;
        $a->saida_antecipada_minutos = 0;

        // Trabalho de fato: o abono de um atestado não é hora trabalhada no feriado.
        $a->he_feriado_minutos      = $this->trabalhadoEIntervalo($a)[0];
        $a->he_diurna_minutos       = 0;
        $a->he_noturna_minutos      = 0;
        $a->dsr_repercussao_minutos = 0;

        if ($a->he_feriado_minutos > 0) {
            $nome = $feriado->name ?: "#{$feriado->id}";
            $this->addDivergencia(
                $a,
                'trabalho_em_feriado',
                "Trabalho em feriado ({$nome}): {$a->he_feriado_minutos}min a pagar em dobro (Súmula 146 TST)."
            );
        }
    }

    /**
     * Licença aprovada no HRM abona o dia (HRM-O6 PR-7 · Onda 2 do plano de integração).
     *
     * DECISÃO [W] 2026-09-05 (emenda de D3, no PEDIDO-CL-hrm.md): a licença **NÃO bloqueia**
     * a marcação — ela SINALIZA divergência e SAI da conta de ausência. Nenhuma origem é
     * recusada, porque `REP_P`/`AFD` são leitura do que já aconteceu no equipamento e no
     * arquivo fiscal: apagar do sistema um registro que existe no REP cria exatamente o buraco
     * que a auditoria do MTE procura. A marcação entra marcada, e o gestor trata.
     *
     * ⚠️ Essa emenda SUPERSEDE a tabela §4.1 do plano de integração (session log de 2026-09-05),
     * que ainda propunha `MANUAL`/`INTEGRACAO` → RECUSA 422. O plano foi a MEDIÇÃO que motivou a
     * decisão; a decisão veio depois e é do dono. Por isso não existe guard de criação aqui.
     *
     * Leitura DIRETA de `essentials_leaves`, sem materializar Intercorrência — recomendação do
     * plano §3.3: dado materializado drifta (a licença pode ser cancelada depois e deixaria a
     * Intercorrência órfã abonando um dia sem licença); leitura direta se corrige sozinha na
     * próxima reapuração.
     *
     * NÃO credita `realizada_trabalhada_minutos`: não houve trabalho. Zera o que é PENALIDADE
     * por ausência (falta/atraso/saída antecipada) e nada mais — HE e adicional noturno de quem
     * de fato bateu ponto ficam intactos, e a divergência manda o caso ao RH.
     *
     * Tier 0 (ADR 0093): a query filtra por `business_id` do colaborador. Licença de outro
     * tenant não abona dia nenhum — `UC-LIC-05` prova com o adversário 99.
     *
     * Usa a Entity do DONO, e não uma query crua na tabela — a primeira versão deste método
     * fazia o contrário. O `catalog-graph` reprovou e tinha razão: `EssentialsLeave`
     * carrega `HasBusinessScope` (ADR 0093, Tier 0 IRREVOGÁVEL), então a query crua abriria mão
     * do global scope de business e passaria a depender de alguém lembrar do `where` à mão.
     * O `where('business_id')` abaixo fica como defesa em profundidade — explícito e redundante
     * de propósito —, mas quem garante o isolamento agora é o scope do Model.
     *
     * Custo assumido e declarado: este é o PRIMEIRO `use Modules\<Outro>` do `Modules/Ponto`
     * (medido: zero antes deste PR). O par `Ponto>Essentials` é acoplamento novo e deliberado —
     * a alternativa era manter a fronteira de código e perder a defesa Tier 0, o que inverte a
     * prioridade. A ADR sucessora da 0014 (Onda 0) é quem formaliza a dependência.
     */
    public function aplicarLicencas(ApuracaoDia $a, Colaborador $c, Carbon $data)
    {
        if (! $this->essentials()->tem('essentials_leaves')) {
            return; // sem o HRM instalado: apura sem licença, não quebra o dia
        }

        if (empty($c->user_id)) {
            return; // colaborador sem vínculo com usuário do HRM — nada a abonar
        }

        $licenca = EssentialsLeave::where('business_id', $c->business_id)
            ->where('user_id', $c->user_id)
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $data->toDateString())
            ->whereDate('end_date', '>=', $data->toDateString())
            ->orderBy('id')
            ->first();

        if ($licenca === null) {
            return;
        }
        if ($this->jornada !== null) {
            $this->jornada['dispensado'] = true;
        }

        // A tolerância já rodou e pode ter marcado falta/atraso como se fosse ausência
        // injustificada. Num dia de licença aprovada isso é falso-positivo: some com as
        // duas chaves para o RH não ver "sem marcações" num dia legitimamente abonado.
        $a->divergencias = array_values(array_filter(
            is_array($a->divergencias) ? $a->divergencias : [],
            static function ($d) {
                $chave = is_array($d) ? ($d['chave'] ?? null) : null;

                return ! in_array($chave, ['falta', 'atraso_acima_tolerancia'], true);
            }
        ));

        $a->falta_minutos             = 0;
        $a->atraso_minutos            = 0;
        $a->saida_antecipada_minutos  = 0;

        $this->addDivergencia(
            $a,
            'licenca_abonou_dia',
            "Dia abonado por licença aprovada #{$licenca->id} — não conta como falta."
        );

        // A sinalização da D3: bateu ponto em dia de licença. Não recusamos a batida (ela pode
        // vir do REP e existir no arquivo fiscal), mas o dia vai para DIVERGENCIA e o RH decide.
        if ((int) $a->qtd_marcacoes > 0) {
            $this->addDivergencia(
                $a,
                'marcacao_em_dia_de_licenca',
                "Há {$a->qtd_marcacoes} marcação(ões) em dia coberto pela licença aprovada #{$licenca->id}."
            );
        }
    }
}
