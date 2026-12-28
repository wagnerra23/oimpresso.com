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
 * O saldo é sempre recalculado das OS: cancelou, ele volta. Correção, reforço e anulação mudam o empenhado do item e deixam
 * linha em `comvis_empenho_movimentos` com quem, quando, o motivo e o que mudou; nenhum deles deixa o saldo negativo.
 * Todos travam a linha do empenho, a mesma que a criação da OS trava em `conferir`. Tier 0 (ADR 0093): filtra o `$businessId`.
 */
final class EmpenhoDoGoverno
{
    public function __construct(private readonly RecursosDaGrafica $recursos) {}

    /** @param array<string, mixed> $d */
    public function guardar(int $businessId, array $d, ?int $userId = null): int
    {
        $this->conferirCadastro($businessId, $d);

        return DB::transaction(function () use ($businessId, $d, $userId) {
            $antigo = $this->repetido($businessId, $d)->lockForUpdate()->first(['id', 'ativo']);
            if ($antigo !== null && $antigo->ativo) {
                throw new \DomainException('Este empenho já está cadastrado para este órgão. Use Corrigir ou Reforçar nele.');
            }
            if ($antigo !== null) { // anulado sem uso nenhum: volta com os dados de agora, e o histórico continua
                DB::table('comvis_empenhos')->where('business_id', $businessId)->where('id', $antigo->id)->update(['vale_ate' => $d['vale_ate'], 'ativo' => true, 'updated_at' => now()]);
                DB::table('comvis_empenho_itens')->where('business_id', $businessId)->where('empenho_id', $antigo->id)->delete();
            }
            $id = $antigo === null ? (int) DB::table('comvis_empenhos')->insertGetId(['business_id' => $businessId, 'contato_id' => $d['contato_id'], 'numero' => $d['numero'], 'vale_ate' => $d['vale_ate'], 'created_at' => now(), 'updated_at' => now()]) : (int) $antigo->id;
            foreach ($d['itens'] as $i) {
                $this->porItem($businessId, $id, $i);
            }
            if ($antigo !== null) {
                $this->anotar($businessId, $id, 'correcao', 'Cadastrado de novo depois de anulado', ['O empenho voltou a valer'], $userId);
            }

            return $id;
        });
    }

    /**
     * Troca os dados do empenho pelo que veio. Material que já está em OS não sai nem fica com menos do que foi usado.
     *
     * @param  array<string, mixed>  $d
     */
    public function corrigir(int $businessId, int $id, array $d, ?int $userId = null): int
    {
        $this->conferirCadastro($businessId, $d);

        return DB::transaction(function () use ($businessId, $id, $d, $userId) {
            $e = $this->travar($businessId, $id);
            if ($this->repetido($businessId, $d)->where('id', '!=', $id)->exists()) {
                throw new \DomainException('Já existe outro empenho com esse número para este órgão.');
            }
            if ((int) $e->contato_id !== (int) $d['contato_id'] && DB::table('comvis_orcamentos')->where('business_id', $businessId)->where('empenho_id', $id)->exists()) {
                throw new \DomainException('Há orçamento ligado a este empenho: o órgão não muda mais.');
            }
            $saldo = $this->saldo($businessId, $id);
            $itens = collect($d['itens'])->keyBy(fn (array $i) => (int) $i['material_id']);
            foreach ($saldo as $m => $s) {
                if ($s['usado'] > 0 && round((float) ($itens[$m]['m2'] ?? 0), 3) < $s['usado']) {
                    throw new \DomainException("{$s['material']}: ".self::m2($s['usado']).' já estão em OS, e o empenho não pode ficar com menos.');
                }
            }
            $nome = fn (int $contato) => (string) DB::table('contacts')->where('business_id', $businessId)->where('id', $contato)->value('name');
            $dia = fn (mixed $x) => Carbon::parse($x)->format('d/m/Y');
            $mudou = array_values(array_filter([
                (string) $e->numero !== (string) $d['numero'] ? "Número: {$e->numero} para {$d['numero']}" : null,
                (int) $e->contato_id !== (int) $d['contato_id'] ? 'Órgão: '.$nome((int) $e->contato_id).' para '.$nome((int) $d['contato_id']) : null,
                $dia($e->vale_ate) !== $dia($d['vale_ate']) ? "Validade: {$dia($e->vale_ate)} para {$dia($d['vale_ate'])}" : null,
            ]));
            foreach ($itens as $m => $i) {
                $antes = $saldo[$m] ?? null;
                $material = $antes['material'] ?? (string) DB::table('comvis_materiais')->where('business_id', $businessId)->where('id', $m)->value('nome');
                if ($antes === null) {
                    $mudou[] = "{$material}: entrou com ".self::m2((float) $i['m2']);
                } elseif (abs($antes['m2'] - (float) $i['m2']) >= 0.0005) {
                    $mudou[] = "{$material}: ".self::m2($antes['m2']).' para '.self::m2((float) $i['m2']);
                }
                if ($antes !== null && abs($antes['preco_m2'] - (float) $i['preco_m2']) >= 0.005) {
                    $mudou[] = "{$material}: preço por m² de ".self::reais($antes['preco_m2']).' para '.self::reais((float) $i['preco_m2']);
                }
                $this->porItem($businessId, $id, $i);
            }
            foreach (array_diff_key($saldo, $itens->all()) as $m => $s) {
                DB::table('comvis_empenho_itens')->where('business_id', $businessId)->where('empenho_id', $id)->where('material_id', $m)->delete();
                $mudou[] = "{$s['material']}: saiu do empenho";
            }
            if ($mudou === []) {
                throw new \DomainException('Nada mudou no empenho.');
            }
            DB::table('comvis_empenhos')->where('business_id', $businessId)->where('id', $id)->update(['contato_id' => $d['contato_id'], 'numero' => $d['numero'], 'vale_ate' => $d['vale_ate'], 'updated_at' => now()]);
            $this->anotar($businessId, $id, 'correcao', $d['motivo'], $mudou, $userId);

            return $id;
        });
    }

    /**
     * Reforço soma ao empenhado; anulação tira, até o saldo. Anulado inteiro sem nenhuma OS, o empenho sai da lista.
     *
     * @param  list<array{material_id: int, m2: float|int|string}>  $itens
     */
    public function movimentar(int $businessId, int $id, string $tipo, array $itens, string $motivo, ?int $userId = null): int
    {
        return DB::transaction(function () use ($businessId, $id, $tipo, $itens, $motivo, $userId) {
            $this->travar($businessId, $id);
            $saldo = $this->saldo($businessId, $id);
            $feito = [];
            foreach ($itens as $i) {
                $s = $saldo[(int) $i['material_id']] ?? throw new \DomainException('Um dos materiais não está neste empenho. Para incluir material, use Corrigir.');
                $m2 = round((float) $i['m2'], 3);
                if ($tipo === 'anulacao' && $m2 > $s['saldo']) {
                    throw new \DomainException("{$s['material']}: só dá para anular ".self::m2(max(0, $s['saldo'])).'. O resto já está em OS.');
                }
                $fica = round($s['m2'] + ($tipo === 'anulacao' ? -$m2 : $m2), 3);
                DB::table('comvis_empenho_itens')->where('business_id', $businessId)->where('empenho_id', $id)->where('material_id', $s['material_id'])->update(['m2' => $fica, 'updated_at' => now()]);
                $feito[] = "{$s['material']}: ".($tipo === 'anulacao' ? 'menos ' : 'mais ').self::m2($m2).', ficou com '.self::m2($fica);
            }
            if ($tipo === 'anulacao' && array_sum(array_column($this->saldo($businessId, $id), 'm2')) <= 0) {
                DB::table('comvis_empenhos')->where('business_id', $businessId)->where('id', $id)->update(['ativo' => false, 'updated_at' => now()]);
                $feito[] = 'Empenho anulado por inteiro';
            }
            $this->anotar($businessId, $id, $tipo, $motivo, $feito, $userId);

            return $id;
        });
    }

    /** @param array<string, mixed> $d */
    private function conferirCadastro(int $businessId, array $d): void
    {
        Contact::query()->where('business_id', $businessId)->whereKey($d['contato_id'])->exists() || throw (new ModelNotFoundException)->setModel(Contact::class, [$d['contato_id']]);
        $materiais = array_map(fn (array $i) => (int) $i['material_id'], $d['itens']);
        if (DB::table('comvis_materiais')->where('business_id', $businessId)->whereNull('deleted_at')->whereIn('id', $materiais)->count() !== count(array_unique($materiais))) {
            throw (new ModelNotFoundException)->setModel(\Modules\ComunicacaoVisual\Entities\Material::class, $materiais);
        }
        if (count(array_unique($materiais)) !== count($materiais)) {
            throw new \DomainException('O mesmo material aparece duas vezes no empenho.');
        }
    }

    /** @param array<string, mixed> $d */
    private function repetido(int $businessId, array $d): \Illuminate\Database\Query\Builder
    {
        return DB::table('comvis_empenhos')->where('business_id', $businessId)->where('contato_id', $d['contato_id'])->where('numero', $d['numero']);
    }

    private function travar(int $businessId, int $id): object
    {
        return DB::table('comvis_empenhos')->where('business_id', $businessId)->where('id', $id)->where('ativo', true)->lockForUpdate()->first() ?? throw (new ModelNotFoundException)->setModel(Orcamento::class, [$id]);
    }

    /** @param array<string, mixed> $i */
    private function porItem(int $businessId, int $empenhoId, array $i): void
    {
        DB::table('comvis_empenho_itens')->upsert([['business_id' => $businessId, 'empenho_id' => $empenhoId, 'material_id' => $i['material_id'], 'm2' => $i['m2'], 'preco_m2' => $i['preco_m2'], 'created_at' => now(), 'updated_at' => now()]],
            ['empenho_id', 'material_id'], ['m2', 'preco_m2', 'updated_at']);
    }

    /** @param list<string> $mudancas */
    private function anotar(int $businessId, int $id, string $tipo, string $motivo, array $mudancas, ?int $userId): void
    {
        DB::table('comvis_empenho_movimentos')->insert(['business_id' => $businessId, 'empenho_id' => $id, 'tipo' => $tipo, 'motivo' => $motivo, 'mudancas_json' => json_encode($mudancas, JSON_UNESCAPED_UNICODE), 'user_id' => $userId, 'created_at' => now(), 'updated_at' => now()]);
    }

    private static function m2(float $n): string
    {
        return rtrim(rtrim(number_format($n, 3, ',', '.'), '0'), ',').' m²';
    }

    private static function reais(float $n): string
    {
        return 'R$ '.number_format($n, 2, ',', '.');
    }

    /** @return list<array<string, mixed>> */
    public function listar(int $businessId): array
    {
        $historico = DB::table('comvis_empenho_movimentos as m')->leftJoin('users as u', fn ($j) => $j->on('u.id', '=', 'm.user_id')->where('u.business_id', $businessId))->where('m.business_id', $businessId)
            ->orderByDesc('m.id')->limit(1000)->get(['m.empenho_id', 'm.tipo', 'm.motivo', 'm.mudancas_json', 'm.created_at', 'u.first_name', 'u.last_name'])->groupBy('empenho_id');

        return DB::table('comvis_empenhos as e')->join('contacts as c', fn ($j) => $j->on('c.id', '=', 'e.contato_id')->on('c.business_id', '=', 'e.business_id'))
            ->where('e.business_id', $businessId)->where('e.ativo', true)->orderBy('e.vale_ate')->limit(200)->get(['e.id', 'e.numero', 'e.vale_ate', 'e.contato_id', 'c.name as orgao'])
            ->map(fn ($e) => ['id' => (int) $e->id, 'numero' => (string) $e->numero, 'orgao' => (string) $e->orgao, 'contato_id' => (int) $e->contato_id, 'vale_ate' => Carbon::parse($e->vale_ate)->toDateString(),
                'vencido' => Carbon::parse($e->vale_ate)->endOfDay()->isPast(), 'itens' => array_values($this->saldo($businessId, (int) $e->id)),
                'historico' => ($historico[$e->id] ?? collect())->map(fn ($m) => ['tipo' => (string) $m->tipo, 'motivo' => (string) $m->motivo, 'mudancas' => json_decode((string) $m->mudancas_json, true) ?: [],
                    'quem' => trim($m->first_name.' '.$m->last_name) ?: null, 'quando' => Carbon::parse($m->created_at)->format('d/m/Y H:i')])->values()->all()])->all();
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
