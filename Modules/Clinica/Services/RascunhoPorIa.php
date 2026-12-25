<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use App\Contracts\Ia\LimiteDeIa;
use App\Services\Funcoes\FuncoesDaEmpresa;
use App\Support\Privacy\PiiRedactor;
use App\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Clinica\Ai\Agents\RascunhoDaEvolucaoAgent;

/**
 * Rascunho da evolução por IA. O texto volta para o campo do profissional e nada é gravado no
 * prontuário: só entra quando ele revisa e registra. Antes de sair, o texto perde o nome do paciente,
 * CPF, telefone e e-mail. Passa pelo limite de IA da empresa.
 */
final class RascunhoPorIa
{
    public function __construct(private readonly FuncoesDaEmpresa $funcoes, private readonly PiiRedactor $pii) {}

    public function escrever(int $businessId, User $autor, int $contactId, string $anotacoes): string
    {
        $this->funcoes->exigir($businessId, 'clinica', 'ia_evolucao');
        if (mb_strlen(trim($anotacoes)) < 15) {
            throw new DomainException('Escreva ou dite algumas anotações primeiro.');
        }
        $agente = new RascunhoDaEvolucaoAgent;
        if (! in_array($agente->provider() ?? (string) config('ai.default'), (array) config('clinica.ia.provedores_sem_treino', []), true)) {
            throw new DomainException('A IA configurada não está na lista das que não usam o conteúdo para treino.');
        }
        $pedido = "Anotações do profissional:\n<anotacoes>\n".$this->semIdentificacao($businessId, $contactId, $anotacoes)."\n</anotacoes>\n\nEscreva o rascunho da evolução seguindo as regras.";
        $r = app(LimiteDeIa::class)->usar($businessId, 'clinica.ia_evolucao', fn () => $agente->prompt($pedido), (int) $autor->id);
        $texto = trim((string) ($r['texto'] ?? ''));
        if ($texto === '') {
            throw new DomainException('Não saiu um rascunho agora. Suas anotações continuam no campo.');
        }

        return $texto;
    }

    /** Primeiros nomes comuns no Brasil: no meio da frase e com maiúscula, são de uma pessoa. */
    private const NOMES = 'Adriana|Adriano|Alessandra|Alex|Alexandre|Alice|Aline|Amanda|Ana|Anderson|André|Andreia|Andressa|Ângela|Antônia|Antônio|Aparecida|Arthur|Beatriz|Benedito|Bernardo|Bianca|Bruna|Bruno|Camila|Carla|Carlos|Carolina|Cecília|Célia|César|Cláudia|Cláudio|Cleusa|Cristiane|Cristina|Daniel|Daniela|Davi|Débora|Denise|Diego|Edson|Eduarda|Eduardo|Elaine|Eliane|Elisa|Elza|Emanuel|Enzo|Erica|Fábio|Felipe|Fernanda|Fernando|Flávia|Flávio|Francisca|Francisco|Gabriel|Gabriela|Geraldo|Gilberto|Gisele|Giovana|Guilherme|Gustavo|Heitor|Helena|Henrique|Igor|Inês|Isabel|Isabela|Isadora|Ivone|Jaqueline|Jéssica|Joana|João|Joaquim|Jorge|José|Josefa|Juliana|Júlia|Júlio|Karina|Kátia|Lara|Larissa|Laura|Leandro|Leonardo|Letícia|Lorena|Lourdes|Luana|Lucas|Lúcia|Luciana|Luciano|Luís|Luísa|Luiz|Luiza|Manoel|Manuel|Manuela|Marcela|Marcelo|Márcia|Márcio|Marcos|Margarida|Maria|Mariana|Marina|Mário|Marlene|Marta|Mateus|Matheus|Maurício|Miguel|Mônica|Murilo|Natália|Nathalia|Neusa|Nicole|Otávio|Patrícia|Paula|Paulo|Pedro|Rafael|Rafaela|Raimunda|Raimundo|Raquel|Regina|Renata|Renato|Ricardo|Rita|Roberta|Roberto|Rodrigo|Rogério|Rosa|Rosana|Rosângela|Sabrina|Samuel|Sandra|Sara|Sebastião|Sérgio|Silvana|Sílvia|Simone|Sônia|Sophia|Sofia|Sueli|Tatiana|Terezinha|Tereza|Thiago|Tiago|Valéria|Vanessa|Vera|Vicente|Vinícius|Vitória|Vitor|Viviane|Wagner|Yasmin|Zélia';

    private const PARENTES = 'mãe|pai|esposa|esposo|marido|mulher|companheir[oa]|namorad[oa]|filh[oa]s?|irmã[o]?s?|av[óô]|vov[óô]|net[oa]s?|ti[oa]|prim[oa]|sogr[oa]|cunhad[oa]|genro|nora|sobrinh[oa]|madrasta|padrasto|madrinha|padrinho|acompanhante|acompanhad[oa] (?:de|por|pel[oa])|cuidador[a]?|responsável|vizinh[oa]|amig[oa]|patr[ãõ][o]?|chefe|don[a]|seu|sr\.?|sra\.?|dr\.?|dra\.?|doutor[a]?';

    /**
     * Tira o que identifica gente: nome do paciente (inteiro e cada parte), do responsável e de quem o
     * acompanha, telefone em qualquer formato, RG, CPF e e-mail. Na dúvida tira: o rascunho perde uma palavra,
     * não a pessoa.
     */
    public function semIdentificacao(int $businessId, int $contactId, string $texto): string
    {
        $p = DB::table('contacts')->where('business_id', $businessId)->where('id', $contactId)->first(['name', 'mobile', 'landline', 'alternate_number', 'email', 'cpf_cnpj', 'tax_number']) ?? throw new DomainException('Paciente não encontrado.');
        $texto = $this->semNome($texto, (string) $p->name, '[paciente]');
        foreach (DB::table('clinica_responsaveis')->where('business_id', $businessId)->where('contact_id', $contactId)->pluck('nome') as $nome) {
            $texto = $this->semNome($texto, (string) $nome, '[responsável]');
        }
        foreach ([$p->mobile, $p->landline, $p->alternate_number, $p->cpf_cnpj, $p->tax_number] as $numero) {
            // O mesmo número com espaço, ponto ou traço em qualquer lugar.
            $d = (string) preg_replace('/\D/', '', (string) $numero);
            if (strlen($d) >= 8) {
                $d = strlen($d) === 11 && $numero !== $p->mobile ? $d : substr($d, -8);
                $texto = (string) preg_replace('/(?:\+?\(?\d[\d\s().\-]{0,8})?'.implode('[\s().\-\/]*', str_split($d)).'(?!\d)/u', '[número]', $texto);
            }
        }
        if ((string) $p->email !== '') {
            $texto = str_ireplace((string) $p->email, '[e-mail]', $texto);
        }
        $nome = '(?!(?i:sra?|dra?|seu|dona|doutora?)\b)\p{Lu}[\p{Ll}\p{Lu}]+(?:\s+(?:d[aeo]s?|e)\s+\p{Lu}[\p{Ll}]+|\s+\p{Lu}[\p{Ll}]*)*';
        $texto = (string) preg_replace('/\b((?i:'.self::PARENTES.'))((?:\s*[:,(\-]\s*|\s+)(?:(?i:a|o|é|se chama|chamad[oa])\s+)?)'.$nome.'/u', '$1$2[pessoa]', $texto);
        $texto = (string) preg_replace('/(?<![\p{L}\[])(?:'.self::NOMES.')(?!\p{L})(?:\s+(?:d[aeo]s?|e)\s+\p{Lu}[\p{Ll}]+|\s+\p{Lu}[\p{Ll}]*)*/u', '[pessoa]', $texto);
        $texto = (string) preg_replace('/\b(?:RG|R\.G\.|identidade|CNH|CNS|cart[ãa]o (?:do )?SUS|prontu[áa]rio|carteir(?:a|inha))\b[^\d\n]{0,20}\d(?:[\d.\-\/ ]{2,20}[\dxX])/iu', '[documento]', $texto);
        $texto = (string) preg_replace('/(?<!\d)\d{1,2}\.\d{3}\.\d{3}(?:-?[\dxX])?(?!\d)/u', '[documento]', $texto);
        $texto = (string) preg_replace('/(?<!\d)\d{3}[\s.]\d{3}[\s.]\d{3}[\s.\-]\d{2}(?!\d)/u', '[documento]', $texto);
        // Telefone de qualquer pessoa: com DDD ou celular de 9 dígitos, com o separador que for.
        $texto = (string) preg_replace('/(?<!\d)(?:\+?55[\s.\-]*)?(?:\(?0?\d{2}\)?[\s.\-]*9?[\s.\-]*\d{4}|9[\s.\-]*\d{4}|(?!20\d\d)[2-5]\d{3}(?=[\s.\-]))[\s.\-]*\d{4}(?!\d)/u', '[número]', $texto);

        return $this->pii->redact($texto);
    }

    private function semNome(string $texto, string $nome, string $troca): string
    {
        $partes = array_filter(preg_split('/\s+/', trim($nome)) ?: [], fn ($x) => mb_strlen($x) >= 2 && ! in_array(mb_strtolower($x), ['da', 'de', 'do', 'das', 'dos', 'di', 'du'], true));
        $termos = array_unique(array_merge([trim($nome), Str::ascii(trim($nome))], $partes, array_map(fn ($x) => Str::ascii($x), $partes)));
        usort($termos, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        foreach (array_filter($termos) as $t) {
            // Parte curta ("Sá", "Ló") só sai com a maiúscula do nome, para não estragar outras palavras.
            $flags = mb_strlen($t) >= 3 ? 'iu' : 'u';
            $t = mb_strlen($t) >= 3 ? $t : mb_convert_case($t, MB_CASE_TITLE);
            $texto = (string) preg_replace('/(?<![\p{L}\p{N}])'.preg_quote($t, '/').'(?![\p{L}\p{N}])/'.$flags, $troca, $texto);
        }

        return $texto;
    }
}
