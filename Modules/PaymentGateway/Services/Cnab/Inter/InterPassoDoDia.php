<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Services\Cnab\Inter;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateway\Models\CnabRetornoUpload;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\Cnab\RetornoDoDia;

/**
 * O que falta fazer hoje na troca de arquivos com o Inter — [W] 2026-12-24 ("O usuário vai fazer esse processo de
 * forma fluídica?"). Três passos: enviar ao banco, trazer a confirmação, trazer os pagamentos.
 *
 * Só lê. A situação vem de `cobrancas.payload_gateway.arquivo_situacao` ({@see BoletoInterPorArquivo}) e do retorno do
 * dia ({@see RetornoDoDia}); nada novo é gravado para a tela existir. O sistema não sabe se a pessoa subiu o arquivo
 * no banco: depois de gerar, o que ele diz é "arquivo gerado", e a confirmação é o retorno.
 *
 * Tier 0 (ADR 0093): tudo pela empresa e pela conta da credencial.
 */
final class InterPassoDoDia
{
    public const ENVIAR = 'enviar';

    public const CONFIRMAR = 'confirmar';

    public const PAGAMENTOS = 'pagamentos';

    public const CORRIGIR = 'corrigir';

    public const EM_DIA = 'em_dia';

    /** Nenhum boleto por arquivo nesta conta ainda. */
    public const VAZIO = 'vazio';

    /** Recusados que a tela lista; o total é sempre o de todos. */
    private const LIMITE_RECUSADOS = 20;

    public function __construct(
        private readonly InterLoteRemessa $lote,
        private readonly RetornoDoDia $retorno,
    ) {}

    /** @return array<string, mixed> */
    public function resumo(PaymentGatewayCredential $cred, ?Carbon $hoje = null): array
    {
        $hoje ??= Carbon::today();
        $enviar = $this->lote->aguardando($cred);
        $confirmar = $this->somar($this->boletos($cred)->whereIn('status', ['emitida', 'vencida'])
            ->where('payload_gateway->arquivo_situacao', BoletoInterPorArquivo::NO_ARQUIVO));
        $pagamentos = $this->somar($this->boletos($cred)->whereIn('status', ['emitida', 'vencida'])
            ->where('payload_gateway->arquivo_situacao', BoletoInterPorArquivo::REGISTRADO));
        $recusados = $this->recusados($cred, $hoje);
        $lidoHoje = $this->retorno->lido((int) $cred->business_id, (int) $cred->getKey(), $hoje);
        $ultimo = $this->ultimoRetorno($cred);

        return [
            'conta_id' => (int) $cred->getKey(),
            'passo' => match (true) {
                $enviar['boletos'] + $enviar['baixas'] + $enviar['vencidos'] > 0 => self::ENVIAR,
                $confirmar['boletos'] > 0 => self::CONFIRMAR,
                $pagamentos['boletos'] > 0 && ! $lidoHoje => self::PAGAMENTOS,
                $recusados['total'] > 0 => self::CORRIGIR,
                $pagamentos['boletos'] === 0 && $ultimo === null => self::VAZIO,
                default => self::EM_DIA,
            },
            'enviar' => $enviar,
            'confirmar' => $confirmar,
            'pagamentos' => $pagamentos,
            'recusados' => $recusados,
            'falta_retorno' => $pagamentos['boletos'] > 0 && ! $lidoHoje,
            'retorno_de_hoje' => $lidoHoje,
            'ultimo_retorno' => $ultimo,
            'aplicando' => $this->aplicando($cred),
            'reemissao_automatica' => in_array((int) $cred->business_id,
                array_map('intval', (array) config('fiscal.boleto_fatura_recorrente_business_ids', [])), true),
        ];
    }

    /**
     * Completa a prévia do retorno com o cadastro e o valor de cada boleto: a leitura só traz valor no que foi pago, e
     * quem confere uma recusa precisa saber de quem é e de quanto.
     *
     * @param  array{linhas: list<array<string, mixed>>}  $previa
     * @return array<string, mixed>
     */
    public function completarPrevia(PaymentGatewayCredential $cred, array $previa): array
    {
        $ids = array_values(array_unique(array_filter(array_column($previa['linhas'], 'cobranca_id'))));
        $cobrancas = $ids === [] ? collect() : $this->boletos($cred)->whereIn('id', $ids)
            ->get(['id', 'contact_id', 'valor_centavos'])->keyBy('id');

        $previa['linhas'] = array_map(function (array $linha) use ($cobrancas): array {
            $c = $cobrancas->get($linha['cobranca_id'] ?? 0);

            return array_merge($linha, [
                'contato_id' => $c === null ? null : ((int) $c->getAttribute('contact_id') ?: null),
                'valor_cobranca_centavos' => $linha['valor_cobranca_centavos'] ?? ($c === null ? null : (int) $c->getAttribute('valor_centavos')),
            ]);
        }, $previa['linhas']);

        return $previa;
    }

    /** @return Builder<Cobranca> */
    private function boletos(PaymentGatewayCredential $cred): Builder
    {
        // SUPERADMIN: empresa e conta explícitas, para valer também sem sessão.
        return Cobranca::withoutGlobalScopes()
            ->where('business_id', $cred->business_id)
            ->where('payment_gateway_credential_id', $cred->getKey())
            ->where('tipo', 'boleto');
    }

    /**
     * @param  Builder<Cobranca>  $query
     * @return array{boletos: int, total_centavos: int}
     */
    private function somar(Builder $query): array
    {
        return ['boletos' => (clone $query)->count(), 'total_centavos' => (int) $query->sum('valor_centavos')];
    }

    /**
     * Recusados que ainda esperam alguém: sai da lista o que já tem outro boleto valendo para a mesma dívida, e o que
     * venceu há mais de 30 dias.
     *
     * @return array{total: int, total_centavos: int, itens: list<array{cobranca_id: int, contato_id: int|null, cliente: string|null, valor_centavos: int, motivo: string}>}
     */
    private function recusados(PaymentGatewayCredential $cred, Carbon $hoje): array
    {
        $query = $this->boletos($cred)
            ->where('status', 'erro')
            ->whereNotNull('payload_gateway->recusa->motivo')
            ->whereDate('vencimento', '>=', $hoje->copy()->subDays(30)->toDateString())
            ->whereNotExists(fn ($q) => $q->select(DB::raw('1'))->from('cobrancas as outra')
                ->whereColumn('outra.business_id', 'cobrancas.business_id')
                ->whereColumn('outra.origem_type', 'cobrancas.origem_type')
                ->whereColumn('outra.origem_id', 'cobrancas.origem_id')
                ->whereColumn('outra.id', '!=', 'cobrancas.id')
                ->whereNotIn('outra.status', ['erro', 'pending', 'cancelada']));

        return [
            'total' => (clone $query)->count(),
            'total_centavos' => (int) (clone $query)->sum('valor_centavos'),
            'itens' => $query->orderByDesc('id')->limit(self::LIMITE_RECUSADOS)
                ->get(['id', 'contact_id', 'payer_name', 'valor_centavos', 'payload_gateway'])
                ->map(fn (Cobranca $c) => [
                    'cobranca_id' => (int) $c->getKey(),
                    'contato_id' => (int) $c->getAttribute('contact_id') ?: null,
                    'cliente' => $c->getAttribute('payer_name'),
                    'valor_centavos' => (int) $c->getAttribute('valor_centavos'),
                    'motivo' => (string) (((array) $c->getAttribute('payload_gateway'))['recusa']['motivo'] ?? ''),
                ])->values()->all(),
        ];
    }

    /** @return array{em: string, qtd_paga: int, qtd_registrada: int}|null */
    private function ultimoRetorno(PaymentGatewayCredential $cred): ?array
    {
        $u = $this->uploads($cred)->whereNotNull('processado_em')->orderByDesc('processado_em')->orderByDesc('id')->first();

        return $u === null ? null : [
            'em' => (string) $u->processado_em?->toIso8601String(),
            'qtd_paga' => (int) $u->qtd_paga,
            'qtd_registrada' => (int) $u->qtd_registrada,
        ];
    }

    /** Confirmado há pouco e ainda na fila: a tela espera em vez de mostrar número velho. */
    private function aplicando(PaymentGatewayCredential $cred): bool
    {
        return $this->uploads($cred)->whereNull('processado_em')->where('confirmado_em', '>=', now()->subMinutes(10))->exists();
    }

    /** @return Builder<CnabRetornoUpload> */
    private function uploads(PaymentGatewayCredential $cred): Builder
    {
        // SUPERADMIN: empresa e conta explícitas, para valer também sem sessão.
        return CnabRetornoUpload::withoutGlobalScopes()
            ->where('business_id', $cred->business_id)
            ->where('payment_gateway_credential_id', $cred->getKey());
    }
}
