<?php

declare(strict_types=1);

namespace Modules\Financeiro\Listeners;

use App\Services\Sells\PagamentoDaVendaPeloFinanceiro;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Financeiro\Models\PagamentoSemDestino;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloBaixa;
use Modules\Financeiro\Services\CobrancaAbertaDoTitulo;
use Modules\Financeiro\Services\CobrancaNoFinanceiro;
use Modules\Financeiro\Services\LancamentoDeTitulo;
use Modules\Financeiro\Services\LinkDePagamentoDoTitulo;
use Modules\PaymentGateway\Events\CobrancaPaga;
use Modules\PaymentGateway\Listeners\LancarPagamentoDaCobrancaNaVenda;
use Modules\PaymentGateway\Jobs\CancelarCobrancasDaVendaJob;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Services\DescontoPontualidade;

/**
 * Auto-baixa: cobrança paga → Titulo a receber + TituloBaixa quitada em fin_titulos.
 *
 * ADR 0170 Onda 5 SIMPLIFICADA — integração Financeiro pedida por Wagner
 * 2026-05-19 ("fazer integrar com o financeiro").
 *
 * Escopo conservador (Onda 5 inicial):
 *   - Processa SOMENTE a empresa dona do SaaS (`app.saas_owner_business_id`, hoje 1).
 *     2026-11-05: o business_id gravado vem do EVENTO (que já foi conferido contra a
 *     dona), não de um 1 fixo — com SAAS_OWNER_BUSINESS_ID diferente de 1 o título e a
 *     baixa iam parar na empresa 1.
 *     Cobranças de tenants emitidas para clientes finais deles entram em
 *     ondas separadas (Sells/Invoice listener — fora de escopo aqui).
 *   - Cobrança de venda (`sale`): não cria título. A conta da venda já existe e o pagamento lançado na
 *     venda a baixa (LancarPagamentoDaCobrancaNaVenda).
 *   - Origem 'manual' (enum fin_titulos não inclui 'paymentgateway' — não
 *     mexer no enum agora pra não migrar prod). metadata.source preserva trail.
 *
 * Idempotência:
 *   - Listener verifica se Titulo já existe pra (business_id do evento, origem='manual',
 *     origem_id=cobrancaId) antes de inserir.
 *   - TituloBaixa usa idempotency_key UUID derivado de cobranca_id (determinístico).
 *
 * Conta bancária resolver:
 *   1. payment_gateway_credentials.conta_bancaria_id == ContaBancaria.account_id, depois
 *      ContaBancaria.payment_gateway_credential_id (ver resolveContaBancaria)
 *   2. Fallback: ContaBancaria do business do evento + ativo_para_boleto=true (primeira)
 *   3. Se nenhuma resolve: cria Titulo SEM Baixa + log warning (Wagner reconcilia)
 *
 * Multi-tenant Tier 0: somente a empresa dona, e sempre no business_id do evento.
 */
final class OnCobrancaPagaCreateFinanceiroTitulo
{
    public function handle(CobrancaPaga $event): void
    {
        if ($event->businessId !== (int) config('app.saas_owner_business_id')) {
            // US-FIN-088 (2026-12-09, [W] "pode ligar para todos clientes"): fora da empresa dona, o
            // boleto gerado a partir de um título baixa esse título em qualquer empresa, sem exigir
            // link nem flag. Venda, avulsa e mensalidade seguem fora (lá o Financeiro não cria título).
            $this->baixarTituloDoBoleto($event);

            return;
        }

        $biz = $event->businessId;

        // SUPERADMIN: listener SaaS roda sem sessão; a cobrança é lida pelo id E pelo business_id do evento
        $cobranca = Cobranca::withoutGlobalScopes()->where('business_id', $biz)->find($event->cobrancaId);
        if (!$cobranca) {
            Log::error('[onda5][financeiro] CobrancaPaga sem registro Cobranca correspondente', [
                'cobranca_id' => $event->cobrancaId,
                'business_id' => $biz,
            ]);

            return;
        }

        // created_by é NOT NULL e o webhook não tem usuário: o 1º usuário da empresa dona.
        $autor = (int) (DB::table('users')->where('business_id', $biz)->orderBy('id')->value('id') ?? 0);
        if ($autor <= 0) {
            Log::warning('[onda5][financeiro] título não criado: empresa dona sem usuário', ['cobranca_id' => $event->cobrancaId]);

            return;
        }

        // Gerar Boleto no drawer (2026-06-08): cobrança nascida de um título que
        // JÁ existe (origem_type='fin_titulo', botão "Gerar boleto" da Visão
        // Unificada) → dá BAIXA nesse título em vez de criar PG-xxx, senão o
        // recebível contaria em DOBRO (título original aberto + PG-xxx quitado).
        if ($cobranca->origem_type === 'fin_titulo' && $cobranca->origem_id) {
            $this->baixarTituloExistente($event, $cobranca, $biz, $autor);

            return;
        }

        // Cobrança de uma venda: a conta dela já existe e é baixada pelo pagamento que o retorno lança na venda,
        // como nas outras empresas. Um PG- aqui contaria o mesmo dinheiro em duas contas.
        if (app(LancarPagamentoDaCobrancaNaVenda::class)->cuidaDe($cobranca)) {
            return;
        }

        // SUPERADMIN: listener sem sessão; o business_id vem explícito do evento.
        $tituloExistente = Titulo::withoutGlobalScopes()->where('business_id', $biz)
            ->where('origem', 'manual')
            ->where('origem_id', $event->cobrancaId)
            ->first();

        if ($tituloExistente) {
            return; // Idempotência — listener já processou
        }

        $contaBancariaId = $this->resolveContaBancaria($cobranca, $biz);

        DB::transaction(function () use ($event, $cobranca, $contaBancariaId, $biz, $autor): void {
            $valorCentavos = (int) $cobranca->valor_centavos;
            $valor = $valorCentavos / 100;
            $pagoCentavos = (int) ($cobranca->valor_pago_centavos ?? $valorCentavos);
            $pagaEm = $event->pagaEm;
            $descontoCentavos = $this->descontoReconhecido($cobranca, $valorCentavos, $pagoCentavos, $pagaEm);
            // Mesma conta da baixa do boleto do título: o principal vai até o valor da cobrança, o que passou é
            // juros, e o que faltou fica em aberto.
            $principalCentavos = min($valorCentavos, $pagoCentavos + $descontoCentavos);
            $jurosCentavos = $pagoCentavos + $descontoCentavos - $principalCentavos;
            $abertoCentavos = $contaBancariaId ? $valorCentavos - $principalCentavos : $valorCentavos;
            $clienteDescricao = $cobranca->payer_name
                ?? ($cobranca->descricao !== '' ? $cobranca->descricao : null);

            // US-FIN-085: criação pelo LancamentoDeTitulo; o número PG- segue fixo (não usa a sequência R-).
            $titulo = app(LancamentoDeTitulo::class)->criar([
                'business_id'        => $biz,
                'numero'             => 'PG-' . $event->cobrancaId,
                'tipo'               => 'receber',
                'status'             => match (true) {
                    ! $contaBancariaId => 'aberto',
                    $abertoCentavos === 0 => 'quitado',
                    default => 'parcial',
                },
                'cliente_id'         => $cobranca->contact_id,
                'cliente_descricao'  => $clienteDescricao,
                'valor_total'        => $valor,
                'valor_aberto'       => $abertoCentavos / 100,
                'moeda'              => 'BRL',
                'emissao'            => $cobranca->created_at?->toDateString() ?? $pagaEm->format('Y-m-d'),
                'vencimento'         => $cobranca->vencimento->toDateString(),
                'competencia_mes'    => $pagaEm->format('Y-m'),
                'origem'             => 'manual',
                'origem_id'          => $event->cobrancaId,
                'observacoes'        => 'PaymentGateway cobrança #' . $event->cobrancaId
                    . ($cobranca->origem_type === 'subscription_license'
                        ? ' (Mensalidade SaaS)' : ''),
                'metadata'           => [
                    'source'                       => 'paymentgateway_cobranca',
                    'cobranca_id'                  => $event->cobrancaId,
                    'cobranca_origem_type'         => $cobranca->origem_type,
                    'cobranca_origem_id'           => $cobranca->origem_id,
                    'cobranca_tipo'                => $cobranca->tipo,
                    'cobranca_forma_pagamento'     => $cobranca->forma_pagamento,
                    'gateway_external_id'          => $cobranca->gateway_external_id,
                    'payment_gateway_credential_id' => $cobranca->payment_gateway_credential_id,
                ],
                'created_by'         => $autor, // listener roda em contexto webhook, sem usuário
            ]);

            if (!$contaBancariaId) {
                Log::warning('[onda5][financeiro] Titulo criado SEM Baixa (conta bancaria nao resolvida)', [
                    'cobranca_id' => $event->cobrancaId,
                    'titulo_id'   => $titulo->id,
                    'payment_gateway_credential_id' => $cobranca->payment_gateway_credential_id,
                ]);

                return;
            }

            TituloBaixa::create([
                'business_id'        => $biz,
                'titulo_id'          => $titulo->id,
                'conta_bancaria_id'  => $contaBancariaId,
                // valor_baixa é o principal abatido; o recebido é valor_baixa + juros + multa − desconto
                // (Dashboard, Relatórios, Impostos, ExportacaoContabilService). Com desconto de pontualidade
                // o cliente pagou menos que o principal: o desconto entra à parte, não no valor_baixa.
                'valor_baixa'        => $principalCentavos / 100,
                'juros'              => $jurosCentavos / 100,
                'multa'              => 0,
                'desconto'           => $descontoCentavos / 100,
                'data_baixa'         => $pagaEm->format('Y-m-d'),
                'meio_pagamento'     => $this->mapMeioPagamento($cobranca->tipo, $cobranca->forma_pagamento),
                'idempotency_key'    => $this->buildIdempotencyKey($event->cobrancaId),
                'cobranca_id'        => $event->cobrancaId, // US-FIN-086: rastro baixa → cobrança
                'observacoes'        => 'Auto-baixa via PaymentGateway cobranca #' . $event->cobrancaId,
                'created_by'         => $autor,
            ]);
        });
    }

    /**
     * US-FIN-088 — baixa fora da empresa dona do SaaS: o título que gerou o boleto (botão "Gerar
     * boleto" ou link de pagamento, US-FIN-081), em qualquer empresa.
     *
     * A cobrança é conferida pelo business_id do evento e precisa ter nascido do próprio título.
     * A flag `financeiro.link_pagamento.enabled` governa só a página pública, não esta baixa.
     */
    private function baixarTituloDoBoleto(CobrancaPaga $event): void
    {
        if ($event->origemType !== 'fin_titulo' || ! $event->origemId) {
            return;
        }
        $biz = $event->businessId;
        // SUPERADMIN: webhook roda sem sessão; a cobrança é lida pelo id E pelo business_id do evento.
        $cobranca = Cobranca::withoutGlobalScopes()->where('business_id', $biz)->find($event->cobrancaId);
        if (! $cobranca || $cobranca->origem_type !== 'fin_titulo' || (int) $cobranca->origem_id !== $event->origemId) {
            return;
        }
        // created_by é NOT NULL: a baixa fica em nome de quem gerou o link (senão, o 1º usuário da empresa).
        $autor = (int) (DB::table('fin_titulo_links_pagamento')->where('business_id', $biz)->where('titulo_id', $event->origemId)
            ->whereNotNull('created_by')->orderByDesc('id')->value('created_by')
            ?? DB::table('users')->where('business_id', $biz)->orderBy('id')->value('id'));
        if ($autor <= 0) {
            Log::warning('[boleto-titulo][financeiro] título não baixado: empresa sem usuário', ['cobranca_id' => $event->cobrancaId]);

            return;
        }

        $this->baixarTituloExistente($event, $cobranca, $biz, $autor);
    }

    /**
     * Baixa um título PRÉ-EXISTENTE quando a cobrança nasceu dele (origem_type
     * 'fin_titulo' — botão "Gerar boleto" do drawer). Cria a TituloBaixa e
     * fecha o título, sem criar título novo (evita duplo-recebível).
     *
     * Idempotente via idempotency_key determinístico da TituloBaixa.
     */
    private function baixarTituloExistente(CobrancaPaga $event, Cobranca $cobranca, int $biz, int $autor): void
    {
        // Pix e boleto da mesma conta podem ser pagos juntos: o segundo aviso espera a trava do título e lê o que
        // sobrou depois do primeiro. Ler antes da trava baixaria a mesma conta duas vezes.
        $baixou = DB::transaction(fn (): bool => $this->baixarComTrava($event, $cobranca, $biz, $autor));

        if ($baixou) {
            $this->pagarAVenda($event);
        }
    }

    /** @return bool o título tem a baixa desta cobrança (feita agora ou num aviso anterior) */
    private function baixarComTrava(CobrancaPaga $event, Cobranca $cobranca, int $biz, int $autor): bool
    {
        // SUPERADMIN: listener sem sessão; o business_id vem explícito (dono do SaaS ou o da cobrança).
        $titulo = Titulo::withoutGlobalScopes()->where('business_id', $biz)
            ->where('id', $cobranca->origem_id)
            ->lockForUpdate()
            ->first();

        if (!$titulo) {
            Log::warning('[boleto-drawer][financeiro] CobrancaPaga origem fin_titulo sem título correspondente', [
                'cobranca_id' => $event->cobrancaId,
                'titulo_id'   => $cobranca->origem_id,
            ]);
            $this->registrarSemDestino($event, $cobranca, $biz, null, PagamentoSemDestino::MOTIVO_TITULO_NAO_ENCONTRADO);

            return false;
        }

        // A idempotência vem ANTES do status: o aviso repetido de uma cobrança que já quitou este
        // título não é pagamento sem destino.
        $idemKey = $this->buildIdempotencyKey($event->cobrancaId);
        // SUPERADMIN: idem acima — escopo pelo business_id explícito.
        if (TituloBaixa::withoutGlobalScopes()->where('business_id', $biz)->where('idempotency_key', $idemKey)->exists()) {
            return true; // baixa já registrada; UC-COB-14: quem chama completa a venda se faltou
        }

        // UC-FBT-18: parte já recebida no celular. O título do boleto ficou quitado com a parte, e o que falta está no
        // restante: é ele que o banco pagou.
        if ($titulo->status === 'quitado' && ($resto = app(CobrancaAbertaDoTitulo::class)->restanteAberto($biz, (int) $titulo->id)) !== null) {
            // SUPERADMIN: idem — o id saiu de uma busca pelo business_id do evento.
            $titulo = Titulo::withoutGlobalScopes()->where('business_id', $biz)->lockForUpdate()->findOrFail($resto);
        }

        if (in_array($titulo->status, ['quitado', 'cancelado'], true)) {
            // US-FIN-089: o dinheiro entrou e o título não tem o que baixar (boleto pago duas vezes,
            // ou título cancelado com o boleto vivo no banco). Vira pendência; nada baixa.
            $this->registrarSemDestino($event, $cobranca, $biz, (int) $titulo->id, $titulo->status === 'quitado'
                ? PagamentoSemDestino::MOTIVO_TITULO_QUITADO
                : PagamentoSemDestino::MOTIVO_TITULO_CANCELADO);
            CancelarCobrancasDaVendaJob::avisarPagamento($cobranca); // US-FIN-116: só se a conta é de venda cancelada

            return false;
        }

        $contaBancariaId = $this->resolveContaBancaria($cobranca, $biz);
        $pagaEm = $event->pagaEm;
        if (! $contaBancariaId) {
            $this->registrarSemDestino($event, $cobranca, $biz, (int) $titulo->id, PagamentoSemDestino::MOTIVO_SEM_CONTA);
            // US-FIN-088: sem conta resolvida não há baixa, e o título não muda de valor. Antes o
            // valor em aberto caía sem nenhuma baixa registrada (o dinheiro sumia do relatório).
            $titulo->metadata = array_merge($titulo->metadata ?? [], [
                'boleto_pago' => ['cobranca_id' => $event->cobrancaId, 'paga_em' => $pagaEm->format('Y-m-d'), 'sem_conta' => true],
            ]);
            $titulo->save();
            Log::warning('[boleto-drawer][financeiro] Título NÃO baixado (conta bancária não resolvida)', [
                'cobranca_id' => $event->cobrancaId,
                'titulo_id'   => $titulo->id,
            ]);

            return false;
        }

        // Tudo em centavos. Recebido = principal + juros − desconto (regra do valor_baixa, ver acima).
        $abertoCentavos = (int) round(((float) $titulo->valor_aberto) * 100);
        $pagoCentavos = (int) ($cobranca->valor_pago_centavos ?? $cobranca->valor_centavos);
        // P-086: desconto de pontualidade só entra se o pagamento chegou até a data limite.
        $descontoCentavos = $this->descontoReconhecido($cobranca, $abertoCentavos, $pagoCentavos, $pagaEm);
        // US-FIN-088: o principal nunca passa do aberto; o que o cliente pagou acima do valor do BOLETO é juros
        // (pago depois do vencimento), como no título migrado (UC-FBOL-02). O que passou só do aberto é dinheiro do
        // cliente: parte do título já tinha sido recebida, ou o valor caiu, depois da emissão (UC-FBT-18).
        // UC-VLOJ-629: a cobrança do link já saiu com a multa e os juros da loja; eles vão às colunas deles, e o resto segue igual.
        ['multa' => $multaDaLoja, 'juros' => $jurosDaLoja] = CobrancaAbertaDoTitulo::acrescimo($cobranca);
        if ($multaDaLoja + $jurosDaLoja >= $pagoCentavos) {
            $multaDaLoja = $jurosDaLoja = 0; // pagou menos que o acréscimo: tudo abate a dívida, e a pessoa confere
        }
        $quitadoCentavos = $pagoCentavos - $multaDaLoja - $jurosDaLoja + $descontoCentavos;
        $principalCentavos = min($abertoCentavos, $quitadoCentavos);
        $jurosCentavos = min($quitadoCentavos - $principalCentavos, max(0, $quitadoCentavos - $cobranca->principalCentavos()));
        $sobraCentavos = $quitadoCentavos - $principalCentavos - $jurosCentavos;

        TituloBaixa::create([
            'business_id'       => $biz,
            'titulo_id'         => $titulo->id,
            'conta_bancaria_id' => $contaBancariaId,
            'valor_baixa'       => $principalCentavos / 100,
            'juros'             => ($jurosCentavos + $jurosDaLoja) / 100,
            'multa'             => $multaDaLoja / 100,
            'desconto'          => $descontoCentavos / 100,
            'data_baixa'        => $pagaEm->format('Y-m-d'),
            'meio_pagamento'    => $this->mapMeioPagamento($cobranca->tipo, $cobranca->forma_pagamento),
            'idempotency_key'   => $idemKey,
            'cobranca_id'       => $event->cobrancaId, // US-FIN-086: rastro baixa → cobrança
            'observacoes'       => 'Auto-baixa boleto drawer · cobrança #' . $event->cobrancaId,
            'created_by'        => $autor,
        ]);

        $titulo->valor_aberto = ($abertoCentavos - $principalCentavos) / 100;
        if ($abertoCentavos - $principalCentavos === 0) {
            $titulo->status = 'quitado';
        }
        $titulo->metadata = array_merge($titulo->metadata ?? [], [
            'boleto_pago' => [
                'cobranca_id' => $event->cobrancaId,
                'paga_em'     => $pagaEm->format('Y-m-d'),
            ],
        ]);
        $titulo->save();
        if ($sobraCentavos > 0) {
            $this->registrarSemDestino($event, $cobranca, $biz, (int) $titulo->id, PagamentoSemDestino::MOTIVO_PAGO_A_MAIS, $sobraCentavos);
        }

        return true;
    }

    /**
     * UC-COB-14 — depois da baixa do título, o pagamento na venda (quando o título é de venda).
     * A ORDEM importa: a venda paga cancela o título dela (TituloAutoService, "quitada no caixa");
     * se o pagamento viesse antes, a baixa daqui acharia o título cancelado e o dinheiro viraria
     * pendência sem destino. Por isso quem chama é este listener, depois da baixa, e não o evento.
     */
    private function pagarAVenda(CobrancaPaga $event): void
    {
        // Quando a baixa caiu no restante, lançar o pagamento do banco na venda não caberia na parte que o título do
        // boleto tem hoje: a venda guarda só a situação (UC-SH-19).
        if (! $this->foiParaORestante($event)) {
            app(LancarPagamentoDaCobrancaNaVenda::class)->depoisDaBaixaDoTitulo($event);
        }
        if ($event->origemId) {
            app(PagamentoDaVendaPeloFinanceiro::class)->sincronizarDoTitulo($event->businessId, $event->origemId);
        }
    }

    /** A baixa desta cobrança caiu no restante, e não no título que gerou o boleto. */
    private function foiParaORestante(CobrancaPaga $event): bool
    {
        // SUPERADMIN: webhook sem sessão; o business_id vem explícito do evento.
        $titulo = TituloBaixa::withoutGlobalScopes()->where('business_id', $event->businessId)
            ->where('idempotency_key', $this->buildIdempotencyKey($event->cobrancaId))->value('titulo_id');

        return $titulo !== null && (int) $titulo !== $event->origemId;
    }

    /**
     * US-FIN-089 — registra o boleto pago que não virou baixa. Não mexe em título nem em baixa e
     * não cria título: só deixa a pendência para o financeiro decidir (devolver, crédito, outro título).
     *
     * Idempotente por (business_id, cobranca_id): o banco avisar de novo não duplica.
     */
    private function registrarSemDestino(CobrancaPaga $event, Cobranca $cobranca, int $biz, ?int $tituloId, string $motivo, ?int $sobraCentavos = null): void
    {
        $pagoCentavos = (int) ($cobranca->valor_pago_centavos ?? $cobranca->valor_centavos);

        // SUPERADMIN: webhook sem sessão; o business_id vem explícito do evento.
        PagamentoSemDestino::withoutGlobalScopes()->firstOrCreate(
            ['business_id' => $biz, 'cobranca_id' => $event->cobrancaId],
            [
                'titulo_id'  => $tituloId,
                'motivo'     => $motivo,
                'valor_pago' => $pagoCentavos / 100,
                'valor_restante' => $sobraCentavos === null ? null : $sobraCentavos / 100,
                'paga_em'    => $event->pagaEm->format('Y-m-d'),
                'status'     => PagamentoSemDestino::STATUS_PENDENTE,
            ],
        );
        Log::warning('[boleto-titulo][financeiro] pagamento sem título aberto: pendência registrada', [
            'cobranca_id' => $event->cobrancaId,
            'titulo_id'   => $tituloId,
            'motivo'      => $motivo,
        ]);
    }

    /**
     * Resolve a conta bancária que recebeu a cobrança.
     *
     * Canon Onda 5 (Wagner 2026-05-19) — resolve em 3 camadas:
     *   1. CANON: payment_gateway_credentials.conta_bancaria_id (wizard step 3)
     *      → fin_contas_bancarias.account_id matchando
     *   2. LEGACY: fin_contas_bancarias.payment_gateway_credential_id (FK reverso)
     *   3. FALLBACK: primeira ContaBancaria ativa do business
     */
    private function resolveContaBancaria(Cobranca $cobranca, int $biz): ?int
    {
        return app(CobrancaNoFinanceiro::class)->contaBancaria($cobranca, $biz);
    }

    /**
     * P-086 — desconto de pontualidade que a baixa reconhece, em centavos.
     *
     * Lê o desconto que foi ao banco (gravado na cobrança na emissão) e só o aceita se o
     * pagamento chegou até a data limite e cobre o valor menos o desconto. Fora disso, 0:
     * o título fica com o restante em aberto, como antes.
     */
    private function descontoReconhecido(Cobranca $cobranca, int $abertoCentavos, int $pagoCentavos, \DateTimeImmutable $pagaEm): int
    {
        $desconto = $cobranca->payload_gateway['desconto_pontualidade'] ?? null;
        if (! is_array($desconto)) {
            return 0;
        }

        return DescontoPontualidade::reconhecidoNaBaixaCentavos($desconto, $abertoCentavos, $pagoCentavos, $pagaEm);
    }

    private function mapMeioPagamento(?string $cobrancaTipo, ?string $formaPagamento): string
    {
        return app(CobrancaNoFinanceiro::class)->meioPagamento($cobrancaTipo, $formaPagamento);
    }

    /**
     * UUID determinístico baseado em cobrancaId — garante idempotência
     * mesmo se listener rodar 2x (uk_baixa_idempotency previne dupla baixa).
     *
     * Formato 36-char UUID derivado de md5 (não criptográfico — apenas anti-dupla
     * dentro do mesmo business_id pelo (business_id, idempotency_key) unique).
     */
    private function buildIdempotencyKey(int $cobrancaId): string
    {
        $hash = md5('paymentgateway.onda5.cobranca-' . $cobrancaId);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hash, 0, 8),
            substr($hash, 8, 4),
            substr($hash, 12, 4),
            substr($hash, 16, 4),
            substr($hash, 20, 12),
        );
    }
}
