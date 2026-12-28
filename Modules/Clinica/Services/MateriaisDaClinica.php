<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use App\Services\Funcoes\FuncoesDaEmpresa;
use DomainException;
use Illuminate\Support\Facades\DB;
use Modules\Clinica\Entities\Consulta;

/**
 * Material usado no atendimento, por lote e validade. O saldo é sempre a soma dos movimentos (só
 * inclusão). O uso baixa o lote que vence primeiro; lote vencido nunca é usado sozinho pelo sistema.
 */
final class MateriaisDaClinica
{
    public function __construct(private readonly FuncoesDaEmpresa $funcoes) {}

    public function entrada(int $businessId, int $userId, int $materialId, string $lote, ?string $validade, float $quantidade): void
    {
        if ($quantidade <= 0) {
            throw new DomainException('Informe quanto entrou.');
        }
        DB::transaction(function () use ($businessId, $userId, $materialId, $lote, $validade, $quantidade) {
            if (DB::table('clinica_materiais')->where('business_id', $businessId)->where('id', $materialId)->lockForUpdate()->value('id') === null) {
                throw new DomainException('Escolha um material da lista.');
            }
            $l = DB::table('clinica_material_lotes')->where('business_id', $businessId)->where('material_id', $materialId)->where('lote', trim($lote))->first();
            if ($l !== null && $validade !== null && $l->validade !== $validade) {
                throw new DomainException('Este lote já existe com outra validade. Confira a embalagem.');
            }
            $id = $l->id ?? DB::table('clinica_material_lotes')->insertGetId(['business_id' => $businessId, 'material_id' => $materialId, 'lote' => trim($lote), 'validade' => $validade, 'created_at' => now(), 'updated_at' => now()]);
            $this->mover($businessId, (int) $id, null, $quantidade, 'entrada', $userId);
        });
    }

    /** Perda, quebra ou vencimento: sai com motivo. */
    public function descartar(int $businessId, int $userId, int $loteId, float $quantidade, string $motivo): void
    {
        DB::transaction(function () use ($businessId, $userId, $loteId, $quantidade, $motivo) {
            $l = DB::table('clinica_material_lotes')->where('business_id', $businessId)->where('id', $loteId)->lockForUpdate()->first() ?? throw new DomainException('Lote não encontrado.');
            if ($quantidade <= 0 || $quantidade > $this->saldoDoLote((int) $l->id) + 0.0005) {
                throw new DomainException('A quantidade passa do que há no lote.');
            }
            $this->mover($businessId, $loteId, null, -$quantidade, 'descarte: '.$motivo, $userId);
        });
    }

    /** @return list<string> avisos do que faltou (o atendimento não para por falta de material no cadastro) */
    public function usarNaConsulta(Consulta $c, int $userId): array
    {
        if ($c->servico_id === null) {
            return [];
        }
        $biz = (int) $c->business_id;
        $avisos = [];
        $receita = DB::table('clinica_servico_materiais as s')->join('clinica_materiais as m', 'm.id', '=', 's.material_id')
            ->where('s.business_id', $biz)->where('s.servico_id', (int) $c->servico_id)->orderBy('m.id')->get(['m.id', 'm.nome', 'm.medida', 's.quantidade']);
        foreach ($receita as $m) {
            DB::table('clinica_materiais')->where('id', $m->id)->lockForUpdate()->value('id');
            $falta = (float) $m->quantidade;
            $lotes = DB::table('clinica_material_lotes')->where('business_id', $biz)->where('material_id', $m->id)
                ->where(fn ($q) => $q->whereNull('validade')->orWhereDate('validade', '>=', now()->toDateString()))
                ->orderByRaw('validade is null')->orderBy('validade')->orderBy('id')->get(['id']);
            foreach ($lotes as $l) {
                if ($falta <= 0.0005) {
                    break;
                }
                $usar = min($falta, $this->saldoDoLote((int) $l->id));
                if ($usar > 0) {
                    $this->mover($biz, (int) $l->id, (int) $c->id, -$usar, 'consulta', $userId);
                    $falta = round($falta - $usar, 3);
                }
            }
            if ($falta > 0.0005) {
                $avisos[] = "Faltou {$m->nome}: ".rtrim(rtrim(number_format($falta, 3, ',', ''), '0'), ',')." {$m->medida} sem estoque dentro da validade.";
            }
        }

        return $avisos;
    }

    public function devolverDaConsulta(Consulta $c, int $userId): void
    {
        DB::table('clinica_material_movimentos')->where('business_id', (int) $c->business_id)->where('consulta_id', (int) $c->id)
            ->groupBy('lote_id')->havingRaw('SUM(quantidade) < 0')->get(['lote_id', DB::raw('SUM(quantidade) as q')])
            ->each(fn ($m) => $this->mover((int) $c->business_id, (int) $m->lote_id, (int) $c->id, -(float) $m->q, 'consulta reaberta', $userId));
    }

    /** @return list<array{id: int, material_id: int, material: string, medida: string, lote: string, validade: ?string, saldo: float, aviso: ?string}> */
    public function lotes(int $businessId): array
    {
        $limite = now()->addDays((int) $this->funcoes->ajuste($businessId, 'clinica', 'materiais', 'dias_validade'))->toDateString();
        $hoje = now()->toDateString();

        return DB::table('clinica_material_lotes as l')->join('clinica_materiais as m', 'm.id', '=', 'l.material_id')
            ->leftJoin('clinica_material_movimentos as x', 'x.lote_id', '=', 'l.id')->where('l.business_id', $businessId)
            ->groupBy('l.id', 'm.id', 'm.nome', 'm.medida', 'l.lote', 'l.validade')->havingRaw('COALESCE(SUM(x.quantidade), 0) > 0')
            ->orderBy('m.nome')->orderByRaw('l.validade is null')->orderBy('l.validade')
            ->get(['l.id', 'm.id as material_id', 'm.nome', 'm.medida', 'l.lote', 'l.validade', DB::raw('COALESCE(SUM(x.quantidade), 0) as saldo')])
            ->map(fn ($l) => ['id' => (int) $l->id, 'material_id' => (int) $l->material_id, 'material' => $l->nome, 'medida' => $l->medida, 'lote' => $l->lote, 'validade' => $l->validade, 'saldo' => (float) $l->saldo,
                'aviso' => $l->validade === null ? null : ($l->validade < $hoje ? 'vencido' : ($l->validade <= $limite ? 'vence logo' : null))])->values()->all();
    }

    /** @return list<array{material: string, saldo: float, minimo: float}> abaixo do mínimo, só com o que dá para usar */
    public function abaixoDoMinimo(int $businessId): array
    {
        $usavel = [];
        foreach ($this->lotes($businessId) as $l) {
            if ($l['aviso'] !== 'vencido') {
                $usavel[$l['material_id']] = ($usavel[$l['material_id']] ?? 0) + $l['saldo'];
            }
        }

        return DB::table('clinica_materiais')->where('business_id', $businessId)->where('ativo', true)->where('minimo', '>', 0)->orderBy('nome')->get()
            ->filter(fn ($m) => ($usavel[$m->id] ?? 0) < (float) $m->minimo)
            ->map(fn ($m) => ['material' => $m->nome, 'saldo' => (float) ($usavel[$m->id] ?? 0), 'minimo' => (float) $m->minimo])->values()->all();
    }

    private function saldoDoLote(int $loteId): float
    {
        return round((float) DB::table('clinica_material_movimentos')->where('lote_id', $loteId)->sum('quantidade'), 3);
    }

    private function mover(int $businessId, int $loteId, ?int $consultaId, float $quantidade, string $motivo, int $userId): void
    {
        DB::table('clinica_material_movimentos')->insert(['business_id' => $businessId, 'lote_id' => $loteId, 'consulta_id' => $consultaId,
            'quantidade' => round($quantidade, 3), 'motivo' => mb_substr($motivo, 0, 120), 'user_id' => $userId, 'created_at' => now()]);
    }
}
