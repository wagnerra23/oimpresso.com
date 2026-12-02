<?php

namespace Modules\Juridico\Services;

use Illuminate\Database\Eloquent\Model;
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
 * Módulo dono ausente na instalação → a parte vem `disponivel: false`, e a tela avisa em vez de quebrar.
 */
class DossieDoCaso
{
    /** Models do Direitos, lidos sem acoplar a instalação a ele (o módulo pode não estar presente). */
    private const PEDIDO = 'Modules\\Direitos\\Entities\\Pedido';

    private const DOCUMENTO = 'Modules\\Direitos\\Entities\\Documento';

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
        if (! $caso->autorizacao->libera('documentos') || ! class_exists(self::DOCUMENTO)) {
            return null;
        }
        $doc = $this->consulta(self::DOCUMENTO)->where('plano_id', $caso->plano_id)->whereKey($documentoId)->first();

        return $doc !== null ? (string) $doc->getAttribute('texto') : null;
    }

    /** @return array<string, mixed> */
    private function pedidos(Caso $caso): array
    {
        if (! class_exists(self::PEDIDO)) {
            return ['disponivel' => false, 'itens' => []];
        }
        $tipos = (array) config('direitos.tipos_pedido', []);
        $situacoes = (array) config('direitos.situacoes', []);

        return ['disponivel' => true, 'itens' => $this->consulta(self::PEDIDO)->where('plano_id', $caso->plano_id)->orderByDesc('id')->get()
            ->map(fn (Model $p) => [
                'id' => (int) $p->getKey(),
                'tipo' => (string) ($tipos[$p->getAttribute('tipo')]['rotulo'] ?? $p->getAttribute('tipo')),
                'orgao' => $p->getAttribute('orgao'),
                'situacao' => (string) ($situacoes[$p->getAttribute('situacao')]['rotulo'] ?? $p->getAttribute('situacao')),
                'resultado' => $p->getAttribute('resultado'),
                'protocolo' => $p->getAttribute('protocolo'),
                'protocolado_em' => $this->data($p->getAttribute('protocolado_em')),
                'decidido_em' => $this->data($p->getAttribute('decidido_em')),
            ])->values()->all()];
    }

    /** @return array<string, mixed> */
    private function documentos(Caso $caso): array
    {
        if (! class_exists(self::DOCUMENTO)) {
            return ['disponivel' => false, 'itens' => []];
        }

        return ['disponivel' => true, 'itens' => $this->consulta(self::DOCUMENTO)->where('plano_id', $caso->plano_id)->orderByDesc('id')->get()
            ->map(fn (Model $d) => [
                'id' => (int) $d->getKey(),
                'modelo' => (string) $d->getAttribute('modelo'),
                'criado_em' => $this->data($d->getAttribute('created_at')),
            ])->values()->all()];
    }

    /** @return array<string, mixed> */
    private function laudos(Caso $caso): array
    {
        if (! class_exists(Laudo::class)) {
            return ['disponivel' => false, 'itens' => []];
        }
        $perguntas = (array) config('servicosocial.conclusao_perguntas', []);

        return ['disponivel' => true, 'itens' => Laudo::query()->where('plano_id', $caso->plano_id)->whereNotNull('concluido_em')
            ->orderByDesc('concluido_em')->get()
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

    /** @return array<string, mixed> */
    private function cnis(Caso $caso): array
    {
        $ultima = Cnis::query()->where('caso_id', $caso->id)->orderByDesc('id')->first();

        return ['disponivel' => true, 'itens' => $ultima !== null ? [[
            'id' => $ultima->id,
            'lido_em' => $ultima->created_at?->toDateString(),
            'resumo' => $ultima->resumo,
            'vinculos' => $ultima->vinculos,
            'tem_pdf' => $ultima->arquivo !== null,
        ]] : []];
    }

    /** Consulta pelo Model do módulo dono, sem acoplar a instalação a ele. @return \Illuminate\Database\Eloquent\Builder<Model> */
    private function consulta(string $classe): \Illuminate\Database\Eloquent\Builder
    {
        /** @var Model $modelo */
        $modelo = new $classe();

        return $modelo->newQuery();
    }

    private function data(mixed $valor): ?string
    {
        if ($valor instanceof \DateTimeInterface) {
            return $valor->format('Y-m-d');
        }

        return is_string($valor) && $valor !== '' ? substr($valor, 0, 10) : null;
    }
}
