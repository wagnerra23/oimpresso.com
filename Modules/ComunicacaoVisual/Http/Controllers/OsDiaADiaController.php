<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\ComunicacaoVisual\Http\Controllers\Concerns\ExigeRecurso;
use Modules\ComunicacaoVisual\Services\EsperaDoCliente;
use Modules\ComunicacaoVisual\Services\LiberacaoDaOs;
use Modules\ComunicacaoVisual\Services\PecasDoCliente;
use Modules\ComunicacaoVisual\Services\RetalhosDaGrafica;

/**
 * Dia a dia da OS, cada ação com a sua função ligada (US-COMVIS-024):
 *   POST /comunicacao-visual/api/os/{os}/parar { motivo } · POST …/retomar        espera_cliente   (US-COMVIS-035)
 *   POST …/os/{os}/alteracao-de-arte { o_que }                                   alteracao_arte   (US-COMVIS-035)
 *   POST …/retalhos · POST …/retalhos/{id}/baixar { os_id? }                      retalhos         (US-COMVIS-036)
 *   POST …/os/{os}/pecas-do-cliente · POST …/pecas-do-cliente/{id}/dano|devolver  pecas_do_cliente (US-COMVIS-037)
 * Permissão `comvis.os.update_status`. Outra empresa = 404.
 */
class OsDiaADiaController extends Controller
{
    use ExigeRecurso;

    private const MUDAR = ['comvis.os.update_status'];

    public function parar(Request $request, int $os, EsperaDoCliente $espera): JsonResponse
    {
        $biz = $this->entrar('espera_cliente', self::MUDAR);
        $motivo = (string) $request->validate(['motivo' => ['required', Rule::in(array_keys(EsperaDoCliente::MOTIVOS))]], ['motivo.required' => 'Escolha por que a OS está parada.'])['motivo'];

        return $this->tentar(fn () => ['parada_desde' => $espera->parar($biz, $os, $motivo, (int) auth()->id())->parada_desde?->toDateString()]);
    }

    public function retomar(int $os, EsperaDoCliente $espera): JsonResponse
    {
        $biz = $this->entrar('espera_cliente', self::MUDAR);

        return $this->tentar(fn () => ['prazo' => $espera->retomar($biz, $os, (int) auth()->id())->refresh()->data_prazo]);
    }

    public function alteracaoDeArte(Request $request, int $os, EsperaDoCliente $espera): JsonResponse
    {
        $biz = $this->entrar('alteracao_arte', self::MUDAR);
        $oQue = (string) $request->validate(['o_que' => ['required', 'string', 'max:500']], ['o_que.required' => 'Conte o que o cliente pediu para mudar.'])['o_que'];

        return $this->tentar(fn () => $espera->alterarArte($biz, $os, $oQue, (int) auth()->id()), 201);
    }

    public function aprovarArte(Request $request, int $os, LiberacaoDaOs $liberacao): JsonResponse
    {
        $biz = $this->entrar('liberar_producao', self::MUDAR);
        $d = $request->validate(['quem' => ['required', 'string', 'max:120'], 'fora' => ['nullable', 'string', 'max:200'], 'ciente' => ['nullable', 'boolean']], ['quem.required' => 'Diga quem do cliente aprovou a arte.']);

        return $this->tentar(function () use ($liberacao, $biz, $os, $d) {
            $liberacao->aprovarArte($biz, $os, (string) $d['quem'], (int) auth()->id(), $d['fora'] ?? null, (bool) ($d['ciente'] ?? false));

            return $liberacao->daOs($biz, $os);
        });
    }

    public function reabrirArte(int $os, LiberacaoDaOs $liberacao): JsonResponse
    {
        $biz = $this->entrar('liberar_producao', self::MUDAR);

        return $this->tentar(function () use ($liberacao, $biz, $os) {
            $liberacao->reabrirArte($biz, $os, (int) auth()->id());

            return $liberacao->daOs($biz, $os);
        });
    }

    public function guardarRetalho(Request $request, RetalhosDaGrafica $retalhos): JsonResponse
    {
        $biz = $this->entrar('retalhos', self::MUDAR);
        $d = $request->validate(['material_id' => ['required', 'integer', 'min:1'], 'largura_m' => ['required', 'numeric', 'gt:0', 'max:9999'], 'altura_m' => ['required', 'numeric', 'gt:0', 'max:9999'],
            'onde' => ['nullable', 'string', 'max:40'], 'os_id' => ['nullable', 'integer', 'min:1']]);

        return $this->tentar(fn () => ['id' => $retalhos->guardar($biz, (int) $d['material_id'], (float) $d['largura_m'], (float) $d['altura_m'], $d['onde'] ?? null, isset($d['os_id']) ? (int) $d['os_id'] : null, (int) auth()->id())->id], 201);
    }

    public function baixarRetalho(Request $request, int $id, RetalhosDaGrafica $retalhos): JsonResponse
    {
        $biz = $this->entrar('retalhos', self::MUDAR);
        $os = $request->validate(['os_id' => ['nullable', 'integer', 'min:1']])['os_id'] ?? null;

        return $this->tentar(fn () => ['id' => $retalhos->baixar($biz, $id, $os === null ? null : (int) $os, (int) auth()->id())->id]);
    }

    public function desfazerRetalho(int $id, RetalhosDaGrafica $retalhos): JsonResponse
    {
        $biz = $this->entrar('retalhos', self::MUDAR);

        return $this->tentar(fn () => ['id' => $retalhos->desfazerUso($biz, $id, (int) auth()->id())->id]);
    }

    public function receberPeca(Request $request, int $os, PecasDoCliente $pecas): JsonResponse
    {
        $biz = $this->entrar('pecas_do_cliente', self::MUDAR);
        $d = $request->validate(['descricao' => ['required', 'string', 'max:150'], 'estado' => ['required', 'string', 'max:500'], 'conferido_com' => ['required', 'string', 'max:120'], 'placa' => ['nullable', 'string', 'max:10']],
            ['descricao.required' => 'Diga o que o cliente deixou.', 'estado.required' => 'Diga em que estado chegou.', 'conferido_com.required' => 'Diga quem trouxe.']);

        return $this->tentar(fn () => ['id' => $pecas->receber($biz, $os, $d, (int) auth()->id())->id], 201);
    }

    public function danoNaPeca(Request $request, int $id, PecasDoCliente $pecas): JsonResponse
    {
        $biz = $this->entrar('pecas_do_cliente', self::MUDAR);
        $dano = (string) $request->validate(['dano' => ['required', 'string', 'max:500']], ['dano.required' => 'Conte o que aconteceu com a peça.'])['dano'];

        return $this->tentar(fn () => ['id' => $pecas->dano($biz, $id, $dano)->id]);
    }

    public function devolverPeca(Request $request, int $id, PecasDoCliente $pecas): JsonResponse
    {
        $biz = $this->entrar('pecas_do_cliente', self::MUDAR);
        $quem = (string) $request->validate(['devolvida_a' => ['required', 'string', 'max:120']], ['devolvida_a.required' => 'Diga quem levou a peça.'])['devolvida_a'];

        return $this->tentar(fn () => ['id' => $pecas->devolver($biz, $id, $quem)->id]);
    }
}
