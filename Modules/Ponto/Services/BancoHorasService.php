<?php

namespace Modules\Ponto\Services;

use App\Util\OtelHelper;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Ponto\Entities\ApuracaoDia;
use Modules\Ponto\Entities\BancoHorasMovimento;
use Modules\Ponto\Entities\BancoHorasSaldo;
use Modules\Ponto\Entities\Colaborador;
use Modules\Ponto\Services\ParametrosDaEmpresa;

class BancoHorasService
{
    /**
     * Credita ou debita minutos, atualizando saldo e registrando ledger.
     */
    public function movimentar(
        int $colaboradorId,
        int $businessId,
        int $minutos,
        string $tipo,
        int $usuarioId,
        Carbon $dataReferencia = null,
        ?int $apuracaoDiaId = null,
        ?string $intercorrenciaId = null,
        ?string $observacao = null,
        float $multiplicador = 1.0
    ): BancoHorasMovimento {
        // D9.a OTel — ledger banco horas (CLT Art. 59 §2º). PII: só employee_id
        // numérico, sem CPF/PIS. observacao NÃO entra (pode conter dados livres).
        return OtelHelper::span('ponto.banco_horas.movimentar', [
            'module'        => 'Ponto',
            'business_id'   => $businessId,
            'employee_id'   => $colaboradorId,
            'tipo'          => $tipo,
            'minutos'       => $minutos,
            'multiplicador' => $multiplicador,
        ], function () use (
            $colaboradorId, $businessId, $minutos, $tipo, $usuarioId,
            $dataReferencia, $apuracaoDiaId, $intercorrenciaId, $observacao, $multiplicador
        ) {
        return DB::transaction(function () use (
            $colaboradorId, $businessId, $minutos, $tipo, $usuarioId,
            $dataReferencia, $apuracaoDiaId, $intercorrenciaId, $observacao, $multiplicador
        ) {
            $saldo = BancoHorasSaldo::lockForUpdate()
                ->firstOrCreate(
                    ['colaborador_config_id' => $colaboradorId],
                    ['business_id' => $businessId, 'saldo_minutos' => 0]
                );

            $minutosEfetivos = (int) round($minutos * $multiplicador);
            $saldo->saldo_minutos += $minutosEfetivos;
            $saldo->ultima_movimentacao = $dataReferencia ?? now()->toDateString();
            $saldo->save();

            return BancoHorasMovimento::create([
                'business_id'             => $businessId,
                'colaborador_config_id'   => $colaboradorId,
                'data_referencia'         => $dataReferencia ?? now()->toDateString(),
                'tipo'                    => $tipo,
                'minutos'                 => $minutosEfetivos,
                'multiplicador'           => $multiplicador,
                'saldo_posterior_minutos' => $saldo->saldo_minutos,
                'apuracao_dia_id'         => $apuracaoDiaId,
                'intercorrencia_id'       => $intercorrenciaId,
                'observacao'              => $observacao,
                'usuario_id'              => $usuarioId,
                'created_at'              => now(),
            ]);
        });
        }); // fecha OtelHelper::span outer
    }

    /**
     * Leva o crédito ou o débito do dia apurado para o saldo, quando a empresa ligou
     * `banco_horas.lancar_do_ponto` (nasce desligado).
     *
     * O movimento não se apaga: apurar o dia de novo lança só a diferença entre o que o dia dá
     * agora e o que já foi lançado para ele. Apurar duas vezes sem mudança não lança nada.
     */
    public function lancarDia(ApuracaoDia $dia, Colaborador $colaborador): ?BancoHorasMovimento
    {
        $biz = (int) $dia->business_id;
        if (! app(ParametrosDaEmpresa::class)->valor($biz, 'banco_horas.lancar_do_ponto', false)) {
            return null;
        }

        return DB::transaction(function () use ($dia, $colaborador, $biz) {
            // Trava o dia: duas apurações ao mesmo tempo não lançam a mesma diferença.
            DB::table('ponto_apuracao_dia')->where('business_id', $biz)->where('id', $dia->id)->lockForUpdate()->first();

            $jaLancado = (int) DB::table('ponto_banco_horas_movimentos')
                ->where('business_id', $biz)
                ->where('apuracao_dia_id', $dia->id)
                ->sum('minutos');
            $doDia = $colaborador->usa_banco_horas
                ? (int) $dia->banco_horas_credito_minutos - (int) $dia->banco_horas_debito_minutos : 0;
            $diferenca = $doDia - $jaLancado;
            if ($diferenca === 0) {
                return null;
            }

            return $this->movimentar(
                (int) $colaborador->id,
                $biz,
                $diferenca,
                $diferenca > 0 ? BancoHorasMovimento::TIPO_CREDITO : BancoHorasMovimento::TIPO_DEBITO,
                $this->usuarioDoSistema($biz),
                Carbon::parse($dia->data->toDateString()),
                (int) $dia->id,
                null,
                $jaLancado === 0 ? 'Lançado pela apuração do dia.' : 'Diferença da nova apuração do dia.'
            );
        });
    }

    /** Lançamento automático sai em nome do dono da empresa: a coluna exige um usuário que existe. */
    private function usuarioDoSistema(int $businessId): int
    {
        return (int) DB::table('business')->where('id', $businessId)->value('owner_id');
    }

    public function ajustarManual(int $colaboradorId, int $minutos, string $observacao, int $usuarioId): BancoHorasMovimento
    {
        $saldo = BancoHorasSaldo::where('colaborador_config_id', $colaboradorId)->firstOrFail();

        return $this->movimentar(
            $colaboradorId,
            $saldo->business_id,
            $minutos,
            BancoHorasMovimento::TIPO_AJUSTE,
            $usuarioId,
            null,
            null,
            null,
            $observacao
        );
    }

    /**
     * Crédito que passou do prazo de compensação sai do saldo, nas empresas que ligaram
     * `banco_horas.vence_no_prazo` (nasce desligado; o prazo é `banco_horas.prazo_compensacao_meses`).
     *
     * Vencer não é perder: hora não compensada no prazo é hora extra a pagar (CLT art. 59, §§ 2º e 5º).
     * O movimento EXPIRACAO guarda os minutos, e o resumo da folha os mostra como banco vencido a pagar.
     *
     * Do crédito mais antigo para o mais novo: o que já foi usado (débito, pagamento, vencimento)
     * consome primeiro o crédito antigo; vence só o que sobrou dele, nunca mais do que o saldo.
     * Rodar de novo não vence nada em dobro, porque o vencido também consome.
     *
     * @return int minutos vencidos agora
     */
    /**
     * @param  int|null  $businessId  Só esta empresa; nulo = todas.
     * @param  bool  $ensaio  Prévia antes de a empresa ligar a regra: vence mesmo com
     *                        `banco_horas.vence_no_prazo` desligado. Quem chama desfaz a transação
     *                        (`ponto:vencer-banco-horas --dry-run`); a rotina agendada nunca passa true.
     */
    public function expirarSaldosAntigos(?int $businessId = null, bool $ensaio = false): int
    {
        // D9.a Wave 16 OTel — rotina da madrugada, uma empresa de cada vez.
        return OtelHelper::span('ponto.banco_horas.expirar_saldos', [
            'module' => 'Ponto',
        ], function () use ($businessId, $ensaio) {
            $parametros = app(ParametrosDaEmpresa::class);
            $total = $pessoas = 0;

            // SUPERADMIN: rotina sem sessão; cada consulta abaixo leva o business_id do saldo.
            $saldos = DB::table('ponto_banco_horas_saldo')->where('saldo_minutos', '>', 0)
                ->when($businessId !== null, fn ($q) => $q->where('business_id', $businessId))
                ->orderBy('id')->get(['colaborador_config_id', 'business_id']);
            foreach ($saldos as $s) {
                $biz = (int) $s->business_id;
                if (! $ensaio && ! $parametros->valor($biz, 'banco_horas.vence_no_prazo', false)) {
                    continue;
                }
                $venceu = $this->vencer($biz, (int) $s->colaborador_config_id, (int) $parametros->valor($biz, 'banco_horas.prazo_compensacao_meses', 6));
                $total += $venceu;
                $pessoas += $venceu > 0 ? 1 : 0;
            }

            // D9.b — só números somados, sem dado de pessoa.
            \Illuminate\Support\Facades\Log::info('ponto.banco_horas.expirar_saldos.concluido', [
                'business_id'             => $businessId,
                'ensaio'                  => $ensaio,
                'colaboradores_afetados'  => $pessoas,
                'total_minutos_expirados' => $total,
            ]);

            return $total;
        });
    }

    private function vencer(int $biz, int $colaboradorId, int $prazoMeses): int
    {
        return DB::transaction(function () use ($biz, $colaboradorId, $prazoMeses) {
            // Trava o saldo: duas rotinas ao mesmo tempo não vencem o mesmo crédito.
            $saldo = (int) DB::table('ponto_banco_horas_saldo')->where('business_id', $biz)
                ->where('colaborador_config_id', $colaboradorId)->lockForUpdate()->value('saldo_minutos');
            $corte = now()->subMonthsNoOverflow($prazoMeses)->toDateString();
            $movimentos = fn () => DB::table('ponto_banco_horas_movimentos')->where('business_id', $biz)->where('colaborador_config_id', $colaboradorId);

            $antigo = (int) $movimentos()->where('minutos', '>', 0)->where('data_referencia', '<', $corte)->sum('minutos');
            $usado = -(int) $movimentos()->where('minutos', '<', 0)->sum('minutos');
            $vence = min($saldo, $antigo - $usado);
            if ($vence <= 0) {
                return 0;
            }

            $this->movimentar(
                $colaboradorId,
                $biz,
                -$vence,
                BancoHorasMovimento::TIPO_EXPIRACAO,
                $this->usuarioDoSistema($biz),
                now()->startOfDay(),
                null,
                null,
                "Passou do prazo de {$prazoMeses} meses sem compensar: a pagar na folha."
            );

            return $vence;
        });
    }

    /**
     * Saldo atual em minutos.
     */
    public function saldoAtual(int $colaboradorId): int
    {
        return BancoHorasSaldo::where('colaborador_config_id', $colaboradorId)->value('saldo_minutos') ?? 0;
    }
}
