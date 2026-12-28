<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Entities\Motor\Resumo;
use Modules\Forja\Entities\Motor\Sinal;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Coletores\VendasColetor;
use Modules\Forja\Services\Motor\Memoria\MemoriaDoDono;
use Modules\Forja\Services\Motor\EmailEAgenda\AgendaDoDono;
use Modules\Forja\Services\Motor\EmailEAgenda\DadoDeFora;

/**
 * Resumo da manhã do dono (ADR 0496 itens 3 e 6): monta POR REGRA um texto curto com
 * as decisões do topo e os números do caixa da empresa, grava um por empresa e por dia
 * (idempotente) e marca o aviso dentro do sistema.
 *
 * Regras de casa:
 * - `business_id` vem do chamador e entra em TODA consulta (CLI não tem sessão).
 * - A ordem é a da tela: propostas do grupo tratado, por pontuação. Controle nunca entra.
 * - A IA só reescreve se `projectmgmt.motor.resumo_ia` estiver ligada; todo número do texto
 *   dela precisa existir no texto da regra, senão fica o da regra (`redigido_por = regra`).
 * - Aviso só no sistema (`notificado_em`, mostrado na tela). WhatsApp e e-mail ficam para
 *   a fase de envio, atrás de flag (ADR 0497).
 * - Época do ano (sazonalidade), por regra: com o objetivo Vendas ligado, as vendas do mês até
 *   ontem são comparadas com os mesmos dias do mesmo mês no ano passado e com a média dos
 *   mesmos dias nos 3 meses anteriores. Sem venda na mesma época do ano passado, a frase some.
 *   Os números entram em `numeros` e no texto da regra, então a conferência da IA vale para eles.
 * - Segunda-feira (onda B): o resultado da semana passada em uma linha ({@see ResultadoDaSemana}),
 *   logo depois do bom-dia; sem dado suficiente, a linha diz isso em vez de inventar número.
 * - "Faz e me avisa" (onda B): o que o motor aprovou sozinho ontem, nos tipos em que o dono deixou,
 *   vira uma linha do resumo. É o "me avisa".
 * - Agenda do dono (onda C): com a agenda conectada, uma ou duas linhas no fim (compromissos de hoje e
 *   choque de horário, {@see AgendaDoDono}). Somadas DEPOIS da IA: título de compromisso é dado de fora.
 *   Assunto de e-mail no título de cartão vai à IA marcado como dado ({@see DadoDeFora::paraIa}).
 */
final class ResumoDaManha
{
    /** Sinais da empresa que entram no resumo, quando o ciclo do dia os gravou. */
    public const SINAIS = ['inadimplencia_total', 'vendas_mes', 'furo_caixa_30d'];

    /** Chaves de `numeros` da comparação com a época do ano (só aparecem quando há base). */
    public const SAZONAL = ['vendas_mes_ate_ontem', 'vendas_dias', 'vendas_mes_ano_passado', 'vendas_media_3_meses'];

    private const MESES = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

    public function __construct(
        private readonly RedatorDoResumo $redator,
        private readonly VendasColetor $vendas,
        private readonly ResultadoDaSemana $semana,
        private readonly AgendaDoDono $agenda,
    ) {}

    /** Null quando o motor está desligado para a empresa. */
    public function montar(int $businessId, CarbonImmutable $hoje): ?Resumo
    {
        if ($businessId <= 0) {
            throw new \InvalidArgumentException('business_id obrigatório no resumo da manhã.');
        }
        $hoje = $hoje->startOfDay();

        $politica = Politica::query()->where('business_id', $businessId)->first();
        if ($politica !== null && ! $politica->ligado) {
            return null;
        }

        $top = max(1, (int) config('projectmgmt.motor.top_resumo', 3));
        $base = Tarefa::query()
            ->where('business_id', $businessId)
            ->where('status', Tarefa::PROPOSTA)
            ->where('grupo', Tarefa::GRUPO_TRATADO)
            ->whereDate('ciclo_data', '<=', $hoje->toDateString());
        $total = (clone $base)->count();
        $tarefas = (clone $base)->orderByDesc('pontuacao')->orderBy('id')->limit($top)->get();

        $numeros = [];
        $sinais = Sinal::query()
            ->where('business_id', $businessId)
            ->where('chave', 'empresa')
            ->whereIn('tipo', self::SINAIS)
            ->whereDate('ciclo_data', $hoje->toDateString())
            ->get(['tipo', 'valor']);
        foreach ($sinais as $s) {
            $numeros[$s->tipo] = round((float) $s->valor, 2);
        }
        if (self::objetivoLigado($politica, 'vendas')) {
            $numeros += $this->numerosSazonais($businessId, $hoje);
        }

        $avisos = [];
        if ($hoje->dayOfWeekIso === 1) {
            $semana = $this->semana->calcular($businessId, $hoje);
            $avisos[] = $semana['texto'];
            if ($semana['a_mais'] !== null) {
                $numeros['semana_a_mais'] = $semana['a_mais'];
                $numeros['semana_cartoes'] = (float) $semana['cartoes'];
            }
            if ($semana['a_mais_estimado'] !== null) {
                $numeros['semana_a_mais_estimado'] = $semana['a_mais_estimado'];
                $numeros['semana_cartoes_estimados'] = (float) $semana['cartoes_estimados'];
            }
        }
        $sozinho = self::feitasSozinhoOntem($businessId, $hoje);
        if ($sozinho > 0) {
            $numeros['feitas_sozinho_ontem'] = (float) $sozinho;
            $avisos[] = sprintf('Ontem o motor fez %d %s sozinho, nos tipos que você deixou em "Faz e me avisa". Veja em Decididas.', $sozinho, $sozinho === 1 ? 'cartão' : 'cartões');
        }

        // Pendências que o dono pediu para lembrar e vencem hoje (memória do dono, onda C), numa linha.
        $pendencias = app(MemoriaDoDono::class)->pendenciasDeHoje($businessId, $hoje);
        if ($pendencias !== []) {
            $numeros['pendencias_hoje'] = (float) count($pendencias);
            $avisos[] = self::linhaDePendencias($pendencias);
        }

        $textoRegra = self::textoDaRegra($hoje, $numeros, $tarefas->all(), $total, $avisos);
        [$texto, $redigidoPor] = $this->talvezReescrever($businessId, $textoRegra);
        // Onda C: a agenda entra por regra, depois da IA (nunca passa pelo redator).
        $agenda = $this->agenda->linhasDoResumo($businessId, $hoje);
        if ($agenda !== []) {
            $texto .= "\n".implode("\n", $agenda);
        }

        $dados = [
            'texto'        => $texto,
            'tarefas'      => $tarefas->map(fn (Tarefa $t) => [
                'id'         => $t->id,
                'objetivo'   => $t->objetivo,
                'titulo'     => $t->titulo,
                'rs_em_jogo' => round((float) $t->rs_em_jogo, 2),
                'chance'     => round((float) $t->chance, 4),
                'pontuacao'  => round((float) $t->pontuacao, 2),
            ])->values()->all(),
            'numeros'      => $numeros,
            'redigido_por' => $redigidoPor,
        ];

        $resumo = Resumo::query()->where('business_id', $businessId)->whereDate('data', $hoje->toDateString())->first();
        if ($resumo === null) {
            $resumo = Resumo::query()->create($dados + [
                'business_id'   => $businessId,
                'data'          => $hoje->toDateString(),
                'notificado_em' => now(), // aviso no sistema: a tela mostra o resumo no topo
            ]);
        } else {
            if ($resumo->notificado_em === null) {
                $dados['notificado_em'] = now();
            }
            $resumo->update($dados);
        }

        return $resumo;
    }

    /**
     * "Vence hoje: ligar para a gráfica; pagar o aluguel." Até 3 pendências e quantas faltam.
     *
     * @param  list<string>  $pendencias
     */
    public static function linhaDePendencias(array $pendencias): string
    {
        $mostra = array_map(static fn (string $p): string => rtrim(trim($p), '.;'), array_slice($pendencias, 0, 3));
        $resto = count($pendencias) - count($mostra);

        return 'Vence hoje: '.implode('; ', $mostra).($resto > 0 ? ' e mais '.$resto : '').'.';
    }

    /**
     * O texto da regra, puro PHP: a mesma entrada dá o mesmo texto.
     *
     * @param  array<string, float>  $numeros
     * @param  list<Tarefa>  $tarefas
     * @param  list<string>  $avisos  linhas logo depois do bom-dia (resultado da semana, o que o motor fez sozinho)
     */
    public static function textoDaRegra(CarbonImmutable $hoje, array $numeros, array $tarefas, int $total, array $avisos = []): string
    {
        $linhas = ['Bom dia. Decisões de '.$hoje->format('d/m/Y').'.'];
        foreach ($avisos as $aviso) {
            $linhas[] = $aviso;
        }

        $caixa = [];
        if (isset($numeros['inadimplencia_total'])) {
            $caixa[] = 'vencido a receber '.self::brl($numeros['inadimplencia_total']);
        }
        $sazonal = self::fraseSazonal($hoje, $numeros);
        if (isset($numeros['vendas_mes']) && $sazonal === null) {
            $caixa[] = 'vendas do mês '.self::brl($numeros['vendas_mes']);
        }
        if (isset($numeros['furo_caixa_30d'])) {
            $caixa[] = $numeros['furo_caixa_30d'] > 0
                ? 'furo de caixa previsto em 30 dias '.self::brl($numeros['furo_caixa_30d'])
                : 'sem furo de caixa previsto em 30 dias';
        }
        if ($caixa !== []) {
            $linhas[] = 'Caixa: '.implode(' · ', $caixa).'.';
        }
        if ($sazonal !== null) {
            $linhas[] = $sazonal;
        }

        if ($tarefas === []) {
            $linhas[] = 'Nada para decidir hoje.';
        } else {
            foreach ($tarefas as $i => $t) {
                $linhas[] = sprintf('%d. %s (%s em jogo, chance %d%%)', $i + 1, $t->titulo, self::brl((float) $t->rs_em_jogo), (int) round((float) $t->chance * 100));
            }
            $resto = $total - count($tarefas);
            if ($resto > 0) {
                $linhas[] = sprintf('Mais %d para decidir na tela Decisões do dia.', $resto);
            }
        }
        $linhas[] = 'Aprovar não envia nada ao cliente.';

        return implode("\n", $linhas);
    }

    /**
     * "Vendas do mês até ontem (11 dias): R$ X, 12% acima de dezembro de 2025 nos mesmos dias
     * (R$ Y) e 5% abaixo da média dos 3 meses anteriores nos mesmos dias (R$ Z)."
     * Null sem a base do ano passado. Puro PHP, a partir de `numeros`.
     *
     * @param  array<string, float>  $numeros
     */
    public static function fraseSazonal(CarbonImmutable $hoje, array $numeros): ?string
    {
        if (! isset($numeros['vendas_mes_ate_ontem'], $numeros['vendas_dias'], $numeros['vendas_mes_ano_passado']) || $numeros['vendas_mes_ano_passado'] <= 0) {
            return null;
        }
        $mes = $numeros['vendas_mes_ate_ontem'];
        $dias = (int) $numeros['vendas_dias'];
        $anoPassado = $hoje->startOfMonth()->subYearNoOverflow();

        $frase = sprintf(
            'Vendas do mês até ontem (%d %s): %s, %s nos mesmos dias (%s)',
            $dias, $dias === 1 ? 'dia' : 'dias', self::brl($mes),
            self::comparar($mes, $numeros['vendas_mes_ano_passado'], 'de '.self::MESES[$anoPassado->month].' de '.$anoPassado->year),
            self::brl($numeros['vendas_mes_ano_passado']),
        );
        if (isset($numeros['vendas_media_3_meses']) && $numeros['vendas_media_3_meses'] > 0) {
            $frase .= sprintf(
                ' e %s nos mesmos dias (%s)',
                self::comparar($mes, $numeros['vendas_media_3_meses'], 'da média dos 3 meses anteriores'),
                self::brl($numeros['vendas_media_3_meses']),
            );
        }

        return $frase.'.';
    }

    /** "12% acima de dezembro de 2025", "5% abaixo da média...", "no mesmo nível de ...". */
    private static function comparar(float $atual, float $base, string $referencia): string
    {
        $pct = (int) round(($atual - $base) / $base * 100);

        return match (true) {
            $pct > 0 => $pct.'% acima '.$referencia,
            $pct < 0 => abs($pct).'% abaixo '.$referencia,
            default  => 'no mesmo nível '.$referencia,
        };
    }

    /**
     * Números da comparação com a época do ano, da própria empresa. Vazio sem base.
     *
     * @return array<string, float>
     */
    private function numerosSazonais(int $businessId, CarbonImmutable $hoje): array
    {
        try {
            $c = $this->vendas->comparacaoSazonal($businessId, $hoje);
        } catch (\Throwable $e) {
            Log::warning('[forja-motor] comparação de vendas com a época do ano falhou; o resumo segue sem ela', ['business_id' => $businessId, 'erro' => $e->getMessage()]);

            return [];
        }
        if ($c === null) {
            return [];
        }

        $saida = [
            'vendas_mes_ate_ontem'   => round($c['mes'], 2),
            'vendas_dias'            => (float) $c['dias'],
            'vendas_mes_ano_passado' => round($c['ano_passado'], 2),
        ];
        if ($c['media_3_meses'] !== null) {
            $saida['vendas_media_3_meses'] = round($c['media_3_meses'], 2);
        }

        return $saida;
    }

    /** Cartões que o motor aprovou sozinho ontem ("faz e me avisa"), da própria empresa. */
    private static function feitasSozinhoOntem(int $businessId, CarbonImmutable $hoje): int
    {
        $inicio = CarbonImmutable::parse($hoje->subDay()->toDateString(), 'America/Sao_Paulo')->setTimezone((string) config('app.timezone', 'UTC'));
        $fim = $inicio->addDay();
        $n = 0;
        $tarefas = Tarefa::query()
            ->where('business_id', $businessId)
            ->where('status', Tarefa::APROVADA)
            ->where('decidida_em', '>=', $inicio)
            ->where('decidida_em', '<', $fim)
            ->get(['id', 'explicacao']);
        foreach ($tarefas as $t) {
            if (isset(((array) $t->explicacao)['aprovada_por_degrau'])) {
                $n++;
            }
        }

        return $n;
    }

    private static function objetivoLigado(?Politica $politica, string $objetivo): bool
    {
        $ligados = $politica?->objetivos;
        if (! is_array($ligados) || $ligados === []) {
            $ligados = (array) config('projectmgmt.motor.objetivos_ligados', CicloDoMotor::OBJETIVOS);
        }

        return in_array($objetivo, $ligados, true);
    }

    /**
     * Todo número do texto da IA precisa aparecer, igual, no texto da regra
     * (ADR 0496 item 3 + ADR 0497 item 2). Um número a mais, trocado ou reformatado derruba o texto.
     */
    public static function numerosConferem(string $textoIa, string $textoRegra): bool
    {
        $daRegra = array_flip(self::numerosDe($textoRegra));
        foreach (self::numerosDe($textoIa) as $n) {
            if (! isset($daRegra[$n])) {
                return false;
            }
        }

        return true;
    }

    /** @return list<string> */
    public static function numerosDe(string $texto): array
    {
        preg_match_all('/\d+(?:[.,]\d+)*/u', $texto, $m);

        return array_values(array_unique($m[0]));
    }

    /** @return array{0: string, 1: string} texto e quem redigiu */
    private function talvezReescrever(int $businessId, string $textoRegra): array
    {
        if (! (bool) config('projectmgmt.motor.resumo_ia', false)) {
            return [$textoRegra, Resumo::REGRA];
        }

        try {
            // assunto de e-mail no título de um cartão é dado de fora: vai marcado para o modelo
            $ia = $this->redator->reescrever($businessId, DadoDeFora::paraIa($textoRegra));
        } catch (\Throwable $e) {
            Log::warning('[forja-motor] redator do resumo falhou; fica o texto da regra', ['business_id' => $businessId, 'erro' => $e->getMessage()]);

            return [$textoRegra, Resumo::REGRA];
        }

        $ia = trim((string) $ia);
        if ($ia === '' || mb_strlen($ia) > 2 * mb_strlen($textoRegra) + 200) {
            return [$textoRegra, Resumo::REGRA];
        }
        if (! self::numerosConferem($ia, $textoRegra)) {
            Log::info('[forja-motor] texto da IA trazia número fora da regra; fica o texto da regra', ['business_id' => $businessId]);

            return [$textoRegra, Resumo::REGRA];
        }

        return [$ia, Resumo::IA];
    }

    private static function brl(float $v): string
    {
        return 'R$ '.number_format($v, 2, ',', '.');
    }
}
