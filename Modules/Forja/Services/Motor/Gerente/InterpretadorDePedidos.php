<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\InterpretadorDeTrabalhoLongo;

/**
 * Lê, POR REGRA, um pedido do dono ao gerente: lembrete, rotina, vigia, tarefa de trabalho ou
 * trabalho longo em segundo plano ({@see InterpretadorDeTrabalhoLongo}).
 * Puro PHP: a mesma frase e o mesmo relógio dão sempre a mesma leitura. Nada aqui consulta o
 * banco nem executa o que está escrito: a frase é dado, e a leitura só preenche campos.
 *
 * O sistema infere, não pergunta: sem hora, o lembrete vai para as 9h e a rotina para as 8h; sem
 * dia, o lembrete vai para amanhã (ou hoje, se a hora ainda está por vir). O que foi inferido volta
 * em `inferido`, para a resposta dizer ao dono.
 *
 * Exemplos:
 * - "me lembra sexta de ligar pro fornecedor" → lembrete, sexta às 9h, "ligar pro fornecedor";
 * - "todo dia 5 me mostra quem está devendo" → rotina mensal no dia 5 às 8h, "quem está devendo";
 * - "avisa se a lona baixar de 10 rolos" → vigia de estoque, produto "lona", abaixo de 10;
 * - "cobra todos os vencidos acima de 30 dias" → tarefa de cobrança em lote, 30 dias ou mais.
 */
final class InterpretadorDePedidos
{
    public const HORA_LEMBRETE = '09:00';

    public const HORA_ROTINA = '08:00';

    /** Palavras de cortesia antes do pedido ("por favor, me lembra..."). */
    private const CORTESIA = '(?:(?:por favor|pode|podes|poderia|consegue|quero|queria|preciso|vamos|bora|gerente|motor|jana|ok|entao|agora|oi|ola|ei)\s+)*(?:que\s+)?(?:voce\s+)?';

    private const DIA = '(segunda|terca|quarta|quinta|sexta|sabado|domingo)';

    private const NUM_DIA = ['segunda' => 1, 'terca' => 2, 'quarta' => 3, 'quinta' => 4, 'sexta' => 5, 'sabado' => 6, 'domingo' => 7];

    private const VERBO_DE_AVISO = '(?:lembra|lembre|lembrar|mostra|mostre|mostrar|manda|mande|mandar|envia|envie|enviar|traz|traga|trazer|avisa|avise|avisar|lista|liste|listar|resume|resuma)';

    /** Um ou mais dias da semana em seguida: "segunda", "segundas e quintas", "segunda quarta e sexta feira". */
    private const DIAS_EM_SEGUIDA = '(?:segunda|terca|quarta|quinta|sexta|sabado|domingo)s?(?:\\s+feiras?)?(?:\\s+(?:e\\s+)?(?:segunda|terca|quarta|quinta|sexta|sabado|domingo)s?(?:\\s+feiras?)?)*';

    private const RECORRENCIA = '/\\b(?:todo\\s+dia|todos\\s+os\\s+dias|diariamente|toda\\s+(?:manha|tarde|noite|semana)|todas\\s+as\\s+(?:manhas|tardes|noites|semanas)|semanalmente|todo\\s+mes|todos\\s+os\\s+meses|mensalmente|todo\\s+inicio\\s+de\\s+mes|dias\\s+uteis|de\\s+segunda\\s+a\\s+sexta|(?:toda|todo|todas\\s+as|todos\\s+os)\\s+'.self::DIAS_EM_SEGUIDA.')\\b/';

    /**
     * @return array<string, mixed>|null  null = não é pedido ao gerente. Senão `tipo` (lembrete,
     *   rotina, vigia, tarefa, trabalho_longo) e os campos de cada tipo; `erro` quando é pedido mas falta algo.
     */
    public static function ler(string $frase, CarbonImmutable $agora): ?array
    {
        $agora = $agora->setTimezone(Agenda::FUSO);
        $t = self::normalizar($frase);
        $corpo = (string) preg_replace('/^'.self::CORTESIA.'/', '', $t);

        if (self::ehVigia($corpo)) {
            return self::vigia($frase, $corpo);
        }
        if (preg_match(self::RECORRENCIA, $corpo) === 1 && preg_match('/\b'.self::VERBO_DE_AVISO.'\b/', $corpo) === 1) {
            return self::rotina($frase, $corpo);
        }
        if (self::ehLembrete($corpo)) {
            return self::lembrete($frase, $corpo, $agora);
        }
        // Por último o trabalho longo (onda C, US-FORJA-017): "levanta os clientes que pararam de comprar...".
        return self::tarefa($corpo) ?? InterpretadorDeTrabalhoLongo::ler($frase);
    }

    /** O tipo do pedido, sem montar os campos (para a conversa escolher a intenção). */
    public static function tipo(string $frase): ?string
    {
        $r = self::ler($frase, CarbonImmutable::now(Agenda::FUSO));

        return $r === null ? null : (string) $r['tipo'];
    }

    /**
     * Minúsculas, sem acento, só letras, dígitos e espaço. Antes: "14:30" → "14h30", "19/12" →
     * "dia 19 mes 12", "5.000" → "5000" e "10,5" → "10p5" (decimal), para não confundir hora,
     * data e valor depois que a pontuação some.
     */
    public static function normalizar(string $texto): string
    {
        $t = (string) preg_replace('/\b(\d{1,2}):(\d{2})\b/u', '$1h$2', $texto);
        $t = (string) preg_replace('/\b(\d{1,2})\/(\d{1,2})(?:\/\d{2,4})?\b/u', 'dia $1 mes $2', $t);
        while (preg_match('/(\d)\.(\d{3})(?!\d)/u', $t) === 1) {
            $t = (string) preg_replace('/(\d)\.(\d{3})(?!\d)/u', '$1$2', $t);
        }
        $t = (string) preg_replace('/(\d),(\d)/u', '$1p$2', $t);
        $t = Str::lower(Str::ascii($t));
        $t = (string) preg_replace('/[^a-z0-9\s]+/', ' ', $t);

        return trim((string) preg_replace('/\s+/', ' ', $t));
    }

    // ---------------------------------------------------------------- tipos

    private static function ehVigia(string $c): bool
    {
        return preg_match('/^(?:me\s+)?(?:avisa|avise|avisar|alerta|alerte|alertar)(?:\s+me)?\s+(?:se|quando|caso|assim\s+que)\b/', $c) === 1
            || preg_match('/^(?:fica|fique|ficar)\s+de\s+olho\b/', $c) === 1
            || preg_match('/^(?:vigia|vigie|vigiar|monitora|monitore|monitorar)\b/', $c) === 1;
    }

    private static function ehLembrete(string $c): bool
    {
        return preg_match('/^(?:me\s+)?(?:lembra|lembre|lembrar|lembrete)\b/', $c) === 1
            || preg_match('/^(?:cria|crie|criar|anota|anote|anotar|coloca|coloque|agenda|agende|marca|marque)\s+(?:um\s+)?lembrete\b/', $c) === 1
            || (preg_match('/^(?:me\s+(?:avisa|avise)|(?:avisa|avise)\s+me)\b/', $c) === 1 && self::temData($c));
    }

    private static function temData(string $c): bool
    {
        return preg_match('/\b(?:hoje|amanha|depois\s+de\s+amanha|semana\s+que\s+vem|'.self::DIA.'|dia\s+\d{1,2}|daqui\s+a|em\s+\d+\s+(?:minutos?|horas?|dias?))\b/', $c) === 1
            || self::hora($c) !== null;
    }

    /** @return array<string, mixed> */
    private static function lembrete(string $frase, string $c, CarbonImmutable $agora): array
    {
        $inferido = [];
        $hora = self::hora($c);
        $relativo = null;
        if (preg_match('/\b(?:em|daqui\s+a)\s+(\d{1,3})\s+(minutos?|horas?|dias?)\b/', $c, $m) === 1) {
            $n = max(1, (int) $m[1]);
            $relativo = match (true) {
                str_starts_with($m[2], 'minuto') => $agora->addMinutes($n),
                str_starts_with($m[2], 'hora')   => $agora->addHours($n),
                default                          => $agora->addDays($n)->setTime(...self::hm($hora ?? self::HORA_LEMBRETE)),
            };
        }

        if ($relativo !== null) {
            $em = $relativo->second(0);
        } else {
            $dia = self::dataDoLembrete($c, $agora);
            if ($hora === null) {
                $hora = self::HORA_LEMBRETE;
                $inferido[] = 'hora';
            }
            if ($dia === null) {
                $hoje = $agora->setTime(...self::hm($hora));
                $dia = $hoje->greaterThan($agora) ? $agora : $agora->addDay();
                $inferido[] = 'dia';
            }
            $em = $dia->setTime(...self::hm($hora));
            // "sexta" dita na sexta, já depois da hora: a próxima sexta.
            if ($em->lessThanOrEqualTo($agora) && preg_match('/\b'.self::DIA.'\b/', $c) === 1 && ! str_contains($c, 'hoje')) {
                $em = $em->addWeek();
            }
        }

        $texto = self::conteudo($frase, $c, [
            '/^(?:me\s+)?(?:lembra|lembre|lembrar)(?:\s+me)?\b/',
            '/^(?:cria|crie|criar|anota|anote|anotar|coloca|coloque|agenda|agende|marca|marque)\s+(?:um\s+)?lembrete\b/',
            '/^lembrete\b/',
            '/^(?:me\s+(?:avisa|avise)|(?:avisa|avise)\s+me)\b/',
        ]);
        $agenda = ['tipo' => 'uma_vez', 'em' => $em->format('Y-m-d H:i')];
        $saida = ['tipo' => 'lembrete', 'agenda' => $agenda, 'texto' => $texto, 'inferido' => $inferido];
        if ($texto === '') {
            $saida['erro'] = 'sem_texto';
        } elseif ($em->lessThanOrEqualTo($agora)) {
            $saida['erro'] = 'ja_passou';
        }

        return $saida;
    }

    /** @return array<string, mixed> */
    private static function rotina(string $frase, string $c): array
    {
        $inferido = [];
        $hora = self::hora($c);
        $padrao = null;
        if (preg_match('/\btoda(?:s\s+as)?\s+manhas?\b/', $c) === 1) {
            $padrao = '08:00';
        } elseif (preg_match('/\btoda(?:s\s+as)?\s+tardes?\b/', $c) === 1) {
            $padrao = '14:00';
        } elseif (preg_match('/\btoda(?:s\s+as)?\s+noites?\b/', $c) === 1) {
            $padrao = '19:00';
        }
        if ($hora === null) {
            $hora = $padrao ?? self::HORA_ROTINA;
            if ($padrao === null) {
                $inferido[] = 'hora';
            }
        }

        if (preg_match('/\btodo\s+dia\s+(\d{1,2})\b|\btodo\s+mes\s+(?:no\s+)?dia\s+(\d{1,2})\b|\bdia\s+(\d{1,2})\s+de\s+todo\s+mes\b/', $c, $m) === 1) {
            $grupos = array_filter(array_slice($m, 1), static fn (string $g): bool => $g !== '');
            $dia = (int) (reset($grupos) ?: '1');
            $agenda = ['tipo' => 'mensal', 'dia' => min(31, max(1, $dia)), 'hora' => $hora];
        } elseif (preg_match('/\b(?:dias\s+uteis|de\s+segunda\s+a\s+sexta|todo\s+dia\s+util)\b/', $c) === 1) {
            $agenda = ['tipo' => 'semanal', 'dias' => [1, 2, 3, 4, 5], 'hora' => $hora];
        } elseif (preg_match('/\b(?:toda|todo|todas\s+as|todos\s+os)\s+'.self::DIAS_EM_SEGUIDA.'/', $c, $m) === 1) {
            preg_match_all('/\b'.self::DIA.'/', $m[0], $todos);
            $dias = array_values(array_unique(array_map(static fn (string $d): int => self::NUM_DIA[$d], $todos[1])));
            sort($dias);
            $agenda = ['tipo' => 'semanal', 'dias' => $dias, 'hora' => $hora];
        } elseif (preg_match('/\b(?:toda\s+semana|todas\s+as\s+semanas|semanalmente)\b/', $c) === 1) {
            $agenda = ['tipo' => 'semanal', 'dias' => [1], 'hora' => $hora];
            $inferido[] = 'dia';
        } elseif (preg_match('/\b(?:todo\s+mes|todos\s+os\s+meses|mensalmente|todo\s+inicio\s+de\s+mes)\b/', $c) === 1) {
            $agenda = ['tipo' => 'mensal', 'dia' => 1, 'hora' => $hora];
            $inferido[] = 'dia';
        } else {
            $agenda = ['tipo' => 'diaria', 'hora' => $hora];
        }

        $texto = self::conteudo($frase, $c, [
            '/^(?:me\s+)?'.self::VERBO_DE_AVISO.'(?:\s+me)?\b/',
        ]);
        $saida = ['tipo' => 'rotina', 'agenda' => $agenda, 'texto' => $texto, 'inferido' => $inferido];
        if ($texto === '') {
            $saida['erro'] = 'sem_texto';
        }

        return $saida;
    }

    /** @return array<string, mixed> */
    private static function vigia(string $frase, string $c): array
    {
        $resto = (string) preg_replace('/^(?:(?:me\s+)?(?:avisa|avise|avisar|alerta|alerte|alertar)(?:\s+me)?|(?:fica|fique|ficar)\s+de\s+olho(?:\s+e\s+me\s+(?:avisa|avise))?|vigia|vigie|vigiar|monitora|monitore|monitorar)\s+(?:se|quando|caso|assim\s+que)?\s*/', '', $c);
        $base = ['tipo' => 'vigia'];

        // Cliente com conta vencida: "se o João atrasar", "quando a Gráfica Alfa tiver conta vencida".
        $verboCliente = '/\b(?:atrasar|atrasa|atrasou|vencer|ficar\s+devendo|estiver\s+devendo|tiver\s+(?:conta|titulo|boleto|parcela)s?\s+vencid[oa]s?|nao\s+pagar|nao\s+pagou|ficar\s+inadimplente)\b/';
        if (preg_match($verboCliente, $resto, $m, PREG_OFFSET_CAPTURE) === 1) {
            $alvo = trim(substr($resto, 0, (int) $m[0][1]));
            $alvo = (string) preg_replace('/^(?:(?:o|a|os|as)\s+)?(?:(?:boleto|titulo|conta|parcela|fatura)s?\s+(?:do|da|de|dos|das)\s+)?(?:(?:o|a)\s+)?(?:cliente\s+)?/', '', $alvo);
            $saida = $base + ['fonte' => 'cliente_vencido', 'alvo' => self::reacentuar($frase, $alvo), 'alvo_normalizado' => $alvo];

            return $alvo === '' ? $saida + ['erro' => 'sem_alvo'] : $saida;
        }

        // Estoque de um produto: "se a lona baixar de 10 rolos", "quando o papel couché zerar".
        $comparador = '/\b(baixar\s+(?:de|para)|ficar\s+(?:abaixo\s+de|com\s+menos\s+de)|estiver\s+(?:abaixo\s+de|com\s+menos\s+de)|for\s+menor\s+que|cair\s+(?:abaixo\s+de|para|de)|tiver\s+menos\s+de|abaixo\s+de|menos\s+de|chegar\s+(?:a|em)|zerar|acabar|esgotar)\b/';
        $ehVencido = preg_match('/\b(?:vencido|vencidos|inadimplencia|a\s+receber)\b/', $resto) === 1;
        if (! $ehVencido && preg_match($comparador, $resto, $m, PREG_OFFSET_CAPTURE) === 1) {
            $verbo = $m[1][0];
            $antes = trim(substr($resto, 0, (int) $m[0][1]));
            $depois = trim(substr($resto, (int) $m[0][1] + strlen($m[0][0])));
            $produto = (string) preg_replace('/^(?:(?:o|a|os|as)\s+)?(?:(?:estoque|saldo|quantidade)\s+(?:de|do|da|dos|das)\s+)?/', '', $antes);
            $produto = trim((string) preg_replace('/\s+(?:tiver|ficar|estiver|for)$/', '', $produto));
            $zera = in_array($verbo, ['zerar', 'acabar', 'esgotar'], true);
            $limite = $zera ? 0.0 : self::numero($depois);
            $unidade = '';
            if (! $zera && preg_match('/^\d+(?:p\d+)?(?:\s+mil)?\s+([a-z]+)/', $depois, $u) === 1 && ! in_array($u[1], ['e', 'ou', 'me', 'por', 'pra', 'para'], true)) {
                $unidade = $u[1];
            }
            $comparacao = $zera || str_starts_with($verbo, 'chegar') ? '<=' : '<';
            $saida = $base + ['fonte' => 'estoque', 'alvo' => self::reacentuar($frase, $produto), 'alvo_normalizado' => $produto, 'limite' => $limite ?? 0.0, 'comparacao' => $comparacao, 'unidade' => $unidade];
            if ($produto === '') {
                return $saida + ['erro' => 'sem_alvo'];
            }

            return $limite === null ? $saida + ['erro' => 'sem_limite'] : $saida;
        }

        // Vencido total: "se o vencido a receber passar de 5 mil".
        if ($ehVencido && preg_match('/\b(?:passar|passa|ficar\s+acima|estiver\s+acima|for\s+maior|subir|chegar|ultrapassar)\s+(?:de|que|a|para|em)?\s*(.*)$/', $resto, $m) === 1) {
            $limite = self::numero($m[1]);
            $saida = $base + ['fonte' => 'vencido_total', 'alvo' => '', 'alvo_normalizado' => '', 'limite' => $limite ?? 0.0, 'comparacao' => '>'];

            return $limite === null || $limite <= 0 ? $saida + ['erro' => 'sem_limite'] : $saida;
        }

        return $base + ['erro' => 'nao_entendi'];
    }

    /** @return array<string, mixed>|null */
    private static function tarefa(string $c): ?array
    {
        if (str_contains($c, 'maior')) {
            return null;
        }
        $lote = preg_match('/^(?:organiza|organize|organizar|faz|faca|fazer|monta|monte|montar|prepara|prepare|preparar|toca|toque|tocar|cuida|cuide|cuidar)\s+(?:d?[ao]s?\s+)?cobrancas?\b/', $c) === 1
            || preg_match('/^(?:cobra|cobre|cobrar|cobrem)\s+(?:todos|todas|todo\s+mundo|geral|(?:os|as)\s+(?:vencidos|devedores|inadimplentes|atrasados|clientes\s+(?:atrasados|vencidos|devendo))|quem\s+(?:esta|ta|anda)\s+devendo|quem\s+deve|quem\s+(?:esta|ta)\s+atrasado)\b/', $c) === 1;
        if (! $lote) {
            return null;
        }
        $dias = 0;
        if (preg_match('/\b(?:mais\s+de|acima\s+de|ha\s+mais\s+de|com\s+mais\s+de|de\s+mais\s+de|passou\s+de|apos|depois\s+de)\s+(\d{1,3})\s+dias?\b/', $c, $m) === 1
            || preg_match('/\b(\d{1,3})\s+dias?\b/', $c, $m) === 1) {
            $dias = min(365, (int) $m[1]);
        }

        return ['tipo' => 'tarefa', 'receita' => 'cobrar_vencidos', 'dias_minimos' => $dias];
    }

    // ---------------------------------------------------------------- partes

    /** "às 8h", "8h30", "às 14", "14 horas", "3 da tarde", "meio dia", "de manhã" → "HH:MM". */
    private static function hora(string $c): ?string
    {
        $h = null;
        $min = 0;
        if (preg_match('/\b(?:as\s+)?(\d{1,2})\s+da\s+(manha|tarde|noite)\b/', $c, $m) === 1) {
            $h = (int) $m[1] + ($m[2] !== 'manha' && (int) $m[1] < 12 ? 12 : 0);
        } elseif (preg_match('/\b(\d{1,2})h(\d{2})?\b/', $c, $m) === 1) {
            $h = (int) $m[1];
            $min = (int) ($m[2] ?? 0);
        } elseif (preg_match('/\b(?:as|pelas|la\s+pelas)\s+(\d{1,2})(?:\s+horas?)?\b(?!\s+(?:dias?|minutos?|mes))/', $c, $m) === 1) {
            $h = (int) $m[1];
        } elseif (preg_match('/\b(\d{1,2})\s+horas?\b/', $c, $m) === 1 && preg_match('/\b(?:em|daqui\s+a)\s+\d{1,2}\s+horas?\b/', $c) !== 1) {
            $h = (int) $m[1];
        }
        if ($h !== null) {
            return $h <= 23 && $min <= 59 ? sprintf('%02d:%02d', $h, $min) : null;
        }
        if (preg_match('/\bmeio\s+dia\b/', $c) === 1) {
            return '12:00';
        }
        if (preg_match('/\b(?:de|pela|cedo\s+de)\s+manha\b/', $c) === 1) {
            return '08:00';
        }
        if (preg_match('/\b(?:a|de|pela)\s+tarde\b/', $c) === 1) {
            return '14:00';
        }
        if (preg_match('/\b(?:a|de|pela)\s+noite\b/', $c) === 1) {
            return '19:00';
        }
        if (preg_match('/\bfim\s+do\s+dia\b/', $c) === 1) {
            return '18:00';
        }

        return null;
    }

    private static function dataDoLembrete(string $c, CarbonImmutable $agora): ?CarbonImmutable
    {
        $hoje = $agora->startOfDay();
        if (preg_match('/\bdepois\s+de\s+amanha\b/', $c) === 1) {
            return $hoje->addDays(2);
        }
        if (preg_match('/\bamanha\b/', $c) === 1) {
            return $hoje->addDay();
        }
        if (preg_match('/\bhoje\b|\bfim\s+do\s+dia\b/', $c) === 1) {
            return $hoje;
        }
        if (preg_match('/\bsemana\s+que\s+vem\b|\bproxima\s+semana\b/', $c) === 1 && preg_match('/\b'.self::DIA.'\b/', $c) !== 1) {
            return $hoje->addDays(8 - (int) $hoje->dayOfWeekIso);
        }
        if (preg_match('/\bdia\s+(\d{1,2})(?:\s+mes\s+(\d{1,2}))?\b/', $c, $m) === 1) {
            $dia = (int) $m[1];
            if (isset($m[2])) {
                $mes = (int) $m[2];
                if ($mes < 1 || $mes > 12 || $dia < 1 || $dia > 31) {
                    return null;
                }
                $d = $hoje->setDate((int) $hoje->year, $mes, min($dia, (int) $hoje->setDate((int) $hoje->year, $mes, 1)->daysInMonth));

                return $d->lessThan($hoje) ? $d->addYearNoOverflow() : $d;
            }
            if ($dia < 1 || $dia > 31) {
                return null;
            }
            $d = $hoje->setDate((int) $hoje->year, (int) $hoje->month, min($dia, (int) $hoje->daysInMonth));
            if ($d->lessThan($hoje)) {
                $prox = $hoje->startOfMonth()->addMonthNoOverflow();
                $d = $prox->setDate((int) $prox->year, (int) $prox->month, min($dia, (int) $prox->daysInMonth));
            }

            return $d;
        }
        if (preg_match('/\b'.self::DIA.'\b/', $c, $m) === 1) {
            $alvo = self::NUM_DIA[$m[1]];
            $faltam = ($alvo - (int) $hoje->dayOfWeekIso + 7) % 7;
            if (preg_match('/\b(?:semana\s+que\s+vem|proxima\s+semana)\b/', $c) === 1 && $faltam === 0) {
                $faltam = 7;
            }

            return $hoje->addDays($faltam);
        }

        return null;
    }

    /**
     * O que lembrar ou mostrar: a frase sem a cortesia, o verbo do pedido, a data e a hora, com
     * as letras e acentos que o dono escreveu.
     *
     * @param  list<string>  $verbos
     */
    private static function conteudo(string $frase, string $c, array $verbos): string
    {
        $resto = $c;
        $tirar = [
            '/\btodo\s+dia\s+\d{1,2}\b|\btodo\s+mes\s+(?:no\s+)?dia\s+\d{1,2}\b|\bdia\s+\d{1,2}\s+de\s+todo\s+mes\b/',
            self::RECORRENCIA,
            '/\b(?:as\s+)?\d{1,2}\s+da\s+(?:manha|tarde|noite)\b/',
            '/\b(?:em|daqui\s+a)\s+\d{1,3}\s+(?:minutos?|horas?|dias?)\b/',
            '/\b(?:no\s+|na\s+|nesta\s+|nessa\s+|proxima\s+|proximo\s+)?(?:depois\s+de\s+amanha|amanha|hoje|'.self::DIA.')(?:\s+feiras?)?(?:\s+que\s+vem)?\b/',
            '/\b(?:no\s+)?dia\s+\d{1,2}(?:\s+mes\s+\d{1,2})?\b/',
            '/\b(?:semana\s+que\s+vem|proxima\s+semana)\b/',
            '/\b(?:as|a|pelas|la\s+pelas)?\s*\d{1,2}h(?:\d{2})?\b/',
            '/\b(?:as|pelas|la\s+pelas)\s+\d{1,2}(?:\s+horas?)?\b/',
            '/\b\d{1,2}\s+horas?\b/',
            '/\b(?:ao\s+)?meio\s+dia\b|\b(?:de|pela|a)\s+(?:manha|tarde|noite)\b|\b(?:no\s+)?fim\s+do\s+dia\b/',
        ];
        foreach ($tirar as $re) {
            $resto = trim((string) preg_replace('/\s+/', ' ', (string) preg_replace($re, ' ', $resto)));
        }
        $resto = (string) preg_replace('/^'.self::CORTESIA.'/', '', $resto);
        foreach ($verbos as $re) {
            $resto = trim((string) preg_replace($re, '', $resto));
        }
        $resto = trim((string) preg_replace('/^(?:(?:de|que|para|pra|pro|sobre|a|o|as|os)\s+)+/', '', $resto));
        $resto = trim((string) preg_replace('/\s+(?:por\s+favor|ok|obrigado|obrigada)$/', '', $resto));

        return self::reacentuar($frase, $resto);
    }

    /**
     * Devolve o trecho com as palavras originais do dono (acentos e maiúsculas), achando a mesma
     * sequência de palavras na frase. Se não achar, fica o trecho sem acento.
     */
    private static function reacentuar(string $frase, string $trecho): string
    {
        if ($trecho === '') {
            return '';
        }
        $originais = [];
        $normais = [];
        foreach (preg_split('/[^\p{L}\p{N}]+/u', $frase) ?: [] as $p) {
            if ($p === '') {
                continue;
            }
            $n = (string) preg_replace('/[^a-z0-9]+/', '', Str::lower(Str::ascii($p)));
            if ($n === '') {
                continue;
            }
            $originais[] = $p;
            $normais[] = $n;
        }
        $alvo = explode(' ', $trecho);
        $k = count($alvo);
        for ($i = 0; $i + $k <= count($normais); $i++) {
            if (array_slice($normais, $i, $k) === $alvo) {
                return implode(' ', array_slice($originais, $i, $k));
            }
        }

        return $trecho;
    }

    /** "10" → 10.0; "5 mil" → 5000.0; "10p5" → 10.5; nada → null. */
    private static function numero(string $texto): ?float
    {
        if (preg_match('/\b(\d+)(?:p(\d+))?(?:\s+(mil))?\b/', $texto, $m) !== 1) {
            return null;
        }
        $v = (float) ($m[1].(isset($m[2]) && $m[2] !== '' ? '.'.$m[2] : ''));

        return isset($m[3]) ? $v * 1000 : $v;
    }

    /** @return array{0: int, 1: int} */
    private static function hm(string $hhmm): array
    {
        [$h, $m] = Agenda::horaMinuto($hhmm);

        return [$h ?? 9, $m];
    }
}
