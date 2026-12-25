<?php

declare(strict_types=1);

namespace App\Support\Privacy;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Tira de um texto o que identifica gente, antes de ele ir para uma IA de fora: nome (conhecido ou não),
 * endereço, nascimento, documento, conta bancária, número de processo, telefone e e-mail. O
 * {@see PiiRedactor} cobre só número e e-mail bem formatados; aqui entram também o nome, o número
 * escrito com espaço e o que não tem formato fixo.
 *
 * Na dúvida, tira: o rascunho perde uma palavra, não a pessoa. É uma redução de risco, não uma garantia:
 * apelido, nome escrito em minúsculas que não está no cadastro e história que só uma pessoa viveu passam.
 */
final class TextoSemPessoas
{
    /** Primeiros nomes comuns no Brasil: com maiúscula, são de uma pessoa. */
    private const NOMES = 'Adriana|Adriano|Alessandra|Alex|Alexandre|Alice|Aline|Amanda|Ana|Anderson|André|Andreia|Andressa|Ângela|Antônia|Antônio|Aparecida|Arthur|Beatriz|Benedito|Bernardo|Bianca|Bruna|Bruno|Camila|Carla|Carlos|Carolina|Cecília|Célia|César|Cláudia|Cláudio|Cleusa|Cristiane|Cristina|Daniel|Daniela|Davi|Débora|Denise|Diego|Edson|Eduarda|Eduardo|Elaine|Eliane|Elisa|Elza|Emanuel|Enzo|Erica|Fábio|Felipe|Fernanda|Fernando|Flávia|Flávio|Francisca|Francisco|Gabriel|Gabriela|Geraldo|Gilberto|Gisele|Giovana|Guilherme|Gustavo|Heitor|Helena|Henrique|Igor|Inês|Isabel|Isabela|Isadora|Ivone|Jaqueline|Jéssica|Joana|João|Joaquim|Jorge|José|Josefa|Juliana|Júlia|Júlio|Karina|Kátia|Lara|Larissa|Laura|Leandro|Leonardo|Letícia|Lorena|Lourdes|Luana|Lucas|Lúcia|Luciana|Luciano|Luís|Luísa|Luiz|Luiza|Manoel|Manuel|Manuela|Marcela|Marcelo|Márcia|Márcio|Marcos|Margarida|Maria|Mariana|Marina|Mário|Marlene|Marta|Mateus|Matheus|Maurício|Miguel|Mônica|Murilo|Natália|Nathalia|Neusa|Nicole|Otávio|Patrícia|Paula|Paulo|Pedro|Rafael|Rafaela|Raimunda|Raimundo|Raquel|Regina|Renata|Renato|Ricardo|Rita|Roberta|Roberto|Rodrigo|Rogério|Rosa|Rosana|Rosângela|Sabrina|Samuel|Sandra|Sara|Sebastião|Sérgio|Silvana|Sílvia|Simone|Sônia|Sophia|Sofia|Sueli|Tatiana|Terezinha|Tereza|Thiago|Tiago|Valéria|Vanessa|Vera|Vicente|Vinícius|Vitória|Vitor|Viviane|Wagner|Yasmin|Zélia';

    /** Depois destas palavras, a maiúscula é o nome de alguém. */
    private const RELACOES = 'mãe|pai|esposa|esposo|marido|mulher|companheir[oa]|namorad[oa]|filh[oa]s?|irmã[o]?s?|av[óô]|vov[óô]|net[oa]s?|ti[oa]|prim[oa]|sogr[oa]|cunhad[oa]|genro|nora|sobrinh[oa]|madrasta|padrasto|madrinha|padrinho|acompanhante|acompanhad[oa] (?:de|por|pel[oa])|cuidador[a]?|responsável|vizinh[oa]|amig[oa]|patr[ãõ][o]?|chefe|don[a]|seu|sr\.?|sra\.?|dr\.?|dra\.?|doutor[a]?|autor[a]?|r[ée]u|ré|reclamante|reclamad[oa]|requerente|requerid[oa]|testemunha|juiz|juíza|desembargador[a]?|promotor[a]?|advogad[oa]|perit[oa]|presidente|tesoureir[oa]|secretári[oa]|professor[a]?|coordenador[a]?|diretor[a]?|voluntári[oa]|beneficiári[oa]|associad[oa]|alun[oa]|menin[oa]|paciente|cliente|chamad[oa]|nome';

    /** Palavra que mostra que a sequência com maiúsculas não é nome de gente (sem acento, minúscula). */
    private const NAO_E_GENTE = 'acao acordao agencia andamento artigo assembleia assistencia associacao atestado ato audiencia aula autos auxilio avaliacao bairro banco belo beneficio boletim braco brasil caixa camara capivari cartorio casa causa centro certidao cidade civel civil clinica codigo comarca comprovante conselho constituicao consumidor contestacao contrato cooperativa criciuma decreto defensoria defesa delegacia departamento desembargo direito direitos diretoria distrito doenca edital educacao empresa escala escola espirito estado estadual estatuto excelentissima excelentissimo exercicio faculdade fatos federacao federal fisioterapia florianopolis forum fundacao fundo governo grande grupo hospital igreja incidente indice inicial instituto juizado juizo justica laguna laudo lei leste ltda manobra mato merito metodo minas ministerio movimento municipal municipio nacional norte nota nova novo objeto oeste oficina orgao pagina parecer pedido pedidos penal peticao pilates plano policia porto posto prefeitura preliminar previdencia previdenciario processo procuradoria programa projeto prova provas publica publico questionario recibo recurso regional rio saude secretaria seguridade seguro sentenca servico sinal sindicato sindrome sistema social sociedade sul sumula superior supremo tecnica termo teste trabalho tratamento tribunal tubarao turma tutela uniao unidade universidade urgencia vara';

    /** Palavra comum que abre frase com maiúscula: sai da conta antes de decidir se é um nome. */
    private const ABRE_FRASE = 'a ainda ajuda alongamento ante ao apos as assim atende atendemos com como conta contato da das de depois disse do doutor doutora dona dos dr dra durante e ela ele eles em entre esta este exmo exma faz fez foi fomos ha hoje iniciou isso juiz juiza ja mais manteve mas melhora mobilizacao mora na nao nas no nome nos nossa nosso o onde ontem orientada orientado os paciente para participam participou pela pelo pessoas por quando que queixa realizou recebeu recebeu-se refere referiu relata relatou requer segundo sem senhor senhora seu sou somos sua tambem tem treino um uma veio vem vive';

    private const PALAVRA = '\p{Lu}[\p{L}\x{2019}\'\-]*';

    private const LIGA = '(?i:d[aeo]s?|del|di|e)';

    public function __construct(private readonly PiiRedactor $pii) {}

    /**
     * @param  array<string, string>  $conhecidos  nome → marca que fica no lugar, como "[cliente]"
     * @param  list<string|null>  $numeros  telefones e documentos do cadastro
     * @param  list<string|null>  $emails
     * @param  bool  $ditado  tira também a parte do nome conhecido escrita em minúsculas (texto ditado)
     */
    public function limpar(string $texto, array $conhecidos = [], array $numeros = [], array $emails = [], bool $ditado = false): string
    {
        $conhecidos = array_filter($conhecidos, fn ($nome) => trim((string) $nome) !== '', ARRAY_FILTER_USE_KEY);
        uksort($conhecidos, fn ($a, $b) => mb_strlen((string) $b) <=> mb_strlen((string) $a));
        foreach ($conhecidos as $nome => $marca) {
            $partes = self::partes((string) $nome);
            if (count($partes) > 1) {
                $texto = (string) preg_replace('/(?<![\p{L}\p{N}])'.implode('\s+(?:'.self::LIGA.'\s+)?', array_map(self::semAcento(...), $partes)).'(?![\p{L}\p{N}])/iu', $marca, $texto);
            }
        }
        foreach (array_filter(array_map('strval', $emails)) as $e) {
            $texto = str_ireplace($e, '[e-mail]', $texto);
        }
        $texto = $this->semNumeros($texto, $numeros);
        $texto = $this->semNomes($texto, $conhecidos);
        foreach ($conhecidos as $nome => $marca) {
            foreach (self::partes((string) $nome) as $p) {
                // Parte curta ("Sá") só sai com a maiúscula do nome, para não estragar outras palavras.
                $livre = $ditado && mb_strlen($p) >= 3;
                $texto = (string) preg_replace('/(?<![\p{L}\p{N}])'.($livre ? '' : '(?-i:(?=\p{Lu}))').(mb_strlen($p) >= 3 ? self::semAcento($p) : preg_quote($p, '/')).'(?![\p{L}\p{N}])/iu', $marca, $texto);
            }
        }

        return $this->pii->redact($texto);
    }

    /**
     * Nomes completos do cadastro da empresa que aparecem no texto, para somar aos conhecidos.
     *
     * @return array<string, string> nome → "[pessoa]"
     */
    public function doCadastro(int $businessId, string $texto): array
    {
        $alvo = ' '.self::simples($texto).' ';
        $achados = [];
        DB::table('contacts')->where('business_id', $businessId)->whereNull('deleted_at')->select(['id', 'name'])->orderBy('id')
            ->chunkById(2000, function ($linhas) use ($alvo, &$achados) {
                foreach ($linhas as $c) {
                    $partes = array_map(self::simples(...), self::partes((string) $c->name));
                    if (count($partes) > 1 && ! self::naoEGente($partes) && str_contains($alvo, ' '.$partes[0].' ') && str_contains($alvo, ' '.end($partes).' ')) {
                        $achados[(string) $c->name] = '[pessoa]';
                    }
                }
            });

        return $achados;
    }

    /** @param  list<string|null>  $numeros */
    private function semNumeros(string $texto, array $numeros): string
    {
        foreach ($numeros as $numero) {
            // O mesmo número com espaço, ponto ou traço em qualquer lugar.
            $d = (string) preg_replace('/\D/', '', (string) $numero);
            if (strlen($d) >= 8) {
                $texto = (string) preg_replace('/(?:\+?\(?\d[\d\s().\-]{0,8})?'.implode('[\s().\-\/]*', str_split(strlen($d) > 11 ? $d : substr($d, -8))).'(?!\d)/u', '[número]', $texto);
            }
        }
        $trocas = [
            '/(?<!\d)\d{7}-?\d{2}\.?\d{4}\.?\d\.?\d{2}\.?\d{4}(?!\d)/u' => '[processo]',
            '/\b((?i:rua|r\.|av\.?|avenida|travessa|tv\.|rodovia|rod\.|estrada|praça|alameda|servidão|loteamento|condomínio|residencial))\s+(?:d[aeo]s?\s+)?[\p{Lu}\d][^,\n;.]{1,60}(?:,?\s*(?i:n(?:[ºo°.]|úmero)*\s*)?\d{1,6}\p{L}?(?!\p{L}))?(?:,?\s*(?i:apto?|apartamento|casa|bloco|bl|sala|fundos|lote|quadra)\.?\s*\w{1,6})*(?:,?\s*(?i:bairro)\s+\p{Lu}[^,\n;.]{1,40})?/u' => '[endereço]',
            '/\b(?i:bairro)\s+(?:d[aeo]s?\s+)?\p{Lu}[\p{L}]+(?:\s+(?:d[aeo]s?\s+)?\p{Lu}[\p{L}]+)*/u' => '[endereço]',
            '/\b((?i:nascid[oa]|nascimento|nasceu|nasc\.?|DN))\b([^\d\n]{0,20})(?:\d{1,2}[\/.\- ]\d{1,2}[\/.\- ]\d{2,4}|\d{1,2}º?\s+de\s+\p{L}+(?:\s+de\s+\d{4})?)/u' => '$1$2[nascimento]',
            '/\b(?i:conta(?:[\s-]+(?:corrente|poupança|salário))?|c\/c|poupança|ag[êe]ncia|ag\.|chave\s+pix|pix)\b[^\d\n$]{0,15}\d[\d.\-\/]{2,20}[\dxX]?/u' => '[conta]',
            '/\b(?:RG|R\.G\.|(?i:identidade|CNH|CNS|CTPS|PIS|PASEP|NIT|NIS|NB|OAB|passaporte|matrícula|t[íi]tulo de eleitor|cart[ãa]o (?:do )?SUS|prontu[áa]rio|carteir(?:a|inha)))\b[^\d\n]{0,20}\d(?:[\d.\-\/ ]{2,20}[\dxX])/u' => '[documento]',
            '/(?<![\d.,])(?<!R\$)(?<!R\$ )\d{1,2}\.\d{3}\.\d{3}(?:-?[\dxX])?(?![\d]|,\d{2})/u' => '[documento]',
            '/(?<!\d)\d{3}[\s.]\d{3}[\s.]\d{3}[\s.\-]{1,3}\d{2}(?!\d)/u' => '[documento]',
            '/(?<!\d)\d{2}[\s.]\d{3}[\s.]\d{3}[\s.\/]{1,3}\d{4}[\s.\-]{1,3}\d{2}(?!\d)/u' => '[documento]',
            // Telefone de qualquer pessoa: com DDD ou celular de 9 dígitos, com o separador que for.
            '/(?<!\d)(?:\+?55[\s.\-]*)?(?:\(?0?\d{2}\)?[\s.\-]*9?[\s.\-]*\d{4}|9[\s.\-]*\d{4}|(?!20\d\d)[2-5]\d{3}(?=[\s.\-]))[\s.\-]*\d{4}(?!\d)/u' => '[número]',
        ];
        foreach ($trocas as $padrao => $marca) {
            $texto = (string) preg_replace($padrao, $marca, $texto);
        }

        return $texto;
    }

    /** @param  array<string, string>  $conhecidos */
    private function semNomes(string $texto, array $conhecidos): string
    {
        $partes = array_map(fn ($nome) => array_map(self::simples(...), self::partes((string) $nome)), array_keys($conhecidos));
        $marcas = array_values($conhecidos);
        $marca = function (array $palavras) use ($partes, $marcas): string {
            foreach ($partes as $i => $p) {
                if (array_diff($palavras, $p) === []) {
                    return $marcas[$i];
                }
            }

            return '[pessoa]';
        };
        $sequencia = self::PALAVRA.'(?:\s+(?:'.self::LIGA.'\s+)?'.self::PALAVRA.')*';
        $letras = (int) preg_match_all('/\p{L}/u', $texto);
        $gritado = $letras > 0 && preg_match_all('/\p{Lu}/u', $texto) / $letras > 0.6;
        $gritado || $texto = (string) preg_replace_callback('/\b((?i:'.self::RELACOES.'))((?:\s*[:,(\-]\s*|\s+)(?:(?i:a|o|é|se chama|chamad[oa])\s+)?)((?!(?i:sra?|dra?|seu|dona|doutora?)\b)'.$sequencia.')/u',
            function (array $m) use ($marca) {
                $p = array_map(self::simples(...), self::partes($m[3]));

                return self::naoEGente($p) || array_diff($p, explode(' ', self::ABRE_FRASE)) === [] ? $m[0] : $m[1].$m[2].$marca($p);
            }, $texto);

        return (string) preg_replace_callback('/(?<![\p{L}\d\[])'.$sequencia.'/u', function (array $m) use ($marca, $gritado) {
            // "João e Zenilda" são duas pessoas: cada pedaço é visto sozinho, e um puxa o outro.
            $pedacos = preg_split('/(\s+(?i:e)\s+)/u', $m[0], -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$m[0]];
            $vistos = array_map(fn ($x) => $this->pedaco($x, $gritado), $pedacos);
            $tem = in_array('gente', array_column($vistos, 'tipo'), true);
            $out = '';
            foreach ($pedacos as $i => $x) {
                $v = $vistos[$i];
                $out .= $i % 2 === 1 || $v['palavras'] === [] || ! ($v['tipo'] === 'gente' || ($tem && $v['tipo'] === 'solto')) ? $x : $v['antes'].$marca($v['palavras']).$v['depois'];
            }

            return $out;
        }, $texto);
    }

    /** @return array{tipo: 'gente'|'solto'|'outro', antes: string, depois: string, palavras: list<string>} */
    private function pedaco(string $x, bool $gritado): array
    {
        $t = preg_split('/(\s+)/u', $x, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $abre = array_flip(explode(' ', self::ABRE_FRASE));
        $i = 0;
        while ($i < count($t) && isset($abre[self::simples($t[$i])])) {
            $i += 2;
        }
        $nada = ['tipo' => 'outro', 'antes' => $x, 'depois' => '', 'palavras' => []];
        $resto = array_slice($t, $i);
        $palavras = array_values(array_filter(array_map(self::simples(...), self::partes(implode('', $resto)))));
        if ($palavras === [] || (! $gritado && self::naoEGente($palavras)) || preg_match('/^sa(?:o|nta|nto)$/', $palavras[0]) === 1) {
            return $nada;
        }
        $comuns = array_flip(array_map(self::simples(...), explode('|', self::NOMES)));
        if ($gritado) {
            // Texto todo em maiúsculas: a frase inteira é uma sequência. Sai do primeiro nome em diante, até quatro palavras.
            foreach ($resto as $k => $p) {
                if ($k % 2 === 0 && isset($comuns[self::simples($p)])) {
                    $fim = $k + 1;
                    for ($q = 1; $q < 5 && isset($resto[$fim + 1]); $q++) {
                        $prox = self::simples($resto[$fim + 1]);
                        if (self::naoEGente([$prox]) || (isset($abre[$prox]) && ! in_array($prox, ['da', 'de', 'do', 'das', 'dos'], true))) {
                            break;
                        }
                        $fim += 2;
                    }

                    return ['tipo' => 'gente', 'antes' => implode('', array_slice($t, 0, $i + $k)), 'depois' => implode('', array_slice($resto, $fim)),
                        'palavras' => array_values(array_filter(array_map(self::simples(...), self::partes(implode('', array_slice($resto, $k, $fim - $k))))))];
                }
            }

            return $nada;
        }
        $gente = count($palavras) > 1 ? count(array_filter($palavras, fn ($p) => mb_strlen($p) > 2)) > 1 : isset($comuns[$palavras[0]]);

        return ['tipo' => $gente ? 'gente' : 'solto', 'antes' => implode('', array_slice($t, 0, $i)), 'depois' => '', 'palavras' => $palavras];
    }

    /** @param  list<string>  $palavras */
    private static function naoEGente(array $palavras): bool
    {
        return array_intersect($palavras, explode(' ', self::NAO_E_GENTE)) !== [];
    }

    /** @return list<string> as palavras do nome, sem "da", "de", "e" */
    private static function partes(string $nome): array
    {
        return array_values(array_filter(preg_split('/\s+/u', trim($nome)) ?: [], fn ($x) => mb_strlen($x) >= 2 && preg_match('/^(?:d[aeo]s?|del|di|du)$/iu', $x) !== 1));
    }

    private static function simples(string $t): string
    {
        return trim((string) preg_replace('/[^a-z0-9\-]+/', ' ', mb_strtolower(Str::ascii($t))));
    }

    /** "João" acha João, JOÃO e Joao; "Joao" também acha João. */
    private static function semAcento(string $palavra): string
    {
        $grupos = ['a' => 'aáàâãä', 'e' => 'eéèêë', 'i' => 'iíìîï', 'o' => 'oóòôõö', 'u' => 'uúùûü', 'c' => 'cç', 'n' => 'nñ'];

        return implode('', array_map(fn ($l) => isset($grupos[$l]) ? '['.$grupos[$l].']' : preg_quote($l, '/'), mb_str_split(mb_strtolower(Str::ascii($palavra)))));
    }
}
