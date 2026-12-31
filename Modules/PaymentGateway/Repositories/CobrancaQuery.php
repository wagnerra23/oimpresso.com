<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\BoletoNoBanco;
use Modules\PaymentGateway\Services\CobrancaVivaDaDivida;

/**
 * Repository de leitura pra Cobrança UI (F3 Tela 1 /financeiro/cobranca).
 *
 * Multi-tenant Tier 0 — herda business_id global scope via HasBusinessScope
 * dos Models. Filtros via querystring shape conforme charter.
 *
 * Performance: limit 100 cobranças, eager load credential.contaBancaria.account
 * pra evitar N+1. Shape via $this->shape() helper (T-AP-5 LICOES).
 *
 * Idempotente / read-only. Usado dentro de Inertia::defer() no Controller.
 *
 * ADR 0144 · ADR 0170.
 */
class CobrancaQuery
{
    /**
     * Dias depois do vencimento em que uma cobrança emitida ainda é "cobrança ativa" (funil).
     * Passado isso, ela CONTA como vencida na tela, mesmo sem o banco ter mandado `vencida`:
     * cobrança importada não tem banco ligado, e o status dela nunca muda sozinho ([W] 2026-12-09).
     * Só a leitura deriva — nada é gravado, então o status que o banco mandar continua valendo.
     */
    public const DIAS_ATE_VENCIDA = 5;

    /**
     * Lista cobranças filtradas + shape pro frontend.
     *
     * @param  array<string, mixed>  $filtros
     * @return array<int, array<string, mixed>>
     */
    public function listar(int $businessId, array $filtros = [], ?CarbonImmutable $hoje = null): array
    {
        $hoje ??= CarbonImmutable::today();
        $query = Cobranca::query()
            ->where('business_id', $businessId)
            ->with(['credential:id,gateway_key,ambiente,conta_bancaria_id,nome_display'])
            ->orderByDesc('id')
            ->limit(100);

        $this->aplicarFiltros($query, $filtros, $hoje, $businessId);

        // UC-COB-36: a credencial guarda o id de `accounts`; a tela trabalha com o de `fin_contas_bancarias`.
        $contas = DB::table('fin_contas_bancarias')
            ->where('business_id', $businessId)
            ->whereNull('deleted_at')
            ->orderByDesc('id')
            ->pluck('id', 'account_id');

        return $query->get()->map(fn (Cobranca $c) => $this->shape($c, $hoje, $contas))->all();
    }

    /**
     * KPIs derivados: pago_mes / vencido / aberto + mandatos / mrr (PIX Aut.).
     *
     * @return array<string, mixed>
     */
    public function kpis(int $businessId, CarbonImmutable $hoje): array
    {
        $inicioMes = $hoje->startOfMonth();
        $fimMes = $hoje->endOfMonth();

        $pagoMes = Cobranca::query()
            ->where('business_id', $businessId)
            ->where('status', 'paga')
            ->whereBetween('paga_em', [$inicioMes, $fimMes])
            ->selectRaw('COUNT(*) as qtd, COALESCE(SUM(valor_centavos), 0) as valor_centavos')
            ->first();

        $vencido = $this->vencidas(Cobranca::query()->where('business_id', $businessId), $hoje)
            ->selectRaw('COUNT(*) as qtd, COALESCE(SUM(valor_centavos), 0) as valor_centavos')
            ->first();

        $aberto = $this->abertas(Cobranca::query()->where('business_id', $businessId), $hoje)
            ->selectRaw('COUNT(*) as qtd, COALESCE(SUM(valor_centavos), 0) as valor_centavos')
            ->first();

        $mandatos = Cobranca::query()
            ->where('business_id', $businessId)
            ->where('tipo', 'pix_recv')
            ->whereIn('status', ['emitida', 'paga'])
            ->count();

        $mrrPago = (int) Cobranca::query()
            ->where('business_id', $businessId)
            ->where('origem_type', 'subscription_license')
            ->where('status', 'paga')
            ->whereBetween('paga_em', [$inicioMes, $fimMes])
            ->sum('valor_centavos');

        return [
            'pago_mes' => ['qtd' => (int) $pagoMes->qtd, 'valor' => $this->centavos($pagoMes->valor_centavos)],
            'vencido'  => ['qtd' => (int) $vencido->qtd, 'valor' => $this->centavos($vencido->valor_centavos)],
            'aberto'   => ['qtd' => (int) $aberto->qtd,  'valor' => $this->centavos($aberto->valor_centavos)],
            'mandatos_ativos' => $mandatos,
            'mrr_pago' => $this->centavos($mrrPago),
        ];
    }

    /**
     * Funil 5 etapas (UI-only derivação por status + regras simples).
     * Jobs reais de lembrete/cobrança ativa/protesto entram em Onda 5.
     *
     * @return array<string, mixed>
     */
    public function funil(int $businessId, CarbonImmutable $hoje): array
    {
        $aberto = $this->abertas(Cobranca::query()->where('business_id', $businessId), $hoje)
            ->selectRaw('COUNT(*) as qtd, COALESCE(SUM(valor_centavos), 0) as valor_centavos')
            ->first();

        $lembrete = Cobranca::query()
            ->where('business_id', $businessId)
            ->where('status', 'emitida')
            ->whereBetween('vencimento', [$hoje->addDay()->toDateString(), $hoje->addDays(3)->toDateString()])
            ->count();

        $cobrancaAtiva = Cobranca::query()
            ->where('business_id', $businessId)
            ->where('status', 'emitida')
            ->where('vencimento', '<', $hoje->toDateString())
            ->where('vencimento', '>=', $hoje->subDays(5)->toDateString())
            ->count();

        $vencidoMais5d = $this->vencidas(Cobranca::query()->where('business_id', $businessId), $hoje)
            ->where('vencimento', '<', $this->limiteVencida($hoje))
            ->selectRaw('COUNT(*) as qtd, COALESCE(SUM(valor_centavos), 0) as valor_centavos')
            ->first();

        $mandatosCancelados = Cobranca::query()
            ->where('business_id', $businessId)
            ->where('tipo', 'pix_recv')
            ->where('status', 'cancelada')
            ->count();

        return [
            'aberto'         => ['qtd' => (int) $aberto->qtd, 'valor' => $this->centavos($aberto->valor_centavos)],
            'lembrete'       => ['qtd' => (int) $lembrete, 'desc' => '3 dias antes do vencimento'],
            'cobranca_ativa' => ['qtd' => (int) $cobrancaAtiva, 'desc' => '1 a 5 dias após o vencimento'],
            'vencido_5d'     => ['qtd' => (int) $vencidoMais5d->qtd, 'valor' => $this->centavos($vencidoMais5d->valor_centavos)],
            'protesto'       => ['qtd' => 0, 'desc' => '30 dias ou mais'],
            'mandatos_cancelados' => $mandatosCancelados,
        ];
    }

    /**
     * Gateways configurados pro filtro dropdown.
     *
     * @return Collection<int, array{id: int, key: string, nome: string, ambiente: string, ativo: bool}>
     */
    public function gateways(int $businessId): Collection
    {
        $gateways = PaymentGatewayCredential::query()
            ->where('business_id', $businessId)
            ->orderBy('gateway_key')
            ->get()
            ->map(fn (PaymentGatewayCredential $c) => [
                'id' => $c->id,
                'key' => $c->gateway_key,
                'nome' => $c->nome_display ?: $c->gateway_key,
                'ambiente' => $c->ambiente,
                'ativo' => (bool) $c->ativo,
            ]);

        // O Larastan infere `key` como a união literal do ENUM gateway_key, e o template da
        // Collection não é covariante: sem o @var, cada driver novo no enum vira "regressão".
        /** @var Collection<int, array{id: int, key: string, nome: string, ambiente: string, ativo: bool}> $gateways */
        return $gateways;
    }

    /**
     * @param  Builder<Cobranca>  $query
     * @param  array<string, mixed>  $filtros
     */
    private function aplicarFiltros(Builder $query, array $filtros, CarbonImmutable $hoje, int $businessId): void
    {
        if (! empty($filtros['status'])) {
            match ($filtros['status']) {
                'vencida' => $this->vencidas($query, $hoje),
                'emitida' => $this->abertas($query, $hoje),
                default => $query->where('status', $filtros['status']),
            };
        }
        if (! empty($filtros['tipo'])) {
            if ($filtros['tipo'] === 'pix') {
                $query->whereIn('tipo', ['pix_cob', 'pix_cobv']);
            } else {
                $query->where('tipo', $filtros['tipo']);
            }
        }
        if (! empty($filtros['gateway'])) {
            $query->whereHas('credential', fn (Builder $q) => $q->where('gateway_key', $filtros['gateway']));
        }
        if (! empty($filtros['account_id'])) {
            $query->whereHas('credential', fn (Builder $q) => $q->whereIn('conta_bancaria_id', DB::table('fin_contas_bancarias')
                ->where('business_id', $businessId)
                ->where('id', (int) $filtros['account_id'])
                ->select('account_id')));
        }
        if (! empty($filtros['origem'])) {
            $query->where('origem_type', $filtros['origem']);
        }
        if (! empty($filtros['busca'])) {
            $q = '%'.$filtros['busca'].'%';
            $query->where(function (Builder $sub) use ($q) {
                $sub->where('payer_name', 'like', $q)
                    ->orWhere('payer_cpf_cnpj', 'like', $q)
                    ->orWhere('nosso_numero', 'like', $q)
                    ->orWhere('descricao', 'like', $q);
            });
        }
    }

    /**
     * Shape Eloquent → array Inertia (T-AP-5 LICOES — não vazar Eloquent).
     *
     * @param  Collection<array-key, mixed>  $contas  id de `accounts` → id de `fin_contas_bancarias`
     * @return array<string, mixed>
     */
    private function shape(Cobranca $c, CarbonImmutable $hoje, Collection $contas): array
    {
        // Data gravada (Y-m-d), não o cast: a coluna aceita NULL, o tipo do model diz que não.
        $vencimento = substr((string) $c->getRawOriginal('vencimento'), 0, 10);
        $venceuHaMais = $c->status === 'emitida'
            && $vencimento !== ''
            && $vencimento < $this->limiteVencida($hoje);

        return [
            'id' => $c->id,
            'tipo' => $c->tipo,
            'status' => $venceuHaMais ? 'vencida' : $c->status,
            'gateway' => $c->credential?->gateway_key,
            'account_id' => $contas->get((int) $c->credential?->conta_bancaria_id),
            'contato' => $c->payer_name,
            'contato_doc' => $c->payer_cpf_cnpj,
            'valor' => $this->centavos($c->valor_centavos),
            'vencimento' => $c->vencimento?->toDateString(),
            'emitida_em' => $c->created_at?->toIso8601String(),
            'paga_em' => $c->paga_em?->toIso8601String(),
            'cancelada_em' => null,
            'origem_type' => $c->origem_type,
            'origem_id' => $c->origem_id,
            'origem_label' => $this->origemLabel($c),
            'nosso_numero' => $c->nosso_numero,
            'linha_digitavel' => $c->linha_digitavel,
            'codigo_barras' => $c->codigo_barras,
            // UC-COB-12: só diz SE há PDF para baixar/reimprimir. A URL do banco e o caminho
            // do arquivo CNAB não vão para o navegador — o botão chama a rota do Financeiro.
            'tem_boleto_pdf' => $c->tipo === 'boleto'
                && (trim((string) $c->boleto_pdf_url) !== '' || trim((string) ($c->payload_gateway['boleto_pdf_path'] ?? '')) !== ''
                    || BoletoNoBanco::temPdf($c)),
            // UC-COB-33 e 34: o detalhe oferece consultar e cancelar direto no banco.
            'no_banco' => BoletoNoBanco::emAberto($c),
            // US-RB-062: o drawer mostra "Enviar ao cliente" — boleto/Pix em aberto, com cliente cadastrado.
            'pode_enviar_ao_cliente' => in_array($c->tipo, ['boleto', 'pix_cob', 'pix_cobv'], true)
                && in_array($c->status, ['emitida', 'vencida'], true)
                && (int) $c->contact_id > 0,
            // UC-COB-26: em aberto no banco, ou cartão que ficou sem resposta (o banco é perguntado antes). Boleto por arquivo não:
            // nele o cancelamento só vale quando o arquivo chega ao banco. No banco que se consulta, segue o `no_banco` (UC-COB-34).
            'pode_cancelar' => (in_array($c->status, ['emitida', 'vencida'], true) && $c->tipo !== 'pix_recv' && $c->credential !== null && ! str_ends_with((string) $c->credential->gateway_key, '_cnab')
                && (! in_array($c->credential->gateway_key, BoletoNoBanco::GATEWAYS, true) || BoletoNoBanco::emAberto($c))) || CobrancaVivaDaDivida::podeEstarViva($c),
            'pix_emv' => $c->pix_emv,
            'pix_qr_code_path' => $c->pix_qr_code_path,
            'mandato_ciclo' => null,
            'mandato_inicio' => null,
            'mandato_proximo' => null,
            'card_brand' => null,
            'card_last4' => null,
            'card_3ds' => null,
            'erro_msg' => null,
            'cancelamento_motivo' => null,
        ];
    }

    /** Data a partir da qual (exclusive) uma cobrança emitida conta como vencida. */
    private function limiteVencida(CarbonImmutable $hoje): string
    {
        return $hoje->subDays(self::DIAS_ATE_VENCIDA)->toDateString();
    }

    /**
     * Vencida = o banco disse `vencida`, ou está emitida e venceu há mais de DIAS_ATE_VENCIDA dias.
     *
     * @param  Builder<Cobranca>  $q
     * @return Builder<Cobranca>
     */
    private function vencidas(Builder $q, CarbonImmutable $hoje): Builder
    {
        $limite = $this->limiteVencida($hoje);

        return $q->where(fn (Builder $w) => $w->where('status', 'vencida')
            ->orWhere(fn (Builder $e) => $e->where('status', 'emitida')->where('vencimento', '<', $limite)));
    }

    /**
     * Em aberto = emitida que ainda não passou de DIAS_ATE_VENCIDA dias do vencimento.
     *
     * @param  Builder<Cobranca>  $q
     * @return Builder<Cobranca>
     */
    private function abertas(Builder $q, CarbonImmutable $hoje): Builder
    {
        $limite = $this->limiteVencida($hoje);

        return $q->where('status', 'emitida')
            ->where(fn (Builder $w) => $w->whereNull('vencimento')->orWhere('vencimento', '>=', $limite));
    }

    private function origemLabel(Cobranca $c): ?string
    {
        if (! $c->origem_type || ! $c->origem_id) {
            return null;
        }

        return match ($c->origem_type) {
            'sale' => 'Venda #'.$c->origem_id,
            'invoice' => 'Fatura RB #'.$c->origem_id,
            'subscription_license' => 'Assinatura SaaS #'.$c->origem_id,
            default => null,
        };
    }

    private function centavos(int|string|null $centavos): float
    {
        return ((int) ($centavos ?? 0)) / 100;
    }
}
