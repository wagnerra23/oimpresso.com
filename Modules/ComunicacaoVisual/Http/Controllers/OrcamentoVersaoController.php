<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\ComunicacaoVisual\Http\Controllers\Concerns\ExigeRecurso;
use Modules\ComunicacaoVisual\Services\VersoesDoOrcamento;

/**
 * Orçamento que nasce de outro (US-COMVIS-030):
 *   POST /comunicacao-visual/api/orcamentos/{id}/repetir          (função "repetir_orcamento")
 *   POST /comunicacao-visual/api/orcamentos/{id}/perder  { motivo } (função "perder_orcamento")
 *   POST /comunicacao-visual/api/os/{os}/mudar-pedido             (função "mudar_aceito")
 *   GET  /comunicacao-visual/api/orcamentos/{id}/comparar/{outro} (função "mudar_aceito")
 * Permissão de criar orçamento; comparar também com a de ver. Outra empresa = 404.
 */
class OrcamentoVersaoController extends Controller
{
    use ExigeRecurso;

    public function __construct(private readonly VersoesDoOrcamento $versoes) {}

    public function repetir(int $id): JsonResponse
    {
        $biz = $this->entrar('repetir_orcamento', ['comvis.orcamento.create']);

        return $this->tentar(function () use ($biz, $id) {
            $r = $this->versoes->repetir($biz, $id, (int) auth()->id());

            return ['id' => $r['orcamento']->id, 'numero' => $r['orcamento']->numero, 'antes' => $r['antes'], 'depois' => $r['depois'],
                'comparacao' => $this->versoes->comparar($biz, $id, (int) $r['orcamento']->id)];
        }, 201);
    }

    /** US-COMVIS-067: mais uma opção na mesma proposta. */
    public function opcao(Request $request, int $id, \Modules\ComunicacaoVisual\Services\OpcoesDaProposta $opcoes): JsonResponse
    {
        $biz = $this->entrar('proposta_com_opcoes', ['comvis.orcamento.create']);
        $nome = (string) $request->validate(['nome' => ['required', 'string', 'max:60']], ['nome.required' => 'Dê um nome à opção.'])['nome'];

        return $this->tentar(function () use ($biz, $id, $nome, $opcoes) {
            $o = $opcoes->acrescentar($biz, $id, $nome, (int) auth()->id());

            return ['id' => $o->id, 'numero' => $o->numero, 'opcao' => $o->opcao_nome];
        }, 201);
    }

    public function perder(Request $request, int $id): JsonResponse
    {
        $biz = $this->entrar('perder_orcamento', ['comvis.orcamento.create']);
        $motivo = (string) $request->validate(['motivo' => ['required', 'string']], ['motivo.required' => 'Escolha o motivo.'])['motivo'];

        return $this->tentar(fn () => ['id' => $id, 'status' => $this->versoes->perder($biz, $id, $motivo)->status]);
    }

    public function mudar(int $os): JsonResponse
    {
        $biz = $this->entrar('mudar_aceito', ['comvis.orcamento.create']);

        return $this->tentar(function () use ($biz, $os) {
            $o = $this->versoes->mudar($biz, $os);

            return ['id' => $o->id, 'numero' => $o->numero, 'versao' => (int) $o->versao];
        }, 201);
    }

    public function comparar(int $id, int $outro): JsonResponse
    {
        $biz = $this->entrar('mudar_aceito', ['comvis.orcamento.view', 'comvis.orcamento.create']);

        return $this->tentar(fn () => $this->versoes->comparar($biz, $id, $outro));
    }
}
