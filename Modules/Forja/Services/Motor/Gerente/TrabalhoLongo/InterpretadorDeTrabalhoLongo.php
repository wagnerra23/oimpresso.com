<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente\TrabalhoLongo;

use Modules\Forja\Services\Motor\ConversaComDono;
use Modules\Forja\Services\Motor\Gerente\InterpretadorDePedidos;
use Modules\Forja\Services\Motor\Recados\RecadoPedidoPeloDono;

/**
 * Lê, POR REGRA, um pedido de TRABALHO LONGO ao gerente (US-FORJA-017): um levantamento que leva
 * tempo e roda em segundo plano. Puro PHP, sem banco: a frase é dado e a leitura só preenche campos.
 *
 * É pedido de trabalho longo a frase que COMEÇA com um verbo de trabalho (levanta, compara,
 * prepara, monta, analisa, investiga, descobre, calcula, separa, apura, pesquisa, faz um
 * levantamento; "vê / verifica / checa" só quando o assunto é um dos conhecidos). Para os assuntos
 * conhecidos a regra já monta o plano (quais ferramentas de leitura, com quais argumentos); para o
 * resto (`livre`) quem planeja é a IA, só com as mesmas ferramentas.
 *
 * - "levanta os clientes que pararam de comprar há 90 dias e prepara a reativação" → clientes_parados
 *   (dias 90), propõe reativar;
 * - "compara o que paguei de lona nos últimos 6 meses por fornecedor" → compras_por_fornecedor
 *   (produto lona, 6 meses);
 * - "prepara a lista do que cobrar esta semana com o motivo de cada um" → titulos_vencidos +
 *   titulos_a_vencer, propõe cobrar e lembrar;
 * - "vê quais OS estão atrasadas e por quê" → os_atrasadas (avisar o cliente só se pedir).
 */
final class InterpretadorDeTrabalhoLongo
{
    private const CORTESIA = '(?:(?:por favor|pode|podes|poderia|consegue|quero|queria|preciso|vamos|bora|gerente|motor|jana|ok|entao|agora|oi|ola|ei|me)\s+)*(?:que\s+)?(?:voce\s+)?';

    private const VERBO_DE_TRABALHO = '(?:levanta|levante|levantar|compara|compare|comparar|prepara|prepare|preparar|monta|monte|montar|analisa|analise|analisar|investiga|investigue|investigar|descobre|descubra|descobrir|calcula|calcule|calcular|separa|separe|separar|apura|apure|apurar|pesquisa|pesquise|pesquisar|(?:faz|faca|fazer)\s+(?:um|uma)\s+(?:levantamento|analise|comparacao|lista|pesquisa))';

    private const VERBO_DE_OLHAR = '(?:ve|veja|ver|verifica|verifique|verificar|checa|cheque|checar)';

    /**
     * @return array{tipo: string, assunto: string, plano: list<array{ferramenta: string, argumentos: array<string, int|string>}>, acoes: array<string, string>, acoes_pedidas: list<string>, livre: bool}|null
     *   `acoes` = ferramenta => ação que o dono pediu (cobrar, lembrar, reativar, avisar_os); null = não é trabalho longo
     */
    public static function ler(string $frase): ?array
    {
        $t = InterpretadorDePedidos::normalizar($frase);
        $corpo = (string) preg_replace('/^'.self::CORTESIA.'/', '', $t);

        $trabalho = preg_match('/^'.self::VERBO_DE_TRABALHO.'\b/', $corpo) === 1;
        $olhar = ! $trabalho && preg_match('/^'.self::VERBO_DE_OLHAR.'\b/', $corpo) === 1;
        if (! $trabalho && ! $olhar) {
            return null;
        }
        // Mandar mensagem não é levantamento: o recado tem o caminho dele (cartão do recado).
        if (preg_match('/\b(?:recado|recados|mensagem|mensagens|whatsapp|zap|email|e mail)\b/', $corpo) === 1) {
            return null;
        }
        // Pedidos que a conversa já atende por conta própria: cobrança de um cliente e recado.
        $daConversa = ConversaComDono::normalizar($frase);
        if (ConversaComDono::alvoDaCobranca($daConversa) !== null || RecadoPedidoPeloDono::pedido($daConversa) !== null) {
            return null;
        }

        $lido = self::clientesParados($corpo)
            ?? self::compras($corpo)
            ?? self::cobrarSemana($corpo)
            ?? self::osAtrasadas($corpo);
        $pedidas = self::acoesPedidas($corpo);
        if ($lido !== null) {
            // Só propõe a ação que o dono escreveu (a regra decide; a ferramenta só diz qual linha).
            $lido['acoes'] = array_filter($lido['acoes'], static fn (string $a): bool => isset($pedidas[$a]));

            return ['tipo' => 'trabalho_longo', 'livre' => false, 'acoes_pedidas' => array_keys($pedidas)] + $lido;
        }
        // Livre: só com verbo de trabalho e sem cobrança de alguém (essa a conversa já atende).
        if ($olhar || preg_match('/\bcobr[a-z]*\b/', $corpo) === 1) {
            return null;
        }

        return ['tipo' => 'trabalho_longo', 'assunto' => 'livre', 'plano' => [], 'acoes' => [], 'livre' => true, 'acoes_pedidas' => array_keys($pedidas)];
    }

    /**
     * As ações que o próprio dono escreveu no pedido. Nenhuma ação vira cartão sem estar aqui,
     * nem quando a IA sugere.
     *
     * @return array<string, true>
     */
    public static function acoesPedidas(string $corpoNormalizado): array
    {
        $saida = [];
        if (preg_match('/\bcobr[a-z]*\b/', $corpoNormalizado) === 1) {
            $saida['cobrar'] = true;
        }
        // "o que cobrar esta semana" inclui lembrar quem vence nos próximos dias.
        if (preg_match('/\blembr[a-z]*\b/', $corpoNormalizado) === 1
            || (isset($saida['cobrar']) && preg_match('/\bsemana\b/', $corpoNormalizado) === 1)) {
            $saida['lembrar'] = true;
        }
        if (preg_match('/\breativ[a-z]*\b/', $corpoNormalizado) === 1) {
            $saida['reativar'] = true;
        }
        if (preg_match('/\b(?:avis[a-z]*|comunic[a-z]*)\b/', $corpoNormalizado) === 1) {
            $saida['avisar_os'] = true;
        }

        return $saida;
    }

    /** @return array{assunto: string, plano: list<array<string, mixed>>, acoes: array<string, string>}|null */
    private static function clientesParados(string $c): ?array
    {
        $parados = preg_match('/\bclientes?\b/', $c) === 1
            && preg_match('/\b(?:parad[oa]s?|pararam|parou|sumid[oa]s?|sumiram|inativ[oa]s?|deixaram\s+de\s+comprar|sem\s+comprar|nao\s+compra[mr]?|nao\s+voltaram)\b/', $c) === 1;
        if (! $parados) {
            return null;
        }
        $dias = 90;
        if (preg_match('/\b(\d{1,4})\s+dias?\b/', $c, $m) === 1) {
            $dias = (int) $m[1];
        } elseif (preg_match('/\b(\d{1,2})\s+mes(?:es)?\b/', $c, $m) === 1) {
            $dias = (int) $m[1] * 30;
        } elseif (preg_match('/\b(?:um|1)\s+ano\b/', $c) === 1) {
            $dias = 365;
        }

        return [
            'assunto' => 'clientes_parados',
            'plano'   => [['ferramenta' => 'clientes_parados', 'argumentos' => ['dias' => $dias, 'limite' => 20]]],
            'acoes'   => preg_match('/\breativ[a-z]*\b/', $c) === 1 ? ['clientes_parados' => 'reativar'] : [],
        ];
    }

    /** @return array{assunto: string, plano: list<array<string, mixed>>, acoes: array<string, string>}|null */
    private static function compras(string $c): ?array
    {
        $compra = preg_match('/\b(?:paguei|pagamos|pago|gastei|gastamos|gasto|gastos|comprei|compramos|compras?)\b/', $c) === 1
            && (preg_match('/\bfornecedor(?:es)?\b/', $c) === 1 || preg_match('/\b(?:paguei|pagamos|gastei|gastamos|comprei|compramos)\s+(?:de|em|com|na|no)\b/', $c) === 1);
        if (! $compra) {
            return null;
        }
        $produto = '';
        if (preg_match('/\b(?:paguei|pagamos|pago|gastei|gastamos|gasto|gastos|comprei|compramos|compras?)\s+(?:de|em|com|na|no|da|do)\s+(.+?)(?=\s+(?:nos?|nas?|dos?|des?de|em|por|ao|ate|neste|nesse|este|esse|esta|essa)\b|$)/', $c, $m) === 1) {
            $produto = trim($m[1]);
        }
        if (preg_match('/^(?:fornecedor(?:es)?|cada|todos?|tudo)$/', $produto) === 1) {
            $produto = '';
        }
        $meses = 6;
        if (preg_match('/\b(\d{1,2})\s+mes(?:es)?\b/', $c, $m) === 1) {
            $meses = (int) $m[1];
        } elseif (preg_match('/\b(?:ultimo|1|um)\s+ano\b/', $c) === 1) {
            $meses = 12;
        } elseif (preg_match('/\b(?:ultimo|este|esse)\s+mes\b/', $c) === 1) {
            $meses = 1;
        }

        return [
            'assunto' => 'compras_por_fornecedor',
            'plano'   => [['ferramenta' => 'compras_por_fornecedor', 'argumentos' => ['produto' => mb_substr($produto, 0, 60), 'meses' => $meses, 'limite' => 20]]],
            'acoes'   => [],
        ];
    }

    /** @return array{assunto: string, plano: list<array<string, mixed>>, acoes: array<string, string>}|null */
    private static function cobrarSemana(string $c): ?array
    {
        if (preg_match('/\b(?:cobrar|cobranca|cobrancas|devendo|devedores|inadimplentes|receber)\b/', $c) !== 1) {
            return null;
        }
        // Lista para a empresa toda, não a cobrança de um cliente ("monta a cobrança do João").
        if (preg_match('/\b(?:semana|lista|quem|todos|todas|devendo|devedores|inadimplentes|vencidos|motivo|motivos|cada|mes|hoje|receber|cobrancas)\b/', $c) !== 1) {
            return null;
        }
        $dias = 0;
        if (preg_match('/\b(?:mais\s+de|acima\s+de|ha\s+mais\s+de|com\s+mais\s+de)\s+(\d{1,3})\s+dias?\b/', $c, $m) === 1) {
            $dias = (int) $m[1];
        }

        return [
            'assunto' => 'cobrar_semana',
            'plano'   => [
                ['ferramenta' => 'titulos_vencidos', 'argumentos' => ['dias_minimos' => $dias, 'limite' => 20]],
                ['ferramenta' => 'titulos_a_vencer', 'argumentos' => ['valor_minimo' => 0, 'limite' => 20]],
            ],
            'acoes'   => ['titulos_vencidos' => 'cobrar', 'titulos_a_vencer' => 'lembrar'],
        ];
    }

    /** @return array{assunto: string, plano: list<array<string, mixed>>, acoes: array<string, string>}|null */
    private static function osAtrasadas(string $c): ?array
    {
        $os = preg_match('/\b(?:os|o\s+s|ordens?(?:\s+de\s+servico)?|pedidos?|producao|entregas?)\b/', $c) === 1
            && preg_match('/\b(?:atrasad[oa]s?|atrasando|atraso|atrasos|vencid[oa]s?|fora\s+do\s+prazo)\b/', $c) === 1;
        if (! $os) {
            return null;
        }

        return [
            'assunto' => 'os_atrasadas',
            'plano'   => [['ferramenta' => 'os_atrasadas', 'argumentos' => ['limite' => 20]]],
            'acoes'   => preg_match('/\b(?:avis[a-z]*|comunic[a-z]*)\b/', $c) === 1 ? ['os_atrasadas' => 'avisar_os'] : [],
        ];
    }
}
