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
    public function __construct(private readonly RecursosDaGrafica $recursos, private readonly FotosDeCampo $fotos, private readonly ExtrasNoLocal $extras) {}

    /** @return array<string, mixed>|null */
    public function montar(int $businessId, int $id, bool $veValor): ?array
    {
        $ligado = $this->recursos->daEmpresa($businessId);
        if (! $ligado['equipe_de_rua'] && ! $ligado['extras_no_local']) {
            return null;
        }
        $i = DB::table('cv_instalacoes')->where('business_id', $businessId)->where('id', $id)->first(['os_id', 'chegada_em', 'saida_em', 'minutos_no_local', 'exige_json', 'ida']);
        $iso = fn ($v) => $v === null ? null : Carbon::parse($v)->toIso8601String();
        $rua = $ligado['equipe_de_rua'] && $i->os_id !== null;
        $ocorrencias = ! $rua ? collect() : DB::table('comvis_ocorrencias')->where('business_id', $businessId)->where('instalacao_id', $id)->orderBy('id')->get();
        $fotos = collect($this->fotos->listar($businessId, 'ocorrencia', $ocorrencias->pluck('id')->map(fn ($x) => (int) $x)->all()))->groupBy('dono_id');

        return [
            'equipe_de_rua' => $rua,
            'extras_no_local' => $ligado['extras_no_local'] && $i->os_id !== null,
            'ida' => $i->ida, 'chegada_em' => $iso($i->chegada_em), 'saida_em' => $iso($i->saida_em), 'minutos_no_local' => (int) $i->minutos_no_local,
            'pede_risco' => in_array('risco', json_decode((string) $i->exige_json, true) ?: [], true),
            'ocorrencias' => $ocorrencias->map(fn ($o) => ['id' => (int) $o->id, 'tipo' => $o->tipo, 'descricao' => $o->descricao, 'responsavel' => $o->responsavel, 'acerto' => $o->acerto,
                'custo' => $veValor ? (float) $o->custo : null, 'resolvida' => $o->resolvida_em !== null, 'quando' => $iso($o->created_at), 'dados' => json_decode((string) $o->dados_json, true) ?: null,
                'fotos' => ($fotos[(int) $o->id] ?? collect())->values()->all()])->all(),
            'extras' => $ligado['extras_no_local'] && $i->os_id !== null ? $this->extras->daOs($businessId, (int) $i->os_id, $veValor) : [],
        ];
    }
}
