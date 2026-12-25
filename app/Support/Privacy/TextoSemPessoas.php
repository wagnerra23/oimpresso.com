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
 * apelido, nome raro escrito em minúsculas que não está no cadastro e história que só uma pessoa viveu passam.
 */
final class TextoSemPessoas
{
    /** Primeiros nomes comuns no Brasil: com maiúscula, são de uma pessoa. */
    private const NOMES = 'Adriana|Adriano|Alessandra|Alex|Alexandre|Alice|Aline|Amanda|Ana|Anderson|André|Andreia|Andressa|Ângela|Antônia|Antônio|Aparecida|Arthur|Beatriz|Benedito|Bernardo|Bianca|Bruna|Bruno|Camila|Carla|Carlos|Carolina|Cecília|Célia|César|Cláudia|Cláudio|Cleusa|Cristiane|Cristina|Daniel|Daniela|Davi|Débora|Denise|Diego|Edson|Eduarda|Eduardo|Elaine|Eliane|Elisa|Elza|Emanuel|Enzo|Erica|Fábio|Felipe|Fernanda|Fernando|Flávia|Flávio|Francisca|Francisco|Gabriel|Gabriela|Geraldo|Gilberto|Gisele|Giovana|Guilherme|Gustavo|Heitor|Helena|Henrique|Igor|Inês|Isabel|Isabela|Isadora|Ivone|Jaqueline|Jéssica|Joana|João|Joaquim|Jorge|José|Josefa|Juliana|Júlia|Júlio|Karina|Kátia|Lara|Larissa|Laura|Leandro|Leonardo|Letícia|Lorena|Lourdes|Luana|Lucas|Lúcia|Luciana|Luciano|Luís|Luísa|Luiz|Luiza|Manoel|Manuel|Manuela|Marcela|Marcelo|Márcia|Márcio|Marcos|Margarida|Maria|Mariana|Marina|Mário|Marlene|Marta|Mateus|Matheus|Maurício|Miguel|Mônica|Murilo|Natália|Nathalia|Neusa|Nicole|Otávio|Patrícia|Paula|Paulo|Pedro|Rafael|Rafaela|Raimunda|Raimundo|Raquel|Regina|Renata|Renato|Ricardo|Rita|Roberta|Roberto|Rodrigo|Rogério|Rosa|Rosana|Rosângela|Sabrina|Samuel|Sandra|Sara|Sebastião|Sérgio|Silvana|Sílvia|Simone|Sônia|Sophia|Sofia|Sueli|Tatiana|Terezinha|Tereza|Thiago|Tiago|Valéria|Vanessa|Vera|Vicente|Vinícius|Vitória|Vitor|Viviane|Wagner|Yasmin|Zélia|Abigail|Adalberto|Adelaide|Adelino|Ademar|Ademir|Adilson|Admilson|Aécio|Agnaldo|Agostinho|Airton|Alan|Alana|Alberto|Alcides|Alda|Aldo|Alexsandro|Alfredo|Almir|Altair|Aluísio|Alzira|Amauri|Amélia|Angélica|Anita|Antonella|Antonieta|Araci|Ariane|Armando|Arnaldo|Arlete|Arlindo|Artur|Augusto|Augusta|Aurélio|Bárbara|Benjamin|Berenice|Bernadete|Breno|Brenda|Caio|Caique|Camilo|Carina|Carmem|Carmen|Cássia|Cássio|Catarina|Célio|Celina|Celso|Cícera|Cícero|Cintia|Cíntia|Clarice|Clarissa|Claudete|Claudinei|Claudineia|Cleber|Cleide|Cleiton|Clóvis|Conceição|Creuza|Cristiano|Cristóvão|Dalila|Dalva|Damião|Daiane|Daiana|Danilo|Danielle|Daniele|Darci|Darlan|Deise|Dejair|Denis|Dênis|Deolinda|Diana|Dilma|Dirce|Dirceu|Djalma|Donizete|Doralice|Edgar|Edilson|Edinaldo|Edite|Edith|Edivaldo|Edmar|Edmilson|Edna|Ednaldo|Elen|Elenice|Eleonora|Eliana|Elias|Eliete|Elio|Élio|Elisabete|Elisângela|Elizabeth|Elizete|Eloá|Eloísa|Elton|Elvira|Emerson|Emília|Emílio|Érica|Erick|Érico|Ernesto|Estela|Ester|Eugênia|Eugênio|Eunice|Eurico|Evandro|Evelyn|Everton|Ezequiel|Fabiana|Fabiano|Fabíola|Fabrício|Fátima|Felícia|Flaviana|Francine|Francielle|Frederico|Genésio|Genivaldo|Geovana|Geovane|Geralda|Gerson|Getúlio|Gilda|Gilmar|Gilson|Giovanni|Gislaine|Graziela|Greice|Guiomar|Hamilton|Haroldo|Hélio|Heloísa|Hilda|Horácio|Hugo|Iara|Iracema|Irene|Irineu|Isaac|Isabelle|Isaura|Ismael|Itamar|Ivan|Ivani|Ivanilde|Ivete|Ivo|Ivonete|Jair|Jairo|Janaína|Jandira|Janete|Jean|Jeferson|Jefferson|Jeni|Joel|Joice|Jonas|Jonatas|Jonathan|Jordana|Josiane|Josué|Jucélia|Juçara|Judite|Jurandir|Juraci|Jussara|Kaique|Karen|Karine|Karla|Kauã|Kauê|Kelly|Késia|Kevin|Lauro|Lázaro|Leila|Lenir|Leonor|Leopoldo|Leonice|Lia|Lidiane|Lígia|Lilian|Liliane|Lindalva|Lívia|Luan|Lucélia|Lucilene|Lucimar|Lucinda|Ludmila|Luciene|Luzia|Magali|Maicon|Maiara|Maitê|Manoela|Marcelle|Marcílio|Marcus|Marilda|Marilene|Marília|Marilu|Marisa|Maristela|Marli|Marlon|Matilde|Maura|Mauro|Mayara|Melissa|Michel|Michele|Michelle|Milena|Milton|Miriam|Mirian|Moacir|Moisés|Morgana|Nádia|Nair|Nara|Natan|Neide|Nélio|Nelson|Neuza|Neli|Nereu|Newton|Nicolas|Nilce|Nilda|Nilson|Nilton|Nilza|Noemi|Odair|Odete|Odilon|Olavo|Olga|Olívia|Orlando|Oscar|Osmar|Osvaldo|Osvaldina|Osni|Otília|Palmira|Pâmela|Priscila|Quitéria|Rafaella|Ramon|Raul|Rebeca|Regiane|Reginaldo|Reinaldo|Renan|Rogéria|Romeu|Ronaldo|Ronan|Rosalina|Rosane|Roseli|Rosemary|Rosilene|Rosimeri|Rubens|Ruth|Salete|Samanta|Samara|Sandro|Saulo|Selma|Severino|Severina|Sheila|Shirley|Sidnei|Silas|Silmara|Silvia|Silvio|Sílvio|Solange|Soraia|Stefany|Stella|Suelen|Suzana|Suzane|Tadeu|Taís|Tainá|Tales|Talita|Tamara|Tânia|Tarcísio|Telma|Teodoro|Teresa|Teresinha|Thaís|Thales|Thalita|Thayná|Thaynara|Valdeci|Valdemar|Valdir|Valdirene|Valentina|Valmir|Valmor|Valter|Vanda|Vanderlei|Vânia|Vanilda|Vanilde|Velma|Verônica|Vilma|Vilson|Virgínia|Viviana|Vladimir|Waldemar|Waldir|Walter|Wanda|Wanderlei|Wellington|Wendel|Wesley|William|Willian|Wilma|Wilson|Yago|Yara|Yuri|Zaira|Zenaide|Zenilda|Zilda|Zilma|Zoraide|Zuleica|Zulmira';

    /** Em minúsculas, estes são também palavra comum ou parte de lugar ("rosa", "aparecida", "são paulo"): só com maiúscula. */
    private const SO_COM_MAIUSCULA = 'alice amelia aparecida augusta augusto bianca cassia celeste cesar clarice conceicao cristina estela eva fatima flora gloria helena iris jean jonas jose lara lia lourdes luzia mara margarida marina marta melissa milena nara nicole paulo pedro regina rita romeu rosa rosana salete sara serena severa severino sofia stella tales vera vitoria yara iara ivo';

    /** Sobrenomes comuns: continuam o nome escrito em minúsculas ou num texto todo em maiúsculas. */
    private const SOBRENOMES = 'abreu aguiar albuquerque almeida alves amaral amorim andrade antunes araujo assis assuncao azevedo barbosa barcelos barreto barros batista becker bernardes bezerra bittencourt borges braga brito brum bueno cabral caldas camargo campos cardoso carneiro carvalho castro cavalcanti chaves coelho correa correia costa coutinho cruz cunha dantas dias duarte esteves farias fernandes ferraz ferreira figueiredo fonseca fontes franca franco freitas furtado galvao garcia goncalves gomes goulart guedes guerra guimaraes hoffmann jesus junior klein lacerda leal leao leite lemos lima lisboa lopes luz macedo machado maciel magalhaes maia martins marques matos mattos medeiros meireles melo mello mendes mendonca menezes miranda monteiro moraes morais moreira mota moura muller nascimento neto neves nogueira nunes oliveira pacheco paiva peixoto pereira peres pimentel pinheiro pinto pires porto prado prates queiroz quadros ramos rangel rezende ribeiro rocha rodrigues sales sampaio santana santos schmidt schneider silva silveira simoes siqueira soares sousa souza tavares teixeira teles toledo torres trindade valente vargas vasconcelos vaz viana vidal vieira weber xavier';

    /** Palavra de saúde nunca é parte de um nome: "Dor Crônica" e "Lúpus Eritematoso" ficam. */
    private const DE_SAUDE = 'dor|dores (?:crônicas?|articular(?:es)?|musculares?|lombares?)|crônic[oa]s?|agud[oa]s?|fadiga|cansaço|lúpus|eritematoso|sistêmic[oa]|fibromialgia|artrites?|artroses?|osteoartrites?|osteoporose|reumatoide|reumatológic[oa]s?|espondilite|anquilosante|gota|lombar|lombalgia|cervical|cervicalgia|torácic[oa]|sacroilíac[oa]|coluna|ombros?|joelhos?|quadril|tornozelos?|punhos?|cotovelos?|hérnias?|discal|discais|tendinite|tendinopatia|bursite|escoliose|miofascial|diabetes|mellitus|hipertensão|hipotireoidismo|ansiedade|depressão|insônia|cefaleia|enxaqueca|parkinson|alzheimer|avc|esclerose|múltipla|mobilização|alongamento|fortalecimento|cinesioterapia|eletroterapia|hidroterapia|acupuntura|marcha|equilíbrio|flexão|extensão|abdução|adução|rotação|pregabalina|gabapentina|duloxetina|amitriptilina|ciclobenzaprina|fluoxetina|sertralina|paracetamol|dipirona|ibuprofeno|naproxeno|tramadol|codeína|prednisona|metotrexato|hidroxicloroquina|losartana|metformina|levotiroxina';

    /** Num texto todo em maiúsculas, depois destas vem o nome de alguém, conhecido ou não. */
    private const DE_QUEM = 'mae pai esposa esposo marido companheiro companheira filho filha irmao irma avo neto neta tio tia dona sr sra senhor senhora dr dra doutor doutora autor autora reu re testemunha cuidador cuidadora vizinho vizinha';

    /** Depois destas palavras, a maiúscula é o nome de alguém. */
    private const RELACOES = 'mãe|pai|esposa|esposo|marido|mulher|companheir[oa]|namorad[oa]|filh[oa]s?|irmã[o]?s?|av[óô]|vov[óô]|net[oa]s?|ti[oa]|prim[oa]|sogr[oa]|cunhad[oa]|genro|nora|sobrinh[oa]|madrasta|padrasto|madrinha|padrinho|acompanhante|acompanhad[oa] (?:de|por|pel[oa])|cuidador[a]?|responsável|vizinh[oa]|amig[oa]|patr[ãõ][o]?|chefe|don[a]|seu|sr\.?|sra\.?|dr\.?|dra\.?|doutor[a]?|autor[a]?|r[ée]u|ré|reclamante|reclamad[oa]|requerente|requerid[oa]|testemunha|juiz|juíza|desembargador[a]?|promotor[a]?|advogad[oa]|perit[oa]|presidente|tesoureir[oa]|secretári[oa]|professor[a]?|coordenador[a]?|diretor[a]?|voluntári[oa]|beneficiári[oa]|associad[oa]|alun[oa]|menin[oa]|paciente|cliente|chamad[oa]|nome';

    /** Palavra que mostra que a sequência com maiúsculas não é nome de gente (sem acento, minúscula). */
    private const NAO_E_GENTE = 'acao acordao agencia andamento artigo assembleia assistencia associacao atestado ato audiencia aula autos auxilio avaliacao bairro banco belo beneficio boletim braco brasil caixa camara capivari cartorio casa causa centro certidao cidade civel civil clinica codigo comarca comprovante conselho constituicao consumidor crioterapia down contestacao contrato cooperativa criciuma decreto defensoria defesa delegacia departamento desembargo direito direitos diretoria distrito doenca edital educacao empresa escala escola espirito estado exercicios estadual estatuto excelentissima excelentissimo exercicio faculdade fatos federacao federal fisioterapia florianopolis forum fundacao fundo governo grande grupo hospital igreja incidente indice inicial instituto juizado juizo justica laguna laudo lei leste ltda manobra mato merito metodo minas ministerio mobilidade movimento municipal municipio nacional norte nota nova novo objeto oeste oficina orgao pagina parecer pedido pedidos penal peticao pilates plano policia porto posto prefeitura preliminar previdencia previdenciario processo procuradoria programa projeto prova provas publica publico questionario recibo recurso regional rio saude secretaria seguridade seguro sentenca servico sinal sindicato sindrome sistema social sociedade sul sumula superior supremo tecnica termo teste trabalho tratamento tribunal tubarao turma tutela uniao unidade universidade urgencia vara';

    /** Palavra comum que abre frase com maiúscula: sai da conta antes de decidir se é um nome. */
    private const ABRE_FRASE = 'a acompanha avaliada avaliado chegou compareceu comparece conforme conversei liguei continua evoluiu segue trouxe acompanhou agora ajudou ajuizou alega alegou antes apresenta apresentou assina assinou assinaram ate afirma cuida desde diz esteve foram informa informou nega negou pediu quer reclama retorna retornou sente sentiu tinha toma trabalha trabalhou usa voltou ainda ajuda alongamento ante ao apos as assim atende atendemos com como conta contato da das de depois disse do doutor doutora dona dos dr dra durante e ela ele eles em entre esta este exmo exma faz fez foi fomos ha hoje iniciou isso juiz juiza ja mais manteve mas melhora mobilizacao mora na nao nas no nome nos nossa nosso o onde ontem orientada orientado os paciente para participam participou pela pelo pessoas por quando que queixa realizou recebeu recebeu-se refere referiu relata relatou recorreu requer requereu segundo sustenta uso sem senhor senhora seu sou somos sua tambem tem treino um uma veio vem vive';

    private const PALAVRA = '(?!(?i:'.self::DE_SAUDE.')(?![\p{L}]))\p{Lu}[\p{L}\x{2019}\'\-]*';

    /** A letra do meio do nome: "Neuza M. Prates". */
    private const INICIAL = '\p{Lu}\.(?=\s*\p{Lu}[\p{L}])';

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
        // Com espaço em volta do @, ou "arroba" por extenso.
        $texto = (string) preg_replace('/[\p{L}\d._%+\-]+\s*(?:@|\s(?i:arroba)\s)\s*[\p{L}\d\-]+(?:\s?(?:\.|\s(?i:ponto)\s)\s?(?i:com|br|net|org|gov|edu|adv|med)(?!\p{L}))+/u', '[e-mail]', $texto);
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
            '/(?<!\d)\d{3}[\s.]\d{3}[\s.]\d{3}[\s.\-\/]{1,3}\d{2}(?!\d)/u' => '[documento]',
            '/(?<!\d)\d{2}[\s.]\d{3}[\s.]\d{3}[\s.\/]{1,3}\d{4}[\s.\-]{1,3}\d{2}(?!\d)/u' => '[documento]',
            // Rua escrita em minúsculas, com o número da casa.
            '/\b(?i:rua|r\.|av\.?|avenida|travessa|rodovia|alameda|servidão)\s+(?:(?!(?:com|por|para|que|há|ha|e|em|sem|durante|até)\s)\p{L}+\.?\s*){1,6},?\s*(?i:n(?:[ºo°.]|úmero)*\s*)?\d{2,6}(?!\d)/u' => '[endereço]',
            // Número ditado algarismo por algarismo: "5 2 9 9 8 2 2 4 7 2 5".
            '/(?<![\d.,])\d(?:[\s.\-]\d){8,13}(?![\d]|[.,]\d)/u' => '[número]',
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
                if (array_diff(array_filter($palavras, fn ($x) => strlen($x) > 1), $p) === []) {
                    return $marcas[$i];
                }
            }

            return '[pessoa]';
        };
        $sequencia = '(?:'.self::INICIAL.'\s*)*'.self::PALAVRA.'(?:\s+(?:'.self::LIGA.'\s+)?(?:'.self::INICIAL.'\s*)*'.self::PALAVRA.')*';
        $letras = (int) preg_match_all('/\p{L}/u', $texto);
        $gritado = $letras > 0 && preg_match_all('/\p{Lu}/u', $texto) / $letras > 0.6;
        $gritado || $texto = (string) preg_replace_callback('/\b((?i:'.self::RELACOES.'))((?:\s*[:,(\-]\s*|\s+)(?:(?i:a|o|é|se chama|chamad[oa])\s+)?)((?!(?i:sra?|dra?|seu|dona|doutora?)\b)'.$sequencia.')/u',
            function (array $m) use ($marca) {
                $p = array_map(self::simples(...), self::partes($m[3]));

                return self::naoEGente($p) || array_diff($p, explode(' ', self::ABRE_FRASE)) === [] ? $m[0] : $m[1].$m[2].$marca($p);
            }, $texto);

        if ($gritado) {
            return (string) preg_replace_callback('/(?<![\p{L}\d\[])'.$sequencia.'/u', fn (array $m) => $this->gritado($m[0], $marca), $texto);
        }
        $texto = $this->semNomesMinusculos($texto, $marca);

        return (string) preg_replace_callback('/(?<![\p{L}\d\[])'.$sequencia.'/u', function (array $m) use ($marca) {
            // "João e Zenilda" são duas pessoas: cada pedaço é visto sozinho, e um puxa o outro.
            $pedacos = preg_split('/(\s+(?i:e)\s+)/u', $m[0], -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$m[0]];
            $vistos = array_map(fn ($x) => $this->pedaco($x), $pedacos);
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
    private function pedaco(string $x): array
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
        if ($palavras === [] || self::naoEGente($palavras) || preg_match('/^sa(?:o|nta|nto)$/', $palavras[0]) === 1) {
            return $nada;
        }
        $comuns = self::comuns();
        $gente = count($palavras) > 1 ? count(array_filter($palavras, fn ($p) => mb_strlen($p) > 2)) > 1 : isset($comuns[$palavras[0]]);

        return ['tipo' => $gente ? 'gente' : 'solto', 'antes' => implode('', array_slice($t, 0, $i)), 'depois' => '', 'palavras' => $palavras];
    }

    /**
     * Texto todo em maiúsculas: a frase inteira é uma sequência só. Sai cada nome, e não apenas o primeiro:
     * começa num primeiro nome comum, ou depois de "MÃE DE", "SR." e "FULANO E", e vai até a palavra que não é nome.
     *
     * @param  callable(list<string>): string  $marca
     */
    private function gritado(string $x, callable $marca): string
    {
        $t = preg_split('/(\s+)/u', $x, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $comuns = self::comuns();
        $sobrenomes = array_flip(explode(' ', self::SOBRENOMES));
        $deQuem = array_flip(explode(' ', self::DE_QUEM));
        $abre = array_flip(explode(' ', self::ABRE_FRASE));
        $liga = ['da' => 1, 'de' => 1, 'do' => 1, 'das' => 1, 'dos' => 1];
        $para = fn (string $w): bool => $w === '' || isset($abre[$w]) || isset($deQuem[$w]) || self::naoEGente([$w]);
        $out = '';
        $espera = false; // a próxima palavra é o nome de alguém?
        for ($k = 0; $k < count($t); $k++) {
            $w = self::simples($t[$k]);
            if ($k % 2 === 1 || ! (isset($comuns[$w]) || ($espera && ! isset($liga[$w]) && ! $para($w) && mb_strlen($w) > 1))) {
                $out .= $t[$k];
                $espera = $k % 2 === 1 || isset($liga[$w]) ? $espera : isset($deQuem[$w]);

                continue;
            }
            $fim = $k;
            for ($q = $k + 2, $livres = 0; isset($t[$q]); $q += 2) {
                $prox = self::simples($t[$q]);
                if (isset($liga[$prox]) || mb_strlen($prox) === 1 && str_ends_with($t[$q], '.')) {
                    continue; // só entra se vier outra palavra do nome depois
                }
                // Duas palavras quaisquer entram; dali em diante, só sobrenome ou nome comum.
                if ($para($prox) || (! isset($sobrenomes[$prox]) && ! isset($comuns[$prox]) && ++$livres > 2)) {
                    break;
                }
                $fim = $q;
            }
            $out .= $marca(array_values(array_filter(array_map(self::simples(...), self::partes(implode('', array_slice($t, $k, $fim - $k + 1)))))));
            $espera = self::simples($t[$fim + 2] ?? '') === 'e';
            if ($espera) {
                $out .= $t[$fim + 1].$t[$fim + 2];
                $fim += 2;
            }
            $k = $fim;
        }

        return $out;
    }

    /** Nome comum escrito em minúsculas, com os sobrenomes comuns que vierem depois. @param  callable(list<string>): string  $marca */
    private function semNomesMinusculos(string $texto, callable $marca): string
    {
        $nomes = array_diff_key(self::comuns(), array_flip(explode(' ', self::SO_COM_MAIUSCULA)));
        $segue = self::comuns() + array_flip(explode(' ', self::SOBRENOMES));
        $t = preg_split('/((?<![\p{L}\d\[@.\/\-])\p{Ll}\p{L}+(?![\p{L}\d@\-]))/u', $texto, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$texto];
        $out = '';
        for ($k = 0; $k < count($t); $k++) {
            if ($k % 2 === 0 || ! isset($nomes[self::simples($t[$k])]) || in_array(self::simples($t[$k - 2] ?? ''), ['sao', 'santa', 'santo'], true)) {
                $out .= $t[$k];

                continue;
            }
            $fim = $k;
            for ($q = $k + 2; isset($t[$q]) && trim($t[$q - 1]) === '' && $t[$q - 1] !== ''; $q += 2) {
                $prox = self::simples($t[$q]);
                if (in_array($prox, ['da', 'de', 'do', 'das', 'dos'], true)) {
                    continue;
                }
                if (! isset($segue[$prox])) {
                    break;
                }
                $fim = $q;
            }
            $out .= $marca(array_values(array_filter(array_map(self::simples(...), self::partes(implode('', array_slice($t, $k, $fim - $k + 1)))))));
            $k = $fim;
        }

        return $out;
    }

    /** @return array<string, int> primeiros nomes comuns, sem acento e em minúsculas */
    private static function comuns(): array
    {
        static $c = null;

        return $c ??= array_flip(array_map(self::simples(...), explode('|', self::NOMES)));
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
