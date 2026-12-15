<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Acoes;

use App\Contracts\Financeiro\AprovacaoDePagamento;
use App\Services\FeatureFlagService;
use Illuminate\Support\Carbon;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Fontes\PagamentoEsperandoAprovacaoFonte;

/**
 * Caixa · `aprovar_pagamento` (etapa 5 da tela única da Jana, "o sim que executa"): o sim do dono
 * NAQUELE cartão aprova o título no Financeiro, pela regra do Financeiro ({@see AprovacaoDePagamento}).
 *
 * - Nunca paga, nunca baixa, nunca fala com banco: só a aprovação do título muda.
 * - Chave por empresa `janaSimAprovaPagamento` (GrowthBook), DESLIGADA por padrão: desligada, nada
 *   se aprova e o cartão diz para aprovar no Financeiro.
 * - Só com o sim do dono: o "faz e me avisa" nunca aprova pagamento (ExecutorDeAcoes e
 *   DegrausDeConfianca), e o código do WhatsApp não aprova (só pelo link, CodigoDoCartao).
 * - Interna (`chegaAoCliente()` = false): nada sai para ninguém.
 */
final class AprovarPagamentoAcao implements AcaoExecutavel
{
    public const ACAO = PagamentoEsperandoAprovacaoFonte::ACAO;

    public const CHAVE = 'janaSimAprovaPagamento';

    public const CANAL = 'interno';

    public const APROVADO = 'titulo_aprovado';

    public const NAO_APROVADO = 'nao_aprovado';

    public const FRASE = 'Aprovar aqui libera o pagamento no Financeiro; nada é pago nem sai do banco.';

    public const DESLIGADA = 'A aprovação pelo cartão está desligada nesta empresa: aprove o título no Financeiro.';

    public function __construct(private readonly AprovacaoDePagamento $aprovacao) {}

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    public function chegaAoCliente(): bool
    {
        return false;
    }

    /** A chave da empresa. Sem resposta do GrowthBook = desligada. */
    public static function ligadaNaEmpresa(int $businessId): bool
    {
        if ($businessId <= 0) {
            return false;
        }
        try {
            return app(FeatureFlagService::class)->isOn(self::CHAVE, ['business_id' => $businessId]);
        } catch (\Throwable) {
            return false;
        }
    }

    public function preparar(int $businessId, Tarefa $t): array
    {
        $exp = (array) $t->explicacao;
        $id = (int) ($exp['titulo_id'] ?? 0);
        $titulo = $id > 0 ? $this->aprovacao->titulo($businessId, $id) : null;
        if ($titulo === null) {
            return $this->dispensada('O título não existe mais nesta empresa.');
        }
        if ($titulo['aprovacao_status'] !== 'pendente') {
            return $this->dispensada('O título não espera mais aprovação no Financeiro.');
        }
        if (! in_array($titulo['status'], ['aberto', 'parcial'], true)) {
            return $this->dispensada('O título não está mais em aberto.');
        }

        $fornecedor = trim((string) ($exp['fornecedor'] ?? '')) ?: ($titulo['contato_descricao'] !== '' ? $titulo['contato_descricao'] : 'fornecedor sem cadastro');
        $numero = $titulo['numero'] !== '' ? ' '.$titulo['numero'] : '';
        $mensagem = sprintf(
            "Aprovar o pagamento do título%s de %s: %s, vencimento %s.\n%s",
            $numero,
            $fornecedor,
            'R$ '.number_format($titulo['valor_aberto'], 2, ',', '.'),
            Carbon::parse($titulo['vencimento'])->format('d/m/Y'),
            self::FRASE,
        );

        return [
            'acao'         => self::ACAO,
            'status'       => 'pronto',
            'motivo'       => null,
            'canal'        => self::CANAL,
            'destinatario' => null,
            'mensagem'     => $mensagem,
            'campos'       => [
                'titulo_id'    => $id,
                'numero'       => $titulo['numero'],
                'fornecedor'   => $fornecedor,
                'valor_aberto' => $titulo['valor_aberto'],
                'vencimento'   => $titulo['vencimento'],
            ],
            'alvo_id'      => $id,
            'hash'         => hash('sha256', self::ACAO.'|titulo:'.$id.'|'.$mensagem),
            'preparado_em' => Carbon::now()->toIso8601String(),
        ];
    }

    /**
     * `aprovado_por` = o dono que deu o sim no cartão (o ExecutorDeAcoes põe, a partir do recibo).
     */
    public function executar(int $businessId, Tarefa $t, array $preparado): array
    {
        if (($preparado['status'] ?? null) !== 'pronto') {
            return ['status' => 'dispensada', 'motivo' => (string) ($preparado['motivo'] ?? 'Não havia título a aprovar.')];
        }
        if (! self::ligadaNaEmpresa($businessId)) {
            return ['status' => ExecutorDeAcoes::PREPARADA_SEM_ENVIO, 'motivo' => self::DESLIGADA];
        }
        $userId = (int) ($preparado['aprovado_por'] ?? 0);
        if ($userId <= 0) {
            return ['status' => self::NAO_APROVADO, 'motivo' => 'Sem o sim do dono neste cartão: nada foi aprovado.'];
        }

        $r = $this->aprovacao->aprovar($businessId, (int) $preparado['alvo_id'], $userId);
        if (! $r['aprovado']) {
            return ['status' => self::NAO_APROVADO, 'motivo' => 'O Financeiro não aprovou: '.($r['motivo'] ?? 'sem motivo.')];
        }

        return ['status' => self::APROVADO, 'motivo' => 'Título aprovado no Financeiro. Nada foi pago: o pagamento segue no Financeiro.'];
    }

    /** @return array<string, mixed> */
    private function dispensada(string $motivo): array
    {
        return ['acao' => self::ACAO, 'status' => 'dispensada', 'motivo' => $motivo, 'canal' => self::CANAL, 'destinatario' => null, 'mensagem' => null, 'campos' => [], 'hash' => null, 'preparado_em' => Carbon::now()->toIso8601String()];
    }
}
