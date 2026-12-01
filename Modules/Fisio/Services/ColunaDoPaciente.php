<?php

declare(strict_types=1);

namespace Modules\Fisio\Services;

use DateTimeInterface;
use Illuminate\Support\Carbon;
use Modules\Fisio\Entities\Checkin;
use Modules\Fisio\Entities\Pacote;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Entities\Program;
use Modules\Fisio\Entities\Questionnaire;
use Modules\Fisio\Entities\Record;
use Modules\Fisio\Services\Questionarios\CatalogoQuestionarios;

/**
 * Coluna do paciente nas abas Evolução e Programa da ficha (US-FISIO-073, protótipos
 * `Evolucao.dc.html` e `Prescricao.dc.html`): avaliação, dor em casa, pacote, diário e histórico.
 *
 * Só LÊ o que já existe no Fisio e devolve pronto para a tela, que não calcula (ADR 0437 §4):
 *  - Avaliação: o último escore de cada questionário pontuado, com o máximo do catálogo e a
 *    diferença para a resposta anterior do mesmo instrumento. Sem juízo — "melhorou" seria
 *    interpretar escore (SaMD, ADR 0437 §5). ACR 2016 não entra (ADR 0458 D7).
 *  - Dor em casa: a primeira e a última dor informada no check-in dos últimos 30 dias.
 *  - Pacote: o mesmo resumo da coluna Financeiro do Painel (`ColunasDoPainel::pacotes`), com o
 *    título. Dinheiro não passa por aqui: valor e pagamento são da venda do núcleo.
 *  - Diário: os últimos recados que o paciente escreveu no check-in (visão do profissional).
 *  - Histórico: registros assinados, programas, pacotes e questionários, do mais novo ao mais velho.
 *
 * Escopo: todo model usa HasBusinessScope; nenhum business_id vem do request.
 */
final class ColunaDoPaciente
{
    public const JANELA_DIAS = 30;

    public const LIMITE_HISTORICO = 6;

    public const LIMITE_DIARIO = 3;

    public const LIMITE_AVALIACAO = 4;

    private const TIPO_REGISTRO = [
        'avaliacao' => 'Avaliação assinada',
        'evolucao' => 'Evolução assinada',
        'telemonitoramento' => 'Telemonitoramento assinado',
        'adendo' => 'Adendo ao prontuário',
    ];

    public function __construct(private readonly ColunasDoPainel $colunas) {}

    /**
     * @return array{
     *   avaliacao: list<array{instrumento: string, rotulo: string, escore: string, maximo: int|null, variacao: float|null, respondido_em: string}>,
     *   dor_casa: array{primeira: int, ultima: int, registros: int, desde: string}|null,
     *   pacote: array{titulo: string, usadas: int, total: int, restantes: int, situacao: string, valido_ate: ?string}|null,
     *   proxima: string|null,
     *   diario: list<array{data: string, dor: int|null, nota: string}>,
     *   historico: list<array{data: string, texto: string}>
     * }
     */
    public function montar(Patient $paciente, ?DateTimeInterface $agora = null): array
    {
        $agora = Carbon::instance($agora ?? now());
        $id = (int) $paciente->id;

        return [
            'avaliacao' => $this->avaliacao($id),
            'dor_casa' => $this->dorEmCasa($id, $agora),
            'pacote' => $this->pacote($id, $agora),
            'proxima' => $this->colunas->proximas([$id], $agora)[$id] ?? null,
            'diario' => $this->diario($id),
            'historico' => $this->historico($id),
        ];
    }

    /** @return list<array{instrumento: string, rotulo: string, escore: string, maximo: int|null, variacao: float|null, respondido_em: string}> */
    private function avaliacao(int $id): array
    {
        $respostas = Questionnaire::query()
            ->where('patient_id', $id)
            ->whereNotNull('score')
            ->where('instrument', '!=', 'acr2016')
            ->orderBy('answered_at')
            ->orderBy('id')
            ->get(['id', 'instrument', 'score', 'answered_at']);

        /** @var array<string, list<Questionnaire>> $porInstrumento */
        $porInstrumento = [];
        foreach ($respostas as $r) {
            $porInstrumento[(string) $r->instrument][] = $r;
        }

        $out = [];
        foreach ($porInstrumento as $codigo => $lista) {
            $ultima = $lista[count($lista) - 1];
            $anterior = count($lista) > 1 ? $lista[count($lista) - 2] : null;
            $def = CatalogoQuestionarios::definicao($codigo);
            $faixa = is_array($def['faixa_escore'] ?? null) ? $def['faixa_escore'] : null;
            $out[] = [
                'instrumento' => ColunasDoPainel::sigla($codigo),
                'rotulo' => $def !== null ? trim(explode(' — ', (string) $def['nome'])[0]) : ColunasDoPainel::sigla($codigo),
                'escore' => self::numero((string) $ultima->score),
                'maximo' => $faixa !== null && is_numeric($faixa[1] ?? null) ? (int) $faixa[1] : null,
                'variacao' => $anterior !== null && is_numeric($ultima->score) && is_numeric($anterior->score)
                    ? round((float) $ultima->score - (float) $anterior->score, 1)
                    : null,
                'respondido_em' => $ultima->answered_at->format('Y-m-d'),
            ];
        }
        usort($out, fn (array $a, array $b) => strcmp($b['respondido_em'], $a['respondido_em']));

        return array_slice($out, 0, self::LIMITE_AVALIACAO);
    }

    /** @return array{primeira: int, ultima: int, registros: int, desde: string}|null */
    private function dorEmCasa(int $id, Carbon $agora): ?array
    {
        $desde = DiaLocal::somar(DiaLocal::de($agora), -(self::JANELA_DIAS - 1));
        $dores = Checkin::query()
            ->where('patient_id', $id)
            ->where('date', '>=', $desde)
            ->whereNotNull('pain')
            ->orderBy('date')
            ->orderBy('id')
            ->pluck('pain')
            ->map(fn ($v) => (int) $v)
            ->all();
        if ($dores === []) {
            return null;
        }

        return ['primeira' => $dores[0], 'ultima' => $dores[count($dores) - 1], 'registros' => count($dores), 'desde' => $desde];
    }

    /** @return array{titulo: string, usadas: int, total: int, restantes: int, situacao: string, valido_ate: ?string}|null */
    private function pacote(int $id, Carbon $agora): ?array
    {
        $resumo = $this->colunas->pacotes([$id], $agora)[$id] ?? null;
        if ($resumo === null) {
            return null;
        }
        $titulo = Pacote::query()
            ->where('patient_id', $id)
            ->where('status', Pacote::STATUS_ATIVO)
            ->orderByDesc('id')
            ->value('title');

        return ['titulo' => (string) ($titulo ?? 'Pacote de sessões')] + $resumo;
    }

    /** @return list<array{data: string, dor: int|null, nota: string}> */
    private function diario(int $id): array
    {
        return Checkin::query()
            ->where('patient_id', $id)
            ->whereNotNull('note')
            ->where('note', '!=', '')
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->limit(self::LIMITE_DIARIO)
            ->get(['date', 'pain', 'note'])
            ->map(fn (Checkin $c) => [
                'data' => $c->date->format('Y-m-d'),
                'dor' => $c->pain !== null ? (int) $c->pain : null,
                'nota' => (string) $c->note,
            ])
            ->values()
            ->all();
    }

    /** @return list<array{data: string, texto: string}> */
    private function historico(int $id): array
    {
        $eventos = [];
        $registros = Record::query()
            ->where('patient_id', $id)
            ->whereNotNull('signed_at')
            ->orderByDesc('signed_at')
            ->limit(self::LIMITE_HISTORICO)
            ->get(['kind', 'signed_at']);
        foreach ($registros as $r) {
            $eventos[] = [$r->signed_at?->toIso8601String() ?? '', self::TIPO_REGISTRO[$r->kind] ?? 'Registro assinado'];
        }
        $programas = Program::query()
            ->where('patient_id', $id)
            ->orderByDesc('id')
            ->limit(self::LIMITE_HISTORICO)
            ->get(['phase', 'starts_at', 'created_at']);
        foreach ($programas as $p) {
            $criado = $p->getAttribute('created_at');
            $quando = $p->starts_at ?? ($criado instanceof DateTimeInterface ? Carbon::instance($criado) : null);
            $eventos[] = [$quando?->toIso8601String() ?? '', 'Programa iniciado'.($p->phase ? ' · '.$p->phase : '')];
        }
        $pacotes = Pacote::query()
            ->where('patient_id', $id)
            ->orderByDesc('id')
            ->limit(self::LIMITE_HISTORICO)
            ->get(['title', 'created_at']);
        foreach ($pacotes as $p) {
            $eventos[] = [$p->created_at?->toIso8601String() ?? '', 'Pacote aberto · '.$p->title];
        }
        $questionarios = Questionnaire::query()
            ->where('patient_id', $id)
            ->orderByDesc('answered_at')
            ->limit(self::LIMITE_HISTORICO)
            ->get(['instrument', 'answered_at']);
        foreach ($questionarios as $q) {
            $eventos[] = [$q->answered_at->toIso8601String(), ColunasDoPainel::sigla((string) $q->instrument).' respondido'];
        }

        usort($eventos, fn (array $a, array $b) => strcmp($b[0], $a[0]));

        return array_map(
            fn (array $e) => ['data' => substr($e[0], 0, 10), 'texto' => $e[1]],
            array_slice(array_values(array_filter($eventos, fn (array $e) => $e[0] !== '')), 0, self::LIMITE_HISTORICO),
        );
    }

    /** "12.00" → "12"; "3.50" → "3.5". */
    private static function numero(string $escore): string
    {
        return is_numeric($escore) ? rtrim(rtrim(number_format((float) $escore, 2, '.', ''), '0'), '.') : $escore;
    }
}
