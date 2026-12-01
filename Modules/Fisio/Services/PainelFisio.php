<?php

declare(strict_types=1);

namespace Modules\Fisio\Services;

use DateTimeInterface;
use Modules\Fisio\Entities\Checkin;
use Modules\Fisio\Entities\GameLedger;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Entities\Program;
use Modules\Fisio\Entities\ProgramItem;

/**
 * Painel do profissional (US-FISIO-010): lê o banco da empresa da sessão e entrega as contas
 * aos calculadores puros (AdesaoCalculator, AtencaoDetector, NivelCalculator, SequenciaCalculator).
 * Nenhuma regra de adesão, atenção, nível ou sequência mora aqui — só a leitura e a montagem.
 *
 * Escopo: todo model usa HasBusinessScope; as consultas não recebem business_id do request.
 *
 * Só SINALIZA para o profissional (ADR 0437 §5): não sugere conduta, não muda programa e não
 * fala com o paciente. A série de dor sai só por aqui, na visão do profissional (ADR 0437 §5,
 * P11 da Anvisa) — o portal não a recebe.
 */
final class PainelFisio
{
    /** Histórico lido para a sequência (corrente viva raramente passa disso na F1). */
    private const HISTORICO_DIAS = 400;

    /** Janela da aba Evolução. */
    public const EVOLUCAO_DIAS = 30;

    public function __construct(
        private readonly AdesaoCalculator $adesao,
        private readonly AtencaoDetector $atencao,
        private readonly NivelCalculator $nivel,
        private readonly SequenciaCalculator $sequencia,
        private readonly JogoService $jogo,
        private readonly ColunasDoPainel $colunas,
    ) {}

    /** Pontos da tendência dos KPIs (dias atrás): 5 semanas, do mais antigo ao de hoje. */
    public const TENDENCIA_DIAS = [28, 21, 14, 7, 0];

    /** Janela da variação dos KPIs ("+9 pontos em 30 dias"). */
    public const VARIACAO_DIAS = 30;

    /** Janela da série de dor de cada paciente na tabela ("Dor · 4 sem"). */
    public const DOR_SERIE_DIAS = 28;

    /**
     * @return array{
     *   kpis: array{adesao_media_7d: ?int, pacientes_ativos: int, dor_media: ?float, checkins_7d: int, variacao: array<string, int|float|null>, tendencia: array<string, list<int|float|null>>},
     *   atencao: list<array<string, mixed>>,
     *   pacientes: list<array<string, mixed>>
     * }
     */
    public function montar(?DateTimeInterface $agora = null): array
    {
        $hoje = DiaLocal::de($agora ?? now());
        $inicioJanela = DiaLocal::somar($hoje, -(AdesaoCalculator::JANELA_DIAS - 1));

        $pacientes = Patient::query()
            ->whereNull('blocked_at')
            ->with('contact:id,name')
            ->orderBy('id')
            ->get();
        $ids = array_map('intval', $pacientes->pluck('id')->all());

        $programas = $this->programasAtivos($ids);
        $checkins = $this->checkins($ids, DiaLocal::somar($hoje, -self::HISTORICO_DIAS), $hoje);
        $xp = $ids === [] ? collect() : GameLedger::query()
            ->whereIn('patient_id', $ids)
            ->groupBy('patient_id')
            ->selectRaw('patient_id, SUM(xp) as total')
            ->pluck('total', 'patient_id');
        $limiares = JogoService::tabelaDeNiveis();

        $questionarios = $this->colunas->questionarios($ids);
        $pacotes = $this->colunas->pacotes($ids, $agora);
        $proximas = $this->colunas->proximas($ids, $agora);

        // Mesmas contas dos KPIs, refeitas em datas passadas, para a tendência e a variação.
        // Cada ponto usa só os check-ins até aquela data; nada é interpolado.
        $datas = [];
        foreach ([...self::TENDENCIA_DIAS, self::VARIACAO_DIAS] as $d) {
            $datas[$d] = DiaLocal::somar($hoje, -$d);
        }
        $passado = array_fill_keys(array_keys($datas), ['adesao' => [], 'dor' => [], 'checkins' => 0, 'pacientes' => 0]);
        $inicioSerieDor = DiaLocal::somar($hoje, -(self::DOR_SERIE_DIAS - 1));
        $novos30d = 0;

        $linhas = [];
        $fila = [];
        $checkins7d = 0;
        foreach ($pacientes as $p) {
            $prog = $programas[(int) $p->id] ?? null;
            $dele = $checkins[(int) $p->id] ?? [];
            // Mesmo limiar que pausa o jogo no portal: absoluto, ou sobre a dor de base (protocolo 11).
            $limiar = $this->jogo->limiarDeDor($prog, $dele);

            $adesao = $this->adesao->calcular($dele, (int) $p->sessions_per_week, $hoje, $prog !== null);
            $seq = $this->sequencia->calcular($dele, (int) $p->sessions_per_week, $hoje, $limiar);
            $motivos = $this->atencao->motivos($dele, $prog ? $this->inicioPrograma($prog) : null, $hoje, $limiar);

            $ultimaDor = null;
            $ultimoRegistro = null;
            $dorJanela = null;
            foreach ($dele as $c) {
                $ultimoRegistro = $c['date'];
                if ($c['pain'] !== null) {
                    $ultimaDor = $c['pain'];
                    if ($c['date'] >= $inicioJanela) {
                        $dorJanela = $c['pain'];
                    }
                }
                if ($c['date'] >= $inicioJanela) {
                    $checkins7d++;
                }
            }

            $criado = $p->getAttribute('created_at');
            $criadoEm = $criado instanceof DateTimeInterface ? DiaLocal::de($criado) : $hoje;
            if ($criadoEm > $datas[self::VARIACAO_DIAS]) {
                $novos30d++;
            }
            $inicioProg = $prog ? $this->inicioPrograma($prog) : null;
            foreach ($datas as $d => $dia) {
                if ($criadoEm > $dia) {
                    continue;
                }
                $ate = array_values(array_filter($dele, fn (array $c) => $c['date'] <= $dia));
                $iniJanela = DiaLocal::somar($dia, -(AdesaoCalculator::JANELA_DIAS - 1));
                $passado[$d]['pacientes']++;
                $passado[$d]['adesao'][] = $this->adesao->calcular($ate, (int) $p->sessions_per_week, $dia, $inicioProg !== null && $inicioProg <= $dia);
                $dorDia = null;
                foreach ($ate as $c) {
                    if ($c['date'] >= $iniJanela) {
                        $passado[$d]['checkins']++;
                        if ($c['pain'] !== null) {
                            $dorDia = $c['pain'];
                        }
                    }
                }
                $passado[$d]['dor'][] = $dorDia;
            }

            $pacote = $pacotes[(int) $p->id] ?? null;
            $linha = [
                'id' => (int) $p->id,
                'nome' => $p->contact?->name,
                'sessions_per_week' => (int) $p->sessions_per_week,
                'programa_ativo' => $prog !== null,
                'adesao_7d' => $adesao,
                'ultima_dor' => $ultimaDor,
                'dor_7d' => $dorJanela,
                'ultimo_registro' => $ultimoRegistro,
                'nivel' => $this->nivel->nivel((int) ($xp[$p->id] ?? 0), $limiares),
                'sequencia' => $seq['sequencia'],
                'em_pausa' => $seq['em_pausa'],
                // Colunas do protótipo (US-FISIO-072): série de dor, questionário, pacote e próxima sessão.
                'dor_4sem' => array_values(array_map(
                    fn (array $c) => (int) $c['pain'],
                    array_filter($dele, fn (array $c) => $c['pain'] !== null && $c['date'] >= $inicioSerieDor),
                )),
                'questionario' => $questionarios[(int) $p->id] ?? null,
                'pacote' => $pacote,
                'proxima' => $proximas[(int) $p->id] ?? null,
                // Filtros da tabela: "Em risco" = está na fila de atenção; "Alta próxima" = pacote acabando.
                'em_risco' => $motivos !== [],
                'alta_proxima' => $pacote !== null && $pacote['restantes'] <= ColunasDoPainel::SESSOES_ALTA_PROXIMA,
            ];
            $linhas[] = $linha;

            if ($motivos !== []) {
                $filas = $this->atencao->separar($motivos);
                $fila[] = [
                    'patient_id' => (int) $p->id,
                    'nome' => $linha['nome'],
                    'motivos' => $motivos,
                    'clinico' => $filas['clinico'],
                    'abandono' => $filas['abandono'],
                    'ultima_dor' => $ultimaDor,
                    'ultimo_registro' => $ultimoRegistro,
                ];
            }
        }

        // Alerta clínico antes do abandono; dentro de cada grupo, a ordem do cadastro.
        usort($fila, fn (array $a, array $b) => (int) ($b['clinico'] !== []) <=> (int) ($a['clinico'] !== []));

        return [
            'kpis' => [
                'adesao_media_7d' => $this->mediaInteira(array_column($linhas, 'adesao_7d')),
                'pacientes_ativos' => count($linhas),
                'dor_media' => $this->mediaDecimal(array_column($linhas, 'dor_7d')),
                'checkins_7d' => $checkins7d,
                'variacao' => $this->variacao($passado, $checkins7d, $novos30d),
                'tendencia' => [
                    'adesao' => array_map(fn (int $d) => $this->mediaInteira($passado[$d]['adesao']), self::TENDENCIA_DIAS),
                    'pacientes' => array_map(fn (int $d) => $passado[$d]['pacientes'], self::TENDENCIA_DIAS),
                    'dor' => array_map(fn (int $d) => $this->mediaDecimal($passado[$d]['dor']), self::TENDENCIA_DIAS),
                    'checkins' => array_map(fn (int $d) => $passado[$d]['checkins'], self::TENDENCIA_DIAS),
                ],
            ],
            'atencao' => $fila,
            'pacientes' => $linhas,
        ];
    }

    /**
     * Série do paciente para a aba Evolução (visão do profissional). Dias sem check-in ficam
     * de fora da série de dor; cada ponto é um registro real, nada interpolado.
     *
     * `serie_dor` é só o que tem dor informada (o mesmo nome que o UC-FPP-20 usa como controle
     * negativo do portal); `pontos` traz todo check-in da janela, para os dias com exercício.
     *
     * @return array{
     *   dias: int, ate: string, adesao_7d: ?int, sessions_per_week: int, itens_programa: ?int,
     *   pontos: list<array{date:string, pain:?int, feitos:int, red_flags:list<string>}>,
     *   serie_dor: list<array{date:string, pain:int}>
     * }
     */
    public function evolucao(Patient $p, ?DateTimeInterface $agora = null): array
    {
        $hoje = DiaLocal::de($agora ?? now());
        $prog = $this->programasAtivos([(int) $p->id])[(int) $p->id] ?? null;
        $dele = $this->checkins([(int) $p->id], DiaLocal::somar($hoje, -(self::EVOLUCAO_DIAS - 1)), $hoje)[(int) $p->id] ?? [];

        return [
            'dias' => self::EVOLUCAO_DIAS,
            // Último dia da janela (fuso da clínica): a grade "Sessões em casa" desenha os dias sem registro também.
            'ate' => $hoje,
            'adesao_7d' => $this->adesao->calcular($dele, (int) $p->sessions_per_week, $hoje, $prog !== null),
            'sessions_per_week' => (int) $p->sessions_per_week,
            // Exercícios do programa ativo: a grade "Sessões em casa" separa dia completo de parcial (US-FISIO-073).
            'itens_programa' => $prog !== null ? ProgramItem::query()->where('program_id', $prog->id)->count() : null,
            'pontos' => array_map(fn (array $c) => [
                'date' => $c['date'],
                'pain' => $c['pain'],
                'feitos' => $c['done_count'],
                'red_flags' => $c['red_flags'],
            ], $dele),
            'serie_dor' => array_values(array_map(
                fn (array $c) => ['date' => $c['date'], 'pain' => (int) $c['pain']],
                array_filter($dele, fn (array $c) => $c['pain'] !== null),
            )),
        ];
    }

    /**
     * Variação de cada KPI (calculada aqui, nunca na tela): adesão e dor contra 30 dias atrás,
     * pacientes novos em 30 dias e registros contra os 7 dias anteriores. Sem valor nos dois
     * pontos, a variação é nula — a tela não mostra nada em vez de inventar.
     *
     * @param  array<int, array{adesao: list<?int>, dor: list<?int>, checkins: int, pacientes: int}>  $passado
     * @return array{adesao_pontos_30d: ?int, dor_30d: ?float, novos_pacientes_30d: int, checkins_vs_7d_antes: int}
     */
    private function variacao(array $passado, int $checkins7d, int $novos30d): array
    {
        $adesaoHoje = $this->mediaInteira($passado[0]['adesao']);
        $adesaoAntes = $this->mediaInteira($passado[self::VARIACAO_DIAS]['adesao']);
        $dorHoje = $this->mediaDecimal($passado[0]['dor']);
        $dorAntes = $this->mediaDecimal($passado[self::VARIACAO_DIAS]['dor']);

        return [
            'adesao_pontos_30d' => $adesaoHoje !== null && $adesaoAntes !== null ? $adesaoHoje - $adesaoAntes : null,
            'dor_30d' => $dorHoje !== null && $dorAntes !== null ? round($dorHoje - $dorAntes, 1) : null,
            'novos_pacientes_30d' => $novos30d,
            'checkins_vs_7d_antes' => $checkins7d - $passado[7]['checkins'],
        ];
    }

    /**
     * Programa ativo mais recente de cada paciente.
     *
     * @param  array<int, int>  $ids
     * @return array<int, Program>
     */
    private function programasAtivos(array $ids): array
    {
        $porPaciente = [];
        if ($ids === []) {
            return $porPaciente;
        }
        $programas = Program::query()
            ->whereIn('patient_id', $ids)
            ->where('status', Program::STATUS_ATIVO)
            ->orderBy('id')
            ->get();
        foreach ($programas as $prog) {
            $porPaciente[(int) $prog->patient_id] = $prog;
        }

        return $porPaciente;
    }

    /**
     * Check-ins por paciente, em ordem de data, no formato dos calculadores puros.
     *
     * @param  array<int, int>  $ids
     * @return array<int, list<array{date:string, done_count:int, pain:?int, red_flags:list<string>, crise:bool}>>
     */
    private function checkins(array $ids, string $de, string $ate): array
    {
        $porPaciente = [];
        if ($ids === []) {
            return $porPaciente;
        }

        $linhas = Checkin::query()
            ->whereIn('patient_id', $ids)
            ->whereBetween('date', [$de, $ate])
            ->orderBy('date')
            ->get();
        foreach ($linhas as $c) {
            $porPaciente[(int) $c->patient_id][] = JogoService::paraCalculo($c);
        }

        return $porPaciente;
    }

    private function inicioPrograma(Program $prog): string
    {
        return $prog->starts_at !== null
            ? $prog->starts_at->format('Y-m-d')
            : DiaLocal::de($prog->created_at ?? now());
    }

    /** @param  array<int, int|null>  $valores  média arredondada meio para cima; null se não houver valor */
    private function mediaInteira(array $valores): ?int
    {
        $m = $this->mediaBruta($valores);

        return $m === null ? null : (int) round($m, 0, PHP_ROUND_HALF_UP);
    }

    /** @param  array<int, int|null>  $valores  média com 1 casa; null se não houver valor */
    private function mediaDecimal(array $valores): ?float
    {
        $m = $this->mediaBruta($valores);

        return $m === null ? null : round($m, 1, PHP_ROUND_HALF_UP);
    }

    /** @param  array<int, int|null>  $valores */
    private function mediaBruta(array $valores): ?float
    {
        $validos = array_values(array_filter($valores, fn ($v) => $v !== null));

        return $validos === [] ? null : array_sum($validos) / count($validos);
    }
}
