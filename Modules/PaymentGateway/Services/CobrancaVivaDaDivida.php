<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Services;

use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Services\CobrancaAbertaDoTitulo;
use Modules\PaymentGateway\Models\Cobranca;

/**
 * A mesma dívida aparece com até dois nomes: a venda e o título dela, ou a fatura da mensalidade e o
 * título dela. Cada tela só olhava a cobrança do próprio nome, e saíam dois boletos para um valor só.
 *
 * Responde qual cobrança pagável (`emitida`/`vencida`) já existe com o OUTRO nome. A do mesmo nome é
 * regra de cada tela. Parcelas da mesma venda não são a mesma dívida entre si, mas a cobrança da venda
 * inteira conflita com a de qualquer parcela, e vice-versa.
 *
 * Só lê. Tier 0 (ADR 0093): a empresa vem de quem chama e filtra as duas consultas.
 */
final class CobrancaVivaDaDivida
{
    private const PAGAVEL = ['emitida', 'vencida'];

    /** Mais que o tempo limite da conversa com o banco: passado isso, o pedido `pending` não está mais em andamento. */
    public const MINUTOS_DO_PEDIDO = 5;

    /** `fin_titulos.origem` => `cobrancas.origem_type` da dívida que gerou o título */
    private const DO_TITULO = ['venda' => 'sale', 'recurring' => 'invoice'];

    public function comOutroNome(int $businessId, ?string $origemType, ?int $origemId): ?Cobranca
    {
        if ($origemType === null || ! $origemId) {
            return null;
        }
        [$tipo, $ids] = $this->outroNome($businessId, $origemType, $origemId);
        if ($ids === []) {
            return null;
        }

        // SUPERADMIN: também roda em rotina sem sessão; o business_id de quem chama filtra.
        return Cobranca::withoutGlobalScopes()
            ->where('business_id', $businessId)
            ->whereIn('status', self::PAGAVEL)
            ->where('origem_type', $tipo)
            ->whereIn('origem_id', $ids)
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Tudo o que o cliente ainda pode pagar desta dívida, com qualquer um dos nomes. É o que precisa ser cancelado no
     * banco quando a dívida deixa de existir (US-FIN-103).
     *
     * @return \Illuminate\Support\Collection<int, Cobranca>
     */
    public function pagaveis(int $businessId, string $origemType, int $origemId): \Illuminate\Support\Collection
    {
        if (! Schema::hasTable('cobrancas')) {
            return new \Illuminate\Support\Collection;
        }
        [$tipo, $ids] = $this->outroNome($businessId, $origemType, $origemId);

        // SUPERADMIN: também roda em rotina sem sessão; o business_id de quem chama filtra.
        return Cobranca::withoutGlobalScopes()->where('business_id', $businessId)->whereIn('status', self::PAGAVEL)
            ->where(fn ($q) => $q
                ->where(fn ($m) => $m->where('origem_type', $origemType)->where('origem_id', $origemId))
                ->when($ids !== [], fn ($o) => $o->orWhere(fn ($n) => $n->where('origem_type', $tipo)->whereIn('origem_id', $ids))))
            ->orderBy('id')->get()->toBase();
    }

    /**
     * Boletos pedidos ao banco para esta dívida, com qualquer um dos nomes, e que ficaram sem resposta.
     * Podem ter saído. O que já venceu fica de fora: é a mesma régua da venda e do app.
     *
     * @return \Illuminate\Support\Collection<int, Cobranca>
     */
    public function boletosSemResposta(int $businessId, ?string $origemType, ?int $origemId): \Illuminate\Support\Collection
    {
        if ($origemType === null || ! $origemId) {
            return new \Illuminate\Support\Collection;
        }
        [$tipo, $ids] = $this->outroNome($businessId, $origemType, $origemId);

        // SUPERADMIN: também roda em rotina sem sessão; o business_id de quem chama filtra.
        return Cobranca::withoutGlobalScopes()
            ->where('business_id', $businessId)->where('tipo', 'boleto')->where('status', 'pending')
            ->whereNull('gateway_external_id')->whereDate('vencimento', '>=', now()->toDateString())
            ->where(fn ($q) => $q
                ->where(fn ($m) => $m->where('origem_type', $origemType)->where('origem_id', $origemId))
                ->when($ids !== [], fn ($o) => $o->orWhere(fn ($n) => $n->where('origem_type', $tipo)->whereIn('origem_id', $ids))))
            ->orderBy('id')->get()->toBase();
    }

    /**
     * Pedidos de cartão desta dívida, com qualquer um dos nomes, que estão em andamento ou ficaram sem resposta (US-FIN-107).
     *
     * @return \Illuminate\Support\Collection<int, Cobranca>
     */
    public function cartoesSemResposta(int $businessId, ?string $origemType, ?int $origemId): \Illuminate\Support\Collection
    {
        if ($origemType === null || ! $origemId) {
            return new \Illuminate\Support\Collection;
        }

        return $this->daDivida($businessId, $origemType, $origemId)->where('tipo', 'card')->whereIn('status', ['pending', 'erro'])->whereNull('gateway_external_id')
            ->orderBy('id')->get()->toBase()->filter(fn (Cobranca $c) => self::podeEstarViva($c))
            // A conta recebida em parte ou juntada em outra: o pedido ficou na conta de antes (US-FIN-114).
            ->concat($this->nosTitulos($businessId, $origemType, $origemId, fn (CobrancaAbertaDoTitulo $a, int $id) => $a->cartoesSemResposta($businessId, $id)))->unique('id')->values();
    }

    /** O cartão que o cliente ainda pode pagar desta conta, da que ela é o restante ou das que foram juntadas nela: com outra cobrança, pagaria duas vezes. */
    public function cartaoVivo(int $businessId, ?string $origemType, ?int $origemId): ?Cobranca
    {
        return $origemType === null || ! $origemId ? null
            : $this->nosTitulos($businessId, $origemType, $origemId, fn (CobrancaAbertaDoTitulo $a, int $id) => $a->cartoesVivos($businessId, $id))->first();
    }

    /** @param \Closure(CobrancaAbertaDoTitulo, int): \Illuminate\Support\Collection<int, Cobranca> $ver @return \Illuminate\Support\Collection<int, Cobranca> */
    private function nosTitulos(int $businessId, string $origemType, int $origemId, \Closure $ver): \Illuminate\Support\Collection
    {
        [, $ids] = $origemType === 'fin_titulo' ? ['', [$origemId]] : $this->outroNome($businessId, $origemType, $origemId);
        $abertas = new CobrancaAbertaDoTitulo;

        return collect($ids)->flatMap(fn (int $id) => $ver($abertas, $id))->values();
    }

    /** O pedido de cartão ainda não teve resposta: pode haver cobrança no provedor. O recusado, não. */
    public static function podeEstarViva(Cobranca $c): bool
    {
        return $c->tipo === 'card' && ! $c->gateway_external_id && str_starts_with((string) $c->idempotency_key, 'fintitulo-') && str_contains((string) $c->idempotency_key, '-cartao') && ($c->status === 'pending' || ($c->status === 'erro' && ! empty($c->payload_gateway['sem_resposta'])));
    }

    /** Outra cobrança da mesma dívida, viva ou sendo pedida agora. Quem cobra no cartão olha todas; os outros, só os cartões. */
    public function pedidaJunto(Cobranca $minha, ?string $origemType, ?int $origemId, bool $cartao): ?Cobranca
    {
        if ($origemType === null || ! $origemId) {
            return null;
        }

        return $this->daDivida((int) $minha->business_id, $origemType, $origemId)->whereKeyNot($minha->getKey())
            ->when(! $cartao, fn ($q) => $q->where('tipo', 'card')->where('idempotency_key', 'like', 'fintitulo-%-cartao%'))
            ->where(fn ($q) => $q->when($cartao, fn ($v) => $v->whereIn('status', self::PAGAVEL))
                ->orWhere(fn ($p) => $p->where('status', 'pending')->whereNull('gateway_external_id')->where('updated_at', '>', now()->subMinutes(self::MINUTOS_DO_PEDIDO))))
            ->orderBy('id')->first();
    }

    /** @return \Illuminate\Database\Eloquent\Builder<Cobranca> as cobranças desta dívida, com qualquer um dos nomes */
    private function daDivida(int $businessId, string $origemType, int $origemId): \Illuminate\Database\Eloquent\Builder
    {
        [$tipo, $ids] = $this->outroNome($businessId, $origemType, $origemId);

        // SUPERADMIN: também roda em rotina sem sessão; o business_id de quem chama filtra.
        return Cobranca::withoutGlobalScopes()->where('business_id', $businessId)
            ->where(fn ($q) => $q
                ->where(fn ($m) => $m->where('origem_type', $origemType)->where('origem_id', $origemId))
                ->when($ids !== [], fn ($o) => $o->orWhere(fn ($n) => $n->where('origem_type', $tipo)->whereIn('origem_id', $ids))));
    }

    /** @return array{0: string, 1: list<int>} */
    private function outroNome(int $businessId, string $origemType, int $origemId): array
    {
        $nada = ['', []];
        if (! in_array($origemType, ['fin_titulo', ...self::DO_TITULO], true) || ! Schema::hasTable('fin_titulos')) {
            return $nada;
        }
        // SUPERADMIN: idem; o business_id de quem chama filtra.
        $titulos = Titulo::withoutGlobalScopes()->where('business_id', $businessId)->whereNull('deleted_at');

        if ($origemType === 'fin_titulo') {
            $titulo = $titulos->find($origemId, ['id', 'origem', 'origem_id']);
            $tipo = self::DO_TITULO[(string) $titulo?->getAttribute('origem')] ?? null;
            $id = (int) ($titulo?->getAttribute('origem_id') ?? 0);

            return $tipo === null || $id <= 0 ? $nada : [$tipo, [$id]];
        }

        return ['fin_titulo', $titulos->where('origem', array_search($origemType, self::DO_TITULO, true))
            ->where('origem_id', $origemId)->pluck('id')->map(fn ($id) => (int) $id)->all()];
    }
}
