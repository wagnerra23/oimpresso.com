<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Memoria;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\RegraCliente;
use Modules\Forja\Services\Motor\Celular\DonoDaEmpresa;
use Modules\Forja\Services\Motor\CobrancaPedidaPeloDono;
use Modules\Forja\Services\Motor\ConversaComDono;
use Modules\Forja\Services\Motor\Gerente\InterpretadorDePedidos;
use Modules\Forja\Services\Motor\Recados\DestinatariosDaEmpresa;
use Modules\Forja\Services\Motor\RegrasDoDono;

/**
 * A memória do dono pela conversa (US-FORJA-015, onda C). Lê POR REGRA (a frase é dado, nada
 * dela vira consulta) e responde no formato da {@see ConversaComDono}: [texto, fontes].
 *
 * - "lembra que ..." / "anota que ..." → anota: pendência (tem data ou compromisso), regra (nunca,
 *   sempre, não), pessoa ("o João é o sócio da gráfica") ou preferência. "Lembra que não é para
 *   cobrar o João Silva" com UM cliente achado vira a regra "não cobrar" de sempre.
 * - "esquece ..." → apaga o item que bate com as palavras (um só; mais de um pergunta qual).
 * - "o que você sabe de mim?" → lista (só leitura: a Jana e o MCP também leem).
 * - "já falei com o João (por N dias)" → o "já falei" da memória.
 *
 * Só o dono escreve: o canal tem de deixar ({@see ConversaComDono::responder} `$criaParaODono`,
 * que a tela passa e a Jana e o MCP não) e o usuário tem de ser o dono ({@see DonoDaEmpresa}).
 */
class MemoriaPelaConversa
{
    public const LEMBRAR = 'memoria_lembrar';
    public const ESQUECER = 'memoria_esquecer';
    public const VER = 'memoria_ver';
    public const JA_FALEI = 'ja_falei';

    public const INTENCOES = [self::LEMBRAR, self::ESQUECER, self::VER, self::JA_FALEI];

    /** As que escrevem: a Jana e o MCP recusam (contrato ConversaDoMotor::INTENCOES_QUE_CRIAM). */
    public const QUE_ESCREVEM = [self::LEMBRAR, self::ESQUECER, self::JA_FALEI];

    /** Pendência sem data vai para daqui a N dias (o gerente diz isso ao dono). */
    public const DIAS_PENDENCIA_SEM_DATA = 7;

    private const LEMBRAR_RE = '/^(?:(?:gerente|motor|ok|ei|oi|por favor)\s+)*(?:(?:lembra|lembre)(?:\s+se)?\s+(?:de\s+)?que|(?:guarda|guarde|anota|anote|grava|grave|registra|registre)\s+(?:ai\s+)?que|nao\s+esquece\s+que)\s+(.+)$/';

    private const ESQUECER_RE = '/^(?:(?:gerente|motor|ok|ei|oi|por favor|pode)\s+)*(?:esquece|esqueca|esquecer|apaga\s+da\s+memoria|tira\s+da\s+memoria)\b\s*(?:(?:o\s+)?que\s+(?:eu\s+)?(?:disse|falei)\s+(?:sobre|de|do|da)\s+|que\s+|isso\s+de\s+|de\s+|do\s+|da\s+|o\s+|a\s+)?(.*)$/';

    private const VER_RE = '/\b(?:o\s+)?que\s+(?:(?:voce|vc|tu|o\s+gerente)\s+)?(?:sabe|lembra|guardou|anotou)\s+(?:de|sobre|a\s+respeito\s+de)\s+mim\b|\bsua\s+memoria\b|\bmemoria\s+do\s+gerente\b/';

    private const JA_FALEI_RE = '/\bja\s+(?:falei|conversei|liguei|mandei\s+mensagem|mandei\s+zap|resolvi|combinei)\s+(?:com|pro|pra|para|ao|a)\s+(.+)$/';

    private const VAZIAS_DO_ITEM = ['o', 'a', 'os', 'as', 'do', 'da', 'dos', 'das', 'de', 'e', 'que', 'com', 'sobre', 'eu', 'disse', 'falei', 'um', 'uma', 'meu', 'minha', 'isso', 'ai', 'para', 'pra', 'pro'];

    public function __construct(
        private readonly MemoriaDoDono $memoria,
        private readonly CobrancaPedidaPeloDono $cobranca,
        private readonly DestinatariosDaEmpresa $destinatarios,
    ) {}

    /** A intenção da memória, ou null. Vem ANTES do resto na conversa ("lembra que" não é lembrete). */
    public static function intencao(string $textoNormalizado): ?string
    {
        $t = $textoNormalizado;

        return match (true) {
            preg_match(self::LEMBRAR_RE, $t) === 1    => self::LEMBRAR,
            preg_match(self::ESQUECER_RE, $t) === 1   => self::ESQUECER,
            preg_match(self::VER_RE, $t) === 1        => self::VER,
            preg_match(self::JA_FALEI_RE, $t) === 1   => self::JA_FALEI,
            default                                   => null,
        };
    }

    /**
     * @return array{0: string, 1: list<array{tipo: string, id: int|string}>}
     */
    public function responder(string $intencao, int $businessId, string $pergunta, CarbonImmutable $hoje, ?int $userId, bool $criaParaODono): array
    {
        if ($intencao === self::VER) {
            return $this->memoria->paraConversa($businessId, $hoje);
        }
        if (! $criaParaODono || $userId === null || $userId <= 0) {
            return ['Daqui eu só leio a memória do gerente. Para anotar, esquecer ou dizer "já falei com ele", fale na tela do motor.', []];
        }
        if (! app(DonoDaEmpresa::class)->confere($businessId, $userId)) {
            return ['Só o dono da empresa mexe na memória do gerente.', []];
        }
        if (! MemoriaDoDono::tabela()) {
            return ['A memória do gerente ainda não está disponível nesta instalação. Nada foi anotado.', []];
        }

        return match ($intencao) {
            self::LEMBRAR  => $this->lembrar($businessId, $pergunta, $hoje, $userId),
            self::ESQUECER => $this->esquecer($businessId, $pergunta, $hoje, $userId),
            default        => $this->jaFalei($businessId, $pergunta, $hoje, $userId),
        };
    }

    // ──────────────────────────────────────────────────────────── lembrar

    /** @return array{0: string, 1: list<array{tipo: string, id: int|string}>} */
    private function lembrar(int $businessId, string $pergunta, CarbonImmutable $hoje, int $userId): array
    {
        $t = ConversaComDono::normalizar($pergunta);
        preg_match(self::LEMBRAR_RE, $t, $m);
        $conteudoNorm = trim((string) ($m[1] ?? ''));
        $texto = self::conteudoOriginal($pergunta);
        if (mb_strlen($conteudoNorm) < 3 || $texto === '') {
            return ['Diga o que é para lembrar, por exemplo: "lembra que o João Silva é o sócio da Gráfica Alfa".', []];
        }

        // "Lembra que já falei com o João" é o "já falei" de sempre.
        if (preg_match(self::JA_FALEI_RE, $conteudoNorm) === 1) {
            return $this->jaFalei($businessId, $conteudoNorm, $hoje, $userId);
        }

        // "Lembra que não é para cobrar o João Silva": com UM cliente achado, é a regra de sempre.
        if (ConversaComDono::negaCobranca($conteudoNorm)) {
            $alvo = (string) ConversaComDono::alvoDaNegacao($conteudoNorm);
            $palavras = CobrancaPedidaPeloDono::palavrasDoNome($alvo);
            $achados = $palavras !== [] && RegrasDoDono::tabela() ? $this->cobranca->contatosComONome($businessId, $palavras) : [];
            if (count($achados) === 1) {
                $regra = app(RegrasDoDono::class)->salvar($businessId, $achados[0]['id'], RegraCliente::NAO_COBRAR, null, $userId);

                return [sprintf('Anotado como regra: o motor não propõe nem manda cobrança para %s. Para voltar a cobrar, diga "esquece o não cobrar do %s".', $achados[0]['nome'], $achados[0]['nome']), [['tipo' => 'regra', 'id' => (int) $regra->id]]];
            }
            if (count($achados) > 1) {
                $nomes = array_map(static fn (array $c): string => $c['nome'], array_slice($achados, 0, 3));

                return ['Achei mais de um cliente com esse nome: '.implode(', ', $nomes).'. Qual deles? Escreva o nome completo.', []];
            }
            // Nenhum cliente com esse nome ("nunca cobrar antes das 9h"): fica como regra anotada.
        }

        $data = self::dataDaFrase(InterpretadorDePedidos::normalizar($texto), $hoje);
        $pessoa = $this->pessoaDaFrase($businessId, $conteudoNorm);
        $tipo = match (true) {
            $data !== null || self::ehCompromisso($conteudoNorm) => MemoriaDoDono::PENDENCIA,
            preg_match('/\b(?:nunca|sempre|jamais|nao|so|somente|proibido)\b/', $conteudoNorm) === 1 => MemoriaDoDono::REGRA,
            // "o João é o sócio", "a Ana é a contadora": quem é quem, achado no cadastro ou não.
            $pessoa !== null || preg_match('/^.{2,60}?\s+(?:e|sao)\s+(?:o|a|os|as|meu|minha|meus|minhas|nosso|nossa)\s+/', $conteudoNorm) === 1 => MemoriaDoDono::PESSOA,
            default => MemoriaDoDono::PREFERENCIA,
        };

        $inferido = false;
        if ($tipo === MemoriaDoDono::PENDENCIA && $data === null) {
            $data = $hoje->addDays(self::DIAS_PENDENCIA_SEM_DATA);
            $inferido = true;
        }
        if ($tipo !== MemoriaDoDono::PESSOA) {
            $pessoa = null;
        }

        $r = $this->memoria->lembrar($businessId, $userId, $tipo, self::comPonto($texto), $pessoa, $data?->toDateString());
        if (! $r['ok']) {
            return [$r['mensagem'].' Nada foi anotado.', []];
        }
        if ($r['mensagem'] === 'Isso eu já sabia.') {
            return ['Isso eu já sabia. Está em "O que o gerente sabe de você", na tela do motor.', [['tipo' => 'memoria', 'id' => 'm'.$r['id']]]];
        }

        $linhas = [sprintf('Anotado como %s: %s', mb_strtolower(MemoriaDoDono::ROTULOS[$tipo]), self::comPonto($texto))];
        if ($tipo === MemoriaDoDono::PENDENCIA) {
            $linhas[] = $inferido
                ? sprintf('Você não disse a data: deixei para %s. Mude na tela se for outra.', $data->format('d/m'))
                : sprintf('Lembro você no resumo da manhã de %s.', $data->format('d/m'));
        }
        if ($tipo === MemoriaDoDono::REGRA) {
            $linhas[] = 'Fica anotada para você e para a Jana; o motor ainda não aplica regra escrita assim.';
        }
        if ($pessoa !== null) {
            $linhas[] = sprintf('Ligado a %s no cadastro.', $pessoa['nome']);
        }

        return [implode("\n", $linhas), [['tipo' => 'memoria', 'id' => 'm'.$r['id']]]];
    }

    // ──────────────────────────────────────────────────────────── esquecer

    /** @return array{0: string, 1: list<array{tipo: string, id: int|string}>} */
    private function esquecer(int $businessId, string $pergunta, CarbonImmutable $hoje, int $userId): array
    {
        $t = ConversaComDono::normalizar($pergunta);
        preg_match(self::ESQUECER_RE, $t, $m);
        $palavras = self::palavrasDoItem((string) ($m[1] ?? ''));
        if ($palavras === []) {
            return ['O que é para esquecer? Diga algumas palavras do que eu anotei, por exemplo: "esquece o já falei com o João".', []];
        }

        $m2 = $this->memoria->paraTela($businessId, $hoje);
        $itens = array_merge($m2['regras'], $m2['pessoas'], $m2['pendencias'], $m2['preferencias']);
        $achados = array_values(array_filter($itens, static function (array $i) use ($palavras): bool {
            if (! $i['apagavel']) {
                return false;
            }
            $texto = ' '.ConversaComDono::normalizar($i['texto'].' '.($i['pessoa']['nome'] ?? '')).' ';
            foreach ($palavras as $p) {
                if (! str_contains($texto, ' '.$p.' ')) {
                    return false;
                }
            }

            return true;
        }));
        if ($achados === []) {
            return ['Não achei nada anotado com essas palavras. Diga "o que você sabe de mim?" para ver o que eu guardo.', []];
        }
        if (count($achados) > 1) {
            $lista = array_map(static fn (array $i): string => '- '.$i['texto'], array_slice($achados, 0, 3));

            return ["Achei mais de um item com essas palavras:\n".implode("\n", $lista)."\nQual deles? Diga mais palavras, ou apague na tela do motor.", []];
        }
        $item = $achados[0];
        $r = $this->memoria->apagar($businessId, (string) $item['id'], $userId);
        if (! $r['ok']) {
            return [$r['mensagem'], []];
        }

        return ['Esquecido: '.$item['texto'].' '.($r['mensagem'] !== 'Apagado.' ? $r['mensagem'] : ''), [['tipo' => 'memoria', 'id' => 'esquecido']]];
    }

    // ──────────────────────────────────────────────────────────── já falei

    /** @return array{0: string, 1: list<array{tipo: string, id: int|string}>} */
    private function jaFalei(int $businessId, string $pergunta, CarbonImmutable $hoje, int $userId): array
    {
        // Também chega aqui o miolo de "lembra que já falei com ...", já normalizado.
        $t = ConversaComDono::normalizar($pergunta);
        preg_match(self::JA_FALEI_RE, $t, $m);
        $alvo = trim((string) ($m[1] ?? ''));
        $dias = null;
        if (preg_match('/\s+(?:por|durante)\s+(\d{1,3})\s+dias?\b.*$/', $alvo, $d) === 1) {
            $dias = (int) $d[1];
            $alvo = trim((string) preg_replace('/\s+(?:por|durante)\s+\d{1,3}\s+dias?\b.*$/', '', $alvo));
        }
        $alvo = trim((string) preg_replace('/\s+(?:hoje|ontem|agora|ja|sobre|da|do|de)\b.*$/', '', $alvo));
        $palavras = CobrancaPedidaPeloDono::palavrasDoNome($alvo);
        if ($palavras === []) {
            return ['Com quem você já falou? Diga o nome, por exemplo: "já falei com o João Silva".', []];
        }
        if ($dias !== null && ($dias < 1 || $dias > MemoriaDoDono::DIAS_MAXIMO)) {
            return ['O "já falei" segura de 1 a '.MemoriaDoDono::DIAS_MAXIMO.' dias.', []];
        }

        $achados = $this->pessoasComONome($businessId, $palavras);
        if ($achados === []) {
            return ['Não achei ninguém com esse nome nos seus clientes, fornecedores, funcionários ou parceiros. Escreva o nome como está no cadastro.', []];
        }
        if (count($achados) > 1) {
            $nomes = array_map(static fn (array $p): string => $p['nome'].' ('.$p['tipo'].')', array_slice($achados, 0, 3));

            return ['Achei mais de uma pessoa com esse nome: '.implode(', ', $nomes).'. Qual delas? Escreva o nome completo.', []];
        }
        $r = $this->memoria->jaFalei($businessId, $userId, $achados[0], $dias, $hoje);
        if (! $r['ok']) {
            return [$r['mensagem'], []];
        }

        return [$r['mensagem'].' Nem cobrança, nem lembrete, nem recado. Para soltar antes, diga "esquece o já falei com '.$achados[0]['nome'].'".', [['tipo' => 'memoria', 'id' => 'm'.$r['id']]]];
    }

    // ──────────────────────────────────────────────────────────── utilidades

    /**
     * Pessoas da empresa com o nome: clientes e os destinatários de recado. A mesma pessoa
     * cadastrada como cliente e fornecedor conta uma vez.
     *
     * @param  list<string>  $palavras
     * @return list<array{tipo: string, id: int, nome: string}>
     */
    private function pessoasComONome(int $businessId, array $palavras): array
    {
        $saida = [];
        foreach ($this->cobranca->contatosComONome($businessId, $palavras) as $c) {
            $saida[(string) MemoriaDoDono::chavePessoa('cliente', $c['id'])] = ['tipo' => 'cliente', 'id' => $c['id'], 'nome' => $c['nome']];
        }
        foreach ($this->destinatarios->procurar($businessId, DestinatariosDaEmpresa::TIPOS, $palavras) as $p) {
            if (($p['por'] ?? 'nome') !== 'nome') {
                continue; // "já falei com o fornecedor da lona" pelo produto é palpite demais
            }
            $chave = (string) MemoriaDoDono::chavePessoa((string) $p['tipo'], (int) $p['id']);
            $saida[$chave] ??= ['tipo' => (string) $p['tipo'], 'id' => (int) $p['id'], 'nome' => (string) $p['nome']];
        }

        return array_values($saida);
    }

    /**
     * "o João Silva é o sócio..." → a pessoa do cadastro, se UMA bater com o nome antes do verbo.
     *
     * @return array{tipo: string, id: int, nome: string}|null
     */
    private function pessoaDaFrase(int $businessId, string $conteudoNorm): ?array
    {
        if (preg_match('/^(.{2,60}?)\s+(?:e|sao|trabalha|cuida)\s+/', $conteudoNorm, $m) !== 1) {
            return null;
        }
        $palavras = CobrancaPedidaPeloDono::palavrasDoNome($m[1]);
        if ($palavras === []) {
            return null;
        }
        $achados = $this->pessoasComONome($businessId, $palavras);

        return count($achados) === 1 ? $achados[0] : null;
    }

    /** O que vem depois de "lembra que", com os acentos e as maiúsculas do dono. */
    public static function conteudoOriginal(string $pergunta): string
    {
        $texto = (string) preg_replace('/^\s*(?:(?:gerente|motor|ok|ei|oi|por favor)[\s,:!]+)*(?:(?:lembr[ae])(?:[\s-]+se)?\s+(?:de\s+)?que|(?:guard[ae]|anot[ae]|grav[ae]|registr[ae])\s+(?:a[ií]\s+)?que|n[ãa]o\s+esque[cç]e\s+que)[\s,:]+/iu', '', trim($pergunta));
        $texto = trim($texto);

        return $texto !== '' ? mb_strtoupper(mb_substr($texto, 0, 1)).mb_substr($texto, 1) : '';
    }

    private static function comPonto(string $texto): string
    {
        $texto = rtrim(trim($texto));

        return preg_match('/[.!?]$/u', $texto) === 1 ? $texto : $texto.'.';
    }

    private static function ehCompromisso(string $c): bool
    {
        return preg_match('/\b(?:preciso|tenho\s+que|tenho\s+de|devo|prometi|ficou\s+de|fiquei\s+de|vence|vencer|prazo|entregar|pagar|renovar|ligar|mandar|buscar|levar|visitar|reuniao)\b/', $c) === 1;
    }

    /**
     * Data dita na frase (já normalizada pelo intérprete do gerente: "19/12" → "dia 19 mes 12").
     * Sem data = null. Data que já passou neste ano vai para o próximo.
     */
    public static function dataDaFrase(string $c, CarbonImmutable $hoje): ?CarbonImmutable
    {
        $hoje = $hoje->startOfDay();
        if (preg_match('/\bdepois\s+de\s+amanha\b/', $c) === 1) {
            return $hoje->addDays(2);
        }
        if (preg_match('/\bamanha\b/', $c) === 1) {
            return $hoje->addDay();
        }
        if (preg_match('/\bhoje\b/', $c) === 1) {
            return $hoje;
        }
        if (preg_match('/\b(?:daqui\s+a|em)\s+(\d{1,3})\s+dias?\b/', $c, $m) === 1) {
            return $hoje->addDays(max(1, (int) $m[1]));
        }
        if (preg_match('/\bsemana\s+que\s+vem\b|\bproxima\s+semana\b/', $c) === 1) {
            return $hoje->addWeek()->startOfWeek();
        }
        if (preg_match('/\bdia\s+(\d{1,2})(?:\s+mes\s+(\d{1,2}))?\b/', $c, $m) === 1) {
            $dia = (int) $m[1];
            $mes = isset($m[2]) ? (int) $m[2] : $hoje->month;
            if ($dia < 1 || $dia > 31 || $mes < 1 || $mes > 12) {
                return null;
            }
            $ano = $hoje->year;
            if (! checkdate($mes, $dia, $ano)) {
                return null;
            }
            $data = CarbonImmutable::create($ano, $mes, $dia, 0, 0, 0, $hoje->timezone);
            if ($data->lt($hoje)) {
                $data = isset($m[2]) ? $data->addYear() : $data->addMonthNoOverflow();
            }

            return $data;
        }
        $dias = ['segunda' => 1, 'terca' => 2, 'quarta' => 3, 'quinta' => 4, 'sexta' => 5, 'sabado' => 6, 'domingo' => 7];
        if (preg_match('/\b(segunda|terca|quarta|quinta|sexta|sabado|domingo)\b/', $c, $m) === 1) {
            $alvo = $dias[$m[1]];
            $falta = ($alvo - $hoje->dayOfWeekIso + 7) % 7;

            return $hoje->addDays($falta === 0 ? 7 : $falta);
        }

        return null;
    }

    /** @return list<string> */
    private static function palavrasDoItem(string $texto): array
    {
        $saida = [];
        foreach (explode(' ', ConversaComDono::normalizar($texto)) as $p) {
            if ($p !== '' && ! in_array($p, self::VAZIAS_DO_ITEM, true) && ! in_array($p, $saida, true)) {
                $saida[] = $p;
            }
        }

        return $saida;
    }
}
