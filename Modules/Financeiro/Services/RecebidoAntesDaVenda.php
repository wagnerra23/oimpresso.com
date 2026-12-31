<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use App\Contracts\Financeiro\RecebidoAntesDaVenda as Contrato;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Dto\NovoTituloAReceber;
use Modules\Financeiro\Models\CaixaMovimento;
use Modules\Financeiro\Models\Concerns\BusinessScopeImpl;
use Modules\Financeiro\Models\ContaBancaria;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloBaixa;
use Modules\Financeiro\Services\Recursos\GavetaDaBaixa;

/**
 * O sinal que ainda não é pagamento de venda: um título já quitado, com a baixa e a entrada no caixa no dia em que o
 * dinheiro entrou (UC-CVSDO-14). A devolução ao cliente é um título a pagar, já pago.
 *
 * Quando o valor fora de venda muda (parte entrou numa venda, ou o registro foi desfeito), a baixa é estornada e nasce outra
 * com o que sobrou, como em TituloAutoService::cancelarPagamento: nada se apaga, e a soma das baixas vivas é sempre o que
 * está fora de venda. Tier 0: empresa sempre explícita.
 */
final class RecebidoAntesDaVenda implements Contrato
{
    public function __construct(private readonly LancamentoDeTitulo $lancamento, private readonly GavetaDaBaixa $gaveta) {}

    public function acompanhar(int $businessId, string $origem, int $origemId, int $centavos, string $forma, string $dia, ?int $contatoId, string $descricao, ?int $userId, bool $virouPagamento = false): void
    {
        $gravar = fn () => DB::transaction(function () use ($businessId, $origem, $origemId, $centavos, $forma, $dia, $contatoId, $descricao, $userId) {
            $titulo = $this->lancamento->tituloDaOrigem($businessId, $origem, $origemId);
            if ($titulo === null && $centavos === 0) {
                return;
            }
            $autor = $userId ?? (int) DB::table('users')->where('business_id', $businessId)->orderBy('id')->value('id');
            $valor = self::reais(abs($centavos));
            $titulo = $titulo === null
                ? $this->lancamento->criar(['business_id' => $businessId, 'tipo' => $centavos > 0 ? 'receber' : 'pagar', 'status' => 'quitado', 'cliente_id' => $contatoId,
                    'cliente_descricao' => $contatoId === null ? null : DB::table('contacts')->where('business_id', $businessId)->where('id', $contatoId)->value('name'),
                    'valor_total' => $valor, 'valor_aberto' => 0, 'emissao' => $dia, 'vencimento' => $dia, 'competencia_mes' => substr($dia, 0, 7), 'origem' => 'manual',
                    'origem_chave' => NovoTituloAReceber::chave($origem, $origemId), 'observacoes' => $descricao,
                    // `descricao`: a lista do Financeiro diz de onde o dinheiro veio, em vez do nome do cliente duas vezes.
                    'metadata' => ['origem_tipo' => $origem, 'origem_id' => $origemId, 'descricao' => $descricao], 'created_by' => $autor])
                // SUPERADMIN: a empresa é a do pedido, e não a da sessão; o filtro é o where business_id explícito
                : Titulo::query()->withoutGlobalScope(BusinessScopeImpl::class)->where('business_id', $businessId)->lockForUpdate()->findOrFail($titulo->id);

            $viva = $this->viva($businessId, (int) $titulo->id);
            if (($viva === null ? 0 : (int) round((float) $viva->valor_baixa * 100)) === abs($centavos)) {
                return;
            }
            if ($viva !== null) {
                $this->estornar($viva, $autor);
            }
            if ($centavos === 0) {
                $titulo->fill(['status' => 'cancelado', 'valor_aberto' => $titulo->valor_total, 'observacoes' => trim($titulo->observacoes."\nSaiu daqui: entrou no pagamento da venda ou foi desfeito na OS.")])->save();

                return;
            }
            $titulo->fill(['status' => 'quitado', 'valor_total' => $valor, 'valor_aberto' => 0])->save();
            $this->baixar($titulo, $valor, MeioDaFormaDePagamento::de($businessId, $forma), $dia, $descricao, $autor);
        });
        $virouPagamento ? $this->gaveta->semMexer($gravar) : $gravar();
    }

    public function acompanha(int $businessId, string $origem, array $origemIds): bool
    {
        return DB::table('fin_titulos')->where('business_id', $businessId)->whereNull('deleted_at')->where('status', '!=', 'cancelado')->whereIn('origem_chave', array_map(fn (int $id) => NovoTituloAReceber::chave($origem, $id), $origemIds))->exists();
    }

    /** A baixa que vale: sem estorno e sem ter sido estornada. */
    private function viva(int $businessId, int $tituloId): ?TituloBaixa
    {
        // SUPERADMIN: a empresa é a do pedido, e não a da sessão; o filtro é o where business_id explícito
        $todas = TituloBaixa::query()->withoutGlobalScope(BusinessScopeImpl::class)->where('business_id', $businessId)->where('titulo_id', $tituloId)->orderByDesc('id')->get();

        return $todas->first(fn (TituloBaixa $b) => $b->estorno_de_id === null && ! $todas->contains('estorno_de_id', $b->id));
    }

    private function baixar(Titulo $titulo, string $valor, string $meio, string $dia, string $descricao, int $autor): void
    {
        $biz = (int) $titulo->business_id;
        // SUPERADMIN: a empresa é a do título; o filtro é o where business_id explícito
        $conta = ContaBancaria::query()->withoutGlobalScope(BusinessScopeImpl::class)->where('business_id', $biz)->orderByDesc('ativo_para_boleto')->orderBy('id')->value('id');
        $baixa = TituloBaixa::query()->withoutGlobalScope(BusinessScopeImpl::class)->create(['business_id' => $biz, 'titulo_id' => $titulo->id, 'conta_bancaria_id' => $conta, 'valor_baixa' => $valor,
            'data_baixa' => $dia, 'meio_pagamento' => $meio, 'idempotency_key' => $this->chave($titulo), 'observacoes' => $descricao, 'created_by' => $autor]);
        $this->mover($baixa, $titulo->tipo === 'receber' ? 'entrada' : 'saida', $dia, ($titulo->tipo === 'receber' ? 'Recebimento ' : 'Pagamento ').$titulo->numero.' — '.$descricao, $autor);
    }

    private function estornar(TituloBaixa $viva, int $autor): void
    {
        $hoje = now(config('app.timezone'))->toDateString();
        // SUPERADMIN: o estorno é da empresa da baixa original
        $estorno = TituloBaixa::query()->withoutGlobalScope(BusinessScopeImpl::class)->create(['business_id' => $viva->business_id, 'titulo_id' => $viva->titulo_id, 'conta_bancaria_id' => $viva->conta_bancaria_id,
            'valor_baixa' => -1 * (float) $viva->valor_baixa, 'data_baixa' => $hoje, 'meio_pagamento' => $viva->meio_pagamento, 'idempotency_key' => mb_substr("rav_e{$viva->id}", 0, 36),
            'estorno_de_id' => $viva->id, 'observacoes' => 'Estorno: o valor mudou de lugar ou foi desfeito na OS', 'created_by' => $autor]);
        $this->mover($estorno, 'ajuste', $hoje, 'Estorno da baixa #'.$viva->id, $autor, abs((float) $viva->valor_baixa));
    }

    private function mover(TituloBaixa $baixa, string $tipo, string $dia, string $descricao, int $autor, ?float $valor = null): void
    {
        // SUPERADMIN: o movimento é da empresa da baixa
        CaixaMovimento::query()->withoutGlobalScope(BusinessScopeImpl::class)->create(['business_id' => $baixa->business_id, 'conta_bancaria_id' => $baixa->conta_bancaria_id, 'tipo' => $tipo,
            'valor' => $valor ?? $baixa->valor_baixa, 'data' => $dia, 'saldo_apos' => 0, 'origem_tipo' => 'titulo_baixa', 'origem_id' => $baixa->id, 'descricao' => mb_substr($descricao, 0, 255), 'created_by' => $autor]);
    }

    /** Uma por baixa do mesmo título: a segunda só nasce depois do estorno da primeira. */
    private function chave(Titulo $titulo): string
    {
        // SUPERADMIN: conta só as baixas deste título
        $n = TituloBaixa::query()->withoutGlobalScope(BusinessScopeImpl::class)->where('business_id', $titulo->business_id)->where('titulo_id', $titulo->id)->count();

        return mb_substr("rav_{$titulo->id}_{$n}", 0, 36);
    }

    private static function reais(int $c): string
    {
        return sprintf('%d.%02d', intdiv($c, 100), $c % 100);
    }
}
