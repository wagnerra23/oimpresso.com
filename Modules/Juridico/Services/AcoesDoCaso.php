<?php

namespace Modules\Juridico\Services;

use Illuminate\Http\Request;
use Modules\Juridico\Entities\Assinatura;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\Cnis;
use Modules\Juridico\Entities\Documento;
use Modules\Juridico\Entities\Prazo;

/**
 * O que a tela mostra das ações do J1 — CNIS com o simulador LC 142, procuração e contrato, prazos — para o caso
 * da associação (CasosController) e para o do escritório (EscritorioController). Uma montagem só (US-JURIDICO-014).
 */
class AcoesDoCaso
{
    public function __construct(
        private readonly SimulacaoDoCaso $simulador,
        private readonly PecasDoCaso $pecas,
    ) {}

    /**
     * Props das três seções. `$liberaCnis` é a autorização do associado; no caso do escritório é sempre true.
     *
     * @return array<string, mixed>
     */
    public function props(Request $request, Caso $caso, bool $liberaCnis): array
    {
        // US-JURIDICO-010: as peças chegam pré-preenchidas com o que o advogado já pode ver; ele revisa antes de gerar.
        $sugestoes = $this->pecas->sugestoes($caso);

        return [
            'simulacao' => $this->simulacao($request, $caso, $liberaCnis),
            'destinos' => $this->opcoes('juridico.destinos_exportacao'),
            'modelos' => collect(ModelosJuridicos::para($caso))->map(fn ($campos, $k) => [
                'valor' => $k,
                'rotulo' => (string) config("juridico.modelos.{$k}.rotulo", $k),
                'campos' => collect($campos)->map(fn ($r, $c) => ['campo' => $c, 'rotulo' => $r])->values()->all(),
                'peca' => in_array($k, ModelosJuridicos::PECAS, true),
                'sugestao' => (object) array_filter($sugestoes[$k] ?? [], static fn ($v) => trim((string) $v) !== ''),
            ])->values()->all(),
            'poderes_padrao' => ModelosJuridicos::poderesPadrao($caso),
            'documentos' => $this->documentos($caso),
            'tipos_prazo' => collect((array) config('juridico.tipos_prazo'))->map(fn ($t, $k) => ['valor' => $k, 'rotulo' => $t['rotulo'], 'contagem' => $t['contagem']])->values()->all(),
            'prazos' => $this->prazos($caso),
            // US-JURIDICO-007: o prazo do caso da associação pode virar aviso ao associado que pediu no app.
            'avisos_associado' => $caso->origem === Caso::ORIGEM_ASSOCIACAO ? $this->opcoes('juridico.avisos_associado') : [],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function documentos(Caso $caso): array
    {
        return Documento::query()->with('assinaturas')->where('business_id', $caso->business_id)->where('caso_id', $caso->id)->orderByDesc('id')->get()
            ->map(fn (Documento $d) => [
                'id' => $d->id,
                'modelo' => (string) config("juridico.modelos.{$d->modelo}.rotulo", $d->modelo),
                'criado_em' => $d->created_at?->toDateString(),
                'hash' => $d->texto_hash,
                'assinantes' => collect($d->assinantes())->map(function (string $papel) use ($d) {
                    /** @var Assinatura|null $a */
                    $a = $d->assinaturas->firstWhere('papel', $papel);

                    return [
                        'papel' => $papel,
                        'assinado' => $a !== null,
                        'titular' => $a?->certificado_titular,
                        'em' => $a?->created_at?->toDateString(),
                        'cadeia_verificada' => $a?->cadeia_verificada,
                    ];
                })->values()->all(),
            ])->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function prazos(Caso $caso): array
    {
        return Prazo::query()->where('business_id', $caso->business_id)->where('caso_id', $caso->id)->orderByRaw('cumprido_em is not null')->orderBy('vence_em')->get()
            ->map(fn (Prazo $p) => [
                'id' => $p->id,
                'tipo' => $p->tipo,
                'descricao' => $p->descricao,
                'inicio' => $p->inicio->toDateString(),
                'dias' => $p->dias,
                'contagem' => $p->contagem,
                'vence_em' => $p->vence_em->toDateString(),
                'aviso_associado' => $p->aviso_associado,
                'levar' => $p->levar,
                'cumprido_em' => $p->cumprido_em?->toDateString(),
            ])->values()->all();
    }

    /** @return array<string, mixed>|null */
    private function simulacao(Request $request, Caso $caso, bool $liberaCnis): ?array
    {
        if (! $request->filled('sexo') || ! $liberaCnis) {
            return null;
        }
        $leitura = Cnis::query()->where('business_id', $caso->business_id)->where('caso_id', $caso->id)->orderByDesc('id')->first();
        if ($leitura === null) {
            return ['erro' => 'Leia o CNIS antes de simular.'];
        }
        $sexo = (string) $request->query('sexo');
        $idade = $request->filled('idade') && ctype_digit((string) $request->query('idade')) ? (int) $request->query('idade') : null;
        $seqs = array_values(array_map('intval', array_filter((array) $request->query('deficiencia', []), 'is_numeric')));
        try {
            return $this->simulador->simular((array) $leitura->vinculos, $seqs, $sexo, $idade, (string) ($leitura->resumo['referencia'] ?? now()->toDateString()))
                + ['sexo' => strtoupper($sexo), 'deficiencia' => $seqs];
        } catch (\InvalidArgumentException $e) {
            return ['erro' => $e->getMessage()];
        }
    }

    /** @return list<array{valor: string, rotulo: string}> */
    private function opcoes(string $chave): array
    {
        return collect((array) config($chave))->map(fn ($r, $k) => ['valor' => (string) $k, 'rotulo' => (string) $r])->values()->all();
    }
}
