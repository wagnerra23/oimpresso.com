<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\ComunicacaoVisual\Http\Controllers\Concerns\ExigeRecurso;
use Modules\ComunicacaoVisual\Http\Controllers\Concerns\ListasDaTela;
use Modules\ComunicacaoVisual\Services\AtencaoDoDia;
use Modules\ComunicacaoVisual\Services\Envelopamento;
use Modules\ComunicacaoVisual\Services\Ia\IaDaRua;
use Modules\ComunicacaoVisual\Services\ObraComVariasEquipes;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;
use Modules\ComunicacaoVisual\Services\SugestaoDeAgenda;
use Modules\ComunicacaoVisual\Services\TreinamentosDaEquipe;

/**
 * Atenção do dia, sugestão de agenda, obra com várias equipes e frota do cliente (US-COMVIS-076 e 077). Só leitura, menos o
 * responsável e a filial da obra. Cada rota responde 404 com a função dela desligada. Tier 0 (ADR 0093): a empresa vem da sessão.
 */
class AtencaoController extends Controller
{
    use ExigeRecurso;
    use ListasDaTela;

    private const VER = ['comvis.os.view', 'comvis.os.update_status'];

    private const MUDAR = ['comvis.os.update_status'];

    public function index(AtencaoDoDia $atencao, IaDaRua $ia, RecursosDaGrafica $recursos): Response
    {
        $biz = $this->entrar('atencao_do_dia', self::VER);

        return Inertia::render('ComunicacaoVisual/Atencao', $atencao->montar($biz, null, $this->pode(['comvis.orcamento.view', 'comvis.orcamento.create'])) + [
            'gastos' => $recursos->ligado($biz, 'ia_da_rua') && $this->pode(['comvis.material.manage']) ? $ia->gastos($biz) : null,
        ]);
    }

    public function sugerir(Request $request, int $os, SugestaoDeAgenda $sugestao): JsonResponse
    {
        $biz = $this->entrar('atencao_do_dia', self::MUDAR);
        $d = $request->validate(['exige' => ['nullable', 'array'], 'exige.*' => ['in:'.implode(',', TreinamentosDaEquipe::EXIGENCIAS)]]);

        return $this->tentar(fn () => ['data' => $sugestao->sugerir($biz, $os, array_values($d['exige'] ?? []))]);
    }

    public function obra(int $os, ObraComVariasEquipes $obra): JsonResponse
    {
        $biz = $this->entrar('equipe_de_rua', self::VER);

        return $this->tentar(fn () => ['data' => $obra->daOs($biz, $os) + ['pessoas' => $this->pode(self::MUDAR) ? $this->pessoas($biz) : []]]);
    }

    public function responsavel(Request $request, int $os, ObraComVariasEquipes $obra): JsonResponse
    {
        $biz = $this->entrar('equipe_de_rua', self::MUDAR);
        $d = $request->validate(['pessoa_id' => ['required', 'integer', 'min:1']], ['pessoa_id.required' => 'Escolha o responsável.']);

        return $this->tentar(fn () => ['idas' => $obra->responsavel($biz, $os, (int) $d['pessoa_id'])]);
    }

    public function filial(Request $request, int $id, ObraComVariasEquipes $obra): JsonResponse
    {
        $biz = $this->entrar('equipe_de_rua', self::MUDAR);
        $d = $request->validate(['filial_id' => ['nullable', 'integer', 'min:1']]);

        return $this->tentar(function () use ($obra, $biz, $id, $d) {
            $obra->filial($biz, $id, isset($d['filial_id']) ? (int) $d['filial_id'] : null);

            return ['ok' => true];
        });
    }

    public function frota(Request $request, Envelopamento $envelopamento): Response
    {
        $biz = $this->entrar('envelopamento', self::VER);
        $cliente = (int) $request->query('cliente', 0);

        return Inertia::render('ComunicacaoVisual/Frota', ['clientes' => $envelopamento->clientesComVeiculo($biz), 'cliente' => $cliente ?: null, 'veiculos' => $cliente > 0 ? $envelopamento->frota($biz, $cliente) : []]);
    }
}
