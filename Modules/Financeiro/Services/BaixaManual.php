<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use App\Services\Sells\PagamentoDaVendaPeloFinanceiro;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Financeiro\Models\Concerns\BusinessScopeImpl;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloBaixa;
use Modules\Financeiro\Services\Recursos\AlcadaDePagamento;
use Modules\Financeiro\Services\Recursos\MesFechado;

/**
 * Receber ou pagar uma conta no Financeiro, inteira ou em parte: a receita que morava na Visão Unificada e que a
 * conciliação passou a usar também (US-FIN-099).
 *
 * Em parte, um lançamento FILHO nasce quitado com o valor pago e o original segue com o que falta (Wagner 2026-06-04).
 * `valor_baixa` é sempre o principal; o dinheiro que andou é principal + juros + multa − desconto.
 */
final class BaixaManual
{
    private const EM_PARTE = 'Baixa parcial de ';

    public function __construct(private readonly LancamentoDeTitulo $lancamento, private readonly RateioService $rateio)
    {
    }

    /**
     * Chamar dentro da transação, com o título lido com trava. Recusa vira DomainException, com a frase para a tela.
     *
     * @param  float|null  $informado  principal; null = tudo o que está em aberto; acima do aberto fica no aberto
     * @param  array{juros?: float, multa?: float, desconto?: float}  $acrescimos
     * @param  string  $nota  acrescentada à observação da baixa
     * @param  string|null  $pagoAte  a multa e os juros do atraso ficam acertados até este dia (regra da loja, `RecebimentoComAcrescimo`)
     * @return array{valor: float, restante: float, parcial: bool, baixa: TituloBaixa}
     */
    public function gravar(Titulo $titulo, int $contaId, ?float $informado, string $meio, string $data, int $userId, string $chave = '', array $acrescimos = [], string $observacao = 'Baixa via Visão Unificada', string $nota = '', ?string $pagoAte = null): array
    {
        if (in_array($titulo->status, ['quitado', 'cancelado'], true)) {
            throw new \DomainException('Titulo ja '.$titulo->status.'. Nao pode receber baixa.');
        }
        if (($bloqueio = $titulo->bloqueioDePagamento()) !== null) {
            throw new \DomainException($bloqueio);
        }
        $aberto = (float) $titulo->valor_aberto;
        if ($aberto < 0.005) {
            throw new \DomainException('Este lançamento não tem valor em aberto.');
        }
        $valor = $informado === null ? $aberto : min($informado, $aberto);
        $restante = round($aberto - $valor, 2);
        $parcial = $restante > 0.001;
        if ($parcial && ($inteiro = $titulo->bloqueioDeBaixaParcial()) !== null) {
            throw new \DomainException($inteiro);
        }
        $extra = array_map(fn ($v) => round(max(0.0, (float) $v), 2), $acrescimos + ['juros' => 0.0, 'multa' => 0.0, 'desconto' => 0.0]);
        if ($extra['desconto'] > round($valor, 2)) {
            throw new \DomainException('O desconto não pode passar do valor da conta.');
        }

        $dono = $titulo;
        if ($parcial) {
            $paiNumero = (string) $titulo->getAttribute('numero');
            $observacao = self::EM_PARTE.$paiNumero;
            $dono = $titulo->replicate(['conferido_by', 'conferido_at', 'aprovacao_status']);
            $dono->fill([
                'numero' => $this->lancamento->proximoNumero((int) $titulo->business_id, (string) $titulo->tipo),
                'status' => 'quitado',
                'valor_total' => $valor,
                'valor_aberto' => 0,
                'origem' => 'manual', // derivado do split (origem_id null evita colisão UNIQUE)
                'origem_id' => null,
                'titulo_pai_id' => $titulo->id,
                'forma_pagamento' => $meio,
                'conta_bancaria_id' => $contaId,
                'observacoes' => $observacao,
                'created_by' => $userId,
                'updated_by' => $userId,
            ]);
            if ($pagoAte !== null) {
                RecebimentoComAcrescimo::marcarPagoAte($titulo, $dono, $pagoAte);
            }
            MesFechado::pagando(fn () => $dono->save()); // recebimento de hoje de uma conta antiga
        }

        $baixa = TituloBaixa::create([
            'business_id' => $titulo->business_id,
            'titulo_id' => $dono->id,
            'conta_bancaria_id' => $contaId,
            'valor_baixa' => $valor,
            'data_baixa' => $data,
            'meio_pagamento' => $meio,
            'idempotency_key' => $chave !== '' ? $chave : (string) Str::uuid(),
            'observacoes' => $observacao.$nota,
            'created_by' => $userId,
        ] + $extra);

        if ($parcial) {
            // Reduz o original pelo que saiu para o filho. O total desce só o valor recebido agora: com um pagamento
            // anterior já baixado neste título, levá-lo ao restante faria esse pagamento contar outra vez no próximo
            // recálculo (US-FIN-096).
            MesFechado::pagando(fn () => $titulo->fill(['valor_total' => round((float) $titulo->valor_total - $valor, 2), 'valor_aberto' => $restante])->save());
            $this->rateio->separar($titulo, $dono);
        } else {
            $titulo->fill(['valor_aberto' => 0, 'status' => 'quitado'])->save();
        }

        return ['valor' => $valor, 'restante' => $restante, 'parcial' => $parcial, 'baixa' => $baixa];
    }

    /**
     * Estorna uma baixa: nasce a linha contrária (nada se apaga) e a conta volta a ficar em aberto. Repetir não faz nada.
     * Chamar dentro da transação.
     */
    public function estornar(int $businessId, int $baixaId, int $userId, string $motivo): bool
    {
        // SUPERADMIN: a empresa vem do chamador e filtra as duas leituras.
        $baixa = TituloBaixa::withoutGlobalScope(BusinessScopeImpl::class)->where('business_id', $businessId)->find($baixaId);
        if ($baixa === null) {
            return false;
        }
        // A conta original primeiro, na mesma ordem de quem baixa em partes: dois pedidos não se travam.
        $pai = DB::table('fin_titulos')->where('business_id', $businessId)->where('id', $baixa->titulo_id)->value('titulo_pai_id');
        if ($pai !== null) {
            Titulo::withoutGlobalScope(BusinessScopeImpl::class)->where('business_id', $businessId)->lockForUpdate()->find($pai);
        }
        $titulo = Titulo::withoutGlobalScope(BusinessScopeImpl::class)->where('business_id', $businessId)->lockForUpdate()->findOrFail($baixa->titulo_id);
        if (DB::table('fin_titulo_baixas')->where('business_id', $businessId)->where('estorno_de_id', $baixa->id)->exists()) {
            return false;
        }
        TituloBaixa::create([
            'business_id' => $businessId,
            'titulo_id' => $titulo->id,
            'conta_bancaria_id' => $baixa->conta_bancaria_id,
            'valor_baixa' => -1 * (float) $baixa->valor_baixa,
            'juros' => -1 * (float) $baixa->juros,
            'multa' => -1 * (float) $baixa->multa,
            'desconto' => -1 * (float) $baixa->desconto,
            'data_baixa' => now()->toDateString(),
            'meio_pagamento' => $baixa->meio_pagamento,
            'idempotency_key' => (string) Str::uuid(),
            'estorno_de_id' => $baixa->id,
            'observacoes' => $motivo,
            'created_by' => $userId,
        ]);
        // Pedaço de um recebimento com multa e juros: a parcela de onde saiu volta a dever desde a data de antes.
        $meta = (array) ($titulo->metadata ?? []);
        if (isset($meta[RecebimentoComAcrescimo::ANTES]) && $titulo->titulo_pai_id !== null) {
            // SUPERADMIN: a parcela de origem, com a empresa do chamador explícita.
            $pai = Titulo::withoutGlobalScope(BusinessScopeImpl::class)->where('business_id', $businessId)->lockForUpdate()->find($titulo->titulo_pai_id);
            if ($pai !== null) {
                RecebimentoComAcrescimo::desmarcarPagoAte($pai, $titulo);
            }
            unset($meta[RecebimentoComAcrescimo::ANTES]);
            $titulo->metadata = $meta;
        }
        app(TituloAutoService::class)->recalcularTitulo($titulo);
        $this->juntarAoOriginal($titulo->refresh(), $userId, Str::after($motivo, 'Desfeita: '));

        return true;
    }

    /**
     * O pedaço pago em partes que deixou de estar pago volta para a conta de onde saiu, e some da lista. Sem isso ele
     * seguiria a receber ao lado da original, e quem recebesse a venda inteira por outra tela deixaria o pedaço em
     * aberto, cobrável de novo.
     */
    public function juntarAoOriginal(Titulo $filho, int $userId, string $motivo = ''): void
    {
        $baixas = TituloBaixa::withoutGlobalScope(BusinessScopeImpl::class)->where('business_id', $filho->business_id)->where('titulo_id', $filho->id);
        if ($filho->titulo_pai_id === null || $filho->origem !== 'manual' || ! str_starts_with((string) $filho->observacoes, self::EM_PARTE)
            || in_array($filho->status, ['quitado', 'cancelado'], true) || TituloBaixa::semEstornadas($baixas)->exists()) {
            return;
        }
        // SUPERADMIN: a empresa é a do pedaço.
        $pai = Titulo::withoutGlobalScope(BusinessScopeImpl::class)->where('business_id', $filho->business_id)->lockForUpdate()->find($filho->titulo_pai_id);
        if ($pai === null || $pai->status === 'cancelado') {
            return;
        }
        AlcadaDePagamento::jaSaiu(fn () => MesFechado::pagando(function () use ($pai, $filho, $userId): void {
            $aberto = round((float) $pai->valor_aberto + (float) $filho->valor_aberto, 2);
            $total = round((float) $pai->valor_total + (float) $filho->valor_total, 2);
            $pai->fill(['valor_total' => $total, 'valor_aberto' => $aberto, 'status' => $aberto + 0.004 < $total ? 'parcial' : 'aberto', 'updated_by' => $userId])->save();
            $filho->fill(['status' => 'cancelado', 'observacoes' => $filho->observacoes.' · desfeita: o valor voltou para '.$pai->getAttribute('numero'), 'updated_by' => $userId])->save();
        }));
        $this->rateio->juntar($pai, $filho);
        // O pedaço some da lista: é nesta conta que a pessoa vai procurar o que foi desfeito, e por quê.
        if ($quem = User::find($userId)) {
            EstornoDeBaixa::historico($pai, $quem, 'Voltaram '.self::reais((float) $filho->valor_total).' da '.$filho->getAttribute('numero').($motivo !== '' ? '. Motivo: '.$motivo : ''));
        }
    }

    private static function reais(float $v): string
    {
        return 'R$ '.number_format($v, 2, ',', '.');
    }

    /** A venda, a compra ou a despesa de cada conta acompanha a baixa. Depois de gravada; falha aqui não desfaz nada. */
    public function acertarOrigem(int $businessId, int ...$tituloIds): void
    {
        foreach ($tituloIds as $id) {
            try {
                app(PagamentoDaVendaPeloFinanceiro::class)->sincronizarDoTitulo($businessId, $id);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
