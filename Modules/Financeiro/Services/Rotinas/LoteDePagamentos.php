<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Modules\Financeiro\Jobs\PagarTituloNoBancoJob;
use Modules\Financeiro\Models\PagamentoBanco;

/**
 * Paga várias contas de uma vez pelo banco (US-FIN-101). Só entra conta sem bloqueio de aprovação e com a chave do
 * fornecedor conferida por duas pessoas. Cada uma vira um pedido próprio ao banco, com a trava contra pagar duas vezes que
 * já existe em `PagamentoBancoService`; a baixa só acontece quando o banco confirma.
 */
final class LoteDePagamentos extends Rotina
{
    public function chave(): string
    {
        return 'lote_pagamentos';
    }

    public function paraFazer(): array
    {
        return ['financeiro.contas_pagar.pagar_banco'];
    }

    public function permissoes(): array
    {
        return ['financeiro.titulo.aprovar'];
    }

    public function campos(int $biz): array
    {
        return [['nome' => 'titulos', 'rotulo' => 'Contas a pagar', 'tipo' => 'varios', 'obrigatorio' => true, 'opcoes' => $this->opcoesDeTitulos($biz, 'pagar')],
            ['nome' => 'conta', 'rotulo' => 'Conta que paga', 'tipo' => 'escolha', 'obrigatorio' => true, 'opcoes' => $this->opcoesDeContas($biz)]];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$titulos, $chaves] = $this->conta($biz, $d);

        return $this->quadro(['Fornecedor', 'Conta', 'Vence em', 'Chave Pix', 'Valor'],
            $titulos->map(fn ($t) => [(string) $t->cliente_descricao, (string) $t->numero, self::dia($t->vencimento), $chaves[(int) $t->cliente_id], self::reais(self::centavos($t->valor_aberto))])->values()->all(),
            [['Contas', (string) $titulos->count()], ['Total', self::reais($titulos->sum(fn ($t) => self::centavos($t->valor_aberto)))]], ['Ao confirmar, o pedido vai ao banco. O dinheiro sai da conta escolhida.']);
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        [$titulos, $chaves, $conta] = $this->conta($biz, $d);
        foreach ($titulos as $t) {
            // Depois de gravar tudo: um pedido que saiu para o banco não pode ser desfeito junto com os outros.
            PagarTituloNoBancoJob::dispatch($biz, (int) $t->id, (int) $quem->id, $chaves[(int) $t->cliente_id], $conta, number_format((float) $t->valor_aberto, 2, '.', ''))->afterCommit();
        }

        return $titulos->count().' pagamento(s) na fila do banco: '.self::reais($titulos->sum(fn ($t) => self::centavos($t->valor_aberto))).'.';
    }

    /** @return array{0: \Illuminate\Support\Collection<int, \Modules\Financeiro\Models\Titulo>, 1: array<int, string>, 2: int} */
    private function conta(int $biz, array $d): array
    {
        if (! config('financeiro.pagamento_banco.enabled')) {
            throw new \DomainException('O pagamento pelo banco ainda não está ligado no sistema.');
        }
        $titulos = $this->abertos($biz, $d['titulos'] ?? [], 'pagar');
        $chaves = DadosBancarios::conferidas($biz, $titulos->pluck('cliente_id')->filter()->map(fn ($v) => (int) $v)->all());
        $emAberto = PagamentoBanco::query()->where('business_id', $biz)->whereIn('titulo_id', $titulos->pluck('id'))->whereIn('status', PagamentoBanco::STATUS_EM_ABERTO)->pluck('titulo_id')->flip();
        foreach ($titulos as $t) {
            $falta = $t->bloqueioDePagamento() ?? (! isset($chaves[(int) $t->cliente_id]) ? 'O fornecedor não tem chave conferida.' : ($emAberto->has($t->id) ? 'Já há um pagamento esperando o banco.' : null));
            if ($falta !== null) {
                throw new \DomainException("Conta {$t->numero}, {$t->cliente_descricao}: {$falta}");
            }
        }

        return [$titulos, $chaves, $this->contaDaEmpresa($biz, $d['conta'] ?? 0)];
    }
}
