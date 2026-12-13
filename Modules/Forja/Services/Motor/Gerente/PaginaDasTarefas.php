<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Entities\Motor\Trabalho;
use Modules\Forja\Services\Motor\Gerente\Receitas\AvisoReceita;
use Modules\Forja\Services\Motor\Gerente\Receitas\CobrarVencidosReceita;
use Modules\Forja\Services\Motor\Gerente\Receitas\ReporEstoqueReceita;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\TrabalhoLongoReceita;

/**
 * A página "Tarefas" do gerente (/forja/motor/tarefas, US-FORJA-014, onda B): as tarefas em
 * seções na ordem "Precisa de você", "Trabalhando", "Parado" e "Feito" (só as recentes), cada uma
 * com o próximo passo numa linha e, no detalhe, um resumo curto, os passos com marca
 * (✓ feito, ✱ em andamento, ○ por fazer), o que espera o dono e o histórico do que mudou.
 *
 * O histórico não tem tabela própria: sai do que a tarefa já guarda (quando nasceu, a data de
 * cada passo feito, quando terminou e o estado de agora, com a última mudança). Só leitura:
 * marcar "Já fiz", parar e retomar seguem nas rotas de sempre ({@see TrabalhosDoGerente}).
 *
 * Tier 0: toda consulta filtra `business_id` explícito.
 */
final class PaginaDasTarefas
{
    /** As seções, na ordem da tela. */
    public const SECOES = [
        Trabalho::PRECISA_DE_VOCE => 'Precisa de você',
        Trabalho::TRABALHANDO     => 'Trabalhando',
        Trabalho::PARADO          => 'Parado',
        Trabalho::FEITO           => 'Feito',
    ];

    /** O "projeto" de cada tarefa é o tipo dela (a receita): agrupador secundário da página. */
    public const PROJETOS = [
        CobrarVencidosReceita::TIPO => 'Cobrança de vencidos',
        ReporEstoqueReceita::TIPO   => 'Reposição de estoque',
        AvisoReceita::TIPO          => 'Lembretes, rotinas e vigias',
        TrabalhoLongoReceita::TIPO  => 'Trabalhos longos',
    ];

    public const MARCA_FEITO = '✓';
    public const MARCA_EM_ANDAMENTO = '✱';
    public const MARCA_POR_FAZER = '○';

    public function __construct(private readonly TrabalhosDoGerente $trabalhos) {}

    /**
     * @return array{secoes: list<array{chave: string, rotulo: string, total: int, tarefas: list<array<string, mixed>>}>, precisam_de_voce: int, total: int, feito_dias: int}
     */
    public function montar(int $businessId, CarbonImmutable $hoje): array
    {
        $lista = $this->trabalhos->daTela($businessId, $hoje);
        $aDecidir = $this->cartoesADecidir($businessId, $lista->all());
        $porEstado = array_fill_keys(array_keys(self::SECOES), []);
        foreach ($lista as $t) {
            $porEstado[(string) $t->estado][] = $this->tarefa($t, $aDecidir);
        }

        $secoes = [];
        foreach (self::SECOES as $chave => $rotulo) {
            $secoes[] = ['chave' => $chave, 'rotulo' => $rotulo, 'total' => count($porEstado[$chave]), 'tarefas' => $porEstado[$chave]];
        }

        return [
            'secoes'           => $secoes,
            'precisam_de_voce' => count($porEstado[Trabalho::PRECISA_DE_VOCE]),
            'total'            => $lista->count(),
            'feito_dias'       => TrabalhosDoGerente::diasDoFeito(),
        ];
    }

    /**
     * A tarefa como a página mostra: o que a seção de /forja/motor já mostra, mais a linha da
     * lista, o resumo, o projeto, os passos com marca, o que espera o dono e o histórico.
     *
     * @param  array<int, true>  $aDecidir  ids dos cartões que ainda esperam decisão
     * @return array<string, mixed>
     */
    public function tarefa(Trabalho $t, array $aDecidir = []): array
    {
        $base = $this->trabalhos->paraTela($t);
        $guardados = (array) $t->passos;
        $atual = Passos::atual($guardados);
        $tipo = (string) $t->tipo;

        $passos = [];
        foreach ($base['passos'] as $i => $p) {
            $feito = $p['estado'] === Passos::FEITO;
            $passos[] = $p + [
                'marca'    => $feito ? self::MARCA_FEITO : ($i === $atual ? self::MARCA_EM_ANDAMENTO : self::MARCA_POR_FAZER),
                'atual'    => $i === $atual,
                'feito_em' => $feito ? self::noFuso($guardados[$i]['feito_em'] ?? null) : null,
            ];
        }

        $espera = null;
        if ($t->estado === Trabalho::PRECISA_DE_VOCE && ! TrabalhosDoGerente::paradoPeloDono($t) && $atual !== null) {
            $cartoes = array_values(array_filter(
                $base['passos'][$atual]['cartoes'],
                static fn (int $id): bool => isset($aDecidir[$id]),
            ));
            $espera = [
                'pergunta'          => (string) $t->proxima_acao,
                'cartoes'           => $cartoes,
                'pode_marcar_feito' => (bool) $base['pode_marcar_feito'],
            ];
        }

        // array_merge, e não `+`: `paraTela` já traz `passos` sem marca, e é a versão com marca que vale.
        return array_merge($base, [
            'rotulo_estado'  => self::SECOES[(string) $t->estado] ?? (string) $t->estado,
            'linha'          => self::linha($t),
            'resumo'         => self::resumo($t),
            'projeto'        => isset(self::PROJETOS[$tipo]) ? ['chave' => $tipo, 'rotulo' => self::PROJETOS[$tipo]] : null,
            'passos'         => $passos,
            'passos_feitos'  => count(array_filter($passos, static fn (array $p): bool => $p['estado'] === Passos::FEITO)),
            'espera_o_dono'  => $espera,
            'historico'      => self::historico($t),
            'mudou_em'       => self::noFuso($t->updated_at?->toIso8601String()),
        ]);
    }

    /** A segunda linha da lista: a pergunta que espera o dono, o próximo passo, o motivo ou o resultado. */
    public static function linha(Trabalho $t): string
    {
        return match ((string) $t->estado) {
            Trabalho::PARADO => self::comPonto((string) ($t->motivo ?? 'Parado.')),
            Trabalho::FEITO  => self::comPonto((string) ($t->resultado ?? 'Feito.')),
            default          => self::comPonto((string) $t->proxima_acao),
        };
    }

    /** Uma ou duas frases: de onde veio a tarefa e em que pé está. */
    public static function resumo(Trabalho $t): string
    {
        $pedido = $t->pedido !== null && trim($t->pedido) !== '' ? trim($t->pedido) : null;
        $origem = match ((string) $t->origem) {
            Trabalho::ORIGEM_CONVERSA => $pedido !== null ? 'Você pediu na conversa: "'.$pedido.'".' : 'Você pediu na conversa.',
            Trabalho::ORIGEM_CARTAO   => 'Nasceu do cartão que você aprovou.',
            Trabalho::ORIGEM_ROTINA   => $pedido !== null ? 'Aviso do que você pediu: "'.$pedido.'".' : 'Aviso de um lembrete, rotina ou vigia seu.',
            default                   => '',
        };
        $agora = match ((string) $t->estado) {
            Trabalho::PRECISA_DE_VOCE => 'Agora espera você: '.self::comPonto((string) $t->proxima_acao),
            Trabalho::PARADO          => TrabalhosDoGerente::paradoPeloDono($t)
                ? 'Você parou esta tarefa: o gerente não mexe nela até você retomar.'
                : 'Parou: '.self::comPonto((string) ($t->motivo ?? 'Sem motivo registrado')),
            Trabalho::FEITO => 'Terminou: '.self::comPonto((string) ($t->resultado ?? 'Feito')),
            default         => self::comPonto((string) $t->proxima_acao),
        };

        return trim($origem.' '.$agora);
    }

    /**
     * O que mudou e quando, do mais novo para o mais velho, derivado do que a tarefa guarda:
     * quando nasceu, cada passo feito (com o resultado), quando passou a esperar o dono ou parou
     * (a última mudança) e quando terminou.
     *
     * @return list<array{quando: string, texto: string}>
     */
    public static function historico(Trabalho $t): array
    {
        $itens = [];
        $criada = self::noFuso($t->created_at?->toIso8601String());
        if ($criada !== null) {
            $itens[] = ['quando' => $criada, 'texto' => match ((string) $t->origem) {
                Trabalho::ORIGEM_CONVERSA => 'Tarefa criada a partir do seu pedido na conversa.',
                Trabalho::ORIGEM_CARTAO   => 'Tarefa criada a partir do cartão que você aprovou.',
                Trabalho::ORIGEM_ROTINA   => 'Tarefa criada por um lembrete, rotina ou vigia seu.',
                default                   => 'Tarefa criada.',
            }, 'ordem' => 0];
        }

        $ultimoFeito = $criada;
        foreach ((array) $t->passos as $i => $p) {
            $quando = ($p['estado'] ?? null) === Passos::FEITO ? self::noFuso($p['feito_em'] ?? null) : null;
            if ($quando === null) {
                continue;
            }
            $resultado = isset($p['resultado']) && $p['resultado'] !== '' ? (string) $p['resultado'] : 'Feito.';
            $itens[] = ['quando' => $quando, 'texto' => self::semPonto((string) ($p['texto'] ?? 'Passo')).': '.self::comPonto($resultado), 'ordem' => 10 + $i];
            if ($ultimoFeito === null || $quando > $ultimoFeito) {
                $ultimoFeito = $quando;
            }
        }

        $mudou = self::noFuso($t->updated_at?->toIso8601String()) ?? $ultimoFeito;
        if ($t->estado === Trabalho::PARADO && $mudou !== null) {
            $itens[] = ['quando' => $mudou, 'texto' => TrabalhosDoGerente::paradoPeloDono($t)
                ? 'Você parou a tarefa.'
                : 'Parou: '.self::comPonto((string) ($t->motivo ?? 'Sem motivo registrado')), 'ordem' => 1000];
        } elseif ($t->estado === Trabalho::PRECISA_DE_VOCE && $ultimoFeito !== null) {
            $itens[] = ['quando' => $ultimoFeito, 'texto' => 'Passou a esperar você: '.self::comPonto((string) $t->proxima_acao), 'ordem' => 1000];
        } elseif ($t->estado === Trabalho::FEITO) {
            $concluida = self::noFuso($t->concluido_em?->toIso8601String()) ?? $mudou;
            if ($concluida !== null) {
                $itens[] = ['quando' => $concluida, 'texto' => 'Tarefa concluída: '.self::comPonto((string) ($t->resultado ?? 'Feito')), 'ordem' => 1000];
            }
        }

        // Mais novo primeiro; no mesmo instante, o que aconteceu depois (pela ordem dos passos) vem antes.
        usort($itens, static fn (array $a, array $b): int => [$b['quando'], $b['ordem']] <=> [$a['quando'], $a['ordem']]);

        return array_map(static fn (array $x): array => ['quando' => $x['quando'], 'texto' => $x['texto']], $itens);
    }

    /**
     * Dos cartões ligados às tarefas, os que ainda esperam decisão do dono (proposta), numa
     * consulta só, filtrada pela empresa.
     *
     * @param  list<Trabalho>  $lista
     * @return array<int, true>
     */
    private function cartoesADecidir(int $businessId, array $lista): array
    {
        $ids = [];
        foreach ($lista as $t) {
            foreach ((array) $t->passos as $p) {
                foreach ((array) ($p['cartoes'] ?? []) as $id) {
                    $ids[(int) $id] = true;
                }
            }
        }
        if ($businessId <= 0 || $ids === []) {
            return [];
        }

        return array_fill_keys(
            Tarefa::query()->where('business_id', $businessId)->whereIn('id', array_keys($ids))
                ->where('status', Tarefa::PROPOSTA)->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
            true,
        );
    }

    /** ISO no fuso do app (o mesmo do resto do gerente); null quando não há data. */
    private static function noFuso(mixed $iso): ?string
    {
        if (! is_string($iso) || $iso === '') {
            return null;
        }

        return Agenda::noFusoDoApp(CarbonImmutable::parse($iso))->toIso8601String();
    }

    private static function comPonto(string $texto): string
    {
        $texto = trim($texto);

        return $texto === '' || preg_match('/[.!?:]$/u', $texto) === 1 ? $texto : $texto.'.';
    }

    private static function semPonto(string $texto): string
    {
        return rtrim(trim($texto), '.');
    }
}
