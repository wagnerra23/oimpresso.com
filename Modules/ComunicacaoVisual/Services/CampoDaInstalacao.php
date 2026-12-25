<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * O bloco "no local" da tela da instalação (US-COMVIS-064 e 065). Só lê, e só traz o que a empresa ligou.
 * Valor do serviço a mais só para quem vê orçamento. Tier 0 (ADR 0093): tudo filtra o `$businessId`.
 */
final class CampoDaInstalacao
{
    public function __construct(private readonly RecursosDaGrafica $recursos, private readonly FotosDeCampo $fotos, private readonly ExtrasNoLocal $extras, private readonly PendenciasDaOs $pendencias) {}

    /**
     * O que será instalado, para quem está no local: peças, medidas, material e arte, sem preço nenhum. Não depende de
     * função ligada (US-COMVIS-007 · UC-CVCEL-13).
     *
     * @return array{observacoes: string|null, itens: list<array{descricao: string, material: string|null, largura_m: float, altura_m: float, quantidade: int, observacoes: string|null}>, arquivos: list<array{id: int, nome: string, url: string}>}
     */
    public function servico(int $businessId, int $id): array
    {
        $i = DB::table('cv_instalacoes')->where('business_id', $businessId)->where('id', $id)->first(['os_id', 'observacoes']);
        if ($i === null || $i->os_id === null) {
            return ['observacoes' => $i?->observacoes, 'itens' => [], 'arquivos' => []];
        }

        return ['observacoes' => $i->observacoes,
            'itens' => DB::table('comvis_os_itens as x')->leftJoin('comvis_materiais as m', fn ($j) => $j->on('m.id', '=', 'x.material_id')->on('m.business_id', '=', 'x.business_id'))
                ->where('x.business_id', $businessId)->where('x.os_id', $i->os_id)->orderBy('x.ordem')->orderBy('x.id')->get(['x.descricao', 'x.largura_m', 'x.altura_m', 'x.quantidade', 'x.observacoes', 'm.nome'])
                ->map(fn ($x) => ['descricao' => (string) $x->descricao, 'material' => $x->nome, 'largura_m' => (float) $x->largura_m, 'altura_m' => (float) $x->altura_m, 'quantidade' => (int) $x->quantidade, 'observacoes' => $x->observacoes])->all(),
            'arquivos' => app(FichaDaOs::class)->arquivos($businessId, (int) $i->os_id)];
    }

    /** @return array<string, mixed>|null */
    public function montar(int $businessId, int $id, bool $veValor, bool $podeAcertar = false): ?array
    {
        $ligado = $this->recursos->daEmpresa($businessId);
        if (! $ligado['equipe_de_rua'] && ! $ligado['extras_no_local'] && ! $ligado['pendencias']) {
            return null;
        }
        $i = DB::table('cv_instalacoes')->where('business_id', $businessId)->where('id', $id)->first(['os_id', 'chegada_em', 'saida_em', 'minutos_no_local', 'exige_json', 'ida']);
        // Segurança e carga travam a chegada: quem está no local precisa ver e conferir daqui (UC-CVRUA-25).
        $conferir = $i->os_id === null ? [] : $this->pendencias->daEquipe($businessId, (int) $i->os_id);
        if (! $ligado['equipe_de_rua'] && ! $ligado['extras_no_local'] && $conferir === []) {
            return null;
        }
        $iso = fn ($v) => $v === null ? null : Carbon::parse($v)->toIso8601String();
        $rua = $ligado['equipe_de_rua'] && $i->os_id !== null;
        $ocorrencias = ! $rua ? collect() : DB::table('comvis_ocorrencias')->where('business_id', $businessId)->where('instalacao_id', $id)->orderBy('id')->get();
        $fotos = collect($this->fotos->listar($businessId, 'ocorrencia', $ocorrencias->pluck('id')->map(fn ($x) => (int) $x)->all()))->groupBy('dono_id');

        return [
            'equipe_de_rua' => $rua,
            'extras_no_local' => $ligado['extras_no_local'] && $i->os_id !== null,
            'ida' => $i->ida, 'chegada_em' => $iso($i->chegada_em), 'saida_em' => $iso($i->saida_em), 'minutos_no_local' => (int) $i->minutos_no_local,
            'pede_risco' => in_array('risco', json_decode((string) $i->exige_json, true) ?: [], true),
            'risco_hoje' => $ocorrencias->contains(fn ($o) => $o->tipo === 'risco' && Carbon::parse($o->created_at)->gte(Carbon::today())),
            'pendencias' => $conferir, 'pode_acertar' => $podeAcertar && $rua,
            'ocorrencias' => $ocorrencias->map(fn ($o) => ['id' => (int) $o->id, 'tipo' => $o->tipo, 'descricao' => $o->descricao, 'responsavel' => $o->responsavel, 'acerto' => $o->acerto,
                'custo' => $veValor ? (float) $o->custo : null, 'resolvida' => $o->resolvida_em !== null, 'quando' => $iso($o->created_at), 'dados' => json_decode((string) $o->dados_json, true) ?: null,
                'fotos' => ($fotos[(int) $o->id] ?? collect())->values()->all()])->all(),
            'extras' => $ligado['extras_no_local'] && $i->os_id !== null ? $this->extras->daOs($businessId, (int) $i->os_id, $veValor) : [],
        ];
    }
}
