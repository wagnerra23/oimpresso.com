<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use App\Services\Sells\PagamentoDaVendaPeloFinanceiro;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Models\ContaBancaria;
use Modules\Financeiro\Models\PagamentoSemDestino;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloBaixa;
use Modules\PaymentGateway\Models\Cobranca;

/**
 * US-FIN-089 PR 3 — o financeiro decide o destino do boleto pago que não baixou nenhum título.
 *
 * Duas saídas (a terceira, crédito do cliente, espera decisão [W]):
 * - baixarEmOutroTitulo: baixa um título a receber aberto da mesma empresa. Mesmo cálculo da
 *   US-FIN-088: principal = min(aberto, restante); o que sobra NÃO vira juros (o cliente não pagou
 *   atrasado esse título) — fica na pendência para outra decisão.
 * - devolver: registra a ENTRADA do dinheiro (título a receber quitado + baixa na conta da cobrança,
 *   senão o saldo da conta no Financeiro fica errado quando a devolução for paga) e abre um título a
 *   PAGAR ao cliente no mesmo valor. Nada sai do banco sozinho: o pagamento segue o contas a pagar.
 *
 * Regras comuns:
 * - Tier 0: pendência, título, conta e cobrança só da empresa $biz.
 * - Idempotência: a pendência é travada (lockForUpdate) e precisa estar pendente; a baixa usa
 *   idempotency_key derivada de (pendência, restante), então o duplo clique não baixa duas vezes.
 * - Conta: a da cobrança; só quando ela não se resolve (motivo sem_conta) vale a conta informada.
 * - Quem decidiu, quando e o destino ficam na pendência e no activity_log.
 */
final class ResolverPagamentoSemDestino
{
    public function __construct(
        private readonly CobrancaNoFinanceiro $cobrancaNoFinanceiro,
        private readonly LancamentoDeTitulo $lancamento,
    ) {
    }

    /**
     * @return array{baixa_id: int, titulo_id: int, principal: float, sobra: float}
     */
    public function baixarEmOutroTitulo(int $biz, int $pendenciaId, int $tituloId, ?int $contaInformada, int $userId): array
    {
        $trava = app(PagamentoDaVendaPeloFinanceiro::class);
        $origens = $trava->origensDosTitulos($biz, [$tituloId]);

        return DB::transaction(function () use ($trava, $origens, $biz, $pendenciaId, $tituloId, $contaInformada, $userId): array {
            array_map(fn (int $conta) => $trava->travarConta($biz, $conta), $origens); // espera o cartão do link antes de olhar o que falta
            $pendencia = $this->pendenciaAberta($biz, $pendenciaId);
            $cobranca = $this->cobranca($biz, $pendencia);
            $contaId = $this->conta($biz, $cobranca, $contaInformada);

            // SUPERADMIN: escopo explícito pela empresa da pendência (vale também fora de sessão).
            $titulo = Titulo::withoutGlobalScopes()
                ->where('business_id', $biz)
                ->where('tipo', 'receber')
                ->whereIn('status', ['aberto', 'parcial'])
                ->lockForUpdate()
                ->find($tituloId);
            if (! $titulo) {
                throw new PagamentoSemDestinoRecusado('Título a receber aberto não encontrado nesta empresa.');
            }

            $restante = $pendencia->restanteCentavos();
            $aberto = (int) round(((float) $titulo->valor_aberto) * 100);
            $principal = min($aberto, $restante);
            $sobra = $restante - $principal;
            if ($principal <= 0) {
                throw new PagamentoSemDestinoRecusado('O título escolhido não tem valor em aberto.');
            }

            $baixa = TituloBaixa::create([
                'business_id'       => $biz,
                'titulo_id'         => $titulo->id,
                'conta_bancaria_id' => $contaId,
                'valor_baixa'       => $principal / 100,
                'juros'             => 0,
                'multa'             => 0,
                'desconto'          => 0,
                'data_baixa'        => $pendencia->paga_em->format('Y-m-d'),
                'meio_pagamento'    => $this->meio($pendencia, $cobranca),
                'idempotency_key'   => $this->chave($pendencia, $restante),
                'cobranca_id'       => $pendencia->cobranca_id, // US-FIN-086: rastro baixa → cobrança
                'observacoes'       => 'Boleto pago sem título · ' . self::deOnde($pendencia) . ' aplicado neste título (US-FIN-089)',
                'created_by'        => $userId,
            ]);

            $titulo->valor_aberto = ($aberto - $principal) / 100;
            // Mesmo rótulo do resto do Financeiro (TituloAutoService): zerou → quitado; sobrou → parcial.
            $titulo->status = $aberto - $principal === 0 ? 'quitado' : 'parcial';
            $titulo->save();

            $this->fechar($pendencia, $sobra, PagamentoSemDestino::RESOLUCAO_OUTRO_TITULO, (int) $titulo->id, (int) $baixa->id, $userId);
            // Conta de venda: a situação da venda acompanha, como nas outras baixas do Financeiro. Só a situação.
            app(PagamentoDaVendaPeloFinanceiro::class)->sincronizarDoTitulo($biz, (int) $titulo->id);

            return ['baixa_id' => (int) $baixa->id, 'titulo_id' => (int) $titulo->id, 'principal' => $principal / 100.0, 'sobra' => $sobra / 100.0];
        });
    }

    /**
     * @return array{entrada_titulo_id: int, baixa_id: int, pagar_titulo_id: int, valor: float}
     */
    public function devolver(int $biz, int $pendenciaId, ?int $contaInformada, int $userId): array
    {
        return DB::transaction(function () use ($biz, $pendenciaId, $contaInformada, $userId): array {
            $pendencia = $this->pendenciaAberta($biz, $pendenciaId);
            $cobranca = $this->cobranca($biz, $pendencia);
            $contaId = $this->conta($biz, $cobranca, $contaInformada);

            $restante = $pendencia->restanteCentavos();
            $valor = $restante / 100;
            $pagaEm = $pendencia->paga_em->format('Y-m-d');
            $hoje = now()->toDateString();
            $contato = $cobranca?->contact_id;
            $nome = $cobranca?->payer_name;
            if (! $pendencia->cobranca_id && $pendencia->titulo_id !== null) {
                // SUPERADMIN: boleto do sistema antigo não tem cobrança; o cliente é o do título, na mesma empresa.
                $deOrigem = Titulo::withoutGlobalScopes()->where('business_id', $biz)->find($pendencia->titulo_id);
                $contato = $deOrigem?->cliente_id;
                $nome = $deOrigem?->cliente_descricao;
            }
            $origem = ['source' => 'pagamento_sem_destino', 'pagamento_sem_destino_id' => $pendencia->id, 'cobranca_id' => $pendencia->cobranca_id];

            // 1. Entrada: o dinheiro está no banco. Sem isto, pagar a devolução deixaria a conta negativa no Financeiro.
            $entrada = $this->lancamento->criar([
                'business_id'       => $biz,
                'tipo'              => 'receber',
                'status'            => 'quitado',
                'cliente_id'        => $contato,
                'cliente_descricao' => $nome,
                'valor_total'       => $valor,
                'valor_aberto'      => 0,
                'emissao'           => $pagaEm,
                'vencimento'        => $pagaEm,
                'competencia_mes'   => substr($pagaEm, 0, 7),
                'observacoes'       => 'Boleto pago sem título · ' . self::deOnde($pendencia) . ' · entrada a devolver ao cliente (US-FIN-089)',
                'metadata'          => $origem,
                'created_by'        => $userId,
            ]);

            $baixa = TituloBaixa::create([
                'business_id'       => $biz,
                'titulo_id'         => $entrada->id,
                'conta_bancaria_id' => $contaId,
                'valor_baixa'       => $valor,
                'juros'             => 0,
                'multa'             => 0,
                'desconto'          => 0,
                'data_baixa'        => $pagaEm,
                'meio_pagamento'    => $this->meio($pendencia, $cobranca),
                'idempotency_key'   => $this->chave($pendencia, $restante),
                'cobranca_id'       => $pendencia->cobranca_id,
                'observacoes'       => 'Boleto pago sem título · ' . self::deOnde($pendencia) . ' (US-FIN-089)',
                'created_by'        => $userId,
            ]);

            // 2. Saída a fazer: título a pagar ao cliente, aberto. Ninguém paga automaticamente.
            $pagar = $this->lancamento->criar([
                'business_id'       => $biz,
                'tipo'              => 'pagar',
                'status'            => 'aberto',
                'cliente_id'        => $contato,
                'cliente_descricao' => $nome,
                'valor_total'       => $valor,
                'valor_aberto'      => $valor,
                'emissao'           => $hoje,
                'vencimento'        => $hoje,
                'competencia_mes'   => now()->format('Y-m'),
                'observacoes'       => 'Devolver ao cliente o boleto pago sem título · ' . self::deOnde($pendencia) . ' (US-FIN-089)',
                'metadata'          => $origem + ['entrada_titulo_id' => $entrada->id],
                'created_by'        => $userId,
            ]);

            $this->fechar($pendencia, 0, PagamentoSemDestino::RESOLUCAO_DEVOLVER, (int) $pagar->id, (int) $baixa->id, $userId);

            return ['entrada_titulo_id' => (int) $entrada->id, 'baixa_id' => (int) $baixa->id, 'pagar_titulo_id' => (int) $pagar->id, 'valor' => $valor];
        });
    }

    /**
     * US-FIN-103: o banco devolveu ao cliente um pagamento já baixado. A baixa antiga fica como está. A saída do dinheiro
     * entra como conta paga no dia da devolução e, se o cliente ficou devendo, nasce uma conta nova a receber.
     *
     * @return array{saida_titulo_id: int, baixa_id: int, receber_titulo_id: int|null, valor: float}
     */
    public function registrarDevolvidoPeloBanco(int $biz, int $pendenciaId, bool $cobrarDeNovo, ?int $contaInformada, int $userId): array
    {
        return DB::transaction(function () use ($biz, $pendenciaId, $cobrarDeNovo, $contaInformada, $userId): array {
            $pendencia = $this->pendenciaAberta($biz, $pendenciaId, true);
            $cobranca = $this->cobranca($biz, $pendencia);
            $contaId = $this->conta($biz, $cobranca, $contaInformada);
            // SUPERADMIN: a conta de origem é lida na mesma empresa da pendência.
            $deOrigem = $pendencia->titulo_id === null ? null : Titulo::withoutGlobalScopes()->where('business_id', $biz)->find($pendencia->titulo_id);
            $restante = $pendencia->restanteCentavos();
            $dia = $pendencia->paga_em->format('Y-m-d');
            $comum = ['business_id' => $biz, 'cliente_id' => $deOrigem?->cliente_id ?? $cobranca?->contact_id,
                'cliente_descricao' => $deOrigem?->cliente_descricao ?? $cobranca?->payer_name, 'valor_total' => $restante / 100, 'emissao' => $dia,
                'competencia_mes' => substr($dia, 0, 7), 'created_by' => $userId,
                'metadata' => ['source' => 'pagamento_sem_destino', 'pagamento_sem_destino_id' => $pendencia->id, 'cobranca_id' => $pendencia->cobranca_id, 'titulo_origem_id' => $deOrigem?->id]];

            $saida = $this->lancamento->criar($comum + ['tipo' => 'pagar', 'status' => 'quitado', 'valor_aberto' => 0, 'vencimento' => $dia,
                'observacoes' => 'Pagamento devolvido ao cliente pelo banco · '.self::deOnde($pendencia).' (US-FIN-103)']);
            $baixa = TituloBaixa::create(['business_id' => $biz, 'titulo_id' => $saida->id, 'conta_bancaria_id' => $contaId, 'valor_baixa' => $restante / 100,
                'data_baixa' => $dia, 'meio_pagamento' => $this->meio($pendencia, $cobranca), 'idempotency_key' => $this->chaveLivre($biz, $pendencia, $restante),
                'observacoes' => 'Devolvido pelo banco · '.self::deOnde($pendencia).' (US-FIN-103)', 'created_by' => $userId]);
            $receber = ! $cobrarDeNovo ? null : $this->lancamento->criar($comum + ['tipo' => 'receber', 'status' => 'aberto', 'valor_aberto' => $restante / 100,
                'vencimento' => now()->toDateString(), 'plano_conta_id' => $deOrigem?->plano_conta_id,
                'observacoes' => 'Cobrar de novo: o banco devolveu o pagamento'.($deOrigem === null ? '' : ' da conta '.$deOrigem->numero).' (US-FIN-103)']);

            $this->fechar($pendencia, 0, $cobrarDeNovo ? PagamentoSemDestino::RESOLUCAO_COBRAR_DE_NOVO : PagamentoSemDestino::RESOLUCAO_SO_DEVOLVIDO,
                (int) ($receber ?? $saida)->id, (int) $baixa->id, $userId);

            return ['saida_titulo_id' => (int) $saida->id, 'baixa_id' => (int) $baixa->id, 'receber_titulo_id' => $receber === null ? null : (int) $receber->id, 'valor' => $restante / 100];
        });
    }

    /** US-FIN-103: a contestação foi vencida e o dinheiro voltou para a empresa. Fecha a pendência sem lançar nada. */
    public function dinheiroFicou(int $biz, int $pendenciaId, int $userId): void
    {
        DB::transaction(fn () => $this->fechar($this->pendenciaAberta($biz, $pendenciaId, true), 0, PagamentoSemDestino::RESOLUCAO_DINHEIRO_FICOU, null, null, $userId));
    }

    private function meio(PagamentoSemDestino $pendencia, ?Cobranca $cobranca): string
    {
        return ! $pendencia->cobranca_id
            ? 'boleto'
            : $this->cobrancaNoFinanceiro->meioPagamento($cobranca?->tipo, $cobranca?->forma_pagamento);
    }

    private static function deOnde(PagamentoSemDestino $pendencia): string
    {
        return $pendencia->cobranca_id ? 'cobrança #' . $pendencia->cobranca_id : 'boleto do sistema antigo';
    }

    private function pendenciaAberta(int $biz, int $pendenciaId, bool $devolvida = false): PagamentoSemDestino
    {
        // SUPERADMIN: escopo explícito pela empresa da sessão, com trava da linha.
        $pendencia = PagamentoSemDestino::withoutGlobalScopes()
            ->where('business_id', $biz)
            ->lockForUpdate()
            ->find($pendenciaId);
        if (! $pendencia) {
            throw new PagamentoSemDestinoRecusado('Pagamento não encontrado nesta empresa.');
        }
        if ($pendencia->status !== PagamentoSemDestino::STATUS_PENDENTE || $pendencia->restanteCentavos() <= 0) {
            throw new PagamentoSemDestinoRecusado('Este pagamento já teve destino decidido.');
        }
        // O dinheiro que o banco devolveu não está mais aqui para baixar outra conta, e o que está aqui não foi devolvido.
        if (($pendencia->motivo === PagamentoSemDestino::MOTIVO_DEVOLVIDO_PELO_BANCO) !== $devolvida) {
            throw new PagamentoSemDestinoRecusado($devolvida ? 'O banco não devolveu este pagamento.' : 'O banco já devolveu este dinheiro ao cliente.');
        }

        return $pendencia;
    }

    private function cobranca(int $biz, PagamentoSemDestino $pendencia): ?Cobranca
    {
        // SUPERADMIN: cobrança lida pela empresa da pendência.
        return Cobranca::withoutGlobalScopes()->where('business_id', $biz)->find($pendencia->cobranca_id);
    }

    private function conta(int $biz, ?Cobranca $cobranca, ?int $contaInformada): int
    {
        $daCobranca = $cobranca ? $this->cobrancaNoFinanceiro->contaBancaria($cobranca, $biz) : null;
        if ($daCobranca !== null) {
            return $daCobranca;
        }
        if ($contaInformada !== null && ContaBancaria::where('business_id', $biz)->whereKey($contaInformada)->exists()) {
            return $contaInformada;
        }

        throw new PagamentoSemDestinoRecusado('Escolha a conta bancária em que o dinheiro entrou.');
    }

    private function fechar(PagamentoSemDestino $pendencia, int $sobraCentavos, string $resolucao, ?int $destinoTituloId, ?int $baixaId, int $userId): void
    {
        // Centavos inteiros → texto com 2 casas: a coluna é decimal e o model tipa string; o valor gravado não muda.
        $pendencia->valor_restante = number_format($sobraCentavos / 100, 2, '.', '');
        $pendencia->destino_titulo_id = $destinoTituloId;
        $pendencia->destino_baixa_id = $baixaId;
        $pendencia->resolucao = $resolucao;
        $pendencia->resolvido_por = $userId;
        $pendencia->resolvido_em = now();
        if ($sobraCentavos === 0) {
            $pendencia->status = PagamentoSemDestino::STATUS_RESOLVIDO;
        }
        $pendencia->save();
    }

    /** UUID determinístico por (pendência, quanto faltava): o mesmo clique repetido bate no UNIQUE da baixa. */
    /** A pendência está travada e aberta: chave já usada é de outra parcela do cartão, do mesmo valor, decidida antes. */
    private function chaveLivre(int $biz, PagamentoSemDestino $pendencia, int $restanteCentavos): string
    {
        for ($n = 0; ; $n++) {
            $chave = $this->chave($pendencia, $restanteCentavos, $n);
            if (! DB::table('fin_titulo_baixas')->where('business_id', $biz)->where('idempotency_key', $chave)->exists()) {
                return $chave;
            }
        }
    }

    private function chave(PagamentoSemDestino $pendencia, int $restanteCentavos, int $vez = 0): string
    {
        $h = md5('financeiro.pagamento-sem-destino.' . $pendencia->id . '.' . $restanteCentavos . ($vez > 0 ? '.' . $vez : ''));

        return sprintf('%s-%s-%s-%s-%s', substr($h, 0, 8), substr($h, 8, 4), substr($h, 12, 4), substr($h, 16, 4), substr($h, 20, 12));
    }
}
