<?php

declare(strict_types=1);

namespace Modules\Fisio\Services\Documentos;

use Illuminate\Validation\ValidationException;
use Modules\Fisio\Entities\ModeloDocumentoClinica;

/**
 * Tipos de documento que a clínica emite e o texto de cada um (US-FISIO-085..078).
 *
 * O texto é um modelo com variáveis entre chaves. A clínica pode ajustar o texto de cada tipo
 * (`fisio_document_templates`); sem ajuste, vale o PADRAO abaixo. As variáveis são trocadas no
 * servidor na hora de emitir, e o texto pronto fica gravado na emissão.
 *
 * Os modelos padrão só afirmam fato administrativo (comparecimento, que há tratamento, o que foi
 * prescrito pelo profissional). Nenhum texto sugere conduta, diagnóstico ou prognóstico: isso o
 * profissional escreve nos campos (ADR 0437 §5).
 *
 * Fontes por tipo:
 *  - comparecimento: Res. CFM 2.381/2024, art. 4º, III — declaração "fornecida pelo setor
 *    administrativo de estabelecimento de saúde", sem recomendação de afastamento.
 *  - receituario: Res. COFFITO 565/2022, art. 4º, parágrafo único, "d" — prescrever órteses,
 *    próteses e tecnologia assistiva (a norma trata da Atenção Domiciliar). Medicamento: Acórdão
 *    COFFITO nº 735/2024, ligado por `config('fisio.receituario.medicamentos')` (decisão [W]).
 *  - atestado, solicitacao_exames, encaminhamento: documento do fisioterapeuta, assinado com o
 *    CREFITO, registrado no prontuário (Res. COFFITO 414/2012).
 */
class ModelosDeDocumento
{
    public const COMPARECIMENTO = 'comparecimento';

    public const RECEITUARIO = 'receituario';

    public const ATESTADO = 'atestado';

    public const SOLICITACAO_EXAMES = 'solicitacao_exames';

    public const ENCAMINHAMENTO = 'encaminhamento';

    public const TIPOS = [
        self::COMPARECIMENTO => 'Declaração de comparecimento',
        self::RECEITUARIO => 'Receituário fisioterapêutico',
        self::ATESTADO => 'Atestado fisioterapêutico',
        self::SOLICITACAO_EXAMES => 'Solicitação de exames complementares',
        self::ENCAMINHAMENTO => 'Encaminhamento',
    ];

    /** Tipos que a recepção emite (documento administrativo, sem dado clínico). */
    public const ADMINISTRATIVOS = [self::COMPARECIMENTO];

    /** Variáveis que o texto aceita, com a descrição que a tela mostra. */
    public const VARIAVEIS = [
        'paciente' => 'Nome do paciente',
        'data' => 'Data da emissão',
        'clinica' => 'Nome da clínica',
        'profissional' => 'Quem emite',
        'crefito' => 'CREFITO de quem emite',
        'sessoes' => 'Sessões (data e horário, ou o período)',
    ];

    public const PADRAO = [
        self::COMPARECIMENTO => 'Declaramos, para os devidos fins, que {paciente} compareceu a {clinica} para atendimento de fisioterapia {sessoes}.',
        self::RECEITUARIO => 'Prescrição fisioterapêutica para {paciente}, conforme avaliação realizada nesta clínica.',
        self::ATESTADO => 'Atesto, para os devidos fins, que {paciente} está em tratamento fisioterapêutico em {clinica}.',
        self::SOLICITACAO_EXAMES => 'Solicito, para {paciente}, os exames complementares abaixo, para acompanhamento do tratamento fisioterapêutico.',
        self::ENCAMINHAMENTO => 'Encaminho {paciente}, em tratamento fisioterapêutico em {clinica}, para avaliação.',
    ];

    /** Categorias do receituário. Medicamento entra com `fisio.receituario.medicamentos` (ligado por padrão). */
    public const CATEGORIAS_RECEITUARIO = [
        'ortese' => 'Órtese',
        'protese' => 'Prótese',
        'tecnologia_assistiva' => 'Tecnologia assistiva',
        'recurso_terapeutico' => 'Recurso terapêutico',
        'orientacao' => 'Orientação',
    ];

    public const MAX_TEXTO = 2000;

    /**
     * Vias de administração do medicamento (receituário estruturado, US-FISIO-086): a receita sai
     * com via, dose, frequência e duração separados, como a receita digital (Memed) faz.
     */
    public const VIAS = [
        'oral' => 'Oral',
        'sublingual' => 'Sublingual',
        'topica' => 'Tópica',
        'transdermica' => 'Transdérmica',
        'inalatoria' => 'Inalatória',
        'nasal' => 'Nasal',
        'oftalmica' => 'Oftálmica',
        'otologica' => 'Otológica',
        'retal' => 'Retal',
        'vaginal' => 'Vaginal',
        'intramuscular' => 'Intramuscular',
        'subcutanea' => 'Subcutânea',
        'intravenosa' => 'Intravenosa',
    ];

    /**
     * Campos que a clínica põe no texto do modelo para preencher na hora de emitir (US-FISIO-088):
     * `{{Rótulo}}` texto curto · `{{Rótulo|data}}` data · `{{Rótulo|opção A;opção B}}` escolha.
     * O rótulo é o que a tela pergunta; o valor entra no texto no lugar do campo.
     */
    public const CAMPO_RE = '/\{\{\s*([^{}|]{1,40}?)\s*(?:\|\s*([^{}]{1,300}?))?\s*\}\}/u';

    public const MAX_CAMPOS = 10;

    /** @return array<string, string> */
    public static function categoriasReceituario(): array
    {
        $cats = self::CATEGORIAS_RECEITUARIO;
        if ((bool) config('fisio.receituario.medicamentos', true)) {
            $cats['medicamento'] = 'Medicamento';
        }

        return $cats;
    }

    /**
     * Texto de cada tipo para a empresa: o principal (ajustado pela clínica ou o padrão) e os
     * modelos com nome que a pessoa enxerga — os da clínica e os só dela (`user_id`).
     *
     * @return array<string, array{tipo: string, rotulo: string, texto: string, padrao: string, ajustado: bool, campos: list<array{rotulo: string, tipo: string, opcoes: list<string>}>, extras: list<array{id: int, nome: string, texto: string, so_meu: bool, campos: list<array{rotulo: string, tipo: string, opcoes: list<string>}>}>}>
     */
    public function daClinica(int $businessId, ?int $userId = null): array
    {
        $ajustes = ModeloDocumentoClinica::query()->where('business_id', $businessId)
            ->when(\Illuminate\Support\Facades\Schema::hasColumn('fisio_document_templates', 'nome'), fn ($q) => $q->whereNull('nome')->whereNull('user_id'))
            ->pluck('body', 'kind')->all();
        $extras = [];
        foreach ($this->nomeados($businessId, $userId) as $m) {
            $extras[$m->kind][] = [
                'id' => (int) $m->id, 'nome' => (string) $m->nome, 'texto' => (string) $m->body,
                'so_meu' => $m->user_id !== null, 'campos' => self::campos((string) $m->body),
            ];
        }
        $saida = [];
        foreach (self::TIPOS as $tipo => $rotulo) {
            $texto = (string) ($ajustes[$tipo] ?? self::PADRAO[$tipo]);
            $saida[$tipo] = [
                'tipo' => $tipo,
                'rotulo' => $rotulo,
                'texto' => $texto,
                'padrao' => self::PADRAO[$tipo],
                'ajustado' => isset($ajustes[$tipo]),
                'campos' => self::campos($texto),
                'extras' => $extras[$tipo] ?? [],
            ];
        }

        return $saida;
    }

    /**
     * Texto que vai para a emissão: o modelo com nome escolhido (da clínica ou da própria pessoa) ou
     * o principal. Modelo de outra empresa, de outro tipo ou só de outro profissional → 422.
     *
     * @throws ValidationException
     */
    public function texto(int $businessId, string $tipo, ?int $modeloId = null, ?int $userId = null): string
    {
        if ($modeloId !== null) {
            $m = $this->nomeados($businessId, $userId)->first(fn ($m) => (int) $m->id === $modeloId && $m->kind === $tipo);
            if ($m === null) {
                throw ValidationException::withMessages(['modelo_id' => 'Escolha um modelo deste tipo de documento.']);
            }

            return (string) $m->body;
        }

        return $this->daClinica($businessId)[$tipo]['texto'] ?? (self::PADRAO[$tipo] ?? '');
    }

    /**
     * Cria ou muda um modelo com nome. `soMeu` = só quem criou enxerga; modelo só de outro
     * profissional não se edita (404). Até 20 por tipo.
     *
     * @return array{id: int, nome: string, texto: string, so_meu: bool, campos: list<array{rotulo: string, tipo: string, opcoes: list<string>}>}
     *
     * @throws ValidationException
     */
    public function salvarNomeado(int $businessId, string $tipo, ?int $id, string $nome, string $texto, bool $soMeu, int $userId): array
    {
        $nome = trim($nome);
        $texto = trim($texto);
        $erros = [];
        if ($nome === '') {
            $erros['nome'] = 'Dê um nome ao modelo.';
        }
        if ($texto === '') {
            $erros['texto'] = 'Escreva o texto do modelo.';
        } elseif ($e = self::erroDosCampos($texto)) {
            $erros['texto'] = $e;
        }
        if ($erros !== []) {
            throw ValidationException::withMessages($erros);
        }
        if ($id !== null) {
            $m = ModeloDocumentoClinica::query()->where('business_id', $businessId)->where('kind', $tipo)->whereNotNull('nome')
                ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $userId))->findOrFail($id);
        } else {
            if ($this->nomeados($businessId, $userId)->where('kind', $tipo)->count() >= 20) {
                throw ValidationException::withMessages(['nome' => 'Até 20 modelos por tipo de documento.']);
            }
            $m = new ModeloDocumentoClinica(['business_id' => $businessId, 'kind' => $tipo]);
        }
        $m->fill(['nome' => mb_substr($nome, 0, 80), 'body' => $texto, 'user_id' => $soMeu ? $userId : null, 'updated_by' => $userId])->save();

        return ['id' => (int) $m->id, 'nome' => (string) $m->nome, 'texto' => (string) $m->body, 'so_meu' => $m->user_id !== null, 'campos' => self::campos((string) $m->body)];
    }

    public function removerNomeado(int $businessId, int $id, int $userId): void
    {
        ModeloDocumentoClinica::query()->where('business_id', $businessId)->whereNotNull('nome')
            ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $userId))->findOrFail($id)->delete();
    }

    /** @return \Illuminate\Support\Collection<int, ModeloDocumentoClinica> */
    private function nomeados(int $businessId, ?int $userId): \Illuminate\Support\Collection
    {
        if (! \Illuminate\Support\Facades\Schema::hasColumn('fisio_document_templates', 'nome')) {
            return collect();
        }

        return ModeloDocumentoClinica::query()->where('business_id', $businessId)->whereNotNull('nome')
            ->where(fn ($q) => $q->whereNull('user_id')->when($userId !== null, fn ($q) => $q->orWhere('user_id', $userId)))
            ->orderBy('nome')->get();
    }

    /** Grava o texto da clínica; texto igual ao padrão (ou vazio) volta ao padrão. */
    public function salvar(int $businessId, string $tipo, ?string $texto, int $userId): void
    {
        $texto = trim((string) $texto);
        $modelo = ModeloDocumentoClinica::query()->where('business_id', $businessId)->where('kind', $tipo)
            ->when(\Illuminate\Support\Facades\Schema::hasColumn('fisio_document_templates', 'nome'), fn ($q) => $q->whereNull('nome')->whereNull('user_id'))->first();

        if ($texto === '' || $texto === self::PADRAO[$tipo]) {
            // Voltar ao padrão: a linha some (o modelo não é dado clínico; a emissão guarda o texto).
            $modelo?->delete();

            return;
        }

        if ($modelo === null) {
            ModeloDocumentoClinica::query()->create(['business_id' => $businessId, 'kind' => $tipo, 'body' => $texto, 'updated_by' => $userId]);

            return;
        }
        $modelo->fill(['body' => $texto, 'updated_by' => $userId])->save();
    }

    /**
     * Troca as variáveis `{nome}`. Variável desconhecida fica como está (a clínica vê o erro no
     * próprio texto); valor ausente vira traço.
     *
     * @param  array<string, string|null>  $valores
     */
    public static function preencher(string $texto, array $valores): string
    {
        return (string) preg_replace_callback('/\{([a-z_]+)\}/', function (array $m) use ($valores) {
            if (! array_key_exists($m[1], self::VARIAVEIS)) {
                return $m[0];
            }
            $v = trim((string) ($valores[$m[1]] ?? ''));

            return $v !== '' ? $v : '—';
        }, $texto);
    }

    /**
     * Campos do texto, na ordem em que aparecem; o mesmo rótulo repetido é um campo só.
     *
     * @return list<array{rotulo: string, tipo: string, opcoes: list<string>}>
     */
    public static function campos(string $texto): array
    {
        preg_match_all(self::CAMPO_RE, $texto, $m, PREG_SET_ORDER);
        $campos = [];
        foreach ($m as $c) {
            $rotulo = trim($c[1]);
            if ($rotulo === '' || isset($campos[$rotulo])) {
                continue;
            }
            $extra = trim($c[2] ?? '');
            $opcoes = $extra !== '' && mb_strtolower($extra) !== 'data'
                ? array_values(array_unique(array_filter(array_map('trim', explode(';', $extra)), fn ($o) => $o !== '')))
                : [];
            $tipo = mb_strtolower($extra) === 'data' ? 'data' : ($opcoes !== [] ? 'escolha' : 'texto');
            $campos[$rotulo] = ['rotulo' => $rotulo, 'tipo' => $tipo, 'opcoes' => $opcoes];
        }

        return array_values($campos);
    }

    /** Erro do modelo ao salvar (mais de 10 campos, escolha com uma opção só), ou null. */
    public static function erroDosCampos(string $texto): ?string
    {
        $campos = self::campos($texto);
        if (count($campos) > self::MAX_CAMPOS) {
            return 'Use até '.self::MAX_CAMPOS.' campos no modelo.';
        }
        foreach ($campos as $c) {
            if ($c['tipo'] === 'escolha' && count($c['opcoes']) < 2) {
                return "O campo \"{$c['rotulo']}\" precisa de pelo menos duas opções separadas por ponto e vírgula.";
            }
        }

        return null;
    }

    /**
     * Confere os valores dos campos (na ordem de `campos()`) e devolve o texto já preenchido.
     * Campo vazio, data inválida ou opção fora da lista → 422 em `campos.N`. Chaves `{}` do valor
     * saem, para o valor não virar variável.
     *
     * @param  array<int|string, mixed>  $valores
     *
     * @throws ValidationException
     */
    public static function preencherCampos(string $texto, array $valores): string
    {
        $campos = self::campos($texto);
        if ($campos === []) {
            return $texto;
        }
        $valores = array_values($valores);
        $prontos = [];
        $erros = [];
        foreach ($campos as $n => $c) {
            $v = trim(str_replace(['{', '}'], '', (string) ($valores[$n] ?? '')));
            if ($v === '') {
                $erros["campos.{$n}"] = "Preencha \"{$c['rotulo']}\".";
            } elseif (mb_strlen($v) > 200) {
                $erros["campos.{$n}"] = "\"{$c['rotulo']}\" vai até 200 caracteres.";
            } elseif ($c['tipo'] === 'data') {
                $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $v);
                if ($d === false || $d->format('Y-m-d') !== $v) {
                    $erros["campos.{$n}"] = "\"{$c['rotulo']}\" precisa de uma data.";
                } else {
                    $v = $d->format('d/m/Y');
                }
            } elseif ($c['tipo'] === 'escolha' && ! in_array($v, $c['opcoes'], true)) {
                $erros["campos.{$n}"] = "Escolha uma das opções de \"{$c['rotulo']}\".";
            }
            $prontos[$c['rotulo']] = $v;
        }
        if ($erros !== []) {
            throw ValidationException::withMessages($erros);
        }

        return (string) preg_replace_callback(self::CAMPO_RE, fn (array $m) => $prontos[trim($m[1])] ?? $m[0], $texto);
    }
}
