<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Documento, limite de crédito e salário escondidos de algumas funções (regra `campos_escondidos`, por empresa). Vale para
 * tudo o que sai do sistema para a pessoa: tela, consulta, API e planilha. Quem não vê também não troca: ao salvar, fica o
 * que já estava gravado. Nota, recibo e outros impressos seguem inteiros, porque o documento faz parte deles.
 */
final class CamposSensiveis
{
    public const REGRA = 'campos_escondidos';

    public const GRUPOS = ['documento' => 'Documento (CPF, CNPJ, RG)', 'limite' => 'Limite de crédito', 'salario' => 'Salário no cadastro da pessoa'];

    public const MARCA = '•••••';

    /** Nome do documento no pedido => coluna, por tabela. */
    private const DOCUMENTOS = [
        'contacts' => ['tax_number' => 'tax_number', 'doc' => 'tax_number', 'cpf_cnpj' => 'cpf_cnpj', 'documento' => 'cpf_cnpj', 'ie_rg' => 'ie_rg', 'rg' => 'rg'],
        'users' => ['id_proof_number' => 'id_proof_number'],
    ];

    private const NUMEROS = ['limite' => ['credit_limit', 'limite_credito'], 'salario' => ['essentials_salary']];

    /** O que não muda por quem não vê, em qualquer caminho que grave o cadastro. */
    private const COLUNAS = ['documento' => ['tax_number', 'cpf_cnpj', 'ie_rg', 'rg', 'id_proof_number'], 'limite' => ['credit_limit'], 'salario' => ['essentials_salary']];

    /** Só da própria empresa: aparecem em cabeçalho, nota e configuração, e não são de ninguém. */
    private const DA_EMPRESA = '/^(business|empresa|emitente|prestador|matriz|locations?|lojas?|auth|company)$|(business|empresa|emitente|emit|prestador|contador|escritorio)/i';

    private const FORMATADO = '/(?<![\d.])(\d{3}\.\d{3}\.\d{3}-\d{2}|\d{2}\.\d{3}\.\d{3}\/\d{4}-\d{2})(?!\d)/';

    public function __construct(private readonly RegrasDaEmpresa $regras, private readonly ProtecaoDeConta $protecao) {}

    /** @return list<string> grupos escondidos desta pessoa; administrador vê tudo, e quem tem duas funções vê o que uma delas vê */
    public function de(?User $pessoa, int $businessId): array
    {
        if ($pessoa === null || $businessId < 1) {
            return [];
        }
        $regra = array_filter((array) $this->regras->de($businessId)[self::REGRA]);
        if ($regra === [] || $this->protecao->administra($pessoa, $businessId)) {
            return [];
        }
        $funcoes = $pessoa->roles->pluck('id')->map(fn ($id) => (int) $id)->all();

        return array_values(array_filter(array_keys(self::GRUPOS), fn (string $g) => $funcoes !== [] && array_diff($funcoes, array_map('intval', (array) ($regra[$g] ?? []))) === []));
    }

    /**
     * Troca o valor pelo marcador, em qualquer nível. Número vira nulo, para a tela não quebrar a conta.
     *
     * @param  list<string>  $grupos
     * @param  list<string>  $daEmpresa  documentos da própria empresa, só dígitos
     */
    public function esconder(mixed $dado, array $grupos, array $daEmpresa = [], string $chave = ''): mixed
    {
        if (is_object($dado) || is_array($dado)) {
            foreach ($dado as $k => $v) {
                if (is_string($k) && preg_match(self::DA_EMPRESA, $k) === 1) {
                    continue;
                }
                $novo = $this->esconder($v, $grupos, $daEmpresa, is_string($k) ? $k : $chave);
                is_object($dado) ? $dado->{$k} = $novo : $dado[$k] = $novo;
            }

            return $dado;
        }
        if ($dado === null || $dado === '' || is_bool($dado)) {
            return $dado;
        }
        $grupo = $this->grupoDe($chave, $dado);
        if ($grupo !== null && in_array($grupo, $grupos, true)) {
            return is_string($dado) && in_array(self::digitos($dado), $daEmpresa, true) ? $dado : (is_string($dado) ? self::MARCA : null);
        }

        return is_string($dado) && in_array('documento', $grupos, true) ? $this->noTexto($dado, $daEmpresa) : $dado;
    }

    /** CPF e CNPJ escritos no meio de um texto ou de uma página pronta. @param list<string> $daEmpresa */
    public function noTexto(string $texto, array $daEmpresa = []): string
    {
        return (string) preg_replace_callback(self::FORMATADO, fn (array $m) => in_array(self::digitos($m[0]), $daEmpresa, true) ? $m[0] : self::MARCA, $texto);
    }

    /** Página feita no servidor: o texto e o valor dos campos do formulário. @param list<string> $grupos @param list<string> $daEmpresa */
    public function naPagina(string $html, array $grupos, array $daEmpresa = []): string
    {
        $html = (string) preg_replace_callback('/<input\b[^>]*>/i', function (array $m) use ($grupos): string {
            if (preg_match('/\bname=["\']?([\w\[\]]+)/i', $m[0], $nome) !== 1 || ($g = $this->grupoDe(trim($nome[1], '[]'), '00000000000')) === null || ! in_array($g, $grupos, true)) {
                return $m[0];
            }

            return (string) preg_replace('/\bvalue=("[^"]+"|\'[^\']+\')/i', 'value="'.($g === 'documento' ? self::MARCA : '').'"', $m[0]);
        }, $html);

        return in_array('documento', $grupos, true) ? $this->noTexto($html, $daEmpresa) : $html;
    }

    /** Planilha em texto: a coluna inteira some pelo título, e o que estiver no meio de outra coluna também. @param list<string> $grupos @param list<string> $daEmpresa */
    public function naPlanilha(string $csv, array $grupos, array $daEmpresa = []): string
    {
        $primeira = strtok($csv, "\r\n") ?: '';
        $sep = substr_count($primeira, ';') >= substr_count($primeira, ',') ? ';' : ',';
        $le = fopen('php://temp', 'r+');
        $escreve = fopen('php://temp', 'r+');
        if ($le === false || $escreve === false) {
            return $csv;
        }
        $bom = str_starts_with($csv, "\xEF\xBB\xBF") ? "\xEF\xBB\xBF" : '';
        fwrite($le, substr($csv, strlen($bom)));
        rewind($le);
        $colunas = [];
        while (($linha = fgetcsv($le, null, $sep, '"', '')) !== false) {
            if ($linha === [null]) {
                fwrite($escreve, "\n");

                continue;
            }
            // O título pode não estar na primeira linha (relatório com cabeçalho): cada linha pode abrir colunas novas.
            foreach ($linha as $i => $celula) {
                $titulo = self::semAcento((string) $celula);
                if (strlen($titulo) <= 40 && ! preg_match('/\d/', $titulo) && ($g = $this->grupoDoTitulo($titulo)) !== null && in_array($g, $grupos, true)) {
                    $colunas[$i] = true;
                } elseif (($colunas[$i] ?? false) && trim((string) $celula) !== '') {
                    $linha[$i] = self::MARCA;
                } else {
                    $linha[$i] = in_array('documento', $grupos, true) ? $this->noTexto((string) $celula, $daEmpresa) : $celula;
                }
            }
            fputcsv($escreve, $linha, $sep, '"', '');
        }
        rewind($escreve);

        return $bom.stream_get_contents($escreve);
    }

    /**
     * O pedido sem o marcador: o documento volta a ser o gravado, para passar na conferência do cadastro, e o número sai em
     * branco. Quem garante o valor é `segurar`, na hora de gravar.
     *
     * @param  array<string, mixed>  $enviado
     * @param  list<string>  $grupos
     * @return array<string, mixed> só os campos que precisam ser trocados
     */
    public function semMarca(string $tabela, int $id, int $businessId, array $enviado, array $grupos): array
    {
        $trocas = [];
        foreach (array_intersect_key(self::NUMEROS, array_flip($grupos)) as $campos) {
            $trocas += array_fill_keys(array_filter($campos, fn (string $c) => str_contains((string) json_encode($enviado[$c] ?? null, JSON_UNESCAPED_UNICODE), self::MARCA)), null);
        }
        $documentos = in_array('documento', $grupos, true) ? array_intersect_key(self::DOCUMENTOS[$tabela] ?? [], $enviado) : [];
        if ($documentos !== []) {
            $linha = (array) DB::table($tabela)->where('business_id', $businessId)->where('id', $id)->first(array_values(array_unique($documentos)));
            $trocas += array_filter(array_map(fn (string $coluna) => $linha[$coluna] ?? null, $documentos), fn ($v) => $v !== null && $v !== '');
        }

        return $trocas;
    }

    /** O que a pessoa não vê, ela não troca: volta o que estava. Campo ainda vazio aceita o que ela digitar. */
    public static function segurar(Model $cadastro): void
    {
        $grupos = request()->attributes->get(self::REGRA);
        foreach (is_array($grupos) ? array_intersect_key(self::COLUNAS, array_flip($grupos)) : [] as $colunas) {
            foreach ($colunas as $coluna) {
                $antes = $cadastro->getRawOriginal($coluna);
                if ($antes !== null && $antes !== '' && $cadastro->isDirty($coluna)) {
                    $cadastro->setRawAttributes([$coluna => $antes] + $cadastro->getAttributes());
                }
            }
        }
    }

    /** Pedido que devolveria o marcador para um cadastro que não dá para conferir. @param array<string, mixed> $enviado */
    public static function temMarca(array $enviado): bool
    {
        $tem = false;
        array_walk_recursive($enviado, function ($v) use (&$tem): void {
            $tem = $tem || (is_string($v) && str_contains($v, self::MARCA));
        });

        return $tem;
    }

    /** Valores antigos e novos de um cadastro, com a coluna escondida trocada pelo marcador. @param array<string, mixed> $valores @return array<string, mixed> */
    public static function noHistorico(array $valores): array
    {
        $grupos = request()->attributes->get(self::REGRA);
        $colunas = array_merge([], ...array_values(array_intersect_key(self::COLUNAS, array_flip(is_array($grupos) ? $grupos : []))));

        return array_replace($valores, array_fill_keys(array_keys(array_intersect_key($valores, array_flip($colunas))), self::MARCA));
    }

    /** "Passou do limite de X": quem não vê o limite recebe o aviso sem o valor. */
    public function limiteNoAviso(string $valor): string
    {
        $pessoa = auth()->user();

        return $pessoa instanceof User && in_array('limite', $this->de($pessoa, (int) $pessoa->business_id), true) ? self::MARCA : $valor;
    }

    /** @return list<string> */
    public static function documentosDaEmpresa(int $businessId): array
    {
        $empresa = (array) DB::table('business')->where('id', $businessId)->first();
        $lojas = DB::table('business_locations')->where('business_id', $businessId)->get()->map(fn ($l) => (array) $l)->all();
        $docs = [];
        foreach ([$empresa, ...$lojas] as $linha) {
            foreach (['tax_number_1', 'tax_number_2', 'cnpj', 'cpf_cnpj'] as $coluna) {
                $docs[] = self::digitos((string) ($linha[$coluna] ?? ''));
            }
        }

        return array_values(array_unique(array_filter($docs)));
    }

    private function grupoDe(string $chave, mixed $valor): ?string
    {
        $k = strtolower((string) preg_replace('/(?<=[a-z])(?=[A-Z])/', '_', $chave));
        if (preg_match('/^(credit_limit|limite_(de_)?credito)/', $k) === 1) {
            return 'limite';
        }
        if (preg_match('/(^|_)(salary|salario|salario_base|remuneracao)$/', $k) === 1) {
            return 'salario';
        }
        if (! is_string($valor) && ! is_int($valor)) {
            return null;
        }
        $n = strlen(self::digitos((string) $valor));
        if (preg_match('/(^|_)(cpf|cnpj|tax_number|ie_rg|rg|id_proof_number)(_|$)/', $k) === 1) {
            return preg_match('/_(id|len|hash|desde|em)$/', $k) !== 1 && ($n >= 2 || str_contains((string) $valor, '*')) && strlen((string) $valor) <= 40 ? 'documento' : null;
        }

        // "documento" também é número de nota ou de boleto: só o que tem tamanho de CPF ou CNPJ, ou já veio encoberto.
        return preg_match('/(^|_)(documento|document|doc)(_|$)/', $k) === 1 && strlen((string) $valor) <= 20 && ($n === 11 || $n === 14 || str_contains((string) $valor, '***')) ? 'documento' : null;
    }

    private function grupoDoTitulo(string $titulo): ?string
    {
        return match (true) {
            preg_match('/\b(cpf|cnpj|rg|documento do (cliente|fornecedor)|tax number)\b/', $titulo) === 1 => 'documento',
            preg_match('/\b(limite de credito|credit limit)\b/', $titulo) === 1 => 'limite',
            preg_match('/\b(salario|remuneracao|salary)\b/', $titulo) === 1 => 'salario',
            default => null,
        };
    }

    private static function digitos(string $v): string
    {
        return (string) preg_replace('/\D+/', '', $v);
    }

    private static function semAcento(string $v): string
    {
        return strtolower(\Illuminate\Support\Str::ascii(str_replace('_', ' ', $v)));
    }
}
