<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Models\PagamentoSemDestino;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloBaixa;
use Modules\PaymentGateway\Models\Cobranca;

/**
 * US-FIN-103: o boleto da mensalidade foi pago e a mensalidade já estava quitada por outro caminho (dinheiro, Pix direto,
 * outro boleto). O segundo dinheiro entrou no banco e precisa aparecer em "Pagamentos sem destino", onde uma pessoa decide
 * se devolve ou baixa em outra conta.
 *
 * Não registra quando este mesmo pagamento já tem lugar: baixa com o id da cobrança, ou pendência dela (aberta ou resolvida).
 * Chamar dentro da transação que marcou a cobrança como paga. Tier 0: tudo pelo business_id da cobrança recebida.
 */
final class DinheiroDaMensalidadeSemDono
{
    /** A fatura estava em aberto e foi paga agora pelo banco, mas a conta dela já estava fechada por outro dinheiro. */
    public function registrarSeContaFechada(Cobranca $cobranca, \DateTimeInterface $pagaEm): bool
    {
        return in_array($this->titulo($cobranca)?->getAttribute('status'), ['quitado', 'cancelado'], true) && $this->registrar($cobranca, $pagaEm);
    }

    /** @return bool true quando ESTA chamada criou a pendência */
    public function registrar(Cobranca $cobranca, \DateTimeInterface $pagaEm): bool
    {
        if (! Schema::hasTable('fin_pagamentos_sem_destino')) {
            return false;
        }
        $biz = (int) $cobranca->getAttribute('business_id');
        $id = (int) $cobranca->getKey();
        // SUPERADMIN: roda no aviso do banco, sem sessão; o business_id da cobrança filtra as três buscas.
        if (TituloBaixa::withoutGlobalScopes()->where('business_id', $biz)->where('cobranca_id', $id)->exists()) {
            return false;
        }
        $titulo = $this->titulo($cobranca);
        $centavos = (int) ($cobranca->getAttribute('valor_pago_centavos') ?? $cobranca->getAttribute('valor_centavos'));

        // SUPERADMIN: idem. Uma pendência por cobrança.
        return PagamentoSemDestino::withoutGlobalScopes()->firstOrCreate(
            ['business_id' => $biz, 'cobranca_id' => $id],
            [
                'titulo_id' => $titulo === null ? null : (int) $titulo->getKey(),
                'motivo' => $titulo?->getAttribute('status') === 'cancelado' ? PagamentoSemDestino::MOTIVO_TITULO_CANCELADO : PagamentoSemDestino::MOTIVO_TITULO_QUITADO,
                'valor_pago' => $centavos / 100,
                'paga_em' => $pagaEm->format('Y-m-d'),
                'status' => PagamentoSemDestino::STATUS_PENDENTE,
            ],
        )->wasRecentlyCreated;
    }

    private function titulo(Cobranca $cobranca): ?Titulo
    {
        // SUPERADMIN: idem.
        return Titulo::withoutGlobalScopes()->where('business_id', (int) $cobranca->getAttribute('business_id'))->where('tipo', 'receber')
            ->where('origem', 'recurring')->where('origem_id', (int) $cobranca->getAttribute('origem_id'))->whereNull('deleted_at')->first();
    }
}
