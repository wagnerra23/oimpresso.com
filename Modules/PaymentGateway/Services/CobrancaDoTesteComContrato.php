<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Services;

use App\Notifications\AvisoDaLojaNotification;
use App\Services\Support\SupportAccessService;
use App\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Financeiro\Models\PagamentoSemDestino;
use Modules\Officeimpresso\Services\SituacaoPagamento;
use Modules\PaymentGateway\Contracts\PaymentGatewayContract;
use Modules\PaymentGateway\Exceptions\CobrancaJaPagaException;
use Modules\PaymentGateway\Jobs\CancelarCobrancasDaVendaJob;
use Modules\PaymentGateway\Models\Cobranca;
use Ramsey\Uuid\Uuid;

/**
 * US-RB-086 · a cobrança do fim do teste que saiu antes de o contrato de mensalidade nascer (decisão [W] 2026-12-31).
 *
 *  - em aberto: cai no banco, e o cliente fica devendo só a fatura do contrato;
 *  - já paga (aqui ou só no banco): não muda nada, a equipe é avisada uma vez por cobrança;
 *  - paga depois de cancelada: quem trata é o `CobrancaCanceladaPaga` (Pagamentos sem destino).
 *
 * Só a cobrança do fim do teste (`onda5b-sub-`). A compra que o cliente fez na tela tem a mesma origem, mas foi escolha
 * dele: aparece na contagem e nunca é cancelada por aqui.
 *
 * Cross-tenant de propósito: a cobrança é da operadora, a assinatura é da empresa-cliente e o contrato é de quem cobra a
 * mensalidade. Para fora sai só número de identificação: nenhum nome, documento ou valor.
 */
class CobrancaDoTesteComContrato
{
    public const TIPO_ALERTA = 'cobranca_teste_e_contrato';

    private const CHAVE_DO_TESTE = 'onda5b-sub-';

    public function __construct(
        private readonly PaymentGatewayContract $gateway,
        private readonly SituacaoPagamento $situacao,
    ) {}

    /**
     * As cobranças de licença das empresas que têm contrato valendo.
     *
     * @param  list<int>|null  $empresas  só estas empresas-clientes; null = todas
     * @return Collection<int, array{cobranca: int, empresa: int, status: string, do_teste: bool, sem_destino: bool}>
     */
    public function pares(?array $empresas = null): Collection
    {
        $temContrato = [];

        return DB::table('cobrancas as c')->join('subscriptions as s', 's.id', '=', 'c.origem_id')
            ->where('c.origem_type', 'subscription_license')
            ->when($empresas !== null, fn ($q) => $q->whereIn('s.business_id', $empresas))
            ->orderBy('c.id')
            ->get(['c.id', 's.business_id as empresa', 'c.status', 'c.idempotency_key'])
            ->filter(function (object $l) use (&$temContrato): bool {
                return $temContrato[(int) $l->empresa] ??= $this->situacao->temContrato((int) $l->empresa);
            })
            ->map(fn (object $l): array => [
                'cobranca' => (int) $l->id, 'empresa' => (int) $l->empresa, 'status' => (string) $l->status,
                'do_teste' => str_starts_with((string) $l->idempotency_key, self::CHAVE_DO_TESTE),
                // SUPERADMIN: rotina sem sessão; a pendência é da operadora e vem pelo id da cobrança dela.
                'sem_destino' => PagamentoSemDestino::withoutGlobalScopes()->where('cobranca_id', $l->id)->exists(),
            ])->values()->toBase();
    }

    /**
     * Cancela as abertas e avisa das pagas. Pode rodar de novo à vontade: a cancelada sai da lista e o aviso não se repete.
     *
     * @param  list<int>|null  $empresas
     * @return array{canceladas: list<int>, pagas: list<int>, falhas: array<int, string>} números das cobranças
     */
    public function acertar(?array $empresas = null): array
    {
        $saida = ['canceladas' => [], 'pagas' => [], 'falhas' => []];
        foreach ($this->pares($empresas)->where('do_teste', true) as $par) {
            $id = $par['cobranca'];
            if ($par['status'] === 'paga' && ! $par['sem_destino']) {
                $saida['pagas'][] = $id;
                $this->avisarPaga($id, $par['empresa']);
            }
            if (! in_array($par['status'], CancelarCobrancasDaVendaJob::ABERTAS, true)) {
                continue;
            }
            try {
                $this->cancelar($id);
                $saida['canceladas'][] = $id;
            } catch (CobrancaJaPagaException) {
                $saida['pagas'][] = $id;
                $this->avisarPaga($id, $par['empresa']);
            } catch (\Throwable $e) {
                $saida['falhas'][$id] = $e->getMessage();
                Log::warning('[US-RB-086] o banco não cancelou a cobrança do fim do teste', ['cobranca_id' => $id, 'business_id' => $par['empresa'], 'erro' => $e->getMessage()]);
            }
        }

        return $saida;
    }

    /** O banco não cancelou depois de todas as tentativas. A rodada da manhã tenta de novo. */
    public function avisarFalha(int $contatoId): void
    {
        $this->avisar("falha:{$contatoId}", 'Cobrança do teste não cancelada no banco',
            "O contrato do contato #{$contatoId} nasceu, mas a cobrança do fim do teste continua aberta. A rotina das 08:00 tenta de novo.\nPara ver: php artisan paymentgateway:teste-e-contrato");
    }

    private function cancelar(int $id): void
    {
        // SUPERADMIN: job e rotina sem sessão; a cobrança é da operadora e veio de pares(), pelo id.
        $cobranca = Cobranca::withoutGlobalScopes()->findOrFail($id);
        if (trim((string) $cobranca->getAttribute('gateway_external_id')) === '') {
            $cobranca->update(['status' => 'cancelada']); // nunca chegou ao banco: não há o que cancelar lá

            return;
        }
        $this->gateway->cancelar($cobranca, 'O cliente assinou o contrato de mensalidade');
    }

    private function avisarPaga(int $id, int $empresa): void
    {
        $this->avisar("paga:{$id}", 'Cliente com contrato já tinha pago a cobrança do teste',
            "Empresa {$empresa}: a cobrança #{$id} do fim do teste está paga e agora existe um contrato de mensalidade. Nada foi mudado: confira se o cliente pagou o mesmo mês duas vezes.");
    }

    /** Um registro na lista interna (sem empresa dona) e um recado no sino da equipe da plataforma. Nunca vai a cliente. */
    private function avisar(string $chave, string $titulo, string $descricao): void
    {
        try {
            $agora = now();
            $novo = DB::table('mcp_alertas_eventos')->insertOrIgnore([
                'user_id' => null, 'business_id' => null, 'tipo' => self::TIPO_ALERTA, 'severidade' => 'high', 'titulo' => $titulo, 'descricao' => $descricao,
                'chave_idempotencia' => self::TIPO_ALERTA.':'.$chave, 'metadata' => json_encode(['origem' => self::class]),
                'status' => 'aberto', 'criado_em' => $agora, 'created_at' => $agora, 'updated_at' => $agora,
            ]);
            if ($novo === 0) {
                return;
            }
            $aviso = new AvisoDaLojaNotification("{$titulo}. {$descricao}", '/financeiro/cobranca', self::TIPO_ALERTA.':'.$chave);
            foreach (app(SupportAccessService::class)->equipeDaPlataforma() as $pessoa) {
                DB::table('notifications')->insertOrIgnore([
                    'id' => Uuid::uuid5(Uuid::NAMESPACE_OID, "{$aviso->dia}:{$pessoa->id}")->toString(),
                    'type' => AvisoDaLojaNotification::class, 'notifiable_type' => User::class, 'notifiable_id' => $pessoa->id,
                    'data' => json_encode($aviso->toDatabase($pessoa), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    'read_at' => null, 'created_at' => $agora, 'updated_at' => $agora,
                ]);
            }
        } catch (\Throwable $e) {
            Log::error('[US-RB-086] aviso não gravado', ['chave' => $chave, 'erro' => $e->getMessage()]);
        }
    }
}
