<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Services;

use App\Domain\Devolucao\Exceptions\DevolucaoCompraRecusada;
use App\Utils\Util;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Onda 6 do roteiro Devolução V3.2 · a NF-e de devolução de compra vista pelas telas de compra
 * (gaveta e registro). O cálculo e a emissão são do NfeBrasil (`DevolucaoCompraService`); aqui fica
 * o que é da tela: a flag + a permissão fiscal, a trava de emissão (duplo clique não gera duas
 * notas), o texto do resultado e a trava do cancelamento da ocorrência com nota valendo.
 *
 * Classes do módulo pelo nome completo, como no NotaDoFornecedor: o módulo pode estar fora da
 * instalação (class_exists) e aí a seção some.
 */
class NfeDaDevolucaoCompra
{
    public function __construct(private readonly Util $util)
    {
    }

    /** Flag NFEBRASIL_DEVOLUCAO_COMPRA ligada para a empresa (sem olhar o usuário). */
    public function ligada(int $businessId): bool
    {
        return class_exists(\Modules\NfeBrasil\Services\DevolucaoCompraService::class)
            && \Modules\NfeBrasil\Services\DevolucaoCompraService::ligadaPara($businessId);
    }

    /** Flag ligada e usuário com a permissão fiscal (a mesma da NF-e de devolução de venda). */
    public function ligadaParaUsuario(int $businessId): bool
    {
        if (! $this->ligada($businessId)) {
            return false;
        }
        $user = auth()->user();

        return $user !== null && ($user->can('superadmin') || $user->can('fiscal.nfe.acoes'));
    }

    /** 404 com a flag desligada; 403 sem a permissão fiscal. */
    public function exigir(int $businessId): void
    {
        if (! $this->ligada($businessId)) {
            abort(404);
        }
        $user = auth()->user();
        if ($user === null || (! $user->can('superadmin') && ! $user->can('fiscal.nfe.acoes'))) {
            abort(403, 'Sem permissão fiscal.nfe.acoes');
        }
    }

    private function servico(): \Modules\NfeBrasil\Services\DevolucaoCompraService
    {
        return app(\Modules\NfeBrasil\Services\DevolucaoCompraService::class);
    }

    /**
     * A seção "NF-e de devolução" da gaveta. Null esconde a seção (flag desligada ou sem permissão).
     * `disponivel` usa a MESMA checagem da rota de emissão (`planoDaOcorrencia`): a tela não promete o
     * que a rota recusa. `fiscal` (regime, listas, itens da nota) só vem enquanto dá para mudar os
     * parâmetros: concluída e sem nota valendo.
     *
     * @return array<string,mixed>|null
     */
    public function gaveta(int $businessId, int $ocorrenciaId, int $compraId, bool $efetivada, bool $cancelada): ?array
    {
        if (! $this->ligadaParaUsuario($businessId)) {
            return null;
        }
        $servico = $this->servico();
        $nota = fn (?\Modules\NfeBrasil\Models\NfeEmissao $e) => $e === null ? null : [
            'id' => (int) $e->id,
            'numero' => (string) $e->numero,
            'serie' => (string) $e->serie,
            'status' => (string) $e->status,
            'chave' => $e->chave_44 === null ? null : (string) $e->chave_44,
            'motivo' => $e->motivo === null ? null : (string) $e->motivo,
        ];

        $emitida = $servico->nfeDaOcorrencia($businessId, $ocorrenciaId);
        $base = [
            'emitida' => $nota($emitida),
            'recusa' => $emitida === null ? $nota($servico->ultimaRecusaDaOcorrencia($businessId, $ocorrenciaId)) : null,
            'pode_cancelar' => $emitida !== null && $emitida->status === 'autorizada',
            'fiscal' => null,
            'avisos' => [],
        ];
        if ($emitida !== null) {
            $aviso = $this->diferencaDoAcerto($businessId, $ocorrenciaId, (float) $emitida->valor_total);
            $base['avisos'] = $aviso === null || $aviso === '' ? [] : [$aviso];

            return $base + ['disponivel' => false, 'motivo' => null];
        }
        if ($cancelada) {
            return $base + ['disponivel' => false, 'motivo' => 'Devolução cancelada: não cabe NF-e de devolução.'];
        }
        if (! $efetivada) {
            return $base + ['disponivel' => false, 'motivo' => 'A NF-e de devolução sai depois de concluir a devolução.'];
        }

        $expedicao = \App\Domain\Devolucao\Models\DevolucaoOcorrencia::withoutGlobalScope(\App\Scopes\ScopeByBusiness::class)
            ->where('business_id', $businessId)->whereKey($ocorrenciaId)->value('expedicao');
        if ($expedicao === \App\Domain\Devolucao\Models\DevolucaoOcorrencia::EXPEDICAO_MANUAL) {
            return $base + ['disponivel' => false, 'motivo' => ExpedicaoDaDevolucaoCompra::SAIU_A_MAO];
        }

        try {
            $base['fiscal'] = $this->fiscalDaOcorrencia($businessId, $ocorrenciaId, $compraId);
        } catch (\RuntimeException $e) {
            $base['fiscal'] = null;
        }

        try {
            $plano = $servico->planoDaOcorrencia($businessId, $ocorrenciaId);
        } catch (\RuntimeException $e) {
            return $base + ['disponivel' => false, 'motivo' => $e->getMessage()];
        }

        return array_merge($base, [
            'disponivel' => true,
            'motivo' => null,
            'avisos' => $plano['mapa']['pela_ordem']
                ? ['Os itens da compra foram ligados aos da nota do fornecedor pela ordem: confira na prévia.']
                : [],
        ]);
    }

    /**
     * Situação da NF-e para a compra (tela de registro e gaveta): com nota, sem nota ou sem XML,
     * regime, listas de escolha, itens da nota e a ligação sugerida com as linhas.
     *
     * @return array<string,mixed>
     */
    public function situacaoDaCompra(int $businessId, int $compraId): array
    {
        $s = $this->servico()->situacaoDaCompra($businessId, $compraId);
        $s['itens_nota'] = array_map(fn (array $d) => $d + [
            'quantidade_texto' => $this->util->num_f((float) $d['quantidade'], false, null, true),
            'valor_texto' => $this->util->num_f((float) $d['valor'], true),
        ], $s['itens_nota']);

        return $s;
    }

    /** @return array<string,mixed> a situação da compra com os parâmetros já gravados na ocorrência */
    private function fiscalDaOcorrencia(int $businessId, int $ocorrenciaId, int $compraId): array
    {
        $salvos = \App\Domain\Devolucao\Models\DevolucaoOcorrencia::withoutGlobalScope(\App\Scopes\ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->whereKey($ocorrenciaId)
            ->value('fiscal_parametros');
        $salvos = is_string($salvos) ? json_decode($salvos, true) : $salvos;

        return $this->situacaoDaCompra($businessId, $compraId) + [
            'parametros' => array_diff_key(\Modules\NfeBrasil\Services\DevolucaoCompraService::parametros(is_array($salvos) ? $salvos : null), ['salvo' => 1]),
        ];
    }

    /**
     * Emite e traduz o resultado para a tela. A devolução já está salva: falha aqui não desfaz nada.
     * Uma emissão por ocorrência de cada vez (a mesma trava da NF-e de devolução de venda).
     *
     * @return array{ok:bool, mensagem:string, numero:?string, status:?string}
     */
    public function emitir(int $businessId, int $ocorrenciaId): array
    {
        $trava = Cache::lock("devolucao:nfe:{$businessId}:{$ocorrenciaId}", 120);
        if (! $trava->get()) {
            return ['ok' => false, 'mensagem' => 'A NF-e de devolução desta ocorrência já está sendo emitida.', 'numero' => null, 'status' => null];
        }

        try {
            // Onda 7: sem a mercadoria no local de saída, a nota não vai para a SEFAZ.
            app(ExpedicaoDaDevolucaoCompra::class)->conferirAntesDaNota($businessId, $ocorrenciaId);
            $nota = $this->servico()->emitirDaOcorrencia($businessId, $ocorrenciaId);
        } catch (\RuntimeException $e) {
            return ['ok' => false, 'mensagem' => $e->getMessage(), 'numero' => null, 'status' => null];
        } catch (\Throwable $e) {
            Log::error('DevolucaoCompra.nfe_da_ocorrencia falhou', [
                'business_id' => $businessId,
                'ocorrencia_id' => $ocorrenciaId,
                'error' => $e->getMessage(),
            ]);
            report($e);

            return ['ok' => false, 'mensagem' => 'Não foi possível emitir a NF-e de devolução agora. A devolução está salva; tente de novo pela gaveta.', 'numero' => null, 'status' => null];
        } finally {
            $trava->release();
        }

        Log::info('DevolucaoCompra.nfe_da_ocorrencia', [
            'business_id' => $businessId,
            'ocorrencia_id' => $ocorrenciaId,
            'nfe_id' => $nota->id,
            'status' => $nota->status,
        ]);
        // Onda 7: com a nota autorizada, a mercadoria sai do estoque (decisão 1, "emitiu a nota, baixou").
        $saida = app(ExpedicaoDaDevolucaoCompra::class)->sincronizar($businessId, $ocorrenciaId);
        $diferenca = $this->diferencaDoAcerto($businessId, $ocorrenciaId, (float) $nota->valor_total);
        $vale = in_array($nota->status, \Modules\NfeBrasil\Services\DevolucaoService::STATUS_QUE_CONSOMEM_SALDO, true);

        return [
            'ok' => $vale,
            'mensagem' => $nota->status === 'autorizada'
                ? "NF-e de devolução nº {$nota->numero} autorizada.".match ($saida) {
                    'saiu' => ' A mercadoria saiu do estoque.',
                    'sem_saldo' => ' O estoque NÃO saiu: falta saldo no local de saída. Acerte o estoque e abra a devolução de novo.',
                    default => '',
                }.($diferenca === null ? '' : ' '.$diferenca)
                : "NF-e de devolução nº {$nota->numero}: {$nota->status}".($nota->motivo ? " · {$nota->motivo}" : '').'.',
            'numero' => $nota->numero === null ? null : (string) $nota->numero,
            'status' => (string) $nota->status,
        ];
    }

    /**
     * Registra a saída à mão com a mesma trava da emissão: a nota não é enviada enquanto isso.
     *
     * @param  array{tipo?:string|null, chave?:string|null, motivo?:string|null}  $saida
     */
    public function registrarSaida(int $businessId, int $ocorrenciaId, array $saida, int $userId): \App\Domain\Devolucao\Models\DevolucaoOcorrencia
    {
        $trava = Cache::lock("devolucao:nfe:{$businessId}:{$ocorrenciaId}", 120);
        if (! $trava->get()) {
            throw new DevolucaoCompraRecusada('A NF-e de devolução desta ocorrência está sendo emitida. Tente de novo em instantes.');
        }
        try {
            return app(ExpedicaoDaDevolucaoCompra::class)->registrarSaida($businessId, $ocorrenciaId, $saida, $userId);
        } finally {
            $trava->release();
        }
    }

    /**
     * O valor da NF-e vem da nota do fornecedor (com IPI, ST, frete); o do acerto vem da compra
     * lançada, com o frete e as despesas dela: o que não foi lançado na compra não é devido a ninguém. Quando não batem, quem cobra o fornecedor precisa saber. Null: batem (até 2 centavos).
     */
    public function diferencaDoAcerto(int $businessId, int $ocorrenciaId, float $valorDaNota): ?string
    {
        $total = \App\Domain\Devolucao\Models\DevolucaoOcorrencia::withoutGlobalScope(\App\Scopes\ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->whereKey($ocorrenciaId)
            ->value('total');
        $valor = (float) $total;
        $diferenca = round($valorDaNota - $valor, 2);
        if ($total === null || $valorDaNota <= 0 || abs($diferenca) <= 0.02) {
            return null;
        }
        $texto = fn (float $v): string => (string) $this->util->num_f($v, true);

        return "Os valores não batem: a NF-e é de {$texto($valorDaNota)} e a devolução, no acerto com o fornecedor, é de {$texto($valor)} "
            .'(diferença de '.$texto(abs($diferenca)).'). A nota segue o XML do fornecedor; o acerto segue a compra lançada, com o frete e as despesas dela. Confira se o IPI, o ST e o frete da nota foram lançados na compra e confirme com o fornecedor qual valor vale.';
    }

    /**
     * Cancelar a ocorrência devolve a mercadoria ao estoque; com a NF-e de devolução valendo, o
     * documento fiscal diria o contrário. Cancele a NF-e antes (vale com a flag desligada também:
     * a nota existe).
     */
    public function exigirSemNotaValendo(int $businessId, int $ocorrenciaId, string $numero): void
    {
        if (! class_exists(\Modules\NfeBrasil\Services\DevolucaoCompraService::class)) {
            return;
        }
        $nota = $this->servico()->nfeDaOcorrencia($businessId, $ocorrenciaId);
        if ($nota !== null) {
            throw new DevolucaoCompraRecusada("A {$numero} tem a NF-e de devolução nº {$nota->numero} ({$nota->status}). Cancele a NF-e antes de cancelar a devolução.");
        }
    }
}
