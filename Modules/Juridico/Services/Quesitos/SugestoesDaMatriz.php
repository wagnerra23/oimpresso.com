<?php

declare(strict_types=1);

namespace Modules\Juridico\Services\Quesitos;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\Prova;
use Modules\Juridico\Entities\ProvaQuesito;
use Modules\Juridico\Services\PainelDoCaso;
use Modules\Juridico\Services\RegistroDeAcesso;
use Throwable;

/**
 * Sugestão da IA na matriz prova × quesito (US-JURIDICO-017 · ADR 0468 D5 — zona Amarela).
 *
 * Regras duras:
 *  1. Liga e desliga por `juridico.ia_sugestao_matriz`; ligar é decisão [W] (dado de saúde do cliente vai a provedor de
 *     IA), tomada em 2026-12-03. Desligada, nada é chamado.
 *  2. Por padrão a IA vê só metadados que o advogado digitou (título, tipo, data). O texto lido da prova (OCR, dado de
 *     saúde) só vai com `juridico.ia_sugestao_envia_texto` = true, e só de prova que o advogado já conferiu.
 *  3. A saída é dado não confiável: só vira sugestão se a prova é do caso, o quesito é do benefício e a força existe.
 *  4. A sugestão é RASCUNHO (`pendente`). Aceitar grava a ligação em jr_prova_quesito (só inclusão) com quem aceitou e
 *     quando; descartar só registra a decisão. Nada pendente entra na matriz, na completude ou no dossiê.
 *  5. IA fora do ar não afeta o caso: devolve `indisponivel` e segue.
 *  6. Só chama provedor da lista `juridico.ocr.provedores_sem_treino` (contrato de não treinar com o conteúdo), a
 *     mesma trava da leitura por OCR ({@see \Modules\Juridico\Services\Provas\LeituraDaProva::provedorPermitido}).
 *     Vale para a chamada inteira, não só para o texto lido: o título que o advogado digita também pode trazer dado
 *     de saúde. Fora da lista, devolve `indisponivel` sem enviar nada.
 */
class SugestoesDaMatriz
{
    private const LIMITE_TEXTO = 1500;

    public function __construct(
        private readonly PainelDoCaso $painel,
        private readonly RegistroDeAcesso $registro,
    ) {}

    public function ligada(): bool
    {
        return (bool) config('juridico.ia_sugestao_matriz', false);
    }

    /** O provedor que vai responder está na lista dos que não treinam com o conteúdo? */
    public function provedorPermitido(): bool
    {
        $provedor = (string) config('ai.default');

        return in_array($provedor, (array) config('juridico.ocr.provedores_sem_treino', []), true);
    }

    /** @return array{indisponivel: bool, criadas: int} */
    public function gerar(Caso $caso, Authenticatable $user): array
    {
        abort_unless($this->ligada(), 404);

        $quesitos = $this->painel->quesitosDoBeneficio($caso->beneficio_alvo);
        $provas = Prova::query()->where('caso_id', $caso->id)->get();
        if ($quesitos->isEmpty() || $provas->isEmpty()) {
            return ['indisponivel' => false, 'criadas' => 0];
        }
        if (! $this->provedorPermitido()) {
            Log::warning('juridico.sugestao_matriz.provedor_nao_permitido', ['business_id' => $caso->business_id, 'caso_id' => $caso->id]);

            return ['indisponivel' => true, 'criadas' => 0];
        }
        $comTexto = (bool) config('juridico.ia_sugestao_envia_texto', false);
        $entradaProvas = $this->entradaDasProvas($provas);
        $entradaQuesitos = $quesitos->map(fn ($q) => ['id' => (int) $q->id, 'codigo' => $q->codigo, 'texto' => $q->texto])->values()->all();

        try {
            $agent = new SugestaoMatrizAgent($entradaProvas, $entradaQuesitos);
            $resposta = $agent->prompt($agent->montarPrompt());
            $itens = $resposta['sugestoes'] ?? [];
        } catch (Throwable $e) {
            Log::warning('juridico.sugestao_matriz.indisponivel', ['business_id' => $caso->business_id, 'caso_id' => $caso->id, 'erro' => get_class($e)]);

            return ['indisponivel' => true, 'criadas' => 0];
        }

        $provaIds = $provas->pluck('id')->map(fn ($i) => (int) $i)->all();
        $quesitoIds = $quesitos->pluck('id')->map(fn ($i) => (int) $i)->all();
        $jaPendentes = SugestaoDaMatriz::query()->where('caso_id', $caso->id)->where('status', 'pendente')->get()
            ->map(fn (SugestaoDaMatriz $s) => $s->prova_id.'|'.$s->quesito_id)->all();

        $criadas = 0;
        foreach (is_array($itens) ? $itens : [] as $item) {
            $item = (array) $item;
            $prova = (int) ($item['prova_id'] ?? 0);
            $quesito = (int) ($item['quesito_id'] ?? 0);
            $forca = (string) ($item['forca'] ?? '');
            $motivo = trim((string) ($item['motivo'] ?? ''));
            $par = $prova.'|'.$quesito;
            if (! in_array($prova, $provaIds, true) || ! in_array($quesito, $quesitoIds, true)
                || ! in_array($forca, SugestaoDaMatriz::FORCAS, true) || $motivo === '' || in_array($par, $jaPendentes, true)) {
                continue;
            }
            SugestaoDaMatriz::query()->create([
                'business_id' => $caso->business_id,
                'caso_id' => $caso->id,
                'prova_id' => $prova,
                'quesito_id' => $quesito,
                'forca' => $forca,
                'motivo' => mb_substr($motivo, 0, 500),
                'gerada_por' => (int) $user->getAuthIdentifier(),
            ]);
            $jaPendentes[] = $par;
            $criadas++;
        }
        $this->registro->doCaso($caso, $user, 'matriz_sugestoes_geradas', ['criadas' => $criadas, 'com_texto' => $comTexto]);

        return ['indisponivel' => false, 'criadas' => $criadas];
    }

    /**
     * O que a IA vê de cada prova. Por padrão só metadados digitados pelo advogado; o texto lido (dado de saúde) só com
     * `juridico.ia_sugestao_envia_texto` ligada E prova já conferida pelo advogado, cortado em LIMITE_TEXTO.
     *
     * @param  \Illuminate\Support\Collection<int, Prova>  $provas
     * @return list<array{id: int, titulo: string, tipo: string, data: string|null, texto?: string}>
     */
    public function entradaDasProvas(\Illuminate\Support\Collection $provas): array
    {
        $comTexto = (bool) config('juridico.ia_sugestao_envia_texto', false);

        return $provas->map(function (Prova $p) use ($comTexto) {
            $item = [
                'id' => (int) $p->id,
                'titulo' => $p->titulo,
                'tipo' => (string) (config('juridico.tipos_prova')[$p->tipo] ?? $p->tipo),
                'data' => $p->data_documento?->toDateString(),
            ];
            if ($comTexto && $p->leitura === 'conferida' && $p->texto_lido !== null) {
                $item['texto'] = mb_substr((string) $p->texto_lido, 0, self::LIMITE_TEXTO);
            }

            return $item;
        })->values()->all();
    }

    /**
     * Rascunhos pendentes do caso, para a matriz mostrar marcados como sugestão.
     *
     * @return list<array{id: int, prova_id: int, quesito_id: int, forca: string, motivo: string|null}>
     */
    public function pendentes(Caso $caso): array
    {
        return SugestaoDaMatriz::query()->where('caso_id', $caso->id)->where('status', 'pendente')->orderBy('id')->get()
            ->map(fn (SugestaoDaMatriz $s) => [
                'id' => (int) $s->id,
                'prova_id' => $s->prova_id,
                'quesito_id' => $s->quesito_id,
                'forca' => $s->forca,
                'motivo' => $s->motivo,
            ])->values()->all();
    }

    public function aceitar(Caso $caso, SugestaoDaMatriz $s, Authenticatable $user): ProvaQuesito
    {
        $this->exigirPendente($caso, $s);

        return DB::transaction(function () use ($caso, $s, $user) {
            $quem = (int) $user->getAuthIdentifier();
            $ligacao = ProvaQuesito::query()->create([
                'business_id' => $caso->business_id,
                'prova_id' => $s->prova_id,
                'quesito_id' => $s->quesito_id,
                'forca' => $s->forca,
                'registrado_por' => $quem,
            ]);
            $s->forceFill(['status' => 'aceita', 'ligacao_id' => $ligacao->id, 'decidido_por' => $quem, 'decidido_em' => now()])->save();
            $this->registro->doCaso($caso, $user, 'matriz_sugestao_aceita', ['sugestao_id' => $s->id, 'ligacao_id' => $ligacao->id]);

            return $ligacao;
        });
    }

    public function descartar(Caso $caso, SugestaoDaMatriz $s, Authenticatable $user): void
    {
        $this->exigirPendente($caso, $s);
        $s->forceFill(['status' => 'descartada', 'decidido_por' => (int) $user->getAuthIdentifier(), 'decidido_em' => now()])->save();
        $this->registro->doCaso($caso, $user, 'matriz_sugestao_descartada', ['sugestao_id' => $s->id]);
    }

    private function exigirPendente(Caso $caso, SugestaoDaMatriz $s): void
    {
        abort_unless($s->caso_id === (int) $caso->id, 404);
        if ($s->status !== 'pendente') {
            throw ValidationException::withMessages(['sugestao' => 'Esta sugestão já foi decidida.']);
        }
    }
}
