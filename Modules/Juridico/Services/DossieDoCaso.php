<?php

namespace Modules\Juridico\Services;

use Modules\Direitos\Entities\Documento as DocumentoDireitos;
use Modules\Direitos\Entities\Pedido;
use Modules\Direitos\Services\ModelosDeDocumento;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\Cnis;
use Modules\ServicoSocial\Entities\Laudo;

/**
 * O que o advogado vê do dossiê do associado (US-JURIDICO-001/002), parte por parte, só o que a autorização
 * liberou. Nada é copiado: cada parte é lida, na hora, pelo Model do módulo dono (ADR 0461 D5) —
 *
 *  - dossie e documentos → Direitos (pedidos acompanhados e documentos gerados no plano);
 *  - laudo_conjunto      → ServicoSocial (laudos concluídos do plano, com a conclusão conjunta);
 *  - cnis                → este módulo (a última leitura do extrato).
 *
 * Os três donos são dependências declaradas do módulo (SCOPE). Parte desconhecida vem `disponivel: false`.
 */
class DossieDoCaso
{
    /** @return array<string, array<string, mixed>> parte => conteúdo, só as liberadas */
    public function partes(Caso $caso): array
    {
        $autorizacao = $caso->autorizacao;
        $partes = [];
        foreach ((array) $autorizacao->escopo as $parte) {
            $partes[$parte] = match ($parte) {
                'dossie' => $this->pedidos($caso),
                'documentos' => $this->documentos($caso),
                'laudo_conjunto' => $this->laudos($caso),
                'cnis' => $this->cnis($caso),
                default => ['disponivel' => false, 'itens' => []],
            };
            $partes[$parte]['rotulo'] = (string) config("juridico.escopos.{$parte}", $parte);
        }

        return $partes;
    }

    /** Texto de um documento do Direitos do mesmo plano, se a parte `documentos` foi liberada. */
    public function textoDoDocumento(Caso $caso, int $documentoId): ?string
    {
        if (! $caso->autorizacao->libera('documentos')) {
            return null;
        }
        $doc = DocumentoDireitos::query()->where('business_id', $caso->business_id)->where('plano_id', $caso->plano_id)->whereKey($documentoId)->first();

        return $doc?->texto;
    }

    /** @return array<string, mixed> */
    private function pedidos(Caso $caso): array
    {

        return ['disponivel' => true, 'itens' => Pedido::query()->where('business_id', $caso->business_id)->where('plano_id', $caso->plano_id)
            ->orderByDesc('id')->get()
            ->map(fn (Pedido $p) => [
                'id' => $p->id,
                'tipo' => Pedido::rotuloDoTipo($p->tipo),
                'orgao' => $p->orgao,
                'situacao' => Pedido::rotuloDaSituacao($p->situacao),
                'resultado' => $p->resultado,
                'protocolo' => $p->protocolo,
                'protocolado_em' => $p->protocolado_em?->toDateString(),
                'pericia_em' => $p->pericia_em?->toDateString(),
                'decidido_em' => $p->decidido_em?->toDateString(),
                'prazo_recurso_ate' => $p->prazo_recurso_ate?->toDateString(),
            ])->values()->all()];
    }

    /** @return array<string, mixed> */
    private function documentos(Caso $caso): array
    {

        return ['disponivel' => true, 'itens' => DocumentoDireitos::query()->where('business_id', $caso->business_id)->where('plano_id', $caso->plano_id)
            ->orderByDesc('id')->get()
            ->map(fn (DocumentoDireitos $d) => [
                'id' => $d->id,
                'modelo' => (string) (ModelosDeDocumento::modelo($d->modelo)['titulo'] ?? $d->modelo),
                'criado_em' => $d->created_at?->toDateString(),
            ])->values()->all()];
    }

    /** @return array<string, mixed> */
    private function laudos(Caso $caso): array
    {
        $perguntas = (array) config('servicosocial.conclusao_perguntas', []);

        return ['disponivel' => true, 'itens' => Laudo::query()->where('business_id', $caso->business_id)->where('plano_id', $caso->plano_id)
            ->whereNotNull('concluido_em')->orderByDesc('concluido_em')->get()
            ->map(fn (Laudo $l) => [
                'id' => $l->id,
                'concluido_em' => $l->concluido_em?->toDateString(),
                'conclusao' => (string) $l->conclusao_texto,
                'respostas' => collect($perguntas)->map(fn ($texto, $k) => [
                    'pergunta' => (string) $texto,
                    'resposta' => $l->conclusao_respostas[$k] ?? null,
                ])->values()->all(),
            ])->values()->all()];
    }

    /**
     * Última leitura do CNIS do caso. Pública porque o caso do escritório (US-JURIDICO-014) mostra o CNIS sem
     * passar pelo escopo da autorização do associado.
     *
     * @return array<string, mixed>
     */
    public function cnis(Caso $caso): array
    {
        $ultima = Cnis::query()->where('business_id', $caso->business_id)->where('caso_id', $caso->id)->orderByDesc('id')->first();

        return ['disponivel' => true, 'itens' => $ultima !== null ? [[
            'id' => $ultima->id,
            'lido_em' => $ultima->created_at?->toDateString(),
            'resumo' => $ultima->resumo,
            'vinculos' => $ultima->vinculos,
            'tem_pdf' => $ultima->arquivo !== null,
        ]] : []];
    }
}
