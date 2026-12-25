<?php

declare(strict_types=1);

namespace App\Http\Controllers\Gestao;

use App\Services\Gestao\CustoDaPessoa;
use App\Services\Gestao\FolhaDoContador;
use App\Services\Gestao\LucroPorCliente;
use App\Services\Gestao\Pessoas;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Resumo do mês para o contador. Tudo aqui pede `essentials.view_all_payroll`, e baixar fica anotado. */
class FolhaController extends GestaoController
{
    public function __construct(private readonly FolhaDoContador $folha, private readonly Pessoas $pessoas)
    {
    }

    public function index(Request $request, CustoDaPessoa $custo, LucroPorCliente $lucro): Response
    {
        $this->exigir($request);
        $mes = $this->mes($request->query('mes'));
        $biz = $this->biz();
        $this->pessoas->anotarLeitura($request->user(), null, 'folha_do_mes');
        $sim = $request->validate(['sim_salario' => ['nullable', 'numeric', 'min:0', 'max:9999999'], 'sim_quantas' => ['nullable', 'integer', 'between:0,1000'], 'sim_reajuste' => ['nullable', 'numeric', 'between:-100,1000']]);

        return Inertia::render('Gestao/Folha', [
            'mes' => $mes->format('Y-m'), 'resumo' => $resumo = $this->folha->resumo($biz, $mes), 'por_setor' => FolhaDoContador::porSetor($resumo['pessoas']), 'campos' => FolhaDoContador::CAMPOS, 'rubricas' => (object) $this->folha->rubricas($biz),
            'custo' => $this->folha->custo($biz, $request->user()->can('profit_loss_report.view') ? $lucro->noPeriodo($biz, $mes, $mes->endOfMonth())['receita'] : null),
            'config' => $custo->config($biz), 'ausencias' => $this->folha->ausencias($biz, $mes, $mes->endOfMonth()),
            'simulacao' => $sim !== [] ? $this->folha->simular($biz, (float) ($sim['sim_salario'] ?? 0), (int) ($sim['sim_quantas'] ?? 0), (float) ($sim['sim_reajuste'] ?? 0), CarbonImmutable::now()) : null,
            'pode_fechar' => $mes->endOfMonth()->isPast(),
        ]);
    }

    public function planilha(Request $request, string $formato): \Symfony\Component\HttpFoundation\Response
    {
        $this->exigir($request);
        $mes = $this->mes($request->query('mes'));
        $this->pessoas->anotarLeitura($request->user(), null, 'folha_planilha');
        $resumo = $this->folha->resumo($this->biz(), $mes);

        return $formato === 'rubricas'
            ? $this->csv($this->folha->porRubrica($this->biz(), $resumo)['csv'], "folha-rubricas-{$mes->format('Y-m')}.csv")
            : $this->csv($this->folha->planilha($resumo), "folha-{$mes->format('Y-m')}.csv");
    }

    public function fechar(Request $request): RedirectResponse
    {
        $this->exigir($request);
        $d = $request->validate(['mes' => ['required', 'date_format:Y-m']]);

        return $this->tentar(function () use ($request, $d) {
            $this->folha->fechar($this->biz(), $this->mes($d['mes']), (int) $request->user()->id);

            return 'Mês fechado. O resumo fica como foi enviado.';
        });
    }

    public function rubricas(Request $request): RedirectResponse
    {
        $this->exigir($request);
        $d = $request->validate(['codigos' => ['required', 'array'], 'codigos.*' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9._-]*$/']]);
        $this->folha->salvarRubricas($this->biz(), $d['codigos']);

        return back()->with('success', 'Códigos salvos.');
    }

    private function exigir(Request $request): void
    {
        abort_unless($request->user()->can('essentials.view_all_payroll'), 403);
    }
}
