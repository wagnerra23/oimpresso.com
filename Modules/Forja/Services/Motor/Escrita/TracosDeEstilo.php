<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Escrita;

use Modules\Forja\Services\Motor\Acoes\AcaoDeCobranca;
use Modules\Forja\Services\Motor\Acoes\MensagemDoDono;

/**
 * Os traços do jeito de escrever do dono, lidos POR REGRA, sem IA (US-FORJA-016, ADR 0496 item 3).
 *
 * Ler (`observar`): compara o rascunho do motor com o texto que o dono aprovou e diz o que ele mudou:
 * - saudação: a primeira frase, quando é cumprimento ("Oi, {nome}!", "Bom dia!"; vazio = tirou);
 * - despedida: o último parágrafo curto que ele pôs no fim ("Abraço, Wagner", "Wagner, WR2");
 * - tratamento: "você", "o senhor" ou "a senhora" (do jeito que ele escreveu: nunca adivinhamos);
 * - tamanho: encurtou (menos de 80%) ou alongou (mais de 125%);
 * - emoji e ponto de exclamação: pôs ou tirou;
 * - frases: cada frase do rascunho que sumiu (corta) e cada frase nova (acrescenta).
 * Um traço só é observado quando aquele ponto mudou na edição: o que o dono não mexeu não ensina.
 *
 * Aplicar (`aplicar`): leva os traços aprendidos ao texto montado por regra (corta frases, troca o
 * tratamento, tira exclamação ou emoji, troca a saudação, acrescenta frases e a despedida). Frase com
 * número, valor em R$, data ou o marcador do link nunca é cortada nem mexida, e nada do que é aplicado
 * traz número; quem chama confere isso de novo ({@see self::conteudoIntacto}).
 *
 * O primeiro nome do destinatário vira {nome} para comparar edições de pessoas diferentes.
 */
final class TracosDeEstilo
{
    public const SAUDACAO = 'saudacao';
    public const DESPEDIDA = 'despedida';
    public const TRATAMENTO = 'tratamento';
    public const TAMANHO = 'tamanho';
    public const EMOJI = 'emoji';
    public const EXCLAMACAO = 'exclamacao';
    public const CORTA = 'corta';
    public const ACRESCENTA = 'acrescenta';

    /** Traços de um valor só por tipo de mensagem (a chave é o próprio traço). */
    public const ESCALARES = [self::SAUDACAO, self::DESPEDIDA, self::TRATAMENTO, self::TAMANHO, self::EMOJI, self::EXCLAMACAO];

    public const NOME = '{nome}';

    public const CURTO = 'curto';
    public const LONGO = 'longo';
    public const COM = 'com';
    public const SEM = 'sem';

    /** Encurtou abaixo disto (ou alongou acima do outro): o tamanho conta como mudado. */
    public const CURTO_ATE = 0.8;
    public const LONGO_DESDE = 1.25;

    /** Saudação e despedida são curtas; frase aprendida também tem limite. */
    public const SAUDACAO_MAX = 60;
    public const FECHO_MAX = 60;
    public const FRASE_MIN = 3;
    public const FRASE_MAX = 160;

    private const SAUDACOES = '(?:oi|olá|ola|bom dia|boa tarde|boa noite|prezad[oa]s?|car[oa]|e aí|e ai|opa|salve|alô|alo)';

    /** Cortesia que segue a saudação e faz parte dela ("Olá, Ana! Tudo bem?"). */
    private const CORTESIAS = '(?:tudo (?:bem|bom|certo|joia|jóia|tranquilo)|como (?:vai|está|esta|estão|vão)|espero que (?:esteja|estejam|você esteja|o senhor esteja|a senhora esteja|tudo esteja))';

    // ── estrutura do texto ────────────────────────────────────────────────

    /**
     * O texto em linhas, e cada linha em frases. Linha vazia = separa parágrafos.
     *
     * @return list<list<string>>
     */
    public static function estrutura(string $texto): array
    {
        $linhas = explode("\n", MensagemDoDono::normalizar($texto));

        return array_map(static function (string $l): array {
            $l = trim($l);
            if ($l === '') {
                return [];
            }
            $frases = preg_split('/(?<=[.!?])\s+/u', $l) ?: [$l];

            return array_values(array_filter(array_map('trim', $frases), static fn (string $f): bool => $f !== ''));
        }, $linhas);
    }

    /** @param  list<list<string>>  $estrutura */
    public static function montar(array $estrutura): string
    {
        $texto = implode("\n", array_map(static fn (array $l): string => implode(' ', $l), $estrutura));

        return trim((string) preg_replace("/\n{3,}/", "\n\n", $texto));
    }

    /** @return list<string> todas as frases, na ordem */
    public static function frases(string $texto): array
    {
        return array_merge([], ...self::estrutura($texto));
    }

    /** @return list<string> */
    public static function paragrafos(string $texto): array
    {
        $partes = preg_split('/\n[ \t]*\n/u', MensagemDoDono::normalizar($texto)) ?: [];

        return array_values(array_filter(array_map('trim', $partes), static fn (string $p): bool => $p !== ''));
    }

    // ── leitura dos traços ────────────────────────────────────────────────

    /** A frase traz algo que nunca se mexe: número, data, valor em R$, o marcador do link ou um link. */
    public static function temConteudo(string $frase): bool
    {
        return preg_match('/\d/u', $frase) === 1
            || str_contains($frase, 'R$')
            || str_contains($frase, AcaoDeCobranca::MARCA_LINK)
            || preg_match('~https?://|www\.~i', $frase) === 1;
    }

    public static function ehSaudacao(string $frase): bool
    {
        $frase = trim($frase);

        return $frase !== ''
            && mb_strlen($frase) <= self::SAUDACAO_MAX
            && ! self::temConteudo($frase)
            && preg_match('/^'.self::SAUDACOES.'(?=$|[\s,!.?;:])/iu', $frase) === 1;
    }

    public static function ehCortesia(string $frase): bool
    {
        $frase = trim($frase);

        return $frase !== ''
            && mb_strlen($frase) <= self::SAUDACAO_MAX
            && ! self::temConteudo($frase)
            && preg_match('/^'.self::CORTESIAS.'(?=$|[\s,!.?;:])/iu', $frase) === 1;
    }

    /**
     * Quantas frases do começo da primeira linha formam a saudação: a frase que cumprimenta e as
     * cortesias logo depois dela ("Olá, Ana! Tudo bem?" = 2). 0 = a linha não cumprimenta.
     *
     * @param  list<string>  $linha
     */
    public static function frasesDaSaudacao(array $linha): int
    {
        if ($linha === [] || ! self::ehSaudacao($linha[0])) {
            return 0;
        }
        $n = 1;
        while (isset($linha[$n]) && self::ehCortesia($linha[$n])) {
            $n++;
        }

        return $n;
    }

    /** A primeira linha com texto, em frases. @return list<string> */
    private static function primeiraLinha(string $texto): array
    {
        foreach (self::estrutura($texto) as $linha) {
            if ($linha !== []) {
                return $linha;
            }
        }

        return [];
    }

    /** O modelo da saudação do texto ("Oi, {nome}! Tudo bem?"), ou '' quando o texto não cumprimenta. */
    public static function saudacao(string $texto, ?string $nome): string
    {
        $linha = self::primeiraLinha($texto);
        $n = self::frasesDaSaudacao($linha);

        return $n > 0 ? self::comMarcaDoNome(implode(' ', array_slice($linha, 0, $n)), $nome) : '';
    }

    /** O último parágrafo, quando é um fecho curto (sem número, valor ou link). */
    public static function fecho(string $texto): ?string
    {
        $pars = self::paragrafos($texto);
        $ultimo = end($pars);

        return $ultimo !== false && count($pars) > 1 && self::ehFecho($ultimo) ? $ultimo : null;
    }

    public static function ehFecho(string $paragrafo): bool
    {
        return $paragrafo !== ''
            && mb_strlen($paragrafo) <= self::FECHO_MAX
            && substr_count($paragrafo, "\n") <= 1
            && ! str_contains($paragrafo, 'R$')
            && ! str_contains($paragrafo, AcaoDeCobranca::MARCA_LINK)
            && preg_match('~\d{1,2}/\d{1,2}|https?://|www\.~i', $paragrafo) !== 1;
    }

    /** O parágrafo é um fecho de agradecimento ou despedida ("Obrigado!", "Abraço, Wagner"). */
    public static function ehAgradecimento(string $paragrafo): bool
    {
        return self::ehFecho($paragrafo)
            && preg_match('/^(obrigad[oa]|abraço|abraços|att|atenciosamente|grat[oa]|até mais|valeu|saudações|um abraço|bom trabalho)(?=$|[\s,!.?;:])/iu', trim($paragrafo)) === 1;
    }

    /** "você", "o senhor", "a senhora" ou null (o texto não trata a pessoa). */
    public static function tratamento(string $texto): ?string
    {
        if (preg_match('/(?<![\p{L}])(o senhor|a senhora)(?![\p{L}])/iu', $texto, $m) === 1) {
            return mb_strtolower($m[1]);
        }

        return preg_match('/(?<![\p{L}])(você|vc)(?![\p{L}])/iu', $texto) === 1 ? 'você' : null;
    }

    public static function temEmoji(string $texto): bool
    {
        return preg_match('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', $texto) === 1;
    }

    public static function primeiroNome(?string $nome): ?string
    {
        $p = trim((string) strtok(trim((string) $nome), ' '));

        return mb_strlen($p) >= 2 ? $p : null;
    }

    /** A frase como o dono escreveu, com o primeiro nome do destinatário trocado por {nome}. */
    public static function comMarcaDoNome(string $frase, ?string $nome): string
    {
        $frase = trim($frase);
        $p = self::primeiroNome($nome);
        if ($p === null) {
            return $frase;
        }

        return (string) preg_replace('/(?<![\p{L}])'.preg_quote($p, '/').'(?![\p{L}])/iu', self::NOME, $frase);
    }

    /** O modelo com o nome de agora no lugar de {nome} (sem nome, sai ", {nome}" inteiro). */
    public static function comNome(string $modelo, ?string $nome): string
    {
        $p = self::primeiroNome($nome);
        $texto = $p !== null
            ? str_replace(self::NOME, $p, $modelo)
            : (string) preg_replace('/,?[ \t]*'.preg_quote(self::NOME, '/').'/u', '', $modelo);

        return trim((string) preg_replace('/[ \t]+([!?.,])/u', '$1', $texto));
    }

    /** Para comparar: minúsculas, espaços juntos, {nome} no lugar do nome, sem pontuação no fim. */
    public static function normalizar(string $texto, ?string $nome): string
    {
        $t = mb_strtolower(self::comMarcaDoNome(str_replace("\n", ' ', $texto), $nome));
        $t = (string) preg_replace('/\s+/u', ' ', $t);

        return trim((string) preg_replace('/[\s.!?…;,:]+$/u', '', $t));
    }

    /** Um valor de traço para agrupar edições que concordam ("Oi, {nome}!" = "oi, {nome}."). */
    public static function canonico(string $valor): string
    {
        return self::normalizar($valor, null);
    }

    public static function chaveDaFrase(string $traco, string $fraseNormalizada): string
    {
        return $traco.':'.sha1($fraseNormalizada);
    }

    /** A frase (já normalizada) está no texto (já normalizado)? */
    public static function contem(string $textoNormalizado, string $fraseNormalizada): bool
    {
        return $fraseNormalizada !== '' && str_contains($textoNormalizado, $fraseNormalizada);
    }

    /** Quanto do texto mudou: distância de edição ÷ tamanho do maior, de 0 a 1. */
    public static function proporcao(string $antes, string $depois): float
    {
        if ($antes === $depois) {
            return 0.0;
        }
        $maior = max(strlen($antes), strlen($depois));
        if ($maior === 0) {
            return 0.0;
        }

        return round(min(1.0, levenshtein($antes, $depois) / $maior), 4);
    }

    // ── o que uma edição ensina ───────────────────────────────────────────

    /**
     * O que mudou do rascunho para o aprovado.
     *
     * @return array{escalares: array<string, string>, frases: array<string, array{traco: string, frase: string, normal: string}>}
     *   escalares: traço => valor que o dono usou (só os que ele mudou);
     *   frases: chave => frase que ele cortou (corta) ou pôs (acrescenta)
     */
    public static function observar(string $rascunho, string $aprovado, ?string $nome): array
    {
        $escalares = [];

        $sr = self::saudacao($rascunho, $nome);
        $sa = self::saudacao($aprovado, $nome);
        if (self::canonico($sr) !== self::canonico($sa)) {
            $escalares[self::SAUDACAO] = $sa;
        }

        $fechoAprovado = self::fecho($aprovado);
        $ultimoRascunho = self::paragrafos($rascunho);
        $ultimoRascunho = (string) (end($ultimoRascunho) ?: '');
        $normRascunho = self::normalizar($rascunho, $nome);
        if ($fechoAprovado !== null
            && self::normalizar($fechoAprovado, $nome) !== self::normalizar($ultimoRascunho, $nome)
            && ! self::contem($normRascunho, self::normalizar($fechoAprovado, $nome))) {
            $escalares[self::DESPEDIDA] = self::comMarcaDoNome($fechoAprovado, $nome);
        }

        $tr = self::tratamento($rascunho);
        $ta = self::tratamento($aprovado);
        if ($ta !== null && $ta !== $tr) {
            $escalares[self::TRATAMENTO] = $ta;
        }

        $lr = max(1, mb_strlen($rascunho));
        $razao = mb_strlen($aprovado) / $lr;
        if ($razao < self::CURTO_ATE) {
            $escalares[self::TAMANHO] = self::CURTO;
        } elseif ($razao > self::LONGO_DESDE) {
            $escalares[self::TAMANHO] = self::LONGO;
        }

        if (self::temEmoji($rascunho) !== self::temEmoji($aprovado)) {
            $escalares[self::EMOJI] = self::temEmoji($aprovado) ? self::COM : self::SEM;
        }

        $er = substr_count($rascunho, '!');
        $ea = substr_count($aprovado, '!');
        if ($ea === 0 && $er > 0) {
            $escalares[self::EXCLAMACAO] = self::SEM;
        } elseif ($ea > $er) {
            $escalares[self::EXCLAMACAO] = self::COM;
        }

        $normAprovado = self::normalizar($aprovado, $nome);
        $cortadas = [];
        foreach (self::frasesQueContam($rascunho, null) as $i => $f) {
            $n = self::normalizar($f, $nome);
            if (! self::contem($normAprovado, $n)) {
                $cortadas[$i] = [$f, $n];
            }
        }
        $postas = [];
        foreach (self::frasesQueContam($aprovado, $fechoAprovado) as $j => $f) {
            $n = self::normalizar($f, $nome);
            if (! self::contem($normRascunho, $n)) {
                $postas[$j] = [$f, $n];
            }
        }
        // Frase trocada no mesmo lugar (mesma vizinha antes ou depois) é reescrita, não corte nem acréscimo:
        // cortar "Consta em aberto o título abaixo:" sozinha deixaria a lista sem a frase que a apresenta.
        $fr = array_map(static fn (string $f): string => self::normalizar($f, $nome), self::frases($rascunho));
        $fa = array_map(static fn (string $f): string => self::normalizar($f, $nome), self::frases($aprovado));
        foreach (array_keys($cortadas) as $i) {
            foreach (array_keys($postas) as $j) {
                if (($fr[$i - 1] ?? null) === ($fa[$j - 1] ?? null) || ($fr[$i + 1] ?? null) === ($fa[$j + 1] ?? null)) {
                    unset($cortadas[$i], $postas[$j]);
                    break;
                }
            }
        }
        $frases = [];
        foreach ($cortadas as [$f, $n]) {
            $frases[self::chaveDaFrase(self::CORTA, $n)] = ['traco' => self::CORTA, 'frase' => self::comMarcaDoNome($f, $nome), 'normal' => $n];
        }
        foreach ($postas as [$f, $n]) {
            $frases[self::chaveDaFrase(self::ACRESCENTA, $n)] = ['traco' => self::ACRESCENTA, 'frase' => self::comMarcaDoNome($f, $nome), 'normal' => $n];
        }

        return ['escalares' => $escalares, 'frases' => $frases];
    }

    /**
     * Uma frase (normalizada) num par: estava no rascunho? ficou no aprovado?
     *
     * @return array{0: bool, 1: bool}
     */
    public static function presenca(string $normRascunho, string $normAprovado, string $frase): array
    {
        return [self::contem($normRascunho, $frase), self::contem($normAprovado, $frase)];
    }

    /**
     * Frases que podem ser aprendidas: sem conteúdo, nem a saudação, nem o fecho dado (que é a despedida).
     *
     * @return array<int, string> posição da frase no texto => frase
     */
    private static function frasesQueContam(string $texto, ?string $fecho): array
    {
        $saida = [];
        $frases = self::frases($texto);
        $fechoFrases = $fecho !== null ? self::frases($fecho) : [];
        $daSaudacao = self::frasesDaSaudacao(self::primeiraLinha($texto));
        foreach ($frases as $i => $f) {
            if ($i < $daSaudacao) {
                continue;
            }
            if (self::temConteudo($f) || mb_strlen($f) < self::FRASE_MIN || mb_strlen($f) > self::FRASE_MAX || in_array($f, $fechoFrases, true)) {
                continue;
            }
            $saida[$i] = $f;
        }

        return $saida;
    }

    // ── aplicar os traços aprendidos ──────────────────────────────────────

    /**
     * O texto montado por regra com os traços aprendidos. Ordem: corta, tratamento, pontuação, saudação,
     * frases acrescentadas e despedida (as frases do dono entram como ele escreveu).
     *
     * @param  list<array{traco: string, valor: string}>  $tracos
     * @return array{texto: string, aplicados: list<string>} aplicados = traços que mudaram o texto
     */
    public static function aplicar(string $texto, array $tracos, ?string $nome): array
    {
        $original = MensagemDoDono::normalizar($texto);
        $t = $original;
        $aplicados = [];
        $por = [];
        foreach ($tracos as $x) {
            $por[$x['traco']][] = (string) $x['valor'];
        }

        // 1. Frases que ele sempre corta (nunca a saudação nem frase com conteúdo).
        $cortes = array_map(static fn (string $f): string => self::normalizar($f, null), $por[self::CORTA] ?? []);
        if ($cortes !== []) {
            $est = self::estrutura($t);
            $daSaudacao = self::frasesDaSaudacao(self::primeiraLinha($t));
            $posicao = 0;
            $cortou = false;
            foreach ($est as $i => $linha) {
                foreach ($linha as $j => $frase) {
                    if ($posicao++ < $daSaudacao || self::temConteudo($frase)) {
                        continue;
                    }
                    if (in_array(self::normalizar($frase, $nome), $cortes, true)) {
                        unset($est[$i][$j]);
                        $cortou = true;
                    }
                }
                $est[$i] = array_values($est[$i]);
                if ($linha !== [] && $est[$i] === []) {
                    $est[$i] = null; // linha que só tinha a frase cortada some
                }
            }
            if ($cortou) {
                /** @var list<list<string>> $sobrou */
                $sobrou = array_values(array_filter($est, static fn ($l): bool => $l !== null));
                $t = self::depois($t, self::montar($sobrou), self::CORTA, $aplicados);
            }
        }

        // 2. Tratamento, do jeito que ele escreveu.
        $trat = $por[self::TRATAMENTO][0] ?? null;
        if ($trat !== null) {
            $novo = $trat === 'você'
                ? (string) preg_replace_callback('/(?<![\p{L}])(o senhor|a senhora)(?![\p{L}])/iu', static fn (array $m): string => self::mesmaCaixa($m[1], 'você'), $t)
                : (string) preg_replace_callback('/(?<![\p{L}])(você|vc)(?![\p{L}])/iu', static fn (array $m): string => self::mesmaCaixa($m[1], $trat), $t);
            $t = self::depois($t, $novo, self::TRATAMENTO, $aplicados);
        }

        // 3. Pontuação: sem exclamação, sem emoji.
        if (($por[self::EXCLAMACAO][0] ?? null) === self::SEM) {
            $novo = (string) preg_replace('/([.?])\./u', '$1', (string) preg_replace('/!+/u', '.', $t));
            $t = self::depois($t, $novo, self::EXCLAMACAO, $aplicados);
        }
        if (($por[self::EMOJI][0] ?? null) === self::SEM) {
            $novo = trim((string) preg_replace('/[ \t]{2,}/u', ' ', (string) preg_replace('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]\x{FE0F}?/u', '', $t)));
            $t = self::depois($t, $novo, self::EMOJI, $aplicados);
        }

        // 4. Saudação.
        if (isset($por[self::SAUDACAO][0])) {
            $t = self::depois($t, self::comSaudacao($t, $por[self::SAUDACAO][0], $nome), self::SAUDACAO, $aplicados);
        }

        // 5. Frases que ele sempre acrescenta: antes do fecho, num parágrafo próprio.
        $novas = [];
        $norm = self::normalizar($t, $nome);
        foreach ($por[self::ACRESCENTA] ?? [] as $f) {
            $f = self::comNome($f, $nome);
            if ($f !== '' && ! self::temConteudo($f) && ! self::contem($norm, self::normalizar($f, $nome))) {
                $novas[] = $f;
            }
        }
        if ($novas !== []) {
            $pars = self::paragrafos($t);
            $bloco = implode(' ', $novas);
            if (count($pars) > 1 && self::ehAgradecimento((string) end($pars))) {
                array_splice($pars, count($pars) - 1, 0, [$bloco]);
            } else {
                $pars[] = $bloco;
            }
            $t = self::depois($t, implode("\n\n", $pars), self::ACRESCENTA, $aplicados);
        }

        // 6. Despedida: troca o fecho que ela contém, ou entra no fim.
        if (isset($por[self::DESPEDIDA][0])) {
            $t = self::depois($t, self::comDespedida($t, self::comNome($por[self::DESPEDIDA][0], $nome), $nome), self::DESPEDIDA, $aplicados);
        }

        return ['texto' => $t, 'aplicados' => $aplicados];
    }

    /**
     * Nada que nunca muda mudou: os mesmos números (com a mesma contagem), os mesmos valores em R$ e o
     * marcador do link. `extras` = texto que o dono escreveu e pode ter número próprio (a despedida).
     *
     * @param  list<string>  $extras
     */
    public static function conteudoIntacto(string $original, string $novo, array $extras = []): bool
    {
        if (MensagemDoDono::valores($original) !== MensagemDoDono::valores($novo)) {
            return false;
        }
        if (str_contains($original, AcaoDeCobranca::MARCA_LINK) !== str_contains($novo, AcaoDeCobranca::MARCA_LINK)) {
            return false;
        }
        $semExtras = $novo;
        foreach ($extras as $e) {
            if ($e !== '') {
                $semExtras = str_replace($e, '', $semExtras);
            }
        }

        return self::numeros($original) === self::numeros($semExtras);
    }

    /** @return array<string, int> número => quantas vezes */
    private static function numeros(string $texto): array
    {
        preg_match_all('/\d+(?:[.,]\d+)*/u', $texto, $m);
        $c = array_count_values($m[0]);
        ksort($c);

        return $c;
    }

    /** @param  list<string>  $aplicados */
    private static function depois(string $antes, string $depois, string $traco, array &$aplicados): string
    {
        if ($depois !== '' && $depois !== $antes) {
            $aplicados[] = $traco;

            return $depois;
        }

        return $antes;
    }

    private static function comSaudacao(string $texto, string $modelo, ?string $nome): string
    {
        $est = self::estrutura($texto);
        $desejada = $modelo !== '' ? self::comNome($modelo, $nome) : '';
        $mudou = false;
        foreach ($est as $i => $linha) {
            if ($linha === []) {
                continue;
            }
            $n = self::frasesDaSaudacao($linha);
            if ($n > 0) {
                $atual = implode(' ', array_slice($linha, 0, $n));
                if ($desejada === '') {
                    $est[$i] = array_values(array_slice($linha, $n));
                    $mudou = true;
                } elseif (self::canonico($atual) !== self::canonico($desejada)) {
                    $est[$i] = array_merge([$desejada], array_slice($linha, $n));
                    $mudou = true;
                }
            } elseif ($desejada !== '') {
                array_unshift($linha, $desejada);
                $est[$i] = $linha;
                $mudou = true;
            }
            break;
        }

        return $mudou ? self::montar($est) : $texto;
    }

    private static function comDespedida(string $texto, string $despedida, ?string $nome): string
    {
        if ($despedida === '') {
            return $texto;
        }
        $pars = self::paragrafos($texto);
        $ultimo = (string) (end($pars) ?: '');
        $nd = self::normalizar($despedida, $nome);
        $nu = self::normalizar($ultimo, $nome);
        if ($nu === $nd) {
            return $texto;
        }
        if (count($pars) > 1 && self::ehFecho($ultimo) && self::contem($nd, $nu)) {
            $pars[count($pars) - 1] = $despedida; // "Obrigado!" → "Obrigado!\nWagner, WR2"
        } else {
            $pars[] = $despedida;
        }

        return implode("\n\n", $pars);
    }

    /** "Você" → "O senhor", "você" → "o senhor". */
    private static function mesmaCaixa(string $de, string $para): string
    {
        $primeira = mb_substr($de, 0, 1);

        return $primeira !== mb_strtolower($primeira) ? mb_strtoupper(mb_substr($para, 0, 1)).mb_substr($para, 1) : $para;
    }

    // ── em palavras ───────────────────────────────────────────────────────

    /** O traço em linguagem simples, para a tela ("Você começa com 'Oi, <nome>'"). */
    public static function descrever(string $traco, string $valor): string
    {
        $v = str_replace(self::NOME, '<nome>', str_replace("\n", ' ', $valor));

        return match ($traco) {
            self::SAUDACAO   => $valor === '' ? 'Você não começa com saudação' : 'Você começa com "'.$v.'"',
            self::DESPEDIDA  => 'Você termina com "'.$v.'"',
            self::TRATAMENTO => 'Você trata a pessoa por "'.$v.'"',
            self::TAMANHO    => $valor === self::CURTO ? 'Você prefere mensagens mais curtas' : 'Você prefere explicar um pouco mais',
            self::EMOJI      => $valor === self::COM ? 'Você usa emoji' : 'Você não usa emoji',
            self::EXCLAMACAO => $valor === self::COM ? 'Você usa ponto de exclamação' : 'Você não usa ponto de exclamação',
            self::CORTA      => 'Você corta "'.$v.'"',
            self::ACRESCENTA => 'Você acrescenta "'.$v.'"',
            default          => $v,
        };
    }

    /** O nome curto do que foi ajustado, para a linha discreta do cartão. */
    public static function rotuloNoCartao(string $traco): string
    {
        return match ($traco) {
            self::SAUDACAO   => 'saudação',
            self::DESPEDIDA  => 'despedida',
            self::TRATAMENTO => 'tratamento',
            self::EXCLAMACAO, self::EMOJI => 'pontuação',
            self::CORTA      => 'frases que você corta',
            self::ACRESCENTA => 'frases que você acrescenta',
            default          => $traco,
        };
    }

    /**
     * O jeito do dono como instrução de estilo para a IA que reescreve o miolo do recado. Só os traços
     * que cabem no miolo (saudação e despedida ficam com a regra). '' = nada aprendido.
     *
     * @param  list<array{traco: string, valor: string}>  $tracos
     */
    public static function instrucao(array $tracos): string
    {
        $linhas = [];
        $cortes = [];
        foreach ($tracos as $x) {
            $v = (string) $x['valor'];
            $linha = match ($x['traco']) {
                self::TRATAMENTO => 'Trate a pessoa por "'.$v.'".',
                self::TAMANHO    => $v === self::CURTO ? 'Escreva mais curto: o dono costuma encurtar as mensagens.' : 'O dono costuma explicar um pouco mais: pode deixar mais claro, sem acrescentar fato nenhum.',
                self::EMOJI      => $v === self::COM ? 'Pode usar um emoji, no máximo.' : 'Não use emoji.',
                self::EXCLAMACAO => $v === self::COM ? 'Pode usar ponto de exclamação.' : 'Não use ponto de exclamação.',
                default          => null,
            };
            if ($linha !== null) {
                $linhas[] = '- '.$linha;
            }
            if ($x['traco'] === self::CORTA) {
                $cortes[] = '"'.str_replace(self::NOME, 'o nome da pessoa', $v).'"';
            }
        }
        if ($cortes !== []) {
            $linhas[] = '- Não use estas frases: '.implode('; ', array_slice($cortes, 0, 8)).'.';
        }

        return implode("\n", $linhas);
    }
}
