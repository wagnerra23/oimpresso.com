<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use App\Contracts\Producao\ProgramacaoDaOs;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\MudancaDaOs;
use Modules\ComunicacaoVisual\Entities\Os;

/**
 * Cancelar a OS com a produção começada (US-COMVIS-026): mostra o que já foi gasto e guarda quanto cobrar.
 *
 * Prévia (só leitura, em centavos inteiros):
 *   gasto     = custo real da OS até agora (material impresso + máquina + pessoa + terceiros, do pós-cálculo)
 *   feito     = valor da OS × m² impresso ÷ m² vendido, no máximo o valor da OS
 *   sugestão  = o maior dos dois, no máximo o valor da OS
 * Quem cancela decide o valor (0 até o valor da OS); a sugestão não é gravada sozinha. O valor fica no histórico
 * da OS como "a cobrar" e o valor da OS não muda. Com "saldo_da_os" ligada, o que o cliente já pagou é confrontado com ele:
 * sobra vira "a devolver" e falta continua a receber (SaldoDaOs). Com a venda da OS ligada (US-COMVIS-084), o valor vira uma
 * venda; se ela não puder nascer, a OS não é cancelada e a tela diz por quê. Nota e boleto não saem daqui.
 *
 * Recusa: OS concluída, cancelada ou faturada; apontamento em andamento; instalação já concluída.
 * Tier 0 (ADR 0093): tudo filtra o `$businessId`.
 */
final class CancelarOs
{
    public function __construct(private readonly PosCalculoDaOs $posCalculo) {}

    /** @return array{valor_os: string, recebido: string, m2_vendido: string, m2_impresso: string, gasto: string, gasto_completo: bool, feito: string, sugestao: string, instalacoes: int} */
    public function previa(int $businessId, int $osId): array
    {
        $os = $this->os($businessId, $osId, false);
        $this->exigirCancelavel($businessId, $os);
        $pc = $this->posCalculo->daOs($businessId, $osId) ?? throw (new ModelNotFoundException)->setModel(Os::class, [$osId]);

        $valor = self::cent($os->valor_total);
        $vendido = self::mil((string) DB::table('comvis_os_itens')->where('business_id', $businessId)->where('os_id', $osId)->sum('area_m2'));
        $impresso = self::mil((string) $pc['m2_impresso']);
        $feito = $vendido > 0 ? min($valor, intdiv(2 * $valor * $impresso + $vendido, 2 * $vendido)) : 0;
        $gasto = 0;
        foreach (['material', 'maquina', 'pessoa', 'terceiros'] as $parte) {
            $gasto += self::cent($pc['real'][$parte] ?? '0');
        }

        return [
            'valor_os' => self::reais($valor),
            // US-COMVIS-081: o que o cliente já pagou; a tela mostra quanto sobra para devolver.
            'recebido' => self::reais(self::cent(DB::table('comvis_recebimentos')->where('business_id', $businessId)->where('os_id', $osId)->whereNull('desfeito_em')->sum('valor'))),
            'm2_vendido' => sprintf('%d.%03d', intdiv($vendido, 1000), $vendido % 1000),
            'm2_impresso' => (string) $pc['m2_impresso'],
            'gasto' => self::reais($gasto),
            // Sem custo do m² no orçamento, o material impresso fica fora da conta: a tela avisa.
            'gasto_completo' => $pc['real']['material'] !== null || $impresso === 0,
            'feito' => self::reais($feito),
            'sugestao' => self::reais(min($valor, max($feito, $gasto))),
            'instalacoes' => $this->instalacoesAbertas($businessId, $osId)->count(),
        ];
    }

    public function cancelar(int $businessId, int $osId, string $motivo, string $responsavel, string|int|float $valorCobrar, ?int $userId): Os
    {
        $motivo = trim($motivo);
        if ($motivo === '') {
            throw new \DomainException('Conte o motivo do cancelamento.');
        }
        if (! in_array($responsavel, ['cliente', 'grafica'], true)) {
            throw new \DomainException('Diga se quem cancelou foi o cliente ou a gráfica.');
        }

        return DB::transaction(function () use ($businessId, $osId, $motivo, $responsavel, $valorCobrar, $userId) {
            $os = $this->os($businessId, $osId, true);
            $previa = $this->previa($businessId, $osId);
            $cobrar = self::cent(number_format((float) $valorCobrar, 2, '.', ''));
            if ($cobrar < 0 || $cobrar > self::cent($os->valor_total)) {
                throw new \DomainException('O valor a cobrar vai de zero até o valor da OS.');
            }
            if (app()->bound(ProgramacaoDaOs::class)) {
                app(ProgramacaoDaOs::class)->cancelar($businessId, PosCalculoDaOs::OS_TIPO, $osId);
            }
            $instalacoes = $this->instalacoesAbertas($businessId, $osId)->pluck('id')->all();
            DB::table('cv_instalacoes')->where('business_id', $businessId)->whereIn('id', $instalacoes)->update(['status' => 'cancelada', 'updated_at' => now()]);

            $etapa = $os->status_etapa;
            $os->forceFill(['status_etapa' => 'cancelada'])->save();
            MudancaDaOs::create([
                'business_id' => $businessId, 'os_id' => $osId, 'tipo' => 'os_cancelada', 'motivo' => mb_substr($motivo, 0, 500),
                'responsavel' => $responsavel, 'valor_cobrar' => self::reais($cobrar), 'custo' => $previa['gasto'],
                'dados_json' => ['etapa' => $etapa, 'previa' => $previa, 'instalacoes' => $instalacoes], 'user_id' => $userId,
            ]);

            $venda = app(OsViraVenda::class);
            if ($os->orcamento_id !== null && OsViraVenda::ligadoNaOs($businessId, $osId) && $venda->doCancelamento($businessId, $os) !== []) { // sem a venda, o valor a cobrar se perderia
                $venda->faturar($businessId, $osId, $userId);
            }

            return $os->refresh();
        });
    }

    private function os(int $businessId, int $osId, bool $travar): Os
    {
        $q = Os::query()->where('comvis_os.business_id', $businessId)->whereKey($osId);

        return ($travar ? $q->lockForUpdate() : $q)->first() ?? throw (new ModelNotFoundException)->setModel(Os::class, [$osId]);
    }

    private function exigirCancelavel(int $businessId, Os $os): void
    {
        if (in_array($os->status_etapa, ['concluida', 'cancelada'], true)) {
            throw new \DomainException("A ".NumeroDaOs::com($os->numero)." já está ".($os->status_etapa === 'concluida' ? 'entregue' : 'cancelada').'.');
        }
        if ($os->transaction_id !== null || \Illuminate\Support\Facades\DB::table('comvis_faturas_parciais')->where('business_id', $os->business_id)->where('os_id', $os->id)->exists()) {
            throw new \DomainException("A ".NumeroDaOs::com($os->numero)." já virou venda: cancele pela venda.");
        }
        if (DB::table('comvis_apontamentos')->where('business_id', $businessId)->where('os_id', $os->id)->whereNull('finalizado_em')->exists()) {
            throw new \DomainException('Há uma impressão em andamento nesta OS: finalize o apontamento antes de cancelar.');
        }
        if (DB::table('cv_instalacoes')->where('business_id', $businessId)->where('os_id', $os->id)->whereNull('deleted_at')->where('status', 'concluida')->exists()) {
            throw new \DomainException('Esta OS já tem instalação concluída: não dá mais para cancelar.');
        }
    }

    private function instalacoesAbertas(int $businessId, int $osId): \Illuminate\Support\Collection
    {
        return DB::table('cv_instalacoes')->where('business_id', $businessId)->where('os_id', $osId)->whereNull('deleted_at')
            ->whereNotIn('status', ['concluida', 'cancelada'])->get(['id']);
    }

    private static function cent(mixed $v): int
    {
        return (int) round(((float) $v) * 100);
    }

    private static function mil(string $v): int
    {
        return (int) round(((float) $v) * 1000);
    }

    private static function reais(int $c): string
    {
        return sprintf('%d.%02d', intdiv($c, 100), $c % 100);
    }
}
