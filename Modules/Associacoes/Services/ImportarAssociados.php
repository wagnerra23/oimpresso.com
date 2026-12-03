<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use App\Utils\ContactUtil;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use RuntimeException;
use Throwable;

/**
 * Importar associados de uma planilha ou de uma lista colada do WhatsApp (PR U1 · U1-04).
 *
 * Três passos, sem guardar arquivo nenhum no servidor:
 *  1. `ler()` transforma a planilha (.xlsx, .csv) ou o texto colado em linhas {nome, celular,
 *     cidade, entrou_em};
 *  2. `previa()` confere cada linha ANTES de gravar: celular válido, repetido dentro da própria
 *     lista, já associado, ou contato que já existe (vira associado sem duplicar o contato);
 *  3. `gravar()` cria contato + associado só das linhas que a prévia aceita, numa transação.
 *
 * Aceite pendente: o associado importado entra SEM o aceite `associada` (ADR 0451 D5). Quem dá o
 * aceite é a própria pessoa, pelo link do portal; até lá a Início mostra a pendência. Nenhum aceite é
 * presumido a partir da planilha.
 *
 * Igual ao cadastro à mão: nome, celular e cidade moram no contato; sem CPF e sem dado de saúde.
 */
final class ImportarAssociados
{
    public const LIMITE_LINHAS = 2000;

    public const NOVO = 'novo';

    public const CONTATO_EXISTENTE = 'contato_existente';

    public const JA_ASSOCIADO = 'ja_associado';

    public const REPETIDO = 'repetido';

    public const INVALIDO = 'invalido';

    /** Cabeçalhos aceitos na planilha (minúsculo, sem acento) → campo. */
    private const COLUNAS = [
        'nome' => 'nome', 'nome completo' => 'nome', 'associado' => 'nome', 'associada' => 'nome',
        'celular' => 'celular', 'telefone' => 'celular', 'whatsapp' => 'celular', 'fone' => 'celular', 'celular (whatsapp)' => 'celular',
        'cidade' => 'cidade', 'municipio' => 'cidade',
        'entrada' => 'entrou_em', 'data de entrada' => 'entrou_em', 'associado desde' => 'entrou_em', 'entrou em' => 'entrou_em',
    ];

    public function __construct(private readonly ContactUtil $contactUtil) {}

    /**
     * @return list<array{nome: string, celular: string, cidade: string, entrou_em: string}>
     */
    public function lerArquivo(UploadedFile $arquivo): array
    {
        $ext = strtolower((string) $arquivo->getClientOriginalExtension());
        if (in_array($ext, ['csv', 'txt'], true)) {
            return $this->lerTabela($this->csv((string) file_get_contents((string) $arquivo->getRealPath())));
        }
        try {
            $planilha = IOFactory::load((string) $arquivo->getRealPath());
        } catch (Throwable) {
            throw new RuntimeException('Não conseguimos abrir esta planilha. Salve como .xlsx ou .csv e tente de novo.');
        }

        return $this->lerTabela($planilha->getActiveSheet()->toArray(null, true, true, false));
    }

    /**
     * Lista colada do WhatsApp: uma pessoa por linha, com o celular em qualquer lugar da linha.
     * Ex.: "Maria Souza - +55 48 99999-0000", "+55 48 99999-0000 ~Maria", "Maria: (48) 99999-0000".
     *
     * @return list<array{nome: string, celular: string, cidade: string, entrou_em: string}>
     */
    public function lerTexto(string $texto): array
    {
        $linhas = [];
        foreach (preg_split('/\R/u', $texto) ?: [] as $bruta) {
            // Marcas invisíveis de direção que o WhatsApp põe em volta do número.
            $bruta = trim((string) preg_replace('/[\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', (string) $bruta));
            if ($bruta === '') {
                continue;
            }
            // O celular: a maior sequência de dígitos com separadores comuns.
            preg_match('/\+?\d[\d\s().\-]{7,}\d/u', $bruta, $m);
            $celular = $m[0] ?? '';
            $nome = trim(str_replace($celular, '', $bruta));
            $nome = trim((string) preg_replace('/^[\s~:\-–—•*,;|()]+|[\s~:\-–—•*,;|()]+$/u', '', $nome));
            $linhas[] = ['nome' => $nome, 'celular' => $celular, 'cidade' => '', 'entrou_em' => ''];
        }

        return array_slice($linhas, 0, self::LIMITE_LINHAS);
    }

    /**
     * Confere cada linha antes de gravar.
     *
     * @param  list<array<string, mixed>>  $linhas
     * @return array{linhas: list<array<string, mixed>>, resumo: array<string, int>}
     */
    public function previa(int $biz, array $linhas): array
    {
        $contatos = $this->contatosPorCelular($biz);
        $associados = Associada::query()->where('business_id', $biz)->pluck('contact_id')->map(static fn ($v) => (int) $v)->flip();
        $vistos = [];
        $saida = [];
        foreach (array_slice(array_values($linhas), 0, self::LIMITE_LINHAS) as $i => $l) {
            $nome = trim((string) ($l['nome'] ?? ''));
            $celular = self::celular((string) ($l['celular'] ?? ''));
            $entrada = self::data((string) ($l['entrou_em'] ?? ''));
            $linha = [
                'linha' => $i + 1,
                'nome' => mb_substr($nome, 0, 191),
                'celular' => $celular ?? '',
                'cidade' => mb_substr(trim((string) ($l['cidade'] ?? '')), 0, 120),
                'entrou_em' => $entrada ?? '',
                'situacao' => self::NOVO,
                'motivo' => null,
                'contato_id' => null,
            ];
            if ($nome === '') {
                $linha['situacao'] = self::INVALIDO;
                $linha['motivo'] = 'Falta o nome.';
            } elseif ($celular === null) {
                $linha['situacao'] = self::INVALIDO;
                $linha['motivo'] = 'Celular incompleto: precisa do DDD e do número.';
            } elseif (($l['entrou_em'] ?? '') !== '' && $entrada === null) {
                $linha['situacao'] = self::INVALIDO;
                $linha['motivo'] = 'Data de entrada não entendida. Use dia/mês/ano.';
            } elseif (isset($vistos[$celular])) {
                $linha['situacao'] = self::REPETIDO;
                $linha['motivo'] = 'Mesmo celular da linha '.$vistos[$celular].'.';
            } elseif (isset($contatos[$celular]) && $associados->has($contatos[$celular])) {
                $linha['situacao'] = self::JA_ASSOCIADO;
                $linha['motivo'] = 'Já faz parte da associação.';
            } elseif (isset($contatos[$celular])) {
                $linha['situacao'] = self::CONTATO_EXISTENTE;
                $linha['motivo'] = 'Já está nos contatos: vira associado sem duplicar.';
                $linha['contato_id'] = $contatos[$celular];
            }
            if ($celular !== null && ! isset($vistos[$celular])) {
                $vistos[$celular] = $i + 1;
            }
            $saida[] = $linha;
        }

        $resumo = array_fill_keys([self::NOVO, self::CONTATO_EXISTENTE, self::JA_ASSOCIADO, self::REPETIDO, self::INVALIDO], 0);
        foreach ($saida as $l) {
            $resumo[$l['situacao']]++;
        }
        $resumo['entram'] = $resumo[self::NOVO] + $resumo[self::CONTATO_EXISTENTE];

        return ['linhas' => $saida, 'resumo' => $resumo];
    }

    /**
     * Grava as linhas que a prévia aceita. A prévia é refeita aqui: o que vem do navegador não é
     * confiado (pode ter mudado entre a prévia e o clique).
     *
     * @param  list<array<string, mixed>>  $linhas
     * @return array{gravados: int, ignorados: int}
     */
    public function gravar(int $biz, Associacao $associacao, int $autor, array $linhas): array
    {
        $previa = $this->previa($biz, $linhas);
        $gravados = 0;
        DB::transaction(function () use ($biz, $associacao, $autor, $previa, &$gravados) {
            $hoje = Carbon::today()->toDateString();
            foreach ($previa['linhas'] as $l) {
                if (! in_array($l['situacao'], [self::NOVO, self::CONTATO_EXISTENTE], true)) {
                    continue;
                }
                $contato = $l['contato_id'] ?? $this->criarContato($biz, $autor, $l);
                Associada::query()->create([
                    'business_id' => $biz,
                    'associacao_id' => (int) $associacao->id,
                    'contact_id' => (int) $contato,
                    'entrou_em' => $l['entrou_em'] !== '' ? $l['entrou_em'] : $hoje,
                    'situacao' => 'ativa',
                ]);
                $gravados++;
            }
        });

        return ['gravados' => $gravados, 'ignorados' => count($previa['linhas']) - $gravados];
    }

    /** Planilha modelo com o cabeçalho e uma linha de exemplo fictícia. */
    public function modelo(): Spreadsheet
    {
        $planilha = new Spreadsheet();
        $aba = $planilha->getActiveSheet();
        $aba->setTitle('Associados');
        $aba->fromArray([self::cabecalhoModelo(), self::exemploModelo()]);
        foreach (['A' => 34, 'B' => 22, 'C' => 22, 'D' => 18] as $col => $largura) {
            $aba->getColumnDimension($col)->setWidth($largura);
        }
        $aba->getStyle('A1:D1')->getFont()->setBold(true);

        return $planilha;
    }

    /** @return list<string> */
    public static function cabecalhoModelo(): array
    {
        return ['Nome', 'Celular (WhatsApp)', 'Cidade', 'Data de entrada'];
    }

    /** @return list<string> */
    public static function exemploModelo(): array
    {
        return ['Exemplo Fictício da Silva', '(48) 90000-0000', 'Florianópolis', '01/03/2025'];
    }

    /** Celular só com dígitos, sem o 55 do país; null quando não tem DDD + número. */
    public static function celular(string $bruto): ?string
    {
        $d = preg_replace('/\D/', '', $bruto) ?? '';
        if (strlen($d) >= 12 && str_starts_with($d, '55')) {
            $d = substr($d, 2);
        }
        $d = ltrim($d, '0');

        return strlen($d) === 10 || strlen($d) === 11 ? $d : null;
    }

    /** dd/mm/aaaa, aaaa-mm-dd ou número de data do Excel → aaaa-mm-dd; null se não entender. */
    public static function data(string $bruto): ?string
    {
        $bruto = trim($bruto);
        if ($bruto === '') {
            return null;
        }
        try {
            if (preg_match('/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{2,4})$/', $bruto, $m)) {
                $ano = strlen($m[3]) === 2 ? 2000 + (int) $m[3] : (int) $m[3];
                $d = Carbon::createSafe($ano, (int) $m[2], (int) $m[1]);
            } elseif (preg_match('/^\d{4}-\d{2}-\d{2}/', $bruto)) {
                $d = Carbon::parse(substr($bruto, 0, 10));
            } elseif (is_numeric($bruto) && (float) $bruto > 20000 && (float) $bruto < 80000) {
                $base = Carbon::create(1899, 12, 30);
                $d = $base instanceof Carbon ? $base->addDays((int) $bruto) : null;
            } else {
                return null;
            }
        } catch (Throwable) {
            return null;
        }
        if (! $d instanceof Carbon || $d->isFuture()) {
            return null;
        }

        return $d->toDateString();
    }

    /**
     * @param  list<list<mixed>>  $tabela
     * @return list<array{nome: string, celular: string, cidade: string, entrou_em: string}>
     */
    private function lerTabela(array $tabela): array
    {
        $tabela = array_values(array_filter($tabela, static fn ($l) => is_array($l) && trim(implode('', array_map('strval', $l))) !== ''));
        if ($tabela === []) {
            return [];
        }
        // Cabeçalho reconhecido? Senão, a ordem do modelo: nome, celular, cidade, entrada.
        $mapa = [];
        foreach ((array) $tabela[0] as $i => $titulo) {
            $chave = self::semAcento(mb_strtolower(trim((string) $titulo)));
            if (isset(self::COLUNAS[$chave])) {
                $mapa[self::COLUNAS[$chave]] = $i;
            }
        }
        if (isset($mapa['nome']) || isset($mapa['celular'])) {
            array_shift($tabela);
        } else {
            $mapa = ['nome' => 0, 'celular' => 1, 'cidade' => 2, 'entrou_em' => 3];
        }

        $linhas = [];
        foreach (array_slice($tabela, 0, self::LIMITE_LINHAS) as $l) {
            $l = array_values((array) $l);
            $valor = static fn (string $campo) => isset($mapa[$campo]) ? trim((string) ($l[$mapa[$campo]] ?? '')) : '';
            $linhas[] = ['nome' => $valor('nome'), 'celular' => $valor('celular'), 'cidade' => $valor('cidade'), 'entrou_em' => $valor('entrou_em')];
        }

        return $linhas;
    }

    /** @return list<list<string>> */
    private function csv(string $conteudo): array
    {
        $conteudo = (string) preg_replace('/^\xEF\xBB\xBF/', '', $conteudo);
        if (! mb_check_encoding($conteudo, 'UTF-8')) {
            $conteudo = mb_convert_encoding($conteudo, 'UTF-8', 'Windows-1252');
        }
        $primeira = strtok($conteudo, "\n") ?: '';
        $sep = substr_count($primeira, ';') >= substr_count($primeira, ',') ? ';' : ',';
        $linhas = [];
        foreach (preg_split('/\R/u', $conteudo) ?: [] as $l) {
            if (trim((string) $l) !== '') {
                $linhas[] = array_map('strval', str_getcsv((string) $l, $sep, '"', '\\'));
            }
        }

        return $linhas;
    }

    /** @return array<string, int> celular normalizado → contacts.id (só a empresa). */
    private function contatosPorCelular(int $biz): array
    {
        $mapa = [];
        DB::table('contacts')->where('business_id', $biz)->whereNull('deleted_at')->whereNotNull('mobile')
            ->orderBy('id')->select(['id', 'mobile'])
            ->chunk(1000, function ($lote) use (&$mapa) {
                foreach ($lote as $c) {
                    $cel = self::celular((string) $c->mobile);
                    if ($cel !== null && ! isset($mapa[$cel])) {
                        $mapa[$cel] = (int) $c->id;
                    }
                }
            });

        return $mapa;
    }

    /** @param  array<string, mixed>  $l */
    private function criarContato(int $biz, int $autor, array $l): int
    {
        $criado = $this->contactUtil->createNewContact(array_filter([
            'business_id' => $biz,
            'type' => 'customer',
            'is_customer' => 1,
            'name' => (string) $l['nome'],
            'mobile' => (string) $l['celular'],
            'city' => $l['cidade'] !== '' ? (string) $l['cidade'] : null,
            'contact_status' => 'active',
            'created_by' => $autor,
        ], static fn ($v) => $v !== null));

        return (int) $criado['data']->id;
    }

    private static function semAcento(string $s): string
    {
        return strtr($s, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c']);
    }
}
