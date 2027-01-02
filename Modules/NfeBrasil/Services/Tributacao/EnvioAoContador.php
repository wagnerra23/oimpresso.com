<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Tributacao;

use App\Scopes\ScopeByBusiness;
use App\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Modules\NfeBrasil\Mail\RevisaoContadorMail;
use Modules\NfeBrasil\Models\NfeContadorLink;
use Modules\NfeBrasil\Models\NfeFiscalRule;
use Modules\NfeBrasil\Models\NfeRevisaoContador;
use Throwable;

/**
 * A empresa manda a lista de impostos ao contador dela e acompanha, sem ninguém da nossa equipe no meio (UC-NFTR-106 a
 * 109; [W] 2026-12-31: "Isso deve ser feito pelo próprio cliente e é manda para seu contador"). O aceite continua só do
 * contador: aqui se envia, se mostra a situação e, quando ele pede ajuste, se abre o chamado com a nossa equipe.
 */
final class EnvioAoContador
{
    public const DIAS = 14;

    /** @param array{nome:string,email:string,crc?:?string} $contador */
    public function enviar(int $businessId, array $contador, User $quem): NfeContadorLink
    {
        PropostaDeImpostos::retirarVencidas($businessId, $quem);
        $this->completarLista($businessId);
        $ids = self::aConferir($businessId)->pluck('v.id')->all();
        if ($ids === []) {
            throw ValidationException::withMessages(['lista' => $this->temRegra($businessId)
                ? 'O contador já aprovou tudo o que está na lista. Quando um imposto mudar, mande de novo.'
                : 'Ainda não há imposto cadastrado para o contador conferir. Escolha a configuração do seu ramo na Tributação e volte aqui.']);
        }

        $link = NfeContadorLink::query()->create($contador + [
            'business_id' => $businessId, 'expira_em' => now()->addDays(self::DIAS), 'criado_por' => $quem->id, 'revisao_ids' => $ids,
        ]);
        try {
            Mail::to($link->email)->send(new RevisaoContadorMail($this->empresa($businessId), url: self::url($link)));
        } catch (Throwable $e) {
            // Sem o e-mail o contador não recebe nem o código: o envio não conta, e a pessoa sabe na hora.
            $link->delete();
            Log::error('Envio ao contador: e-mail não saiu', ['business_id' => $businessId, 'error' => $e->getMessage()]);
            throw ValidationException::withMessages(['email' => 'O e-mail não saiu. Confira o endereço do contador e tente de novo em alguns minutos.']);
        }
        activity('nfe.tributacao')->causedBy($quem)->withProperties(['business_id' => $businessId, 'link_id' => $link->id, 'itens' => count($ids)])->log('contador.lista_enviada');

        return $link;
    }

    /** O que espera o contador: revisão aberta de regra que ainda vale, da natureza de um produto ou de proposta da IA. É a lista que ele vê. */
    public static function aConferir(int $businessId): Builder
    {
        return DB::table('nfe_revisoes_contador as v')
            ->leftJoin('nfe_fiscal_rules as r', fn ($j) => $j->on('r.id', '=', 'v.regra_id')->on('r.business_id', '=', 'v.business_id'))
            ->where('v.business_id', $businessId)
            ->whereIn('v.status', ['pendente', 'ajuste_pedido'])
            ->where(fn ($q) => $q->whereNotNull('v.product_id')->orWhereNotNull('v.sugestao_id')->orWhere(fn ($x) => $x->whereNotNull('r.id')->whereNull('r.deleted_at')
                ->where(fn ($y) => $y->whereNull('r.valida_ate')->orWhere('r.valida_ate', '>=', now()->toDateString()))));
    }

    /** Os últimos envios, do mais novo ao mais antigo, com a situação de cada um. @return list<array<string,mixed>> */
    public function situacao(int $businessId, int $limite = 5): array
    {
        if (! Schema::hasColumn('nfe_contador_links', 'revisao_ids')) {
            return [];
        }
        $links = NfeContadorLink::query()->withoutGlobalScope(ScopeByBusiness::class)->where('business_id', $businessId)->orderByDesc('id')->limit($limite)->get();
        $ids = $links->flatMap(fn (NfeContadorLink $l): array => (array) $l->revisao_ids)->unique()->all();
        $revisoes = NfeRevisaoContador::query()->withoutGlobalScope(ScopeByBusiness::class)->where('business_id', $businessId)->whereIn('id', $ids)->get(['id', 'regra_id', 'status', 'comentario'])->keyBy('id');
        // Pedido atendido = a regra ganhou versão nova (a antiga saiu de vigor) ou foi editada depois do pedido.
        $abertas = self::aConferir($businessId)->whereIn('v.id', $ids)->pluck('v.id')->flip();
        $ultimas = NfeRevisaoContador::query()->withoutGlobalScope(ScopeByBusiness::class)->where('business_id', $businessId)->whereIn('regra_id', $revisoes->pluck('regra_id')->filter())->groupBy('regra_id')->selectRaw('regra_id, MAX(id) as ultima')->pluck('ultima', 'regra_id');

        return $links->map(function (NfeContadorLink $l) use ($revisoes, $abertas, $ultimas): array {
            $suas = collect((array) $l->revisao_ids)->map(fn ($id) => $revisoes->get((int) $id))->filter();
            $aceitas = $suas->where('status', 'aceita')->count();
            $pedidos = $suas->filter(fn (NfeRevisaoContador $r): bool => $r->comentario !== null && $r->status !== 'aceita');
            $ajustes = $pedidos->filter(fn (NfeRevisaoContador $r): bool => $abertas->has($r->id) && ($r->regra_id === null || (int) $ultimas->get($r->regra_id) === $r->id));
            $situacao = match (true) {
                $ajustes->isNotEmpty() => 'ajuste',
                $pedidos->isNotEmpty() => 'corrigido',
                $suas->isNotEmpty() && $aceitas === $suas->count() => 'aprovado',
                $l->bloqueado_em !== null => 'bloqueado',
                $l->expira_em->isPast() => 'vencido',
                $l->aberto_em !== null => 'aberto',
                default => 'enviado',
            };

            return [
                'id' => $l->id, 'nome' => $l->nome, 'email' => $l->email, 'situacao' => $situacao,
                'enviado_em' => $l->created_at?->format('d/m/Y H:i'), 'aberto_em' => $l->aberto_em?->format('d/m/Y H:i'), 'vence_em' => $l->expira_em->format('d/m/Y'),
                'itens' => $suas->count(), 'aprovados' => $aceitas,
                'ajustes' => $ajustes->pluck('comentario')->filter()->values()->all(),
                // O link sozinho não abre nada: a página pede o código que vai para o e-mail do contador.
                'url' => $l->aberto() ? self::url($l) : null,
            ];
        })->values()->all();
    }

    public static function url(NfeContadorLink $l): string
    {
        return URL::temporarySignedRoute('nfe-brasil.contador.revisao', $l->expira_em, ['business' => $l->business_id, 'link' => $l->id]);
    }

    /** Regra vigente e natureza decidida que nunca passaram pela lista (cadastradas antes dela) entram agora. */
    private function completarLista(int $businessId): void
    {
        NfeFiscalRule::query()->withoutGlobalScope(ScopeByBusiness::class)->where('business_id', $businessId)
            ->where(fn ($q) => $q->whereNull('valida_ate')->orWhere('valida_ate', '>=', now()->toDateString()))
            ->whereNotExists(fn ($q) => $q->from('nfe_revisoes_contador as v')->whereColumn('v.regra_id', 'nfe_fiscal_rules.id'))
            ->orderBy('id')->each(fn (NfeFiscalRule $r) => RevisaoContadorService::registrar($r, null));
        foreach (DB::table('nfe_naturezas_produto')->where('business_id', $businessId)->whereIn('natureza', ['mercadoria', 'servico'])
            ->whereNotExists(fn ($q) => $q->from('nfe_revisoes_contador as v')->whereColumn('v.product_id', 'nfe_naturezas_produto.product_id')->whereColumn('v.business_id', 'nfe_naturezas_produto.business_id'))
            ->orderBy('id')->get() as $n) {
            RevisaoContadorService::registrarNatureza($businessId, (int) $n->product_id, null, (array) $n);
        }
    }

    private function temRegra(int $businessId): bool
    {
        return DB::table('nfe_revisoes_contador')->where('business_id', $businessId)->exists();
    }

    private function empresa(int $businessId): string
    {
        return (string) DB::table('business')->where('id', $businessId)->value('name');
    }
}
