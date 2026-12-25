<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use DomainException;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Contracts\RecebeTituloDaOrigem;
use Modules\Financeiro\Dto\NovoTituloAReceber;
use Modules\Financeiro\Models\Concerns\BusinessScopeImpl;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloBaixa;

/** Implementação de {@see RecebeTituloDaOrigem}. Contas em centavos inteiros. */
final class RecebimentoDaOrigem implements RecebeTituloDaOrigem
{
    public function receberDaOrigem(int $businessId, string $origemTipo, int $origemId, ?float $valor, string $meio, int $autorId, string $chave, ?int $parcelaNumero = null, ?int $contaId = null, ?string $observacao = null): array
    {
        if (! in_array($meio, Titulo::FORMAS_PAGAMENTO, true)) {
            throw new DomainException('Escolha a forma de pagamento.');
        }

        return DB::transaction(function () use ($businessId, $origemTipo, $origemId, $valor, $meio, $autorId, $chave, $parcelaNumero, $contaId, $observacao): array {
            // SUPERADMIN: porta chamada por outro módulo; o filtro é o where business_id explícito
            $titulo = Titulo::withoutGlobalScope(BusinessScopeImpl::class)
                ->where('business_id', $businessId)->where('tipo', 'receber')
                ->where('origem_chave', NovoTituloAReceber::chave($origemTipo, $origemId, $parcelaNumero))
                ->lockForUpdate()->first();
            if ($titulo === null || $titulo->status === 'cancelado') {
                throw new DomainException('Não há conta a receber para registrar o pagamento.');
            }
            // A coluna guarda 36 letras: o resumo cabe inteiro, então duas chaves diferentes não viram a mesma.
            $idempotencia = substr(hash('sha256', $origemTipo.':'.$origemId.':'.$parcelaNumero.':'.$chave), 0, 36);
            $aberto = (int) round(((float) $titulo->valor_aberto) * 100);
            $jaFeita = DB::table('fin_titulo_baixas')->where('business_id', $businessId)->where('titulo_id', (int) $titulo->id)
                ->where('idempotency_key', $idempotencia)->first(['valor_baixa']);
            if ($jaFeita !== null) {
                return ['titulo_id' => (int) $titulo->id, 'recebido' => round((float) $jaFeita->valor_baixa, 2), 'aberto' => $aberto / 100, 'repetido' => true];
            }
            if ($aberto <= 0 || $titulo->status === 'quitado') {
                throw new DomainException('Esta conta já está paga.');
            }
            $recebido = $valor === null ? $aberto : (int) round($valor * 100);
            if ($recebido <= 0) {
                throw new DomainException('Informe o valor recebido.');
            }
            if ($recebido > $aberto) {
                throw new DomainException('O valor recebido passa do que está em aberto.');
            }
            TituloBaixa::query()->create([
                'business_id' => $businessId,
                'titulo_id' => (int) $titulo->id,
                'conta_bancaria_id' => $this->conta($businessId, $contaId),
                'valor_baixa' => $recebido / 100,
                'data_baixa' => now()->toDateString(),
                'meio_pagamento' => $meio,
                'idempotency_key' => $idempotencia,
                'observacoes' => $observacao,
                'created_by' => $autorId,
            ]);
            $resta = $aberto - $recebido;
            $titulo->forceFill(['valor_aberto' => $resta / 100, 'status' => $resta === 0 ? 'quitado' : 'parcial', 'updated_by' => $autorId])->save();

            return ['titulo_id' => (int) $titulo->id, 'recebido' => $recebido / 100, 'aberto' => $resta / 100, 'repetido' => false];
        });
    }

    /** A conta pedida, se for da empresa; senão a primeira (a de boleto antes), como na tela. */
    private function conta(int $businessId, ?int $contaId): int
    {
        $contas = DB::table('fin_contas_bancarias')->where('business_id', $businessId)->whereNull('deleted_at')
            ->orderByDesc('ativo_para_boleto')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($contas === []) {
            throw new DomainException('Cadastre uma conta bancária no Financeiro para registrar o recebimento.');
        }
        if ($contaId !== null && ! in_array($contaId, $contas, true)) {
            throw new DomainException('Escolha uma conta desta empresa.');
        }

        return $contaId ?? $contas[0];
    }
}
