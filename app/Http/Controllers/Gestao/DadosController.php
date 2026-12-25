<?php

declare(strict_types=1);

namespace App\Http\Controllers\Gestao;

use App\Services\Gestao\DadosParaFora;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Acesso próprio para planilha e BI: quem configura a empresa cria e corta; a ferramenta só lê. */
class DadosController extends GestaoController
{
    public function criar(Request $request, DadosParaFora $dados): RedirectResponse
    {
        abort_unless($request->user()->can('business_settings.access') && $request->user()->can('profit_loss_report.view'), 403);
        $d = $request->validate(['nome' => ['required', 'string', 'max:80'], 'conjuntos' => ['required', 'array', 'min:1'], 'conjuntos.*' => ['in:' . implode(',', array_keys(DadosParaFora::CONJUNTOS))], 'dias' => ['required', 'integer', 'between:1,365']]);

        return $this->tentar(function () use ($request, $dados, $d) {
            session()->flash('gestao_chave', $dados->criar($this->biz(), (int) $request->user()->id, $d['nome'], $d['conjuntos'], (int) $d['dias']));

            return 'Acesso criado. Copie a chave agora: ela não aparece de novo.';
        });
    }

    public function cortar(Request $request, DadosParaFora $dados, int $id): RedirectResponse
    {
        abort_unless($request->user()->can('business_settings.access'), 403);

        return $this->tentar(function () use ($dados, $id) {
            $dados->cortar($this->biz(), $id);

            return 'Acesso cortado.';
        });
    }

    /** Sem login: a chave vem no cabeçalho, ou no endereço quando a planilha não manda cabeçalho. */
    public function ler(Request $request, DadosParaFora $dados, string $conjunto): Response
    {
        $biz = $dados->empresaDaChave((string) ($request->bearerToken() ?: $request->query('chave', '')), $conjunto);
        abort_if($biz === null, 404);
        $dia = fn (string $c, CarbonImmutable $padrao) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query($c)) && strtotime((string) $request->query($c)) ? CarbonImmutable::parse((string) $request->query($c)) : $padrao;
        $ate = $dia('ate', CarbonImmutable::today());

        return $this->csv($dados->planilha($biz, $conjunto, $dia('de', $ate->startOfMonth()), $ate), "{$conjunto}.csv")->setPrivate();
    }
}
