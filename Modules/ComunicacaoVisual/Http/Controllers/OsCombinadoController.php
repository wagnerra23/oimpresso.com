<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Controllers;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\ComunicacaoVisual\Entities\Orcamento;
use Modules\ComunicacaoVisual\Entities\Os;
use Modules\ComunicacaoVisual\Http\Controllers\Concerns\ExigeRecurso;
use Modules\ComunicacaoVisual\Services\AndamentoDaOs;
use Modules\ComunicacaoVisual\Services\DadoVariavel;
use Modules\ComunicacaoVisual\Services\DuasAprovacoes;
use Modules\ComunicacaoVisual\Services\LaudoDaOs;
use Modules\ComunicacaoVisual\Services\OsViraVenda;
use Symfony\Component\HttpFoundation\Response;

/**
 * O que a gráfica média e grande faz na OS e no orçamento, cada ação com a sua função ligada (US-COMVIS-043..054):
 *   PUT  …/api/orcamentos/{id}/combinado { entregar_a, entregar_endereco, pedido_cliente, parcelas_dias? }   combinado_cliente
 *   POST …/api/orcamentos/{id}/aprovacoes { papel }                                          aprovacao_dupla
 *   POST …/api/os/{os}/laudos · GET …/api/laudos/{id}/pdf                                     laudo
 *   POST …/api/pecas/{id}/dados-variaveis { texto } · POST …/marcar { linhas, situacao }      dado_variavel
 *   POST …/api/entregas/{id}/faturar                                                          faturar_partes
 *   PUT  …/api/os/{os}/unidade { unidade }                                                   outra_unidade
 *   PUT  …/api/orcamentos/{id}/empenho { empenho_id }                                        empenho
 *   POST …/api/os/{os}/andamento                                                              andamento_link
 * Outra empresa = 404.
 */
class OsCombinadoController extends Controller
{
    use ExigeRecurso;

    private const MUDAR = ['comvis.os.update_status'];

    public function combinado(Request $request, int $id): JsonResponse
    {
        $biz = $this->entrar('combinado_cliente', ['comvis.orcamento.create']);
        $d = $request->validate(['parcelas_dias' => ['sometimes', 'nullable', 'string', 'max:60', 'regex:/^\d{1,3}(\s*,\s*\d{1,3}){0,11}$/'], 'entregar_a' => ['present', 'nullable', 'string', 'max:150'], 'entregar_endereco' => ['present', 'nullable', 'string', 'max:255'], 'pedido_cliente' => ['present', 'nullable', 'string', 'max:60']],
            ['parcelas_dias.regex' => 'Escreva os dias separados por vírgula, como 30, 60, 90.']);
        if (isset($d['parcelas_dias'])) {
            $d['parcelas_dias'] = implode(',', collect(explode(',', $d['parcelas_dias']))->map(fn ($n) => (int) trim($n))->unique()->sort()->all());
        }

        return $this->tentar(function () use ($biz, $id, $d) {
            $orc = Orcamento::query()->where('comvis_orcamentos.business_id', $biz)->whereKey($id)->firstOrFail();
            if (DB::table('comvis_os')->where('business_id', $biz)->where('orcamento_id', $id)->whereNotNull('transaction_id')->exists()) {
                throw new \DomainException('A OS deste orçamento já foi faturada.');
            }
            $orc->forceFill($d)->save();

            return $d;
        });
    }

    public function aprovar(Request $request, int $id, DuasAprovacoes $duas): JsonResponse
    {
        $papel = (string) $request->validate(['papel' => ['required', Rule::in(array_keys(DuasAprovacoes::PAPEIS))]])['papel'];
        $biz = $this->entrar('aprovacao_dupla', [DuasAprovacoes::PAPEIS[$papel]]);

        return $this->tentar(fn () => $duas->aprovar($biz, $id, $papel, (int) auth()->id()));
    }

    public function laudo(Request $request, int $os, LaudoDaOs $laudos): JsonResponse
    {
        $biz = $this->entrar('laudo', self::MUDAR);
        $d = $request->validate(['responsavel' => ['required', 'string', 'max:120'], 'observacoes' => ['nullable', 'string', 'max:500'], 'verificacoes' => ['required', 'array', 'min:1', 'max:20'],
            'verificacoes.*.o_que' => ['required', 'string', 'max:120'], 'verificacoes.*.medido' => ['nullable', 'string', 'max:120'], 'verificacoes.*.ok' => ['required', 'boolean']], ['responsavel.required' => 'Diga quem conferiu.']);

        return $this->tentar(fn () => $laudos->registrar($biz, $os, $d, (int) auth()->id()), 201);
    }

    public function laudoPdf(int $id, LaudoDaOs $laudos): Response
    {
        $biz = $this->entrar('laudo', ['comvis.os.view', 'comvis.os.update_status']);
        $l = $laudos->paraPdf($biz, $id) ?? abort(404, 'Não encontrado.');

        return Pdf::loadView('comunicacao-visual::pdf.laudo', $l)->setPaper('a4')->stream('laudo-'.preg_replace('/[^A-Za-z0-9_-]/', '-', $l['numero']).'.pdf');
    }

    public function dadosVariaveis(Request $request, int $id, DadoVariavel $dados): JsonResponse
    {
        $biz = $this->entrar('dado_variavel', self::MUDAR);
        $texto = (string) $request->validate(['texto' => ['required', 'string', 'max:2000000']], ['texto.required' => 'Cole a lista, um por linha.'])['texto'];

        return $this->tentar(fn () => $dados->guardar($biz, $id, $texto), 201);
    }

    public function marcarDados(Request $request, int $id, DadoVariavel $dados): JsonResponse
    {
        $biz = $this->entrar('dado_variavel', self::MUDAR);
        $d = $request->validate(['linhas' => ['required', 'array', 'min:1', 'max:5000'], 'linhas.*' => ['integer', 'min:1'], 'situacao' => ['required', Rule::in(['falhou', 'reimpresso'])]]);

        return $this->tentar(fn () => $dados->marcar($biz, $id, array_values(array_map('intval', $d['linhas'])), $d['situacao']));
    }

    public function faturar(int $id, OsViraVenda $venda): JsonResponse
    {
        $biz = $this->entrar('faturar_partes', ['comvis.orcamento.create']);

        return $this->tentar(function () use ($biz, $id, $venda) {
            [$venda_id, $valor, $nova] = $venda->faturarEntrega($biz, $id, (int) auth()->id());

            return ['venda_id' => $venda_id, 'valor' => $valor, 'nova' => $nova];
        }, 201);
    }

    /** A OS entregue cuja venda não nasceu: tenta de novo e diz o motivo (US-COMVIS-084). A mesma OS nunca vira duas vendas. */
    public function vender(int $os, OsViraVenda $venda): JsonResponse
    {
        $biz = $this->entrar('faturar_os', ['comvis.orcamento.create']);

        return $this->tentar(function () use ($biz, $os, $venda) {
            $ordem = Os::query()->where('comvis_os.business_id', $biz)->whereKey($os)->firstOrFail();
            if ($ordem->transaction_id === null && ! $venda->faltouNascer($biz, $ordem)) {
                throw new \DomainException("A OS {$ordem->numero} não foi entregue com esta função ligada: lance a venda à mão.");
            }

            return ['venda_id' => $venda->faturar($biz, $os, (int) auth()->id())[0]];
        }, 201);
    }

    public function unidade(Request $request, int $os): JsonResponse
    {
        $biz = $this->entrar('outra_unidade', self::MUDAR);
        $unidade = $request->validate(['unidade' => ['present', 'nullable', 'integer', Rule::exists('business_locations', 'id')->where('business_id', $biz)->where('is_active', 1)]], ['unidade.exists' => 'Escolha uma unidade da empresa.'])['unidade'];

        return $this->tentar(function () use ($biz, $os, $unidade) {
            $ordem = \Modules\ComunicacaoVisual\Entities\Os::query()->where('comvis_os.business_id', $biz)->whereKey($os)->firstOrFail();
            if (! in_array($ordem->status_etapa, ['arte', 'producao'], true)) {
                throw new \DomainException('A impressão desta OS já terminou.');
            }
            $ordem->forceFill(['producao_location_id' => $unidade])->save();

            return ['unidade' => $unidade];
        });
    }

    public function empenho(Request $request, int $id, \Modules\ComunicacaoVisual\Services\EmpenhoDoGoverno $empenhos): JsonResponse
    {
        $biz = $this->entrar('empenho', ['comvis.orcamento.create']);
        $empenho = $request->validate(['empenho_id' => ['present', 'nullable', 'integer', 'min:1']])['empenho_id'];

        return $this->tentar(function () use ($biz, $id, $empenho, $empenhos) {
            $empenhos->ligar($biz, $id, $empenho === null ? null : (int) $empenho);

            return ['empenho_id' => $empenho];
        });
    }

    public function andamento(int $os, AndamentoDaOs $andamento): JsonResponse
    {
        $biz = $this->entrar('andamento_link', self::MUDAR);

        return $this->tentar(fn () => ['url' => url('/andamento-cv/'.$andamento->link($biz, $os))]);
    }
}
