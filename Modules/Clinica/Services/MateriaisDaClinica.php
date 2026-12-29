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
    public const COMUM = 'comum';

    /** Lote com um destes avisos não entra em uso novo. */
    public const NAO_USA = ['recolhido', 'isolado', 'vencido'];

    public function __construct(private readonly FuncoesDaEmpresa $funcoes) {}

    /**
     * Controlado e vacina entram pelas telas deles, que gravam o lançamento junto: aqui só passa o tipo pedido.
     *
     * @param  array{fabricante?: string, geladeira_id?: int}  $doLote
     * @return array{lote: int, movimento: int}
     */
    public function entrada(int $businessId, int $userId, int $materialId, string $lote, ?string $validade, float $quantidade, string $tipo = self::COMUM, array $doLote = []): array
    {
        if (round($quantidade, 3) <= 0) {
            throw new DomainException('Informe quanto entrou.');
        }
        return DB::transaction(function () use ($businessId, $userId, $materialId, $lote, $validade, $quantidade, $tipo, $doLote) {
            if (DB::table('clinica_materiais')->where('business_id', $businessId)->where('id', $materialId)->where('tipo', $tipo)->lockForUpdate()->value('id') === null) {
                throw new DomainException('Escolha um material da lista.');
            }
            $l = DB::table('clinica_material_lotes')->where('business_id', $businessId)->where('material_id', $materialId)->where('lote', trim($lote))->lockForUpdate()->first();
            if ($l !== null && $validade !== null && $l->validade !== $validade) {
                throw new DomainException('Este lote já existe com outra validade. Confira a embalagem.');
            }
            if ($l !== null && ($l->recolhido_em !== null || $l->isolado_em !== null)) {
                throw new DomainException('Este lote está bloqueado. Guarde separado e fale com o responsável técnico.');
            }
            if ($l !== null && isset($doLote['fabricante']) && mb_strtolower((string) $l->fabricante) !== mb_strtolower($doLote['fabricante'])) {
                throw new DomainException('Este lote já existe com outro fabricante. Confira a embalagem.');
            }
            if ($l !== null && isset($doLote['geladeira_id']) && (int) $l->geladeira_id !== $doLote['geladeira_id']) {
                throw new DomainException('Este lote já está em outra geladeira.');
            }
            $id = $l->id ?? DB::table('clinica_material_lotes')->insertGetId(['business_id' => $businessId, 'material_id' => $materialId, 'lote' => trim($lote), 'validade' => $validade, 'fabricante' => $doLote['fabricante'] ?? null, 'geladeira_id' => $doLote['geladeira_id'] ?? null, 'created_at' => now(), 'updated_at' => now()]);

            return ['lote' => (int) $id, 'movimento' => $this->mover($businessId, (int) $id, null, $quantidade, 'entrada', $userId)];
        });
    }

    /** Perda, quebra ou vencimento: sai com motivo. */
    public function descartar(int $businessId, int $userId, int $loteId, float $quantidade, string $motivo): void
    {
        DB::transaction(function () use ($businessId, $userId, $loteId, $quantidade, $motivo) {
            $l = $this->travarLote($businessId, $loteId, self::COMUM);
            if (round($quantidade, 3) <= 0 || $quantidade > $l['saldo'] + 0.0005) {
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
                ->whereNull('recolhido_em')->whereNull('isolado_em')
                ->orderByRaw('validade is null')->orderBy('validade')->orderBy('id')->lockForUpdate()->get(['id']);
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
                $avisos[] = "Faltou {$m->nome}: ".rtrim(rtrim(number_format($falta, 3, ',', ''), '0'), ',')." {$m->medida} sem estoque liberado e dentro da validade.";
            }
        }

        return $avisos;
    }

    /** Volta aos mesmos lotes. Lote bloqueado recebe de volta e continua bloqueado. */
    public function devolverDaConsulta(Consulta $c, int $userId): void
    {
        $usados = DB::table('clinica_material_movimentos')->where('business_id', (int) $c->business_id)->where('consulta_id', (int) $c->id)
            ->groupBy('lote_id')->havingRaw('SUM(quantidade) < 0')->orderBy('lote_id')->get(['lote_id', DB::raw('SUM(quantidade) as q')]);
        DB::table('clinica_materiais')->where('business_id', (int) $c->business_id)->whereIn('id', DB::table('clinica_material_lotes')->whereIn('id', $usados->pluck('lote_id'))->pluck('material_id'))->orderBy('id')->lockForUpdate()->get(['id']);
        $usados->each(fn ($m) => $this->mover((int) $c->business_id, (int) $m->lote_id, (int) $c->id, -(float) $m->q, 'consulta reaberta', $userId));
    }

    /** @return list<array{id: int, material_id: int, material: string, medida: string, lote: string, validade: ?string, fabricante: ?string, geladeira_id: ?int, saldo: float, recolhido: bool, isolado: bool, aviso: ?string}> lotes com saldo, de um tipo de material */
    public function lotes(int $businessId, string $tipo = self::COMUM): array
    {
        $limite = now()->addDays((int) $this->funcoes->ajuste($businessId, 'clinica', 'materiais', 'dias_validade'))->toDateString();
        $hoje = now()->toDateString();

        return DB::table('clinica_material_lotes as l')->join('clinica_materiais as m', 'm.id', '=', 'l.material_id')
            ->leftJoin('clinica_material_movimentos as x', 'x.lote_id', '=', 'l.id')->where('l.business_id', $businessId)->where('m.tipo', $tipo)
            ->groupBy('l.id', 'm.id', 'm.nome', 'm.medida', 'l.lote', 'l.validade', 'l.fabricante', 'l.geladeira_id', 'l.recolhido_em', 'l.isolado_em')->havingRaw('COALESCE(SUM(x.quantidade), 0) > 0')
            ->orderBy('m.nome')->orderByRaw('l.validade is null')->orderBy('l.validade')
            ->get(['l.id', 'm.id as material_id', 'm.nome', 'm.medida', 'l.lote', 'l.validade', 'l.fabricante', 'l.geladeira_id', 'l.recolhido_em', 'l.isolado_em', DB::raw('COALESCE(SUM(x.quantidade), 0) as saldo')])
            ->map(fn ($l) => ['id' => (int) $l->id, 'material_id' => (int) $l->material_id, 'material' => $l->nome, 'medida' => $l->medida, 'lote' => $l->lote, 'validade' => $l->validade,
                'fabricante' => $l->fabricante, 'geladeira_id' => $l->geladeira_id !== null ? (int) $l->geladeira_id : null, 'saldo' => (float) $l->saldo, 'recolhido' => $l->recolhido_em !== null, 'isolado' => $l->isolado_em !== null,
                'aviso' => match (true) {
                    $l->recolhido_em !== null => 'recolhido',
                    $l->isolado_em !== null => 'isolado',
                    $l->validade === null => null,
                    $l->validade < $hoje => 'vencido',
                    $l->validade <= $limite => 'vence logo',
                    default => null,
                }])->values()->all();
    }

    /** @return list<array{material: string, saldo: float, minimo: float}> abaixo do mínimo, só com o que dá para usar */
    public function abaixoDoMinimo(int $businessId): array
    {
        $usavel = [];
        foreach ($this->lotes($businessId) as $l) {
            if (! in_array($l['aviso'], self::NAO_USA, true)) {
                $usavel[$l['material_id']] = ($usavel[$l['material_id']] ?? 0) + $l['saldo'];
            }
        }

        return DB::table('clinica_materiais')->where('business_id', $businessId)->where('tipo', self::COMUM)->where('ativo', true)->where('minimo', '>', 0)->orderBy('nome')->get()
            ->filter(fn ($m) => ($usavel[$m->id] ?? 0) < (float) $m->minimo)
            ->map(fn ($m) => ['material' => $m->nome, 'saldo' => (float) ($usavel[$m->id] ?? 0), 'minimo' => (float) $m->minimo])->values()->all();
    }

    /**
     * Trava o material e depois o lote, sempre nesta ordem, e devolve o saldo de agora. Só dentro de transação.
     *
     * @return array{id: int, material_id: int, material: string, medida: string, tipo: string, lote: string, validade: ?string, recolhido: bool, isolado: bool, saldo: float}
     */
    public function travarLote(int $businessId, int $loteId, ?string $tipo = null): array
    {
        $materialId = DB::table('clinica_material_lotes')->where('business_id', $businessId)->where('id', $loteId)->value('material_id');
        $m = $materialId === null ? null : DB::table('clinica_materiais')->where('business_id', $businessId)->where('id', $materialId)->when($tipo !== null, fn ($q) => $q->where('tipo', $tipo))->lockForUpdate()->first(['id', 'nome', 'medida', 'tipo']);
        $l = $m === null ? null : DB::table('clinica_material_lotes')->where('business_id', $businessId)->where('id', $loteId)->lockForUpdate()->first();
        if ($m === null || $l === null) {
            throw new DomainException('Lote não encontrado.');
        }

        return ['id' => (int) $l->id, 'material_id' => (int) $m->id, 'material' => (string) $m->nome, 'medida' => (string) $m->medida, 'tipo' => (string) $m->tipo, 'lote' => (string) $l->lote, 'validade' => $l->validade !== null ? (string) $l->validade : null,
            'recolhido' => $l->recolhido_em !== null, 'isolado' => $l->isolado_em !== null, 'saldo' => $this->saldoDoLote((int) $l->id)];
    }

    /** Lê o que já foi gravado por outra tela, e não a foto do começo da transação. */
    private function saldoDoLote(int $loteId): float
    {
        return round((float) DB::table('clinica_material_movimentos')->where('lote_id', $loteId)->lockForUpdate()->sum('quantidade'), 3);
    }

    /** Quem chama já travou o lote e conferiu o saldo. Devolve o número do movimento. */
    public function mover(int $businessId, int $loteId, ?int $consultaId, float $quantidade, string $motivo, int $userId): int
    {
        return (int) DB::table('clinica_material_movimentos')->insertGetId(['business_id' => $businessId, 'lote_id' => $loteId, 'consulta_id' => $consultaId,
            'quantidade' => round($quantidade, 3), 'motivo' => mb_substr($motivo, 0, 120), 'user_id' => $userId, 'created_at' => now()]);
    }
}
