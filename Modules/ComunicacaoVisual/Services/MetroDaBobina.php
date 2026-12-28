<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use App\Contracts\Producao\ArranjosDaBobina;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\MudancaDaOs;
use Modules\ComunicacaoVisual\Entities\Os;

/**
 * O metro real da bobina (US-COMVIS-086): quem imprime diz quantos metros saíram do rolo, quanto disso se perdeu e quanto
 * sobrou nele. É esse metro que sai do estoque, e não o previsto.
 *
 *   m² que saem = metros usados × largura do rolo      previsto = metros do arranjo aceito, ou o consumo do orçamento ÷ largura
 *
 * Se as peças foram juntadas num arranjo do PCP, o que saiu se divide entre as OS dele pela área que cada uma ainda tinha a
 * fazer; o resto da divisão fica na última, e a soma fecha. O que se perdeu pede motivo e entra no refugo do mês. A parte de
 * cada OS sai pela `BaixaDeMaterial`, pelo custo do lote, e por isso já entra no custo real dela.
 *
 * Contas em milímetros e milésimos de m² inteiros. Trava as OS na ordem do número antes de ler o que falta; `chave` é o
 * envio, e o mesmo envio não registra duas vezes. Desfazer devolve ao lote e ao saldo uma vez só. Precisa de "baixa_estoque"
 * ligada. Tier 0 (ADR 0093): filtra o `$businessId`.
 */
final class MetroDaBobina
{
    public const FUNCAO = 'metro_da_bobina';

    private const ENCERRADAS = ['concluida', 'cancelada'];

    public function __construct(private readonly RecursosDaGrafica $recursos, private readonly BaixaDeMaterial $baixa, private readonly ReservaDeMaterialDaOs $reserva, private readonly RetalhosDaGrafica $retalhos) {}

    public function ligada(int $businessId): bool
    {
        return $this->recursos->ligado($businessId, self::FUNCAO) && $this->recursos->ligado($businessId, 'baixa_estoque');
    }

    /** Usos que não foram desfeitos (`u`), com a parte de cada OS (`x`). */
    public static function valendo(int $businessId): Builder
    {
        return DB::table('comvis_bobina_usos as u')->join('comvis_bobina_usos_os as x', fn ($j) => $j->on('x.uso_id', '=', 'u.id')->on('x.business_id', '=', 'u.business_id'))
            ->where('u.business_id', $businessId)->whereNull('u.desfeito_em');
    }

    /**
     * @param  array{material_id: int, metros: float|string, perdidos?: float|string|null, motivo?: string|null, lote?: string|null, sobra?: float|string|null, guardar_sobra?: bool, onde?: string|null, so_esta?: bool, falta_imprimir?: bool, chave: string}  $d
     */
    public function registrar(int $businessId, int $osId, array $d, ?int $userId): int
    {
        $usados = self::mil($d['metros']);
        $perdidos = self::mil($d['perdidos'] ?? 0);
        $sobra = isset($d['sobra']) ? self::mil($d['sobra']) : null;
        if ($usados <= 0) {
            throw new \DomainException('Informe quantos metros saíram da bobina.');
        }
        if ($perdidos < 0 || $perdidos > $usados) {
            throw new \DomainException('O perdido faz parte dos metros que saíram: não pode passar deles.');
        }
        if ($perdidos > 0 && ! in_array($d['motivo'] ?? null, NumerosDaProducao::MOTIVOS, true)) {
            throw new \DomainException('Diga por que se perdeu material.');
        }
        if ($sobra !== null && $sobra < 0) {
            throw new \DomainException('A sobra não pode ser negativa.');
        }
        $this->existe($businessId, $osId);
        $material = $d['material_id'];
        // Quem está junto na bobina é lido antes da transação: a primeira leitura dentro dela tem de ser a trava das OS.
        $arranjo = ($d['so_esta'] ?? false) ? null : $this->arranjo($businessId, $osId, $material);

        return DB::transaction(function () use ($businessId, $osId, $d, $userId, $usados, $perdidos, $sobra, $material, $arranjo): int {
            DB::table('comvis_os')->where('business_id', $businessId)->whereIn('id', $arranjo === null ? [$osId] : array_keys($arranjo['os']))->orderBy('id')->lockForUpdate()->pluck('id');
            $ja = DB::table('comvis_bobina_usos')->where('business_id', $businessId)->where('chave', $d['chave'])->sharedLock()->value('id');
            if ($ja !== null) {
                return (int) $ja;
            }
            $plano = $this->plano($businessId, $osId, $material, $arranjo);
            $largura = $plano['largura'];
            $area = (int) array_sum(array_column($plano['os'], 'area'));
            $previsto = (int) array_sum(array_column($plano['os'], 'previsto'));
            $total = self::m2($usados, $largura);
            $m2Perdido = min($total, self::m2($perdidos, $largura));
            $bom = $total - $m2Perdido;
            if ($d['falta_imprimir'] ?? false) { // imprimiu parte: a peça pronta anda na proporção dos metros bons sobre o previsto
                $feito = min($bom, intdiv($area * ($usados - $perdidos), max(1, $previsto)), $area);
            } else {
                $feito = $area;
                if ($bom < $area) {
                    throw new \DomainException('As peças que faltam somam '.self::br($area).' m² e pedem ao menos '.self::br(intdiv($area * 1000 + $largura - 1, $largura)).' m bons nesta largura. Confira os metros, ou marque que ainda falta imprimir.');
                }
            }

            $lote = trim((string) ($d['lote'] ?? '')) === '' ? null : mb_substr(trim((string) $d['lote']), 0, 60);
            $anterior = $lote === null ? null : DB::table('comvis_bobina_usos')->where('business_id', $businessId)->where('material_id', $material)->where('lote', $lote)->whereNull('desfeito_em')->orderByDesc('id')->value('sobra_m');
            $uso = (int) DB::table('comvis_bobina_usos')->insertGetId(['business_id' => $businessId, 'material_id' => $material, 'arranjo_id' => $plano['arranjo_id'], 'largura_m' => self::dec($largura),
                'metros_previstos' => self::dec($previsto), 'metros_usados' => self::dec($usados), 'metros_perdidos' => self::dec($perdidos), 'refugo_motivo' => $perdidos > 0 ? $d['motivo'] : null, 'lote' => $lote,
                'sobra_m' => $sobra === null ? null : self::dec($sobra), 'sobra_esperada_m' => $anterior === null ? null : self::dec(max(0, self::mil($anterior) - $usados)),
                'chave' => $d['chave'], 'user_id' => $userId, 'created_at' => now(), 'updated_at' => now()]);

            $areas = array_map(fn (array $o) => $o['area'], $plano['os']);
            [$metros, $bons, $ruins, $feitos] = [self::dividir($usados, $areas), self::dividir($bom, $areas), self::dividir($m2Perdido, $areas), self::dividir($feito, $areas)];
            foreach ($plano['os'] as $os => $o) {
                DB::table('comvis_bobina_usos_os')->insert(['business_id' => $businessId, 'uso_id' => $uso, 'os_id' => $os, 'metros_previstos' => self::dec($o['previsto']), 'metros' => self::dec($metros[$os]),
                    'm2' => self::dec($bons[$os] + $ruins[$os]), 'm2_perdido' => self::dec($ruins[$os]), 'm2_feito' => self::dec($feitos[$os]), 'created_at' => now(), 'updated_at' => now()]);
                if ($bons[$os] + $ruins[$os] > 0) {
                    $this->baixa->daBobina($businessId, $os, $material, $bons[$os] + $ruins[$os], $uso, $userId);
                }
                $this->reserva->acertar($businessId, $os, true);
                $this->anotar($businessId, $os, 'metro_da_bobina', self::br($metros[$os]).' m de '.$plano['nome'].' (previsto '.self::br($o['previsto']).' m)', $uso, $userId);
            }
            if ($sobra > 0 && ($d['guardar_sobra'] ?? false) && $this->recursos->ligado($businessId, 'retalhos')) {
                // Sem OS de origem: esta sobra continua no saldo, e a peça que sair dela tira material como as outras.
                $retalho = $this->retalhos->guardar($businessId, $material, $largura / 1000, $sobra / 1000, $d['onde'] ?? null, null, $userId);
                DB::table('comvis_bobina_usos')->where('business_id', $businessId)->where('id', $uso)->update(['retalho_id' => $retalho->id]);
            }

            return $uso;
        });
    }

    /** Digitou errado: o material volta ao lote e ao saldo, de todas as OS da impressão, uma vez só. */
    public function desfazer(int $businessId, int $usoId, ?int $userId): void
    {
        $lista = DB::table('comvis_bobina_usos_os')->where('business_id', $businessId)->where('uso_id', $usoId)->orderBy('os_id')->pluck('os_id')->map(fn ($o) => (int) $o)->all();
        DB::transaction(function () use ($businessId, $usoId, $userId, $lista): void {
            $abertas = DB::table('comvis_os')->where('business_id', $businessId)->whereIn('id', $lista)->orderBy('id')->lockForUpdate()->get(['id', 'numero', 'status_etapa']);
            $uso = DB::table('comvis_bobina_usos')->where('business_id', $businessId)->where('id', $usoId)->lockForUpdate()->first()
                ?? throw (new ModelNotFoundException)->setModel('comvis_bobina_usos', [$usoId]);
            if ($uso->desfeito_em !== null) {
                throw new \DomainException('Este registro já foi desfeito.');
            }
            $presa = $abertas->first(fn ($o) => in_array($o->status_etapa, self::ENCERRADAS, true));
            if ($presa !== null) {
                throw new \DomainException('A '.NumeroDaOs::com($presa->numero).' já está '.($presa->status_etapa === 'concluida' ? 'entregue' : 'cancelada').' e usou esta impressão: não dá mais para desfazer.');
            }
            $this->baixa->devolverDaBobina($businessId, $usoId);
            DB::table('comvis_bobina_usos')->where('business_id', $businessId)->where('id', $usoId)->update(['desfeito_em' => now(), 'desfeito_por' => $userId, 'updated_at' => now()]);
            if ($uso->retalho_id !== null) { // a que ninguém usou sai da lista de sobras
                DB::table('comvis_retalhos')->where('business_id', $businessId)->where('id', $uso->retalho_id)->whereNull('baixado_em')->update(['baixado_em' => now(), 'updated_at' => now()]);
            }
            foreach ($lista as $os) {
                $this->reserva->acertar($businessId, $os);
                $this->anotar($businessId, $os, 'metro_desfeito', 'O material voltou para o estoque', $usoId, $userId);
            }
        });
    }

    /**
     * O que a ficha mostra: o que há para confirmar e o que já foi confirmado, previsto contra real. Só lê.
     *
     * @return array<string, mixed>|null null = função desligada
     */
    public function daOs(int $businessId, int $osId, bool $veCusto): ?array
    {
        if (! $this->ligada($businessId)) {
            return null;
        }
        $aberta = ! in_array(DB::table('comvis_os')->where('business_id', $businessId)->where('id', $osId)->value('status_etapa'), [null, ...self::ENCERRADAS], true);
        $confirmar = [];
        foreach ($aberta ? array_filter($this->baixa->bobinas($businessId, $osId), fn (array $b) => $b['area'] > 0) : [] as $material => $b) {
            $juntas = $this->plano($businessId, $osId, $material, $this->arranjo($businessId, $osId, $material));
            $so = $this->plano($businessId, $osId, $material, null);
            $confirmar[] = ['material_id' => $material, 'material' => $b['nome'], 'largura_m' => $b['largura_m'], 'previsto_m' => (float) (array_sum(array_column($juntas['os'], 'previsto')) / 1000),
                'previsto_so_esta_m' => (float) (array_sum(array_column($so['os'], 'previsto')) / 1000),
                'os' => DB::table('comvis_os')->where('business_id', $businessId)->whereIn('id', array_keys($juntas['os']))->orderBy('id')->get(['id', 'numero'])->map(fn ($o) => ['id' => (int) $o->id, 'numero' => (string) $o->numero])->all()];
        }
        $custos = DB::table('comvis_consumos')->where('business_id', $businessId)->where('os_id', $osId)->where('origem', 'like', 'bobina:%')->pluck('custo', 'origem');

        return ['confirmar' => $confirmar, 'motivos' => NumerosDaProducao::MOTIVOS, 'guarda_sobra' => $this->recursos->ligado($businessId, 'retalhos'),
            'usos' => self::valendo($businessId)->where('x.os_id', $osId)->join('comvis_materiais as m', fn ($j) => $j->on('m.id', '=', 'u.material_id')->on('m.business_id', '=', 'u.business_id'))->orderBy('u.id')
                ->get(['u.*', 'm.nome', 'x.metros_previstos as previsto', 'x.metros as real', 'x.m2'])
                ->map(function ($u) use ($businessId, $aberta, $custos, $veCusto): array {
                    $dif = self::mil($u->real) - self::mil($u->previsto);

                    return ['id' => (int) $u->id, 'material' => (string) $u->nome, 'previsto_m' => (float) $u->previsto, 'real_m' => (float) $u->real, 'diferenca_m' => (float) ($dif / 1000),
                        'diferenca_pct' => self::mil($u->previsto) > 0 ? round($dif / self::mil($u->previsto) * 100, 1) : null, 'm2' => (float) $u->m2,
                        'custo' => $veCusto ? round((float) ($custos['bobina:'.$u->id] ?? 0), 2) : null, 'impressao_m' => (float) $u->metros_usados, 'perdidos_m' => (float) $u->metros_perdidos, 'motivo' => $u->refugo_motivo,
                        'juntas' => DB::table('comvis_bobina_usos_os')->where('business_id', $businessId)->where('uso_id', $u->id)->count(), 'lote' => $u->lote, 'sobra_m' => $u->sobra_m === null ? null : (float) $u->sobra_m,
                        'sobra_esperada_m' => $u->sobra_esperada_m === null ? null : (float) $u->sobra_esperada_m, 'quando' => Carbon::parse($u->created_at)->toIso8601String(), 'pode_desfazer' => $aberta];
                })->all()];
    }

    /**
     * O que falta fazer e o previsto de cada OS que imprime junto, em milésimos. A OS do arranjo que já terminou este
     * material, ou já foi encerrada, fica de fora.
     *
     * @param  array{id: int, os: array<int, float>}|null  $arranjo
     * @return array{nome: string, largura: int, arranjo_id: int|null, os: array<int, array{area: int, previsto: int}>}
     */
    private function plano(int $businessId, int $osId, int $material, ?array $arranjo): array
    {
        $ids = $arranjo === null ? [$osId] : array_keys($arranjo['os']);
        $vivas = DB::table('comvis_os')->where('business_id', $businessId)->whereIn('id', $ids)->whereNull('deleted_at')->whereNotIn('status_etapa', self::ENCERRADAS)->orderBy('id')->pluck('id')->map(fn ($i) => (int) $i)->all();
        if (! in_array($osId, $vivas, true)) {
            throw new \DomainException('A OS está encerrada.');
        }
        $daOs = $this->baixa->bobinas($businessId, $osId)[$material] ?? throw new \DomainException('Este material não é de bobina ou não controla estoque. Confira a largura da bobina e o produto dele em Materiais.');
        if ($daOs['area'] <= 0) {
            throw new \DomainException('O material desta OS já saiu do estoque. Se o metro foi digitado errado, desfaça o registro.');
        }
        $largura = self::mil($daOs['largura_m']);
        $os = [];
        foreach ($vivas as $id) {
            $b = $id === $osId ? $daOs : ($this->baixa->bobinas($businessId, $id)[$material] ?? null);
            if ($b === null || $b['area'] <= 0) {
                continue;
            }
            $os[$id] = ['area' => $b['area'], 'previsto' => $arranjo === null
                ? intdiv($b['sai'] * 1000 + $largura - 1, $largura)
                : (int) round($arranjo['os'][$id] * 1000 * $b['area'] / max(1, $b['total']))];
        }

        return ['nome' => $daOs['nome'], 'largura' => $largura, 'arranjo_id' => $arranjo['id'] ?? null, 'os' => $os];
    }

    /** @return array{id: int, os: array<int, float>}|null */
    private function arranjo(int $businessId, int $osId, int $material): ?array
    {
        return app()->bound(ArranjosDaBobina::class) ? app(ArranjosDaBobina::class)->daOs($businessId, $osId, $material) : null;
    }

    /**
     * Divide pela área; o resto da divisão fica na última, para a soma fechar. Quem divide ao menos a área total dá a cada
     * OS ao menos a área dela.
     *
     * @param  non-empty-array<int, int>  $areas
     * @return array<int, int>
     */
    private static function dividir(int $total, array $areas): array
    {
        $soma = array_sum($areas);
        $partes = array_map(fn (int $a) => intdiv($total * $a, $soma), $areas);
        $partes[array_key_last($areas)] += $total - array_sum($partes);

        return $partes;
    }

    private function anotar(int $businessId, int $osId, string $tipo, string $motivo, int $usoId, ?int $userId): void
    {
        MudancaDaOs::create(['business_id' => $businessId, 'os_id' => $osId, 'tipo' => $tipo, 'responsavel' => 'grafica', 'motivo' => mb_substr($motivo, 0, 500), 'valor_cobrar' => 0, 'dados_json' => ['uso_id' => $usoId], 'user_id' => $userId]);
    }

    private function existe(int $businessId, int $osId): void
    {
        DB::table('comvis_os')->where('business_id', $businessId)->where('id', $osId)->whereNull('deleted_at')->exists() || throw (new ModelNotFoundException)->setModel(Os::class, [$osId]);
    }

    /** Metros × largura, os dois em milímetros, em milésimos de m². */
    private static function m2(int $metros, int $largura): int
    {
        return intdiv($metros * $largura + 500, 1000);
    }

    private static function mil(mixed $v): int
    {
        return (int) round((float) $v * 1000);
    }

    private static function dec(int $mil): string
    {
        return sprintf('%d.%03d', intdiv($mil, 1000), $mil % 1000);
    }

    private static function br(int $mil): string
    {
        return rtrim(rtrim(number_format($mil / 1000, 3, ',', '.'), '0'), ',');
    }
}
