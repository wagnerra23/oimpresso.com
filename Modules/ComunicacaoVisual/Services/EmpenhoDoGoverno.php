<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use App\Contact;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\Orcamento;

/**
 * Empenho de órgão público (US-COMVIS-052): quanto foi empenhado de cada material, a que preço e até quando.
 *
 *  usado   m² cobrado das peças dos orçamentos do empenho que viraram OS e não foram cancelados
 *  saldo   empenhado − usado, por material
 *
 * O orçamento ligado ao empenho só vira OS se cada material estiver no empenho, no preço dele, com saldo e no prazo.
 * O saldo é sempre recalculado das OS: cancelou, ele volta. Tier 0 (ADR 0093): filtra o `$businessId`.
 */
final class EmpenhoDoGoverno
{
    public function __construct(private readonly RecursosDaGrafica $recursos) {}

    /** @param array<string, mixed> $d */
    public function guardar(int $businessId, array $d): int
    {
        Contact::query()->where('business_id', $businessId)->whereKey($d['contato_id'])->exists() || throw (new ModelNotFoundException)->setModel(Contact::class, [$d['contato_id']]);
        $materiais = array_map(fn (array $i) => (int) $i['material_id'], $d['itens']);
        if (DB::table('comvis_materiais')->where('business_id', $businessId)->whereNull('deleted_at')->whereIn('id', $materiais)->count() !== count(array_unique($materiais))) {
            throw (new ModelNotFoundException)->setModel(\Modules\ComunicacaoVisual\Entities\Material::class, $materiais);
        }
        if (count(array_unique($materiais)) !== count($materiais)) {
            throw new \DomainException('O mesmo material aparece duas vezes no empenho.');
        }
        if (DB::table('comvis_empenhos')->where('business_id', $businessId)->where('contato_id', $d['contato_id'])->where('numero', $d['numero'])->exists()) {
            throw new \DomainException('Este empenho já está cadastrado para este órgão.');
        }

        return DB::transaction(function () use ($businessId, $d) {
            $id = (int) DB::table('comvis_empenhos')->insertGetId(['business_id' => $businessId, 'contato_id' => $d['contato_id'], 'numero' => $d['numero'], 'vale_ate' => $d['vale_ate'], 'created_at' => now(), 'updated_at' => now()]);
            foreach ($d['itens'] as $i) {
                DB::table('comvis_empenho_itens')->insert(['business_id' => $businessId, 'empenho_id' => $id, 'material_id' => $i['material_id'], 'm2' => $i['m2'], 'preco_m2' => $i['preco_m2'], 'created_at' => now(), 'updated_at' => now()]);
            }

            return $id;
        });
    }

    /** @return list<array<string, mixed>> */
    public function listar(int $businessId): array
    {
        return DB::table('comvis_empenhos as e')->join('contacts as c', fn ($j) => $j->on('c.id', '=', 'e.contato_id')->on('c.business_id', '=', 'e.business_id'))
            ->where('e.business_id', $businessId)->where('e.ativo', true)->orderBy('e.vale_ate')->limit(200)->get(['e.id', 'e.numero', 'e.vale_ate', 'e.contato_id', 'c.name as orgao'])
            ->map(fn ($e) => ['id' => (int) $e->id, 'numero' => (string) $e->numero, 'orgao' => (string) $e->orgao, 'contato_id' => (int) $e->contato_id, 'vale_ate' => Carbon::parse($e->vale_ate)->toDateString(),
                'vencido' => Carbon::parse($e->vale_ate)->endOfDay()->isPast(), 'itens' => array_values($this->saldo($businessId, (int) $e->id))])->all();
    }

    /** @return array<int, array{material_id: int, material: string, m2: float, usado: float, saldo: float, preco_m2: float}> por material */
    public function saldo(int $businessId, int $empenhoId, ?int $semOs = null): array
    {
        $usado = DB::table('comvis_orcamentos as q')->join('comvis_orcamento_itens as i', fn ($j) => $j->on('i.orcamento_id', '=', 'q.id')->on('i.business_id', '=', 'q.business_id'))
            ->join('comvis_os as o', fn ($j) => $j->on('o.orcamento_id', '=', 'q.id')->on('o.business_id', '=', 'q.business_id'))
            ->where('q.business_id', $businessId)->where('q.empenho_id', $empenhoId)->whereNull('o.deleted_at')->where('o.status_etapa', '!=', 'cancelada')->when($semOs !== null, fn ($q) => $q->where('o.id', '!=', $semOs))
            ->groupBy('i.material_id')->selectRaw('i.material_id, SUM(COALESCE(i.area_cobrada_m2, i.area_m2)) as m2')->pluck('m2', 'material_id');

        return DB::table('comvis_empenho_itens as i')->join('comvis_materiais as m', fn ($j) => $j->on('m.id', '=', 'i.material_id')->on('m.business_id', '=', 'i.business_id'))
            ->where('i.business_id', $businessId)->where('i.empenho_id', $empenhoId)->orderBy('m.nome')->get(['i.material_id', 'm.nome', 'i.m2', 'i.preco_m2'])
            ->mapWithKeys(fn ($i) => [(int) $i->material_id => ['material_id' => (int) $i->material_id, 'material' => (string) $i->nome, 'm2' => (float) $i->m2,
                'usado' => $u = round((float) ($usado[$i->material_id] ?? 0), 3), 'saldo' => round((float) $i->m2 - $u, 3), 'preco_m2' => (float) $i->preco_m2]])->all();
    }

    public function ligar(int $businessId, int $orcamentoId, ?int $empenhoId): void
    {
        $orc = Orcamento::query()->where('comvis_orcamentos.business_id', $businessId)->whereKey($orcamentoId)->firstOrFail();
        if (! in_array($orc->status, AceiteDoOrcamento::ABERTOS, true)) {
            throw new \DomainException('Este orçamento já foi decidido.');
        }
        if ($empenhoId !== null) {
            $e = DB::table('comvis_empenhos')->where('business_id', $businessId)->where('id', $empenhoId)->where('ativo', true)->first() ?? throw (new ModelNotFoundException)->setModel(Orcamento::class, [$empenhoId]);
            if ((int) $e->contato_id !== (int) $orc->contato_id) {
                throw new \DomainException('O empenho é de outro cliente.');
            }
        }
        $orc->forceFill(['empenho_id' => $empenhoId])->save();
    }

    /** Chamado dentro da transação que cria a OS. @throws \DomainException sem saldo, vencido, fora do empenho ou com outro preço */
    public function conferir(int $businessId, Orcamento $orc): void
    {
        $id = (int) $orc->getAttribute('empenho_id');
        if ($id === 0 || ! $this->recursos->ligado($businessId, 'empenho')) {
            return;
        }
        $e = DB::table('comvis_empenhos')->where('business_id', $businessId)->where('id', $id)->lockForUpdate()->first();
        if ($e === null || Carbon::parse($e->vale_ate)->endOfDay()->isPast()) {
            throw new \DomainException('O empenho deste orçamento venceu ou não existe mais.');
        }
        // Versão nova de uma OS: o que a própria OS já usava volta para a conta.
        $saldo = $this->saldo($businessId, $id, $orc->os_alterada_id === null ? null : (int) $orc->os_alterada_id);
        $pecas = DB::table('comvis_orcamento_itens')->where('business_id', $businessId)->where('orcamento_id', $orc->id)->get(['material_id', 'descricao', 'area_m2', 'area_cobrada_m2', 'preco_unitario_m2']);
        foreach ($pecas->groupBy(fn ($p) => (int) $p->material_id) as $material => $grupo) {
            $s = $saldo[$material] ?? throw new \DomainException("\"{$grupo[0]->descricao}\" não está no empenho {$e->numero}.");
            if ($grupo->contains(fn ($p) => abs((float) $p->preco_unitario_m2 - $s['preco_m2']) >= 0.005)) {
                throw new \DomainException("{$s['material']}: o preço do empenho é R$ ".number_format($s['preco_m2'], 2, ',', '.').' por m².');
            }
            $precisa = round((float) $grupo->sum(fn ($p) => (float) ($p->area_cobrada_m2 ?? $p->area_m2)), 3);
            if ($precisa > $s['saldo']) {
                throw new \DomainException("{$s['material']}: o empenho tem saldo de ".number_format($s['saldo'], 2, ',', '.').' m² e o pedido usa '.number_format($precisa, 2, ',', '.').'.');
            }
        }
    }
}
