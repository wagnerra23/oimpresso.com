<?php

declare(strict_types=1);

namespace Modules\Fisio\Services\Questionarios;

use Illuminate\Support\Facades\DB;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Entities\Questionnaire;
use Modules\Fisio\Entities\QuestionnaireRequest;

/**
 * Questionário pedido ao paciente pelo link do portal (US-FISIO-011, protótipo
 * `PacienteQuestionario.dc.html`).
 *
 *  - A clínica pede (`fisio.editar`); só instrumento `prontoParaPaciente` — que a clínica usa e
 *    cujo texto da versão brasileira ela colou e confirmou. Sem isso, nada vai para o paciente (ADR 0437 §8).
 *  - O paciente responde no portal, uma frase por vez. A pontuação é a MESMA do registro na ficha
 *    (`PontuacaoQuestionario`), calculada aqui; o paciente nunca vê o número.
 *  - Um pedido pendente por instrumento: pedir de novo devolve o mesmo pedido.
 *
 * Todas as leituras filtram por `business_id` do paciente (o portal não tem sessão: o business
 * vem do token; na ficha, da sessão — ADR 0093).
 */
final class PedidosDeQuestionario
{
    public const ORIGEM_PORTAL = 'portal';

    public const ORIGEM_CLINICA = 'clinica';

    public function __construct(
        private readonly PontuacaoQuestionario $pontuacao,
        private readonly QuestionariosDaClinica $daClinica,
    ) {}

    /** @throws RespostaInvalidaException instrumento que não pode ir ao paciente */
    public function pedir(Patient $paciente, string $instrumento, ?int $userId): QuestionnaireRequest
    {
        if (! CatalogoQuestionarios::prontoParaPaciente($instrumento, $this->daClinica->doBusiness((int) $paciente->business_id))) {
            throw new RespostaInvalidaException('instrumento', 'Este questionário ainda não pode ir para o paciente: a clínica não confirmou o texto da versão brasileira ou não usa este questionário.');
        }

        $existente = $this->pendentes($paciente)->firstWhere('instrument', $instrumento);
        if ($existente instanceof QuestionnaireRequest) {
            return $existente;
        }

        return QuestionnaireRequest::query()->withoutGlobalScopes()->create([ // SUPERADMIN: business_id gravado explícito, do paciente.
            'business_id' => (int) $paciente->business_id,
            'patient_id' => (int) $paciente->id,
            'instrument' => $instrumento,
            'requested_by' => $userId,
            'requested_at' => now(),
        ]);
    }

    public function cancelar(Patient $paciente, int $pedidoId): bool
    {
        $pedido = $this->doPaciente($paciente, $pedidoId);
        if ($pedido === null || ! $pedido->pendente()) {
            return false;
        }
        $pedido->forceFill(['cancelled_at' => now()])->save();

        return true;
    }

    /**
     * Resposta do paciente no portal. Devolve null se o pedido não é dele, já foi respondido ou foi
     * cancelado (o controller responde 404 / 409).
     *
     * @param  array<string, mixed>  $respostas
     *
     * @throws RespostaInvalidaException
     */
    public function responder(Patient $paciente, int $pedidoId, array $respostas): ?Questionnaire
    {
        $pedido = $this->doPaciente($paciente, $pedidoId);
        if ($pedido === null || ! $pedido->pendente()) {
            return null;
        }
        // O texto pode ter saído do catálogo depois do pedido: sem texto conferido, não aceita.
        $clinica = $this->daClinica->doBusiness((int) $paciente->business_id);
        if (! CatalogoQuestionarios::prontoParaPaciente($pedido->instrument, $clinica)) {
            throw new RespostaInvalidaException('instrumento', 'Este questionário não está mais disponível pelo link.');
        }

        $resultado = $this->pontuacao->pontuar($pedido->instrument, $respostas);
        $def = (array) CatalogoQuestionarios::definicao($pedido->instrument, $clinica);
        $versao = $def['versao'] ?? null;
        // Com qual texto o paciente respondeu: quem confirmou, quando e a impressão digital do texto.
        $texto = ($clinica['textos'][$pedido->instrument] ?? null);
        $comTexto = is_array($texto) ? ['conferido_por' => $texto['conferido_por'] ?? null, 'conferido_em' => $texto['conferido_em'] ?? null, 'impressao' => $texto['impressao'] ?? QuestionariosDaClinica::impressao($texto)] : null;

        return DB::transaction(function () use ($paciente, $pedido, $resultado, $versao, $comTexto) {
            $q = Questionnaire::query()->withoutGlobalScopes()->create([ // SUPERADMIN: portal sem sessão; business do token.
                'business_id' => (int) $paciente->business_id,
                'patient_id' => (int) $paciente->id,
                'instrument' => $pedido->instrument,
                'instrument_version' => $versao,
                'origin' => self::ORIGEM_PORTAL,
                'answers' => [
                    'definicao' => CatalogoQuestionarios::VERSAO,
                    'versao_instrumento' => $versao,
                    'respostas' => $resultado['respostas'],
                    'detalhe' => $resultado['detalhe'],
                    'origem' => self::ORIGEM_PORTAL,
                    'pedido_id' => (int) $pedido->id,
                    'texto' => $comTexto,
                ],
                'score' => $resultado['escore'],
                'answered_at' => now(),
            ]);
            $pedido->forceFill(['questionnaire_id' => $q->id])->save();

            return $q;
        });
    }

    /**
     * Pedidos pendentes para o portal: o instrumento com o texto conferido, sem pontuação, sem
     * faixa de escore e sem direção (o paciente não vê nem interpreta o número).
     *
     * @return list<array<string, mixed>>
     */
    public function paraOPortal(Patient $paciente): array
    {
        $out = [];
        $clinica = $this->daClinica->doBusiness((int) $paciente->business_id);
        foreach ($this->pendentes($paciente) as $pedido) {
            if (! CatalogoQuestionarios::prontoParaPaciente($pedido->instrument, $clinica)) {
                continue;
            }
            $def = (array) CatalogoQuestionarios::definicao($pedido->instrument, $clinica);
            $out[] = [
                'pedido_id' => (int) $pedido->id,
                'codigo' => $pedido->instrument,
                'nome' => $def['nome'],
                'tipo' => $def['tipo'],
                'instrucao' => $def['instrucao'] ?? null,
                'itens' => array_map(fn (array $it) => ['numero' => (int) $it['numero'], 'texto' => (string) $it['texto']], $def['itens']),
                'faixa_item' => $def['faixa_item'],
                'inteiro' => (bool) ($def['inteiro'] ?? $def['tipo'] !== 'escala'),
                'max_atividades' => $def['max_atividades'] ?? null,
                'opcoes' => $def['opcoes'] ?? null,
                'ancoras' => $def['ancoras'] ?? null,
                'referencia' => collect($def['referencias'])->firstWhere('tipo', 'brasileira')['citacao'] ?? null,
            ];
        }

        return $out;
    }

    /**
     * Pedidos pendentes para a ficha (o profissional vê o que está esperando e pode cancelar).
     *
     * @return list<array{id:int, instrumento:string, pedido_em:string|null}>
     */
    public function daFicha(Patient $paciente): array
    {
        return $this->pendentes($paciente)
            ->map(fn (QuestionnaireRequest $p) => [
                'id' => (int) $p->id,
                'instrumento' => $p->instrument,
                'pedido_em' => $p->requested_at?->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    /** @return \Illuminate\Support\Collection<int, QuestionnaireRequest> */
    private function pendentes(Patient $paciente): \Illuminate\Support\Collection
    {
        return QuestionnaireRequest::query()->withoutGlobalScopes() // SUPERADMIN: filtro explícito por business_id do paciente.
            ->where('business_id', (int) $paciente->business_id)
            ->where('patient_id', (int) $paciente->id)
            ->whereNull('questionnaire_id')
            ->whereNull('cancelled_at')
            ->orderBy('requested_at')
            ->orderBy('id')
            ->get();
    }

    private function doPaciente(Patient $paciente, int $pedidoId): ?QuestionnaireRequest
    {
        return QuestionnaireRequest::query()->withoutGlobalScopes() // SUPERADMIN: filtro explícito por business_id do paciente.
            ->where('business_id', (int) $paciente->business_id)
            ->where('patient_id', (int) $paciente->id)
            ->whereKey($pedidoId)
            ->first();
    }
}
