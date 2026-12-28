<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\ComunicacaoVisual\Entities\GarantiaDaOs;

/**
 * Garantia separada de cada parte: LED, fonte, adesivo, estrutura e mão de obra (US-COMVIS-069).
 *
 * O prazo vem das regras "garantia_parte" e é fixado no dia da entrega: mudar a regra depois não muda o que já foi
 * prometido. Só entra a parte que o pedido tem: numa OS de faixa não se promete garantia da fonte. Tier 0 (ADR 0093): tudo filtra o `$businessId`.
 */
final class GarantiaPorParte
{
    /** Partes que dá para reconhecer no pedido. A que não está aqui ("Mão de obra", nome próprio da empresa) vale para todo pedido. */
    private const RECONHECE = ['/\bleds?\b/' => '/\bleds?\b|ilumina|luminos/', '/\bfontes?\b/' => '/\bfontes?\b|\bleds?\b|ilumina|luminos/', '/adesiv|vinil|pelicula/' => '/adesiv|vinil|pelicula|envelopa|plotagem/',
        '/estrutura|metalon|ferragem/' => '/estrutura|metalon|ferragem|\bferro\b/', '/\blonas?\b/' => '/\blonas?\b|banner|faixa/', '/\bletras?\b/' => '/\bletras?\b|letreiro/', '/instala/' => '/instala/'];

    public function __construct(private readonly RecursosDaGrafica $recursos) {}

    /** Grava o prazo de cada parte; não mexe no que a OS já tem. */
    public function fixar(int $businessId, int $osId): void
    {
        if (! $this->recursos->ligado($businessId, 'manutencao') || GarantiaDaOs::query()->where('comvis_garantias.business_id', $businessId)->where('os_id', $osId)->exists()) {
            return;
        }
        $entrega = DB::table('comvis_os')->where('business_id', $businessId)->where('id', $osId)->value('data_conclusao');
        if ($entrega === null) {
            return;
        }
        $pedido = $this->pedido($businessId, $osId);
        foreach (DB::table('comvis_regras_preco')->where('business_id', $businessId)->where('tipo', 'garantia_parte')->where('ativo', true)->orderBy('id')->get(['nome', 'valor']) as $r) {
            if (! self::tem($pedido, (string) $r->nome)) {
                continue;
            }
            GarantiaDaOs::create(['business_id' => $businessId, 'os_id' => $osId, 'parte' => mb_substr((string) $r->nome, 0, 30), 'vale_ate' => Carbon::parse($entrega)->addMonthsNoOverflow((int) $r->valor)->toDateString()]);
        }
    }

    private static function tem(string $pedido, string $parte): bool
    {
        $parte = Str::lower(Str::ascii($parte));
        foreach ($pedido === '' ? [] : self::RECONHECE as $nome => $sinais) {
            if (preg_match($nome, $parte) === 1) {
                return preg_match($sinais, $pedido) === 1;
            }
        }

        return true;
    }

    /** O que o pedido tem, em palavras: peça, material, acabamento e instalação. Vazio = OS sem peças, e aí não dá para saber. */
    private function pedido(int $businessId, int $osId): string
    {
        $itens = DB::table('comvis_os_itens as i')->leftJoin('comvis_materiais as m', fn ($j) => $j->on('m.id', '=', 'i.material_id')->on('m.business_id', '=', 'i.business_id'))
            ->leftJoin('comvis_orcamento_itens as q', fn ($j) => $j->on('q.id', '=', 'i.orcamento_item_id')->on('q.business_id', '=', 'i.business_id'))
            ->where('i.business_id', $businessId)->where('i.os_id', $osId)->get(['i.descricao', 'i.observacoes', 'm.nome', 'm.categoria', 'q.acabamentos_json']);
        if ($itens->isEmpty()) {
            return '';
        }
        $instala = DB::table('comvis_os as o')->join('comvis_orcamentos as q', fn ($j) => $j->on('q.id', '=', 'o.orcamento_id')->on('q.business_id', '=', 'o.business_id'))->where('o.business_id', $businessId)->where('o.id', $osId)->where('q.custo_instalacao', '>', 0)->exists()
            || DB::table('cv_instalacoes')->where('business_id', $businessId)->where('os_id', $osId)->whereNull('deleted_at')->where('status', '!=', 'cancelada')->exists();

        return Str::lower(Str::ascii(str_replace('_', ' ', $itens->map(fn ($i) => implode(' ', [$i->descricao, $i->observacoes, $i->nome, $i->categoria, json_encode(json_decode((string) $i->acabamentos_json, true), JSON_UNESCAPED_UNICODE)]))->implode(' ')).($instala ? ' instalacao' : '')));
    }

    /** @return list<array{parte: string, vale_ate: string, vencida: bool}> */
    public function daOs(int $businessId, int $osId): array
    {
        $this->fixar($businessId, $osId);

        return GarantiaDaOs::query()->where('comvis_garantias.business_id', $businessId)->where('os_id', $osId)->orderBy('id')->get()
            ->map(fn (GarantiaDaOs $g) => ['parte' => $g->parte, 'vale_ate' => $g->vale_ate->toDateString(), 'vencida' => $g->vale_ate->lt(Carbon::today())])->all();
    }

    public function vale(int $businessId, int $osId, string $parte): bool
    {
        return collect($this->daOs($businessId, $osId))->contains(fn ($g) => $g['parte'] === $parte && ! $g['vencida']);
    }
}
