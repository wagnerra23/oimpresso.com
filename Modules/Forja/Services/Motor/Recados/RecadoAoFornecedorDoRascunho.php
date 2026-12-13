<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Recados;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\MensagemAPessoaAcao;
use Modules\Forja\Services\Motor\Memoria\MemoriaDoDono;

/**
 * Depois do rascunho de compra (`repor_estoque`), o pedido de cotação ao fornecedor vira um CARTÃO
 * de mensagem para o dono aprovar (onda B parte 3). Nada vai ao fornecedor sem esse cartão.
 *
 * - Fornecedor de cada item = o de quem a empresa comprou por último essa variação
 *   ({@see DestinatariosDaEmpresa::ultimoFornecedor}). Item sem compra anterior fica só no rascunho.
 * - Um cartão por fornecedor, com os itens dele (produto e quantidade; preço é o fornecedor que
 *   manda). Fornecedor sem celular ou que pediu para não receber mensagens fica de fora.
 * - Texto por regra ({@see RedacaoDoRecado::corpoDeCotacao}): a lista não passa pela IA.
 * - Idempotente: chave `rascunho:{tarefa}:fornecedor:{id}`.
 * - Nunca derruba o rascunho: se algo falhar aqui, registra e segue.
 */
class RecadoAoFornecedorDoRascunho
{
    public function __construct(
        private readonly DestinatariosDaEmpresa $destinatarios,
        private readonly CartaoDoRecado $cartao,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $itens  itens do rascunho (variation_id, produto, quantidade)
     * @return list<int> ids dos cartões (novos ou já existentes)
     */
    public function propor(int $businessId, Tarefa $origem, array $itens): array
    {
        if ($businessId <= 0 || $itens === []) {
            return [];
        }
        try {
            return $this->proporPorFornecedor($businessId, $origem, $itens);
        } catch (\Throwable $e) {
            Log::warning('[forja-motor] cartão de cotação ao fornecedor não foi criado', ['business_id' => $businessId, 'tarefa' => $origem->id, 'erro' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * @param  list<array<string, mixed>>  $itens
     * @return list<int>
     */
    private function proporPorFornecedor(int $businessId, Tarefa $origem, array $itens): array
    {
        $porFornecedor = [];
        foreach ($itens as $i) {
            $fornecedor = $this->destinatarios->ultimoFornecedor($businessId, (int) ($i['variation_id'] ?? 0));
            if ($fornecedor !== null) {
                $porFornecedor[$fornecedor][] = ['produto' => (string) ($i['produto'] ?? ''), 'quantidade' => (float) ($i['quantidade'] ?? 0)];
            }
        }
        ksort($porFornecedor);

        $hoje = CarbonImmutable::now('America/Sao_Paulo')->startOfDay();
        $memoria = app(MemoriaDoDono::class);
        $ids = [];
        foreach ($porFornecedor as $fornecedorId => $doFornecedor) {
            $pessoa = $this->destinatarios->pessoa($businessId, DestinatariosDaEmpresa::FORNECEDOR, (int) $fornecedorId);
            if ($pessoa === null || $pessoa['opt_out'] || $pessoa['celular_final'] === null) {
                continue;
            }
            $corpo = RedacaoDoRecado::corpoDeCotacao($doFornecedor);
            $titulo = CartaoDoRecado::titulo([['tipo' => DestinatariosDaEmpresa::FORNECEDOR, 'nome' => $pessoa['nome']]], 'cotação do rascunho de compra');
            // "Já falei com ele" (memória do dono, onda C): o motor não propõe recado a essa pessoa.
            $silencio = $memoria->emSilencio($businessId, DestinatariosDaEmpresa::FORNECEDOR, (int) $pessoa['id'], $hoje);
            if ($silencio !== null) {
                $memoria->anotarSegurado($businessId, $silencio['id'], MensagemAPessoaAcao::ACAO, $titulo, $hoje);

                continue;
            }
            $r = $this->cartao->criar(
                $businessId,
                $hoje,
                'rascunho:'.$origem->id.':fornecedor:'.$pessoa['id'],
                $titulo,
                [
                    'origem'         => 'acao',
                    'tarefa_origem'  => (int) $origem->id,
                    'pedido_do_dono' => false,
                    'verbo'          => RedacaoDoRecado::PEDIDO,
                    'conteudo'       => $corpo,
                    'infinitivo'     => false,
                    'destinatario'   => ['tipo' => DestinatariosDaEmpresa::FORNECEDOR, 'id' => $pessoa['id'], 'nome' => $pessoa['nome']],
                    'candidatos'     => [],
                    'corpos'         => [DestinatariosDaEmpresa::FORNECEDOR => ['texto' => $corpo, 'redigido_por' => RedacaoDoRecado::REGRA]],
                    'itens'          => $doFornecedor,
                ],
            );
            $ids[] = (int) $r['tarefa']->id;
        }

        return $ids;
    }
}
