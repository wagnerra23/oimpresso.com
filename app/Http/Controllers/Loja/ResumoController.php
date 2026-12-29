<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\AvisoDeTamanho;
use App\Services\Loja\AvisosDaLoja;
use App\Services\Loja\LojaDoUsuario;
use App\Services\Loja\RegrasDaLoja;
use App\Services\Loja\ResumoDaLoja;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/** Resumo da loja (`/loja/resumo`): o dia e os tamanhos acabando, cada um com a sua chave. Só lê. Tier 0: empresa da sessão e lojas da pessoa. */
class ResumoController extends Controller
{
    public function __invoke(Request $request, RegrasDaLoja $regras, LojaDoUsuario $lojas, ResumoDaLoja $resumo, AvisoDeTamanho $tamanhos): Response
    {
        $biz = (int) $request->session()->get('user.business_id');
        $comResumo = $regras->ligada($biz, ResumoDaLoja::REGRA);
        $comTamanho = $regras->ligada($biz, AvisoDeTamanho::REGRA);
        abort_unless($comResumo || $comTamanho, 404);
        abort_unless((bool) $request->user()?->canAny(AvisosDaLoja::PERMISSOES), 403);
        $f = $request->validate(['dia' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'], 'loja' => ['nullable', 'integer']]);
        $todas = $lojas->lojas($biz);
        $loja = isset($f['loja'], $todas[(int) $f['loja']]) ? (int) $f['loja'] : null;
        $vistas = $loja === null ? $todas : [$loja => $todas[$loja]];

        return Inertia::render('Loja/Resumo/Index', [
            'filtros' => ['dia' => $dia = $f['dia'] ?? today()->toDateString(), 'loja' => $loja],
            'lojas' => (object) $todas,
            'resumo' => $comResumo ? $resumo->doDia($biz, $vistas, Carbon::parse($dia)) : null,
            'tamanhos' => $comTamanho ? Inertia::defer(fn () => $tamanhos->montar($biz, $vistas)) : null,
            'comTamanhos' => $comTamanho,
            'podeRequisitar' => (bool) $request->user()?->can('purchase_requisition.create'),
        ]);
    }
}
