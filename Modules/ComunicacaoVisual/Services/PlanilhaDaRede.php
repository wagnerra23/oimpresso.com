<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * A planilha que o cliente da rede manda, uma linha por item de cada loja (US-COMVIS-073). Só lê e confere: quem grava é
 * a CampanhaEmRede, e só com tudo certo. Coluna que o nome não resolve a pessoa escolhe na tela, ou a IA sugere
 * (US-COMVIS-078). Tier 0 (ADR 0093): material só do `$businessId`.
 */
final class PlanilhaDaRede
{
    public const LIMITE = 5000;

    /** campo => [nome na tela, palavras que o título da coluna costuma ter] */
    public const CAMPOS = [
        'codigo' => ['Código da loja', ['codigo', 'cod', 'filial', 'numero da loja', 'n loja']],
        'loja' => ['Loja', ['loja', 'nome da loja', 'unidade', 'ponto de venda', 'pdv', 'nome']],
        'endereco' => ['Endereço', ['endereco', 'rua', 'logradouro']],
        'cidade' => ['Cidade', ['cidade', 'municipio']],
        'uf' => ['UF', ['uf', 'estado']],
        'regiao' => ['Região', ['regiao', 'regional', 'praca']],
        'modelo' => ['Modelo da loja', ['modelo', 'tamanho', 'porte', 'tipo de loja']],
        'responsavel' => ['Responsável', ['responsavel', 'gerente', 'contato']],
        'telefone' => ['Telefone', ['telefone', 'celular', 'whatsapp', 'fone']],
        'item' => ['Item', ['item', 'peca', 'material de campanha', 'descricao', 'produto']],
        'material' => ['Material', ['material', 'substrato', 'midia']],
        'largura' => ['Largura (m)', ['largura', 'larg', 'l']],
        'altura' => ['Altura (m)', ['altura', 'alt', 'h', 'a']],
        'quantidade' => ['Quantidade', ['quantidade', 'qtd', 'qtde', 'quant']],
    ];

    /** @return array{titulos: list<string>, linhas: list<list<string>>, mapa: array<string, int|null>} */
    public function ler(UploadedFile $arquivo): array
    {
        try {
            $livro = IOFactory::load((string) $arquivo->getRealPath());
            // No nosso modelo as lojas são a aba "Lojas", mesmo que a pessoa salve com a do exemplo aberta.
            $tabela = ($livro->getSheetByName('Lojas') ?? $livro->getActiveSheet())->toArray(null, true, false, false);
        } catch (\Throwable) {
            throw new \DomainException('Não conseguimos abrir esta planilha. Salve como .xlsx ou .csv e tente de novo.');
        }
        $linhas = array_values(array_filter(array_map(fn ($l) => array_map(fn ($v) => trim((string) $v), $l), $tabela), fn ($l) => implode('', $l) !== ''));
        $titulos = array_shift($linhas) ?? [];
        if ($linhas === []) {
            throw new \DomainException('A planilha não tem linhas. A primeira linha traz os títulos e as outras, as lojas.');
        }
        if (count($linhas) > self::LIMITE) {
            throw new \DomainException('A planilha passa de '.self::LIMITE.' linhas: divida em partes.');
        }

        return ['titulos' => $titulos, 'linhas' => $linhas, 'mapa' => self::mapear($titulos)];
    }

    /** O arquivo .xlsx em branco: os títulos na primeira aba, que é a que se lê, e o exemplo na segunda. */
    public function modelo(): string
    {
        $titulos = array_column(self::CAMPOS, 0);
        $livro = new Spreadsheet;
        $livro->getActiveSheet()->setTitle('Lojas')->fromArray($titulos);
        $livro->createSheet()->setTitle('Exemplo')->fromArray([$titulos,
            ['001', 'Loja Centro', 'Rua Um, 100', 'Tubarão', 'SC', 'Sul', '', 'Gerente da loja', '48 90000-0000', 'Testeira', 'Lona 440g', '3,5', '1,2', '1'],
            ['001', 'Loja Centro', '', '', '', '', '', '', '', 'Adesivo de vitrine', 'Adesivo', '2', '1', '2'],
            ['002', 'Loja Praia', 'Avenida Dois, 20', 'Laguna', 'SC', 'Sul', 'Pequena', '', '', '', '', '', '', ''],
            ['Uma linha por item. Loja com modelo e sem item recebe os itens do modelo da campanha. Medidas em metros.'],
        ], null, 'A1', true);
        foreach ($livro->getAllSheets() as $aba) {
            $aba->getStyle('A1:N1')->getFont()->setBold(true);
            foreach (range('A', 'N') as $c) {
                $aba->getColumnDimension($c)->setWidth(18);
            }
        }
        $livro->setActiveSheetIndex(0);
        ob_start();
        (new Xlsx($livro))->save('php://output');
        $livro->disconnectWorksheets();

        return (string) ob_get_clean();
    }

    /** @param list<string> $titulos @return array<string, int|null> campo => coluna */
    public static function mapear(array $titulos): array
    {
        $chaves = array_map([self::class, 'chave'], $titulos);
        $mapa = [];
        foreach ([true, false] as $exato) { // primeiro o título igual, depois o que contém a palavra
            foreach (self::CAMPOS as $campo => [, $palavras]) {
                foreach ($palavras as $p) {
                    foreach ($chaves as $i => $t) {
                        if (! isset($mapa[$campo]) && ! in_array($i, $mapa, true) && ($exato ? $t === $p : mb_strlen($p) > 2 && str_contains($t, $p))) {
                            $mapa[$campo] = $i;
                        }
                    }
                }
            }
        }

        return array_replace(array_fill_keys(array_keys(self::CAMPOS), null), $mapa);
    }

    /**
     * Junta as linhas por loja. Linha com erro não some: volta com o número dela na planilha.
     *
     * @param  list<list<string>>  $linhas
     * @param  array<string, int|null>  $mapa
     * @param  array<string, list<array<string, mixed>>>  $modelos  itens de cada modelo de loja
     * @return array{lojas: list<array<string, mixed>>, erros: list<array{linha: int, motivo: string}>}
     */
    public function conferir(int $businessId, array $linhas, array $mapa, array $modelos): array
    {
        if (($mapa['loja'] ?? null) === null) {
            throw new \DomainException('Diga qual coluna traz o nome da loja.');
        }
        $materiais = DB::table('comvis_materiais')->where('business_id', $businessId)->whereNull('deleted_at')->where('ativo', true)->pluck('id', 'nome')->mapWithKeys(fn ($id, $n) => [self::chave((string) $n) => (int) $id])->all();
        $porNome = array_change_key_case(array_combine(array_map([self::class, 'chave'], array_keys($modelos)), array_values($modelos)) ?: []);
        [$lojas, $erros] = [[], []];
        foreach ($linhas as $n => $l) {
            $v = fn (string $campo) => isset($mapa[$campo]) ? trim((string) ($l[$mapa[$campo]] ?? '')) : '';
            $nome = $v('loja');
            $numero = $n + 2; // a linha 1 é a dos títulos
            if ($nome === '') {
                $erros[] = ['linha' => $numero, 'motivo' => 'Falta o nome da loja.'];

                continue;
            }
            $chave = self::chave($v('codigo') !== '' ? $v('codigo') : $nome);
            $lojas[$chave] ??= ['codigo' => $v('codigo') ?: null, 'nome' => mb_substr($nome, 0, 120), 'endereco' => null, 'cidade' => null, 'uf' => null, 'regiao' => null, 'modelo' => null, 'responsavel' => null, 'telefone' => null, 'itens' => []];
            foreach (['endereco' => 255, 'cidade' => 80, 'uf' => 2, 'regiao' => 60, 'modelo' => 40, 'responsavel' => 120, 'telefone' => 30] as $c => $max) {
                $lojas[$chave][$c] ??= $v($c) !== '' ? mb_substr($v($c), 0, $max) : null;
            }
            if ($v('item') === '' && $v('largura') === '' && $v('material') === '') {
                continue; // loja sem item na linha: vale o modelo dela
            }
            $material = $materiais[self::chave($v('material'))] ?? null;
            [$largura, $altura, $qtd] = [self::numero($v('largura')), self::numero($v('altura')), $v('quantidade') === '' ? 1.0 : self::numero($v('quantidade'))];
            $motivo = match (true) {
                $v('material') === '' => 'Falta o material.',
                $material === null => 'O material "'.$v('material').'" não está no cadastro.',
                $largura === null || $altura === null || $largura <= 0 || $altura <= 0 => 'Largura e altura precisam ser números maiores que zero, em metros.',
                $largura > 99 || $altura > 99 => 'A medida parece estar em centímetros: use metros.',
                $qtd === null || $qtd < 1 || floor($qtd) !== $qtd => 'A quantidade precisa ser um número inteiro.',
                default => null,
            };
            if ($motivo !== null) {
                $erros[] = ['linha' => $numero, 'motivo' => $motivo];

                continue;
            }
            $lojas[$chave]['itens'][] = ['descricao' => mb_substr($v('item') !== '' ? $v('item') : $v('material'), 0, 200), 'material_id' => $material, 'largura_m' => $largura, 'altura_m' => $altura, 'quantidade' => (int) $qtd];
        }
        foreach ($lojas as $k => $loja) {
            if ($loja['itens'] !== []) {
                continue;
            }
            if ($loja['modelo'] !== null && isset($porNome[self::chave($loja['modelo'])])) {
                $lojas[$k]['itens'] = $porNome[self::chave($loja['modelo'])];
            } elseif ($loja['modelo'] !== null) {
                $erros[] = ['linha' => 0, 'motivo' => "Loja {$loja['nome']}: o modelo \"{$loja['modelo']}\" não existe nesta campanha."];
            }
        }

        return ['lojas' => array_values($lojas), 'erros' => $erros];
    }

    /** "1,20", "1.20" ou 1.2 */
    public static function numero(string $v): ?float
    {
        $v = str_contains($v, ',') ? str_replace(',', '.', str_replace('.', '', $v)) : $v;

        return is_numeric($v) ? (float) $v : null;
    }

    public static function chave(string $s): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower(\Illuminate\Support\Str::ascii($s))));
    }
}
