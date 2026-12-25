<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\ComunicacaoVisual\Http\Controllers\Concerns\ExigeRecurso;
use Modules\ComunicacaoVisual\Services\SaldoDaOs;

/**
 * Sinal e saldo da OS (US-COMVIS-081). 404 com a função desligada. Valor só para quem cria orçamento.
 *
 *   GET  /comunicacao-visual/api/os/{os}/saldo · POST …/os/{os}/recebimentos { valor, forma, dia, chave? } · POST …/recebimentos/{id}/desfazer
 *   POST /comunicacao-visual/api/os/{os}/devolucoes { valor, forma, chave? }: o que voltou para o cliente
 *   `chave` é o número do envio: o mesmo envio repetido devolve o registro que já existe
 *
 * Tier 0 (ADR 0093): a empresa vem da sessão.
 */
class SaldoController extends Controller
{
    use ExigeRecurso;

    private const VALOR = ['comvis.orcamento.create'];

    public function __construct(private readonly SaldoDaOs $saldo) {}

    public function show(int $os): JsonResponse
    {
        $biz = $this->entrar('saldo_da_os', self::VALOR);

        return $this->tentar(fn () => ['data' => $this->saldo->daOs($biz, $os)]);
    }

    public function receber(Request $request, int $os): JsonResponse
    {
        $biz = $this->entrar('saldo_da_os', self::VALOR);
        $d = $request->validate(['valor' => ['required', 'numeric', 'gt:0', 'max:9999999'], 'forma' => ['required', 'string', 'max:40'], 'dia' => ['nullable', 'date_format:Y-m-d'], 'chave' => ['nullable', 'uuid']],
            ['valor.required' => 'Informe quanto o cliente pagou.', 'forma.required' => 'Escolha a forma de pagamento.', 'dia.date_format' => 'Confira o dia do pagamento.']);

        return $this->tentar(fn () => ['id' => (int) $this->saldo->receber($biz, $os, $d['valor'], $d['forma'], $d['dia'] ?? null, (int) auth()->id(), $d['chave'] ?? null)->id], 201);
    }

    public function devolver(Request $request, int $os): JsonResponse
    {
        $biz = $this->entrar('saldo_da_os', self::VALOR);
        $d = $request->validate(['valor' => ['required', 'numeric', 'gt:0', 'max:9999999'], 'forma' => ['required', 'string', 'max:40'], 'chave' => ['nullable', 'uuid']], ['valor.required' => 'Informe quanto foi devolvido.', 'forma.required' => 'Escolha como foi devolvido.']);

        return $this->tentar(fn () => ['id' => (int) $this->saldo->devolver($biz, $os, $d['valor'], $d['forma'], (int) auth()->id(), $d['chave'] ?? null)->id], 201);
    }

    public function desfazer(int $id): JsonResponse
    {
        $biz = $this->entrar('saldo_da_os', self::VALOR);

        return $this->tentar(fn () => ['id' => (int) $this->saldo->desfazer($biz, $id, (int) auth()->id())->id]);
    }
}
