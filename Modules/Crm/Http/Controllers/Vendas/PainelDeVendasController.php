<?php

declare(strict_types=1);

namespace Modules\Crm\Http\Controllers\Vendas;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Crm\Services\Vendas\AtencaoDeVendas;
use Modules\Crm\Services\Vendas\RecursosDeVendas;
use Modules\Crm\Services\Vendas\RelatoriosDeVendas;

/** O dia de quem vende e os números de quem gerencia (US-CRM-108 e US-CRM-113). */
class PainelDeVendasController extends VendasController
{
    public function index(Request $request, AtencaoDeVendas $atencao, RelatoriosDeVendas $relatorios, RecursosDeVendas $recursos): Response
    {
        $biz = $this->empresa('crm.funil.ver', 'negocio_completo');
        $x = $request->validate(['de' => ['nullable', 'date'], 'ate' => ['nullable', 'date', 'after_or_equal:de']]);
        $de = Carbon::parse($x['de'] ?? now()->startOfMonth());
        $ate = Carbon::parse($x['ate'] ?? now());
        $donos = $this->donos($biz);
        $numeros = $recursos->ligado($biz, 'metas_e_relatorios');

        return Inertia::render('Crm/Vendas/Index', [
            'periodo' => ['de' => $de->toDateString(), 'ate' => $ate->toDateString()],
            'tem_relatorios' => $numeros, 'so_os_meus' => $donos !== null,
            'hoje' => Inertia::defer(fn () => $atencao->hoje($biz, $donos)),
            'metas' => $numeros ? Inertia::defer(fn () => $relatorios->metas($biz, $ate, $donos), 'numeros') : null,
            'relatorio' => $numeros ? Inertia::defer(fn () => $relatorios->periodo($biz, $de, $ate, $donos), 'numeros') : null,
            'renovacoes' => $numeros && $donos === null ? Inertia::defer(fn () => $this->renovacoes($biz), 'numeros') : null,
        ]);
    }

    /** @return list<array<string, mixed>> mensalidade que faz aniversário em até 60 dias: hora de falar de renovação e reajuste */
    private function renovacoes(int $biz): array
    {
        return DB::table('rb_subscriptions as s')->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 's.contact_id')->where('c.business_id', $biz))->where('s.business_id', $biz)->whereNull('s.deleted_at')->whereIn('s.status', ['active', 'past_due', 'paused'])->whereDate('s.start_date', '<', today())
            ->get(['s.id', 's.start_date', 'c.name', 'c.supplier_business_name'])->map(function ($s) {
                $faz = Carbon::parse($s->start_date)->year((int) today()->year);
                $faz = $faz->lt(today()) ? $faz->addYearNoOverflow() : $faz;

                return ['id' => (int) $s->id, 'cliente' => trim((string) ($s->supplier_business_name ?: $s->name)), 'em' => $faz->format('d/m/Y'), 'dias' => (int) today()->diffInDays($faz), 'anos' => $faz->year - Carbon::parse($s->start_date)->year];
            })->filter(fn ($s) => $s['dias'] <= 60 && $s['anos'] >= 1)->sortBy('dias')->values()
            ->map(function ($s) use ($biz) {
                // SUPERADMIN: empresa explícita na consulta; também roda na agenda ou pelo link do cliente, sem sessão.
                $a = \Modules\RecurringBilling\Models\Subscription::query()->withoutGlobalScopes()->where('business_id', $biz)->find($s['id']);

                return $s + ['por_mes' => $a !== null ? (float) \Modules\RecurringBilling\Services\InvoiceGeneratorService::efetivo($a)[0] : null];
            })->all();
    }
}
