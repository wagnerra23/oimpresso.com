<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use App\Contracts\Financeiro\ReceitaAvulsa as Contrato;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Financeiro\Dto\NovoTituloAReceber;
use Modules\Financeiro\Models\CaixaMovimento;
use Modules\Financeiro\Models\Concerns\BusinessScopeImpl;
use Modules\Financeiro\Models\ContaBancaria;
use Modules\Financeiro\Models\TituloBaixa;

/**
 * Receita sem venda, já recebida: um título quitado, a baixa e a entrada no caixa, como o recebimento de uma venda à vista
 * (TituloAutoService::registrarPagamento). Idempotente pela origem. Tier 0: empresa sempre explícita.
 */
final class ReceitaAvulsa implements Contrato
{
    private const MEIOS = ['dinheiro' => 'dinheiro', 'pix' => 'pix', 'cartao' => 'cartao_credito'];

    public function __construct(private readonly LancamentoDeTitulo $lancamento) {}

    public function lancar(int $businessId, string $origem, int $origemId, ?int $contatoId, float $valor, string $meio, string $descricao, int $userId): void
    {
        $valor = round($valor, 2);
        if ($valor <= 0) {
            throw new InvalidArgumentException('O valor da receita tem de ser maior que zero.');
        }
        DB::transaction(function () use ($businessId, $origem, $origemId, $contatoId, $valor, $meio, $descricao, $userId) {
            if ($this->lancamento->tituloDaOrigem($businessId, $origem, $origemId) !== null) {
                return;
            }
            $hoje = now()->toDateString();
            // SUPERADMIN: a empresa é a do pedido, e não a da sessão; o filtro é o where business_id explícito
            $conta = ContaBancaria::query()->withoutGlobalScope(BusinessScopeImpl::class)->where('business_id', $businessId)->orderByDesc('ativo_para_boleto')->orderBy('id')->value('id');
            $chave = NovoTituloAReceber::chave($origem, $origemId);
            $titulo = $this->lancamento->criar([
                'business_id' => $businessId, 'tipo' => 'receber', 'status' => 'quitado', 'cliente_id' => $contatoId,
                'cliente_descricao' => $contatoId === null ? null : DB::table('contacts')->where('business_id', $businessId)->where('id', $contatoId)->value('name'),
                'valor_total' => $valor, 'valor_aberto' => 0, 'vencimento' => $hoje, 'origem' => 'manual', 'origem_chave' => $chave, 'observacoes' => $descricao,
                'metadata' => ['origem_tipo' => $origem, 'origem_id' => $origemId], 'created_by' => $userId,
            ]);
            $baixa = TituloBaixa::query()->withoutGlobalScope(BusinessScopeImpl::class)->create([
                'business_id' => $businessId, 'titulo_id' => $titulo->id, 'conta_bancaria_id' => $conta, 'valor_baixa' => $valor, 'data_baixa' => $hoje,
                'meio_pagamento' => self::MEIOS[$meio] ?? 'outro', 'idempotency_key' => mb_substr('rec_'.$chave, 0, 36), 'observacoes' => $descricao, 'created_by' => $userId,
            ]);
            CaixaMovimento::query()->withoutGlobalScope(BusinessScopeImpl::class)->create([
                'business_id' => $businessId, 'conta_bancaria_id' => $conta, 'tipo' => 'entrada', 'valor' => $valor, 'data' => $hoje, 'saldo_apos' => 0,
                'origem_tipo' => 'titulo_baixa', 'origem_id' => $baixa->id, 'descricao' => 'Recebimento '.$titulo->numero.' — '.$descricao, 'created_by' => $userId,
            ]);
        });
    }
}
