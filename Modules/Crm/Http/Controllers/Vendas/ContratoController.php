<?php

declare(strict_types=1);

namespace Modules\Crm\Http\Controllers\Vendas;

use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Crm\Services\Vendas\FechamentoService;

/** O contrato do negócio ganho e a mensalidade que sai dele (US-CRM-107). `{id}` é o negócio. */
class ContratoController extends VendasController
{
    public function __construct(private readonly FechamentoService $fechamento) {}

    /** Folha do contrato para conferir e assinar à mão ou no serviço de assinatura que a empresa usar. */
    public function pdf(int $id): \Symfony\Component\HttpFoundation\Response
    {
        $biz = $this->empresa('crm.funil.ver', 'fechamento');
        $d = $this->negocio($biz, $id);
        $c = $this->fechamento->contrato($biz, $id);
        abort_if($c === null, 404);
        $cliente = DB::table('contacts')->where('business_id', $biz)->where('id', $d->contact_id)->first(['name', 'supplier_business_name', 'tax_number']);

        return Pdf::loadView('crm::vendas.contrato', ['c' => $c, 'titulo' => $d->titulo, 'empresa' => DB::table('business')->where('id', $biz)->value('name'), 'cliente' => trim((string) ($cliente->supplier_business_name ?: $cliente->name)), 'documento' => $cliente->tax_number, 'gerado_em' => now()->format('d/m/Y H:i')])
            ->setPaper('a4')->stream("contrato-{$c['id']}.pdf");
    }

    /** Cria a mensalidade. A pessoa escolhe o dia da primeira cobrança; nada é cobrado antes. */
    public function mensalidade(Request $request, int $id): RedirectResponse
    {
        $biz = $this->empresa('crm.vendas.gerir', 'mensalidade_do_contrato');
        $this->negocio($biz, $id);
        $x = $request->validate(['primeira_cobranca' => ['required', 'date'], 'plano_id' => ['required', 'integer']]);

        return $this->tentar(function () use ($biz, $id, $x) {
            $c = $this->fechamento->contrato($biz, $id) ?? abort(404);
            $r = $this->fechamento->mensalidade($biz, $c['id'], Carbon::parse($x['primeira_cobranca']), (int) $x['plano_id'], (int) $this->pessoa()->id);

            return 'Mensalidade criada. A primeira cobrança é em '.Carbon::parse($r['primeira_cobranca'])->format('d/m/Y').'.';
        }, '');
    }

    public function atualizarMensalidade(Request $request, int $id): RedirectResponse
    {
        $biz = $this->empresa('crm.vendas.gerir', 'mensalidade_do_contrato');
        $this->negocio($biz, $id);
        $x = $request->validate(['valor_visto' => ['required', 'numeric']]);

        return $this->tentar(function () use ($biz, $id, $x) {
            $this->fechamento->atualizarMensalidade($biz, $id, (float) $x['valor_visto'], (int) $this->pessoa()->id);
        }, 'Mensalidade atualizada. Vale da próxima cobrança em diante.');
    }
}
