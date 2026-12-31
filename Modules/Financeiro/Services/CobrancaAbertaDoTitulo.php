<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use App\Services\Sells\PagamentoDaVendaPeloFinanceiro;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Models\Concerns\BusinessScopeImpl;
use Modules\Financeiro\Models\Titulo;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Services\CobrancaVivaDaDivida;

/**
 * A cobrança que o cliente ainda pode pagar por um título, e se ela cobra o valor certo.
 *
 * O título muda de valor (alteração, devolução) e se divide na baixa em partes: no celular o restante nasce num
 * título novo (`titulo_pai_id`), no computador o próprio título cai para o restante. O boleto ou o Pix já emitido
 * continua com o valor de antes. Por isso:
 *  - `abertas()` acha a cobrança pagável da mesma dívida: a do título, a dos títulos de onde ele saiu ou que
 *    saíram dele, e a da venda ou da fatura que o gerou. Parcelas da mesma venda não são a mesma dívida entre si;
 *  - `cobraOValorDe()` diz se ela ainda cobra o que falta. A que não cobra não vai ao cliente e impede outra até
 *    ser cancelada, para não ficarem duas no banco.
 *
 * Só lê: não emite, não cancela e não muda valor. Tier 0 (ADR 0093): `business_id` explícito em toda consulta.
 */
final class CobrancaAbertaDoTitulo
{
    /** Em `cobrancas.payload_gateway`: a multa e os juros da loja que o link cobrou junto do principal (UC-VLOJ-629). */
    public const ACRESCIMO = 'acrescimo_da_loja';

    /** `cobrancas.status` ainda pagável (vocabulário do PaymentGateway). */
    private const PAGAVEL = ['emitida', 'vencida'];

    /** `cobrancas.status` que não volta a ser pagável: a nova precisa de outra chave de idempotência. */
    private const ENCERRADA = ['cancelada', 'paga'];

    /** Mesmo limite de "restantes" do DevolucaoVendaTituloService. */
    private const NIVEIS = 12;

    /** `fin_titulos.origem` => `cobrancas.origem_type` da dívida que gerou o título. */
    private const DA_ORIGEM = ['venda' => 'sale', 'recurring' => 'invoice'];

    /** @return Collection<int, Cobranca> da mais nova para a mais antiga */
    public function abertas(int $businessId, int $tituloId): Collection
    {
        return $this->daDivida($businessId, $tituloId, self::PAGAVEL);
    }

    /** @return Collection<int, Cobranca> as já pagas da mesma dívida (US-FIN-103) */
    public function pagas(int $businessId, int $tituloId): Collection
    {
        return $this->daDivida($businessId, $tituloId, ['paga']);
    }

    /** @return Collection<int, Cobranca> os pedidos de cartão da mesma dívida que podem ter saído sem a resposta voltar (US-FIN-107), também os das contas que este grupo juntou */
    public function cartoesSemResposta(int $businessId, int $tituloId): Collection
    {
        return $this->cartoes($businessId, $tituloId, ['pending', 'erro'])->filter(fn (Cobranca $c) => CobrancaVivaDaDivida::podeEstarViva($c))->values();
    }

    /** @return Collection<int, Cobranca> os cartões que o cliente ainda pode pagar por esta conta e pelas que este grupo juntou: `abertas()` não olha para dentro do grupo */
    public function cartoesVivos(int $businessId, int $tituloId): Collection
    {
        return $this->cartoes($businessId, $tituloId, self::PAGAVEL);
    }

    /** @return Collection<int, Cobranca> o que o cliente ainda pode pagar pelas contas que este grupo juntou */
    public function abertasDoGrupo(int $businessId, int $tituloId): Collection
    {
        return collect($this->doGrupo($businessId, $tituloId))->flatMap(fn (int $id) => $this->abertas($businessId, $id))->unique('id')->values();
    }

    /** @param list<string> $status @return Collection<int, Cobranca> */
    private function cartoes(int $businessId, int $tituloId, array $status): Collection
    {
        // SUPERADMIN: idem. Empresa que nunca cobrou no cartão sai aqui, sem abrir a família da conta.
        if (! Schema::hasTable('cobrancas') || Cobranca::withoutGlobalScopes()->where('business_id', $businessId)->where('tipo', 'card')->whereIn('status', $status)->where('idempotency_key', 'like', 'fintitulo-%-cartao%')->doesntExist()) {
            return new Collection;
        }

        return collect([$tituloId, ...$this->doGrupo($businessId, $tituloId)])->flatMap(fn (int $id) => $this->daDivida($businessId, $id, $status))
            ->filter(fn (Cobranca $c) => $c->tipo === 'card')->unique('id')->values();
    }

    /** @return list<int> as contas que foram juntadas nesta, ou na conta de onde esta saiu, até o fim (um grupo pode juntar outro) */
    private function doGrupo(int $businessId, int $tituloId): array
    {
        $vistos = [];
        for ($fila = [$tituloId]; $fila !== [] && count($vistos) < 500; $fila = $novos) {
            $novos = collect($fila)->flatMap(fn (int $id) => $this->familia($businessId, $id))
                ->flatMap(fn (Titulo $t) => AgrupamentoDeTitulos::parcelasDe($businessId, $t->getAttribute('origem_chave')))
                ->map(fn (object $p) => (int) $p->id)->unique()->diff($vistos)->values()->all();
            $vistos = [...$vistos, ...$novos];
        }

        return $vistos;
    }

    /**
     * Tira da lista a conta que já tem cobrança pagável dela ou da venda ou fatura que a gerou. A dívida dividida em
     * partes, `abertas()` confere na hora de emitir.
     *
     * @template T of \Illuminate\Database\Eloquent\Builder<\Modules\Financeiro\Models\Titulo>
     *
     * @param  T  $q
     * @return T
     */
    public function semCobranca($q, int $businessId)
    {
        // SUPERADMIN: a empresa de quem chama filtra.
        $de = fn (string $tipo) => Cobranca::withoutGlobalScopes()->where('business_id', $businessId)->where('origem_type', $tipo)
            // O pedido de cartão que morreu no meio não prende a conta: pedir de novo confere no Asaas antes.
            ->where(fn ($s) => $s->whereIn('status', self::PAGAVEL)->orWhere(fn ($p) => $p->where('status', 'pending')
                ->where(fn ($x) => $x->where('tipo', '!=', 'card')->orWhereNotNull('gateway_external_id')->orWhere('updated_at', '>', now()->subMinutes(CobrancaVivaDaDivida::MINUTOS_DO_PEDIDO)))))->select('origem_id')->whereNotNull('origem_id');
        $q->whereNotIn('fin_titulos.id', $de('fin_titulo'));
        foreach (self::DA_ORIGEM as $origem => $tipo) {
            $q->where(fn ($w) => $w->where('fin_titulos.origem', '!=', $origem)->orWhereNull('fin_titulos.origem_id')->orWhereNotIn('fin_titulos.origem_id', $de($tipo)));
        }

        return $q;
    }

    /** @param list<string> $status @return Collection<int, Cobranca> */
    private function daDivida(int $businessId, int $tituloId, array $status): Collection
    {
        if (! Schema::hasTable('cobrancas')) {
            return new Collection;
        }
        $familia = $this->familia($businessId, $tituloId);
        if ($familia->isEmpty()) {
            return new Collection;
        }

        // SUPERADMIN: também roda na régua e no link público, sem sessão; o business_id de quem chama filtra.
        return Cobranca::withoutGlobalScopes()->where('business_id', $businessId)->whereIn('status', $status)
            ->where(function ($q) use ($familia) {
                $q->where(fn ($q) => $q->where('origem_type', 'fin_titulo')->whereIn('origem_id', $familia->pluck('id')->all()));
                foreach (self::DA_ORIGEM as $origem => $tipo) {
                    $ids = $familia->where('origem', $origem)->pluck('origem_id')->filter()->all();
                    if ($ids !== []) {
                        $q->orWhere(fn ($q) => $q->where('origem_type', $tipo)->whereIn('origem_id', $ids));
                    }
                }
            })
            ->orderByDesc('id')->get();
    }

    /**
     * A cobrança do título (ou do restante dele) vale o que está em aberto nele; a da venda, o que falta da venda
     * inteira. A da mensalidade sai pelo líquido de quem retém imposto e só aceita o valor inteiro: não se compara.
     */
    public function cobraOValorDe(Cobranca $cobranca, int $businessId, int $tituloId): bool
    {
        $aberto = match ((string) $cobranca->getAttribute('origem_type')) {
            'invoice' => null,
            'sale' => app(PagamentoDaVendaPeloFinanceiro::class)->emAberto($businessId, (int) $cobranca->getAttribute('origem_id')),
            default => $this->emAberto($businessId, $tituloId),
        };

        return $aberto === null || $aberto === $cobranca->principalCentavos();
    }

    /** @return array{multa: int, juros: int} centavos cobrados a mais que o principal, na emissão pelo link */
    public static function acrescimo(Cobranca $cobranca): array
    {
        $a = ((array) $cobranca->getAttribute('payload_gateway'))[self::ACRESCIMO] ?? [];

        return ['multa' => (int) ($a['multa'] ?? 0), 'juros' => (int) ($a['juros'] ?? 0)];
    }

    /** A cobrança aberta que cobra outro valor. Impede gerar outra até ser cancelada. */
    public function comValorAntigo(int $businessId, int $tituloId): ?Cobranca
    {
        return $this->abertas($businessId, $tituloId)
            ->first(fn (Cobranca $c) => ! $this->cobraOValorDe($c, $businessId, $tituloId));
    }

    /**
     * O título aberto que ficou com o que faltava deste, já quitado em parte. null se não há, ou se há mais de um
     * (quem decide é a pessoa, em "Pagamentos sem destino").
     */
    public function restanteAberto(int $businessId, int $tituloId): ?int
    {
        $abertos = $this->familia($businessId, $tituloId)->where('id', '!=', $tituloId)
            ->filter(fn (Titulo $t) => in_array($t->getAttribute('status'), ['aberto', 'parcial'], true));

        return $abertos->count() === 1 ? (int) $abertos->first()?->getKey() : null;
    }

    /** Sufixo da chave de idempotência da próxima cobrança do título: muda a cada cobrança encerrada. */
    public function sufixoDaChave(int $businessId, int $tituloId): string
    {
        // SUPERADMIN: também roda na página do link, sem sessão; o business_id de quem chama filtra.
        $n = Cobranca::withoutGlobalScopes()->where('business_id', $businessId)->where('origem_type', 'fin_titulo')
            ->where('origem_id', $tituloId)->whereIn('status', self::ENCERRADA)->count();

        return $n > 0 ? "-c{$n}" : '';
    }

    public static function aviso(Cobranca $cobranca): string
    {
        $valor = number_format(((int) $cobranca->getAttribute('valor_centavos')) / 100, 2, ',', '.');

        return "A cobrança de R$ {$valor} já emitida continua aberta no banco, com o valor antigo. Cancele em Cobrança antes de gerar outra.";
    }

    private function emAberto(int $businessId, int $tituloId): int
    {
        // SUPERADMIN: idem; o business_id de quem chama filtra.
        $valor = Titulo::query()->withoutGlobalScope(BusinessScopeImpl::class)->where('business_id', $businessId)
            ->whereKey($tituloId)->value('valor_aberto');

        return (int) round(((float) $valor) * 100);
    }

    /**
     * O título, os de onde ele saiu e os restantes que saíram dele. Só os `manual` descem e sobem: as parcelas da
     * venda também têm `titulo_pai_id`, mas são dívidas próprias.
     *
     * @return Collection<int, Titulo>
     */
    private function familia(int $businessId, int $tituloId): Collection
    {
        // SUPERADMIN: idem; o business_id de quem chama filtra as três consultas.
        $base = fn () => Titulo::query()->withoutGlobalScope(BusinessScopeImpl::class)->where('business_id', $businessId)
            ->select(['id', 'status', 'origem', 'origem_id', 'origem_chave', 'titulo_pai_id']);
        $topo = $base()->find($tituloId);
        $familia = new Collection;
        for ($n = 0; $topo !== null && $n <= self::NIVEIS && ! $familia->contains('id', $topo->getKey()); $n++) {
            $familia->push($topo);
            $pai = $topo->getAttribute('origem') === 'manual' ? $topo->getAttribute('titulo_pai_id') : null;
            $topo = $pai ? $base()->find((int) $pai) : null;
        }
        $fronteira = $familia->pluck('id')->all();
        for ($n = 0; $n < self::NIVEIS && $fronteira !== []; $n++) {
            $novos = $base()->whereIn('titulo_pai_id', $fronteira)->where('origem', 'manual')
                ->whereNotIn('id', $familia->pluck('id')->all())->get();
            $familia = $familia->concat($novos);
            $fronteira = $novos->pluck('id')->all();
        }

        return $familia;
    }
}
