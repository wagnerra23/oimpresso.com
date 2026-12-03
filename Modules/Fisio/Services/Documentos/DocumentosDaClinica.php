<?php

declare(strict_types=1);

namespace Modules\Fisio\Services\Documentos;

use App\User;
use Illuminate\Support\Facades\DB;
use Modules\Fisio\Entities\DocumentoEmitido;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Services\IdentidadeClinica;

/**
 * Emitir, listar e montar para o PDF os documentos da clínica (US-FISIO-085..079).
 *
 * Emitir grava UMA linha append-only em `fisio_issued_documents` com tudo o que o PDF precisa já
 * pronto (`conteudo`): texto do modelo com as variáveis trocadas, itens, sessões, quem emitiu e o
 * CREFITO. Reimprimir lê só essa linha — o PDF da segunda via sai com o mesmo texto da primeira,
 * mesmo que o modelo da clínica ou a agenda mudem depois. O hash SHA-256 do `conteudo` sai no PDF e
 * na lista, para conferir que a via é a mesma.
 *
 * Escopo: o paciente chega já resolvido na empresa da sessão (404 antes); a escrita leva o
 * `business_id` do paciente (ADR 0093). O conteúdo é dado de saúde (LGPD art. 11): nada dele vai
 * para o activity_log, só ids, tipo e origem.
 */
class DocumentosDaClinica
{
    public function __construct(
        private readonly ModelosDeDocumento $modelos,
        private readonly SessoesRealizadas $sessoes,
        private readonly IdentidadeClinica $identidade,
    ) {}

    /**
     * @param  array<string, mixed>  $dados  campos já validados pelo controller
     */
    public function emitir(Patient $paciente, string $tipo, array $dados, User $usuario, ?string $crefito, string $origem = DocumentoEmitido::ORIGEM_FICHA): DocumentoEmitido
    {
        $biz = (int) $paciente->business_id;
        $paciente->loadMissing('contact:id,name');
        $profissional = trim(($usuario->first_name ?? '').' '.($usuario->last_name ?? '')) ?: (string) ($usuario->username ?? '');
        $clinica = (string) DB::table('business')->where('id', $biz)->value('name');
        $hoje = now()->format('d/m/Y');

        $sessoes = [];
        $sessoesTexto = '';
        if ($tipo === ModelosDeDocumento::COMPARECIMENTO) {
            [$sessoes, $sessoesTexto] = $this->sessoesDaDeclaracao($paciente, $dados);
        } else {
            $n = $this->sessoes->contar($paciente);
            $sessoesTexto = $n === 1 ? '1 sessão realizada' : "{$n} sessões realizadas";
        }

        // Campos do modelo (US-FISIO-088) primeiro: valor inválido para tudo antes de gravar (422).
        $modeloId = isset($dados['modelo_id']) ? (int) $dados['modelo_id'] : null;
        $modelo = ModelosDeDocumento::preencherCampos($this->modelos->texto($biz, $tipo, $modeloId, (int) $usuario->id), (array) ($dados['campos'] ?? []));
        $texto = ModelosDeDocumento::preencher($modelo, [
            'paciente' => (string) $paciente->contact?->name,
            'data' => $hoje,
            'clinica' => $clinica,
            'profissional' => $profissional,
            'crefito' => $crefito,
            'sessoes' => $sessoesTexto,
        ]);

        $conteudo = [
            'tipo' => $tipo,
            'titulo' => ModelosDeDocumento::TIPOS[$tipo],
            'paciente' => (string) $paciente->contact?->name,
            'texto' => $texto,
            'sessoes' => $sessoes,
            'itens' => array_values(array_map(self::item(...), (array) ($dados['itens'] ?? []))),
            'observacao' => isset($dados['observacao']) ? trim((string) $dados['observacao']) : null,
            'destino' => isset($dados['destino']) ? trim((string) $dados['destino']) : null,
            // Declaração de acompanhante (comparecimento): só o nome de quem acompanhou.
            'acompanhante' => ! empty($dados['acompanhante']) ? trim((string) $dados['acompanhante']) : null,
            // Atestado: sessão atendida (data e horário) e CID só com a autorização do paciente (LGPD art. 11, I).
            'atendimento' => $tipo === ModelosDeDocumento::ATESTADO && ! empty($dados['atendimento_id'])
                ? $this->sessoes->uma($paciente, (int) $dados['atendimento_id']) : null,
            'cid' => $tipo === ModelosDeDocumento::ATESTADO && ! empty($dados['cid']) ? strtoupper(trim((string) $dados['cid'])) : null,
            // Atestado com afastamento do ambiente de trabalho para a eficácia do tratamento
            // (Res. COFFITO 464/2016, art. 1º, "b"): dias e início, se o profissional indicar.
            'afastamento' => ! empty($dados['afastamento_dias']) ? [
                'dias' => (int) $dados['afastamento_dias'],
                'inicio' => \Illuminate\Support\Carbon::parse((string) ($dados['afastamento_inicio'] ?? now()->toDateString()))->format('d/m/Y'),
            ] : null,
            'profissional' => $profissional,
            'crefito' => $crefito,
            'emitido_em' => now()->format('d/m/Y H:i'),
        ];

        return DocumentoEmitido::query()->create([
            'business_id' => $biz,
            'patient_id' => (int) $paciente->id,
            'kind' => $tipo,
            'conteudo' => $conteudo,
            'hash' => hash('sha256', (string) json_encode($conteudo, JSON_UNESCAPED_UNICODE)),
            'issued_by' => (int) $usuario->id,
            'issued_crefito' => $crefito,
            'origem' => $origem,
        ]);
    }

    /**
     * Lista da aba Documentos: mais recente primeiro, só o que a lista mostra.
     *
     * @param  list<string>|null  $tipos  null = todos; a recepção só vê os administrativos
     * @return list<array<string, mixed>>
     */
    public function doPaciente(Patient $paciente, ?array $tipos = null): array
    {
        $q = DocumentoEmitido::query()->withoutGlobalScopes() // SUPERADMIN: a recepção não passa pelo escopo da ficha; filtra pela empresa do paciente.
            ->where('business_id', (int) $paciente->business_id)
            ->where('patient_id', (int) $paciente->id);
        if ($tipos !== null) {
            $q->whereIn('kind', $tipos);
        }

        return $q->orderByDesc('id')->limit(100)->get()->map(fn (DocumentoEmitido $d) => [
            'id' => (int) $d->id,
            'tipo' => $d->kind,
            'titulo' => ModelosDeDocumento::TIPOS[$d->kind] ?? $d->kind,
            'emitido_em' => $d->created_at?->toIso8601String(),
            'profissional' => (string) ($d->conteudo['profissional'] ?? ''),
            'origem' => $d->origem,
            'hash' => substr((string) $d->hash, 0, 12),
        ])->all();
    }

    /**
     * Sugestões para quem emite, tiradas do que a própria clínica já emitiu (nada novo guardado):
     * destinos de encaminhamento, itens de receituário e exames. Só textos curtos, sem paciente.
     *
     * @return array{destinos: list<string>, receituario: list<array{categoria: string, descricao: string}>, exames: list<string>}
     */
    public function sugestoes(int $businessId): array
    {
        $docs = DocumentoEmitido::query()->withoutGlobalScopes() // SUPERADMIN: filtro explícito pela empresa da sessão.
            ->where('business_id', $businessId)
            ->whereIn('kind', [ModelosDeDocumento::ENCAMINHAMENTO, ModelosDeDocumento::RECEITUARIO, ModelosDeDocumento::SOLICITACAO_EXAMES])
            ->orderByDesc('id')->limit(300)->get(['kind', 'conteudo']);
        $destinos = $receita = $exames = [];
        foreach ($docs as $d) {
            $c = (array) $d->conteudo;
            if ($d->kind === ModelosDeDocumento::ENCAMINHAMENTO && ! empty($c['destino'])) {
                $destinos[mb_strtolower((string) $c['destino'])] ??= (string) $c['destino'];
            }
            foreach ((array) ($c['itens'] ?? []) as $i) {
                $desc = trim((string) ($i['descricao'] ?? ''));
                if ($desc === '') {
                    continue;
                }
                if ($d->kind === ModelosDeDocumento::RECEITUARIO) {
                    $receita[mb_strtolower($desc)] ??= ['categoria' => (string) ($i['categoria'] ?? 'orientacao'), 'descricao' => $desc];
                } elseif ($d->kind === ModelosDeDocumento::SOLICITACAO_EXAMES) {
                    $exames[mb_strtolower($desc)] ??= $desc;
                }
            }
        }

        return [
            'destinos' => array_slice(array_values($destinos), 0, 50),
            'receituario' => array_slice(array_values($receita), 0, 50),
            'exames' => array_slice(array_values($exames), 0, 50),
        ];
    }

    /**
     * Dados do PDF de uma emissão (primeira via ou reimpressão).
     *
     * @return array<string, mixed>
     */
    public function paraPdf(DocumentoEmitido $doc, ?string $titularAssinatura): array
    {
        $c = (array) $doc->conteudo;

        return [
            'doc' => $c + ['numero' => (int) $doc->id],
            'hash' => (string) $doc->hash,
            // Rótulo de toda categoria já usada, ligada ou não hoje: a reimpressão sai igual à primeira via.
            'categorias' => ModelosDeDocumento::CATEGORIAS_RECEITUARIO + ['medicamento' => 'Medicamento'],
            'vias' => ModelosDeDocumento::VIAS,
            // Conferência pública (QR): o código é o hash do conteúdo; a página não mostra o paciente.
            'conferir_url' => $doc->hash ? route('fisio.documentos-clinica.conferir', $doc->hash) : null,
            'assinatura_digital' => $titularAssinatura,
            'clinica' => $this->identidade->montar((int) $doc->business_id),
            'emitido_em' => (string) ($c['emitido_em'] ?? $doc->created_at?->format('d/m/Y H:i')),
            'reimpresso_em' => now()->format('d/m/Y H:i'),
        ];
    }

    /**
     * Item como vai para o papel: só os campos que existem, sem vazio. Medicamento leva via, dose,
     * frequência, duração e quantidade separados (US-FISIO-086); `uso` é a orientação livre.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, string>
     */
    private static function item(array $item): array
    {
        $saida = [];
        foreach (['categoria', 'descricao', 'codigo', 'via', 'dose', 'frequencia', 'duracao', 'quantidade', 'uso'] as $k) {
            $v = trim((string) ($item[$k] ?? ''));
            if ($v !== '') {
                $saida[$k] = $v;
            }
        }

        return $saida;
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array{0: list<array<string, mixed>>, 1: string}
     */
    private function sessoesDaDeclaracao(Patient $paciente, array $dados): array
    {
        if (($dados['modo'] ?? 'sessao') === 'sessao') {
            $s = $this->sessoes->uma($paciente, (int) ($dados['atendimento_id'] ?? 0));
            $lista = $s !== null ? [$s] : [];

            return [$lista, $s !== null ? "em {$s['dia']}, das {$s['entrada']} às {$s['saida']}" : ''];
        }

        $de = \Illuminate\Support\Carbon::parse((string) $dados['de']);
        $ate = \Illuminate\Support\Carbon::parse((string) $dados['ate']);
        $lista = array_reverse($this->sessoes->doPaciente($paciente, $de, $ate, 400));
        $n = count($lista);

        return [$lista, "de {$de->format('d/m/Y')} a {$ate->format('d/m/Y')}, em {$n} ".($n === 1 ? 'sessão' : 'sessões').', nas datas e horários abaixo'];
    }
}
