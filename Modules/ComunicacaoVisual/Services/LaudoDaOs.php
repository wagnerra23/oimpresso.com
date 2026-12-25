<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\Os;

/**
 * Laudo de qualidade da OS (US-COMVIS-048): o que foi conferido, o medido e se passou. Aprovado só com tudo certo.
 * Não se edita: conferiu de novo, laudo novo. Tier 0 (ADR 0093): filtra o `$businessId`.
 */
final class LaudoDaOs
{
    /** O que costuma ser conferido; a tela já abre com esta lista e a pessoa muda. */
    public const SUGERIDAS = ['Medida', 'Cor contra a prova', 'Acabamento', 'Quantidade'];

    /** @param array<string, mixed> $d @return array{id: int, aprovado: bool} */
    public function registrar(int $businessId, int $osId, array $d, ?int $userId): array
    {
        $os = DB::table('comvis_os')->where('business_id', $businessId)->where('id', $osId)->whereNull('deleted_at')->first(['status_etapa']) ?? throw (new ModelNotFoundException)->setModel(Os::class, [$osId]);
        if (in_array($os->status_etapa, ['arte', 'cancelada'], true)) {
            throw new \DomainException('Não há peça pronta para conferir nesta OS.');
        }
        $v = array_values(array_map(fn (array $i) => ['o_que' => trim((string) $i['o_que']), 'medido' => trim((string) ($i['medido'] ?? '')) ?: null, 'ok' => (bool) $i['ok']], $d['verificacoes']));
        $aprovado = ! in_array(false, array_column($v, 'ok'), true);
        $id = (int) DB::table('comvis_laudos')->insertGetId(['business_id' => $businessId, 'os_id' => $osId, 'verificacoes_json' => json_encode($v, JSON_UNESCAPED_UNICODE), 'aprovado' => $aprovado,
            'responsavel' => $d['responsavel'], 'observacoes' => $d['observacoes'] ?? null, 'user_id' => $userId, 'created_at' => now(), 'updated_at' => now()]);

        return ['id' => $id, 'aprovado' => $aprovado];
    }

    /** @return list<array{id: int, aprovado: bool, responsavel: string, quando: string}> */
    public function daOs(int $businessId, int $osId): array
    {
        return DB::table('comvis_laudos')->where('business_id', $businessId)->where('os_id', $osId)->orderByDesc('id')->get()
            ->map(fn ($l) => ['id' => (int) $l->id, 'aprovado' => (bool) $l->aprovado, 'responsavel' => (string) $l->responsavel, 'quando' => Carbon::parse($l->created_at)->toIso8601String()])->values()->all();
    }

    /** @return array<string, mixed>|null */
    public function paraPdf(int $businessId, int $id): ?array
    {
        $l = DB::table('comvis_laudos as l')->join('comvis_os as o', fn ($j) => $j->on('o.id', '=', 'l.os_id')->on('o.business_id', '=', 'l.business_id'))
            ->leftJoin('comvis_orcamentos as q', fn ($j) => $j->on('q.id', '=', 'o.orcamento_id')->on('q.business_id', '=', 'o.business_id'))
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'q.contato_id')->on('c.business_id', '=', 'q.business_id'))
            ->where('l.business_id', $businessId)->where('l.id', $id)->first(['l.*', 'o.numero', 'q.entregar_a', 'q.pedido_cliente', 'c.name as cliente']);
        if ($l === null) {
            return null;
        }

        return ['empresa' => (string) DB::table('business')->where('id', $businessId)->value('name'), 'numero' => (string) $l->numero, 'cliente' => $l->cliente, 'entregar_a' => $l->entregar_a,
            'pedido' => $l->pedido_cliente, 'aprovado' => (bool) $l->aprovado, 'responsavel' => (string) $l->responsavel, 'observacoes' => $l->observacoes, 'quando' => Carbon::parse($l->created_at)->format('d/m/Y H:i'),
            'verificacoes' => json_decode((string) $l->verificacoes_json, true) ?: [],
            'pecas' => DB::table('comvis_os_itens')->where('business_id', $businessId)->where('os_id', $l->os_id)->orderBy('ordem')->get(['descricao', 'largura_m', 'altura_m', 'quantidade'])->map(fn ($i) => (array) $i)->all()];
    }
}
