<?php

declare(strict_types=1);

namespace Modules\Superadmin\Services;

use App\Contracts\Acesso\PlanoDaEmpresa;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Superadmin\Entities\Package;
use Modules\Superadmin\Entities\Subscription;

/**
 * Troca de plano no meio do período: o que já foi pago e não foi usado abate no plano novo.
 * O plano novo começa um período inteiro no dia da aprovação; até lá, vale o atual, com todos os módulos.
 * Só faz a conta e registra o pedido: não cobra nada sozinho.
 */
final class TrocaDePlano
{
    /** Teto do pacote => rótulo do uso em PlanoDaEmpresa::limites. */
    private const TETOS = ['Usuários' => 'user_count', 'Lojas' => 'location_count', 'Produtos' => 'product_count', 'Vendas no período' => 'invoice_count'];

    public function __construct(private readonly PlanoDaEmpresa $plano) {}

    /**
     * @param  array<string, string>  $rotulos  chave do módulo => nome mostrado
     * @return array{de: int, plano_atual: string, plano_novo: string, dias: int, credito: float, preco: float, pagar: float, dias_a_mais: int, acima: list<string>, perde: list<string>}
     */
    public function simular(int $businessId, Package $novo, array $rotulos = []): array
    {
        $atual = $this->vigente($businessId);
        if ($atual === null || (int) $atual->getAttribute('package_id') === (int) $novo->id) {
            throw ValidationException::withMessages(['pacote' => $atual === null ? 'Não há plano em vigor para trocar: assine um pacote.' : 'Este já é o seu plano.']);
        }
        $preco = round((float) $novo->price, 2);
        if ($preco <= 0) {
            throw ValidationException::withMessages(['pacote' => 'Para ir a um plano grátis, cancele o atual: ele vale até o fim do que foi pago.']);
        }
        if (Subscription::query()->where('business_id', $businessId)->approved()->whereDate('start_date', '>', now()->toDateString())->exists()) {
            throw ValidationException::withMessages(['pacote' => 'Você já tem a próxima renovação paga. Fale com o suporte para trocar de plano.']);
        }

        $hoje = Carbon::today();
        $inicio = Carbon::parse($atual->start_date)->startOfDay();
        $fim = Carbon::parse($atual->end_date)->startOfDay();
        $total = max(1, (int) $inicio->diffInDays($fim) + 1);
        $dias = (int) $hoje->diffInDays($fim) + 1;
        $pago = $atual->getAttribute('paid_via') === null ? 0.0 : (float) $atual->getAttribute('package_price');
        $credito = round($pago * min($dias, $total) / $total, 2);

        $ciclo = max(1, (int) $hoje->diffInDays($this->fimDoCiclo($novo, $hoje)));
        $sobra = max(0.0, round($credito - $preco, 2));
        $detalhes = (array) $atual->getAttribute('package_details');
        $modulos = array_filter((array) $novo->custom_permissions);
        $perde = [];
        foreach ($detalhes as $chave => $valor) {
            if (! empty($valor) && isset($rotulos[$chave]) && ! isset($modulos[$chave])) {
                $perde[] = $rotulos[$chave];
            }
        }
        $acima = [];
        foreach ($this->plano->limites($businessId) as $l) {
            $teto = (int) ($novo->getAttribute(self::TETOS[$l['rotulo']] ?? '') ?? 0);
            if ($teto > 0 && $l['usado'] > $teto) {
                $acima[] = "{$l['rotulo']}: você usa {$l['usado']} e o plano permite {$teto}";
            }
        }

        return [
            'de' => (int) $atual->getAttribute('id'), 'plano_atual' => (string) ($detalhes['name'] ?? ''), 'plano_novo' => (string) $novo->name,
            'dias' => $dias, 'credito' => $credito, 'preco' => $preco, 'pagar' => max(0.0, round($preco - $credito, 2)),
            'dias_a_mais' => (int) floor($sobra / ($preco / $ciclo)), 'acima' => $acima, 'perde' => $perde,
        ];
    }

    /** Registra o pedido, com a conta mostrada, à espera da confirmação do pagamento. Um pedido por vez. */
    public function pedir(int $businessId, Package $novo, int $userId): Subscription
    {
        return DB::transaction(function () use ($businessId, $novo, $userId): Subscription {
            DB::table('business')->where('id', $businessId)->lockForUpdate()->value('id');
            $conta = $this->simular($businessId, $novo);
            Subscription::query()->where('business_id', $businessId)->waiting()->whereNull('start_date')
                ->where('package_details', 'like', '%"troca":{%')->get()->each(fn (Subscription $s) => $s->delete());

            /** @var Subscription */
            return Subscription::create([
                'business_id' => $businessId, 'package_id' => $novo->id, 'paid_via' => 'offline', 'payment_transaction_id' => null,
                'start_date' => null, 'end_date' => null, 'trial_end_date' => null, 'status' => 'waiting', 'created_id' => $userId,
                'package_price' => $novo->price,
                'package_details' => array_filter((array) $novo->custom_permissions) + [
                    'location_count' => $novo->location_count, 'user_count' => $novo->user_count, 'product_count' => $novo->product_count,
                    'invoice_count' => $novo->invoice_count, 'name' => $novo->name,
                    'troca' => ['de' => $conta['de'], 'credito' => $conta['credito'], 'pagar' => $conta['pagar'], 'dias_a_mais' => $conta['dias_a_mais']],
                ],
            ]);
        });
    }

    /**
     * Datas do plano novo e fim do antigo, na aprovação. Sem troca no pedido, nada muda.
     *
     * @return array{0: Carbon, 1: Carbon}|null
     */
    public function aplicar(Subscription $nova): ?array
    {
        $troca = ((array) $nova->getAttribute('package_details'))['troca'] ?? null;
        $pacote = Package::withTrashed()->find($nova->getAttribute('package_id'));
        if (! is_array($troca) || ! $pacote instanceof Package) {
            return null;
        }
        $hoje = Carbon::today();
        $antiga = Subscription::query()->where('business_id', $nova->getAttribute('business_id'))->lockForUpdate()->find((int) $troca['de']);
        if ($antiga instanceof Subscription && $antiga->end_date !== null && Carbon::parse($antiga->end_date)->gte($hoje)) {
            $antiga->end_date = $hoje->copy()->subDay();
            $antiga->status = 'expired';
            $antiga->save();
        }

        return [$hoje, $this->fimDoCiclo($pacote, $hoje)->addDays((int) ($troca['dias_a_mais'] ?? 0))];
    }

    private function fimDoCiclo(Package $p, Carbon $de): Carbon
    {
        $n = max(1, (int) $p->interval_count);

        return match ((string) $p->interval) {
            'days' => $de->copy()->addDays($n),
            'years' => $de->copy()->addYearsNoOverflow($n),
            default => $de->copy()->addMonthsNoOverflow($n),
        };
    }

    private function vigente(int $businessId): ?Subscription
    {
        /** @var Subscription|null */
        return Subscription::active_subscription($businessId);
    }
}
