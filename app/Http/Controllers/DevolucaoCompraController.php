<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Devolucao\Exceptions\DevolucaoCompraRecusada;
use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Domain\Devolucao\Services\DesviosDaDevolucao;
use App\Domain\Devolucao\Services\ExpedicaoDaDevolucaoCompra;
use App\Domain\Devolucao\Services\FinanceiroDaDevolucaoCompra;
use App\Domain\Devolucao\Services\NfeDaDevolucaoCompra;
use App\Domain\Devolucao\Services\NotaDoFornecedor;
use App\Domain\Devolucao\Services\OcorrenciaDevolucaoCompra;
use App\PurchaseLine;
use App\Scopes\ScopeByBusiness;
use App\Services\Acesso\ContasDaPessoa;
use App\Services\FeatureFlagService;
use App\Transaction;
use App\Utils\Util;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Compras › Devoluções: criar a devolução ao fornecedor no React (onda 5 do roteiro Devolução V3.2).
 *
 *   GET    /purchase-return/nova                    → PurchaseReturn/Registrar (achar a nota)
 *   GET    /purchase-return/compra/{compra}         → PurchaseReturn/Registrar (itens até o saldo)
 *   POST   /purchase-return/compra/{compra}/rascunho|concluir|previa
 *   POST   /purchase-return/compra/{compra}/nota    → liga a NF-e do fornecedor à compra
 *   GET    /purchase-return/notas?q=                → busca por chave/número (sem q: entradas recentes)
 *   POST   /purchase-return/notas/xml               → lê o XML (guarda só com a entrada por XML ligada)
 *   POST   /purchase-return/ocorrencia/{id}/cancelar · DELETE /purchase-return/ocorrencia/{id}
 *
 * Onda 6 · NF-e de devolução de compra (flag NFEBRASIL_DEVOLUCAO_COMPRA + permissão fiscal.nfe.acoes):
 *
 *   POST   /purchase-return/compra/{compra}/xml          → guarda o XML da NF-e do fornecedor
 *   POST   /purchase-return/ocorrencia/{id}/fiscal       → regime e parâmetros da NF-e (sem nota valendo)
 *   GET    /purchase-return/ocorrencia/{id}/nfe/previa   → itens, totais, texto e XML (só leitura)
 *   POST   /purchase-return/ocorrencia/{id}/nfe          → emite
 *   POST   /purchase-return/ocorrencia/{id}/nfe/cancelar → cancela na SEFAZ (justificativa 15-255)
 *
 * Concluir aceita `fiscal` (os parâmetros) e `emitir_nfe` (emite logo depois; falha na emissão não
 * desfaz a devolução). Com a NF-e de devolução valendo, a ocorrência não cancela: a nota antes.
 *
 * Onda 7 · expedição e conta a pagar (chave `compras.devolucao_expedicao`, desligada por padrão):
 * concluir aceita `locais` (purchase_line_id → local de onde o item sai; cada um tem de ser um local
 * permitido ao usuário) e `financeiro` (abater | receber | credito, com forma e vencimento da conta a
 * receber). Com a nota, o estoque sai quando a NF-e é autorizada e volta quando ela é cancelada.
 *
 * Atrás da mesma flag da lista React (`useV2ComprasDevolucoes`, PurchaseReturnController::FLAG_V2):
 * desligada, a tela antiga segue servindo e estas rotas levam para ela. Ligar a flag para todas as
 * empresas é a decisão 8 do roteiro (Wagner).
 *
 * Permissões, as mesmas da tela antiga: criar = `purchase.update` (add/store), cancelar =
 * `purchase.delete` (destroy). Tier 0: compra e ocorrência da empresa da sessão (404) e num local
 * permitido ao usuário (403).
 */
class DevolucaoCompraController extends Controller
{
    public function __construct(
        private readonly OcorrenciaDevolucaoCompra $ocorrencias,
        private readonly NotaDoFornecedor $notas,
        private readonly NfeDaDevolucaoCompra $nfe,
    ) {
    }

    public function nova(Request $request): InertiaResponse|RedirectResponse
    {
        $this->exigir('purchase.update');
        if (! $this->telaLigada($request)) {
            return redirect('/purchase-return');
        }

        return Inertia::render('PurchaseReturn/Registrar', [
            'compra' => null,
            'nota' => null,
            'recentes' => Inertia::defer(fn () => $this->notas->recentes($this->empresa($request))),
            'rascunho' => null,
            'xml_guardado' => (bool) config('nfebrasil.entrada_xml_enabled'),
            'fiscal' => null,
            'desvios' => $this->desvios($request),
        ]);
    }

    public function registrar(Request $request, int $compra): InertiaResponse|RedirectResponse
    {
        $this->exigir('purchase.update');
        if (! $this->telaLigada($request)) {
            return redirect('/purchase-return/add/'.$compra);
        }
        $businessId = $this->empresa($request);
        $origem = $this->compraDoUsuario($businessId, $compra);

        $rascunho = null;
        $rascunhoId = (int) $request->query('rascunho', 0);
        if ($rascunhoId > 0) {
            $rascunho = $this->rascunho($businessId, $rascunhoId, (int) $origem->id);
        }

        return Inertia::render('PurchaseReturn/Registrar', [
            'compra' => $this->dadosDaCompra($businessId, $origem),
            'nota' => $this->notas->daCompra($businessId, (int) $origem->id),
            'recentes' => null,
            'rascunho' => $rascunho,
            'xml_guardado' => (bool) config('nfebrasil.entrada_xml_enabled'),
            // Onda 6: com a NF-e de devolução de compra ligada, o painel "Regime e parâmetros".
            'expedicao' => $this->expedicaoDaTela($businessId, $origem),
            'fiscal' => $this->nfe->ligadaParaUsuario($businessId)
                ? Inertia::defer(fn () => $this->nfe->situacaoDaCompra($businessId, (int) $origem->id))
                : null,
            'desvios' => $this->desvios($request),
        ]);
    }

    public function salvarRascunho(Request $request, int $compra): JsonResponse
    {
        return $this->gravar($request, $compra, false);
    }

    public function concluir(Request $request, int $compra): JsonResponse
    {
        return $this->gravar($request, $compra, true);
    }

    public function previa(Request $request, int $compra): JsonResponse
    {
        $this->exigir('purchase.update');
        $this->exigirTela($request);
        $businessId = $this->empresa($request);
        $origem = $this->compraDoUsuario($businessId, $compra);
        $v = $this->validarItens($request);

        try {
            $totais = $this->ocorrencias->simular($businessId, (int) $origem->id, $v['itens'], $this->locaisDoPedido($businessId, $v), (bool) ($v['frete_volta'] ?? true));
        } catch (DevolucaoCompraRecusada $e) {
            return response()->json(['mensagem' => $e->getMessage()], 422);
        }
        $util = app(Util::class);
        $acrescimos = round(max($totais['total'] - ($totais['total_antes_imposto'] - $totais['desconto_valor'] + $totais['imposto']), 0.0), 4);

        return response()->json(['totais' => $totais + [
            'acrescimos_valor' => $acrescimos,
            'acrescimos_texto' => $util->num_f($acrescimos, true),
            'antes_imposto_texto' => $util->num_f($totais['total_antes_imposto'], true),
            'desconto_texto' => $util->num_f($totais['desconto_valor'], true),
            'imposto_texto' => $util->num_f($totais['imposto'], true),
            'total_texto' => $util->num_f($totais['total'], true),
        ]]);
    }

    public function vincularNota(Request $request, int $compra): JsonResponse
    {
        $this->exigir('purchase.update');
        $this->exigirTela($request);
        $businessId = $this->empresa($request);
        $origem = $this->compraDoUsuario($businessId, $compra);
        $v = $request->validate(['chave' => ['required', 'string', 'max:60']]);

        try {
            $nota = $this->notas->vincular($businessId, (int) $origem->id, (string) $v['chave']);
        } catch (DevolucaoCompraRecusada $e) {
            return response()->json(['mensagem' => $e->getMessage()], 422);
        }

        return response()->json(['nota' => $nota]);
    }

    public function buscarNotas(Request $request): JsonResponse
    {
        $this->exigir('purchase.update');
        $this->exigirTela($request);
        $businessId = $this->empresa($request);
        $q = trim((string) $request->query('q', ''));
        if ($q === '') {
            return response()->json(['notas' => $this->notas->recentes($businessId), 'compras' => []]);
        }

        try {
            return response()->json($this->notas->buscar($businessId, mb_substr($q, 0, 60)));
        } catch (DevolucaoCompraRecusada $e) {
            return response()->json(['mensagem' => $e->getMessage()], 422);
        }
    }

    public function lerXml(Request $request): JsonResponse
    {
        $this->exigir('purchase.update');
        $this->exigirTela($request);
        $businessId = $this->empresa($request);
        $request->validate(['xml' => ['required', 'file', 'max:2048']]);

        $arquivo = $request->file('xml');
        $conteudo = $arquivo instanceof \Illuminate\Http\UploadedFile ? (string) file_get_contents($arquivo->getRealPath()) : '';
        if ($conteudo === '') {
            return response()->json(['mensagem' => 'O arquivo está vazio.'], 422);
        }

        try {
            return response()->json($this->notas->lerXml($businessId, $conteudo));
        } catch (DevolucaoCompraRecusada $e) {
            return response()->json(['mensagem' => $e->getMessage()], 422);
        }
    }

    public function cancelar(Request $request, int $ocorrencia): JsonResponse
    {
        $this->exigir('purchase.delete');
        $businessId = $this->empresa($request);
        $atual = $this->ocorrenciaDoUsuario($businessId, $ocorrencia);
        $v = $request->validate(['motivo' => ['required', 'string', 'max:255']]);

        try {
            $this->nfe->exigirSemNotaValendo($businessId, $ocorrencia, (string) $atual->numero);
            $o = $this->ocorrencias->cancelar($businessId, $ocorrencia, (string) $v['motivo']);
        } catch (DevolucaoCompraRecusada $e) {
            return response()->json(['mensagem' => $e->getMessage()], 422);
        }

        return response()->json(['ocorrencia' => $this->resumo($o)]);
    }

    public function excluir(Request $request, int $ocorrencia): JsonResponse
    {
        $this->exigir('purchase.update');
        $businessId = $this->empresa($request);
        $this->ocorrenciaDoUsuario($businessId, $ocorrencia);

        try {
            $this->ocorrencias->excluirRascunho($businessId, $ocorrencia);
        } catch (DevolucaoCompraRecusada $e) {
            return response()->json(['mensagem' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true]);
    }

    // ── Onda 6 · NF-e de devolução de compra ───────────────────────────────────────────────────

    /**
     * Guarda o XML da NF-e do fornecedor (decisão do Luiz: compra com NF-e importa o XML). Compra
     * ainda sem a nota ligada: liga pela chave do XML antes (as mesmas conferências de "ligar nota").
     */
    public function guardarXml(Request $request, int $compra): JsonResponse
    {
        $this->exigir('purchase.update');
        $this->exigirTela($request);
        $businessId = $this->empresa($request);
        $this->nfe->exigir($businessId);
        $origem = $this->compraDoUsuario($businessId, $compra);
        $request->validate(['xml' => ['required', 'file', 'max:2048']]);

        $arquivo = $request->file('xml');
        $conteudo = $arquivo instanceof \Illuminate\Http\UploadedFile ? (string) file_get_contents($arquivo->getRealPath()) : '';
        if ($conteudo === '') {
            return response()->json(['mensagem' => 'O arquivo está vazio.'], 422);
        }
        $servico = app(\Modules\NfeBrasil\Services\DevolucaoCompraService::class);

        try {
            if ($servico->chaveDaCompra($businessId, (int) $origem->id) === null) {
                if (! preg_match('/Id\s*=\s*"NFe(\d{44})"/', $conteudo, $m)) {
                    return response()->json(['mensagem' => 'O XML não traz a chave de acesso da NF-e.'], 422);
                }
                $this->notas->vincular($businessId, (int) $origem->id, $m[1]);
            }
            $guardado = $servico->guardarXml($businessId, (int) $origem->id, $conteudo);
        } catch (DevolucaoCompraRecusada|\RuntimeException $e) {
            return response()->json(['mensagem' => $e->getMessage()], 422);
        }

        return response()->json([
            'mensagem' => "XML da NF-e nº {$guardado['numero']} guardado.",
            'nota' => $this->notas->daCompra($businessId, (int) $origem->id),
            'fiscal' => $this->nfe->situacaoDaCompra($businessId, (int) $origem->id),
        ]);
    }

    /** Troca o regime e os parâmetros da NF-e de uma ocorrência concluída que ainda não tem a nota. */
    public function parametrosNfe(Request $request, int $ocorrencia): JsonResponse
    {
        $this->exigir('purchase.update');
        $businessId = $this->empresa($request);
        $this->nfe->exigir($businessId);
        $atual = $this->ocorrenciaDoUsuario($businessId, $ocorrencia);
        $v = $request->validate(['fiscal' => ['required', 'array']] + $this->regrasFiscais());

        try {
            $this->nfe->exigirSemNotaValendo($businessId, $ocorrencia, (string) $atual->numero);
            $o = $this->ocorrencias->guardarParametros($businessId, $ocorrencia, (array) $v['fiscal']);
        } catch (DevolucaoCompraRecusada $e) {
            return response()->json(['mensagem' => $e->getMessage()], 422);
        }

        return response()->json([
            'mensagem' => 'Parâmetros da NF-e guardados.',
            'parametros' => array_diff_key(\Modules\NfeBrasil\Services\DevolucaoCompraService::parametros((array) $o->fiscal_parametros), ['salvo' => 1]),
        ]);
    }

    /** Prévia da NF-e de devolução da ocorrência (itens, totais, texto complementar e XML). Só leitura. */
    public function previaNfe(Request $request, int $ocorrencia): JsonResponse
    {
        $this->exigir('purchase.update');
        $businessId = $this->empresa($request);
        $this->nfe->exigir($businessId);
        $this->ocorrenciaDoUsuario($businessId, $ocorrencia);

        try {
            $previa = app(\Modules\NfeBrasil\Services\DevolucaoCompraService::class)->previaDaOcorrencia($businessId, $ocorrencia);
        } catch (\RuntimeException $e) {
            return response()->json(['mensagem' => $e->getMessage()], 422);
        }

        $diferenca = $this->nfe->diferencaDoAcerto($businessId, $ocorrencia, (float) $previa['totais']['nota']);
        if ($diferenca !== null) {
            $previa['avisos'][] = $diferenca;
        }

        return response()->json($this->comTextos($previa));
    }

    /** Emite a NF-e de devolução da ocorrência pela gaveta. */
    public function emitirNfe(Request $request, int $ocorrencia): JsonResponse
    {
        $this->exigir('purchase.update');
        $businessId = $this->empresa($request);
        $this->nfe->exigir($businessId);
        $this->ocorrenciaDoUsuario($businessId, $ocorrencia);

        $resultado = $this->nfe->emitir($businessId, $ocorrencia);

        return response()->json(['mensagem' => $resultado['mensagem'], 'nfe' => $resultado], $resultado['ok'] ? 200 : 422);
    }

    /** Onda 7 · registra à mão a saída de uma devolução a expedir (nota emitida fora daqui, ou sem nota). */
    public function registrarSaida(Request $request, int $ocorrencia): JsonResponse
    {
        $this->exigir('purchase.update');
        $businessId = $this->empresa($request);
        if (! ExpedicaoDaDevolucaoCompra::ligadaPara($businessId)) {
            abort(404);
        }
        $this->ocorrenciaDoUsuario($businessId, $ocorrencia);
        $v = $request->validate([
            'tipo' => ['required', 'string', 'in:nota_externa,sem_nota'],
            'chave' => ['nullable', 'string', 'max:60'],
            'motivo' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $o = $this->nfe->registrarSaida($businessId, $ocorrencia, $v, (int) auth()->id());
        } catch (DevolucaoCompraRecusada $e) {
            return response()->json(['mensagem' => $e->getMessage()], 422);
        }

        return response()->json(['mensagem' => "Saída da {$o->numero} registrada: a mercadoria saiu do estoque.", 'ocorrencia' => $this->resumo($o)]);
    }

    /** Cancela na SEFAZ a NF-e de devolução autorizada (a ocorrência segue valendo e pode emitir outra). */
    public function cancelarNfe(Request $request, int $ocorrencia): JsonResponse
    {
        $this->exigir('purchase.update');
        $businessId = $this->empresa($request);
        $this->nfe->exigir($businessId);
        $atual = $this->ocorrenciaDoUsuario($businessId, $ocorrencia);
        $v = $request->validate(['justificativa' => ['required', 'string', 'min:15', 'max:255']]);
        // Onda 7: cancelar a nota desfaz o acerto. Se ele já andou no Financeiro, recusa antes da SEFAZ.
        $bloqueio = $atual->expedicao === DevolucaoOcorrencia::EXPEDICAO_NOTA
            ? app(FinanceiroDaDevolucaoCompra::class)->bloqueioParaDesfazer($businessId, $atual)
            : null;
        if ($bloqueio !== null) {
            return response()->json(['mensagem' => 'A NF-e não foi cancelada. '.$bloqueio], 422);
        }

        try {
            $evento = app(\Modules\NfeBrasil\Services\DevolucaoCompraService::class)->cancelarNfe($businessId, $ocorrencia, (string) $v['justificativa']);
        } catch (\RuntimeException $e) {
            return response()->json(['mensagem' => $e->getMessage()], 422);
        }
        $ok = $evento->isAutorizado();
        // Onda 7: a nota cancelada não vale mais — a mercadoria que tinha saído volta ao estoque.
        $volta = $ok ? app(ExpedicaoDaDevolucaoCompra::class)->sincronizar($businessId, $ocorrencia) : null;

        return response()->json([
            'mensagem' => $ok
                ? 'NF-e de devolução cancelada.'.match ($volta) {
                    'voltou' => ' A mercadoria voltou ao estoque e a devolução está a expedir de novo.',
                    'sem_saldo' => ' O estoque NÃO voltou: confira o saldo do local da compra e abra a devolução de novo.',
                    default => '',
                }
                : 'A SEFAZ não confirmou o cancelamento ('.((string) ($evento->cstat_evento ?? $evento->status)).').',
            'ok' => $ok,
        ], $ok ? 200 : 422);
    }

    /**
     * A tela de compra não formata valor (charter): os totais e os itens da prévia vão também em texto.
     *
     * @param  array<string,mixed>  $previa
     * @return array<string,mixed>
     */
    private function comTextos(array $previa): array
    {
        $util = app(Util::class);
        $previa['totais_texto'] = array_map(fn ($v) => $util->num_f((float) $v, true), $previa['totais']);
        $previa['itens'] = array_map(function (array $i) use ($util) {
            foreach (['valor', 'icms', 'st', 'st_retido_outras', 'ipi', 'ipi_devol', 'pis', 'cofins', 'difal_entrada'] as $chave) {
                $i[$chave.'_texto'] = $util->num_f((float) ($i[$chave] ?? 0), true);
            }
            if (isset($i['quantidade']) && is_numeric($i['quantidade'])) {
                $i['quantidade_texto'] = $util->num_f((float) $i['quantidade'], false, null, true);
            }

            return $i;
        }, $previa['itens']);

        return $previa;
    }

    /** @return array<string, list<string>> */
    private function regrasFiscais(): array
    {
        return [
            'fiscal.finalidade' => ['nullable', 'string', 'max:30'],
            'fiscal.motivo' => ['nullable', 'string', 'max:120'],
            'fiscal.st_modo' => ['nullable', 'string', 'max:10'],
            'fiscal.contribuinte_ipi' => ['nullable', 'boolean'],
            'fiscal.estorno_pis_cofins' => ['nullable', 'boolean'],
            'fiscal.acessorios' => ['nullable', 'boolean'],
            'fiscal.itens_nota' => ['nullable', 'array', 'max:500'],
            'fiscal.itens_nota.*' => ['integer', 'min:1', 'max:990'],
        ];
    }

    // ── Peças ──────────────────────────────────────────────────────────────────────────────────

    private function gravar(Request $request, int $compra, bool $concluir): JsonResponse
    {
        $this->exigir('purchase.update');
        $this->exigirTela($request);
        $businessId = $this->empresa($request);
        $origem = $this->compraDoUsuario($businessId, $compra);
        $v = $this->validarItens($request);
        $rascunhoId = isset($v['rascunho_id']) ? (int) $v['rascunho_id'] : null;
        $opcoes = ['created_by' => (int) auth()->id()];
        if ($request->exists('motivo_geral')) {
            $opcoes['motivo_geral'] = $v['motivo_geral'] ?? null;
        }
        $nfeLigada = $this->nfe->ligadaParaUsuario($businessId);
        // Parâmetros fiscais só com a NF-e de devolução de compra ligada para o usuário (senão ignorados).
        $fiscal = $nfeLigada ? ($v['fiscal'] ?? null) : null;
        if ($fiscal !== null) {
            $opcoes['fiscal_parametros'] = $fiscal;
        }
        // Onda 7: locais de saída (só os permitidos ao usuário) e o acerto no Financeiro.
        if (ExpedicaoDaDevolucaoCompra::ligadaPara($businessId)) {
            $opcoes['locais'] = $this->locaisDoPedido($businessId, $v);
            if (isset($v['frete_volta'])) {
                $opcoes['frete_volta'] = (bool) $v['frete_volta'];
            }
            if ($concluir && isset($v['financeiro'])) {
                $opcoes['financeiro'] = $v['financeiro'];
            }
        }

        try {
            $o = $concluir
                ? $this->ocorrencias->concluir($businessId, (int) $origem->id, $v['itens'], $opcoes, $rascunhoId)
                : $this->ocorrencias->salvarRascunho($businessId, (int) $origem->id, $v['itens'], $opcoes, $rascunhoId);
        } catch (DevolucaoCompraRecusada $e) {
            return response()->json(['mensagem' => $e->getMessage()], 422);
        }

        // Onda 6: "Emitir NF-e ao concluir". A devolução já está salva; a emissão que falhar mostra o
        // motivo e fica disponível na gaveta.
        $nfe = null;
        if ($concluir && $nfeLigada && (bool) ($v['emitir_nfe'] ?? false)) {
            $nfe = $this->nfe->emitir($businessId, (int) $o->id);
        }

        return response()->json(['ocorrencia' => $this->resumo($o), 'nfe' => $nfe]);
    }

    /** @return array{itens: list<array{purchase_line_id:int, quantidade:mixed}>, motivo_geral?: string|null, rascunho_id?: int|null, fiscal?: array<string, mixed>|null, emitir_nfe?: bool|null, frete_volta?: bool|null, locais?: array<int|string, mixed>|null, financeiro?: array{opcao?: string|null, forma?: string|null, vencimento?: string|null}|null} */
    private function validarItens(Request $request): array
    {
        $v = $request->validate([
            'itens' => ['required', 'array', 'min:1', 'max:500'],
            'itens.*.purchase_line_id' => ['required', 'integer'],
            'itens.*.quantidade' => ['nullable'],
            'motivo_geral' => ['nullable', 'string', 'max:191'],
            'rascunho_id' => ['nullable', 'integer'],
            'fiscal' => ['nullable', 'array'],
            'emitir_nfe' => ['nullable', 'boolean'],
            // Onda 7
            'locais' => ['nullable', 'array', 'max:500'],
            'locais.*' => ['nullable', 'integer'],
            'frete_volta' => ['nullable', 'boolean'],
            'financeiro' => ['nullable', 'array'],
            'financeiro.opcao' => ['nullable', 'string', 'in:abater,receber,credito'],
            'financeiro.forma' => ['nullable', 'string', 'max:20'],
            'financeiro.vencimento' => ['nullable', 'date_format:Y-m-d'],
        ] + $this->regrasFiscais());
        $v['itens'] = array_values(array_map(fn ($i) => [
            'purchase_line_id' => (int) $i['purchase_line_id'],
            'quantidade' => $i['quantidade'] ?? null,
        ], $v['itens']));

        return $v;
    }

    /**
     * Onda 7 · locais de saída pedidos, só os permitidos ao usuário. Chave desligada: nenhum.
     *
     * @param  array<string, mixed>  $v
     * @return array<int|string, mixed>
     */
    private function locaisDoPedido(int $businessId, array $v): array
    {
        if (! ExpedicaoDaDevolucaoCompra::ligadaPara($businessId)) {
            return [];
        }
        $locais = (array) ($v['locais'] ?? []);
        foreach ($locais as $local) {
            if ((int) $local > 0) {
                $this->exigirLocal($businessId, (int) $local);
            }
        }

        return $locais;
    }

    /** @return array{id:int, numero:string, estado:string, total:float} */
    private function resumo(DevolucaoOcorrencia $o): array
    {
        return [
            'id' => (int) $o->id,
            'numero' => (string) $o->numero,
            'estado' => (string) $o->estado,
            'total' => round((float) $o->total, 2),
        ];
    }

    /** @return array<string, mixed> */
    private function dadosDaCompra(int $businessId, Transaction $compra): array
    {
        $saldos = $this->ocorrencias->saldoPorLinha($businessId, (int) $compra->id);
        $porLinha = $this->ocorrencias->ocorrenciasPorLinha($businessId, (int) $compra->id);
        $util = app(Util::class);
        $contato = DB::table('contacts')->where('business_id', $businessId)->where('id', $compra->contact_id)->first(['name', 'supplier_business_name', 'tax_number']);
        $local = DB::table('business_locations')->where('business_id', $businessId)->where('id', $compra->location_id)->value('name');
        $imposto = $compra->tax_id === null ? null : DB::table('tax_rates')->where('business_id', $businessId)->where('id', $compra->tax_id)->first(['name', 'amount']);

        $linhas = [];
        $purchaseLines = PurchaseLine::query()
            ->join('transactions as t', 't.id', '=', 'purchase_lines.transaction_id')
            ->where('t.business_id', $businessId)
            ->where('purchase_lines.transaction_id', $compra->id)
            ->select('purchase_lines.*')
            ->orderBy('purchase_lines.id')
            ->get();
        foreach ($purchaseLines as $linha) {
            $produto = DB::table('products as p')
                ->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
                ->leftJoin('variations as va', function ($j) use ($linha) {
                    $j->where('va.id', '=', (int) $linha->variation_id);
                })
                ->where('p.business_id', $businessId)
                ->where('p.id', $linha->product_id)
                ->first(['p.name', 'p.type', 'u.short_name', 'u.allow_decimal', 'va.name as variacao', 'va.sub_sku']);

            $multiplicador = 1.0;
            $unidade = (string) ($produto->short_name ?? '');
            $permiteDecimal = (int) ($produto->allow_decimal ?? 1) !== 0;
            if ($linha->sub_unit_id !== null) {
                $sub = DB::table('units')->where('id', $linha->sub_unit_id)->first(['short_name', 'allow_decimal', 'base_unit_multiplier']);
                $multiplicador = (float) ($sub->base_unit_multiplier ?? 1) ?: 1.0;
                $unidade = (string) ($sub->short_name ?? $unidade);
                $permiteDecimal = (int) ($sub->allow_decimal ?? 1) !== 0;
            }
            $s = $saldos[(int) $linha->id] ?? ['comprado' => 0.0, 'vendido' => 0.0, 'ajustado' => 0.0, 'usado' => 0.0, 'devolvido' => 0.0, 'saldo' => 0.0, 'saldo_outro_local' => 0.0];
            $preco = (float) $linha->purchase_price_inc_tax * $multiplicador;

            $linhas[] = [
                'purchase_line_id' => (int) $linha->id,
                'produto' => (string) ($produto->name ?? '').(($produto->type ?? '') === 'variable' && ! empty($produto->variacao) ? ' — '.$produto->variacao : ''),
                'sku' => $produto->sub_sku ?? null,
                'unidade' => $unidade,
                'permite_decimal' => $permiteDecimal,
                // Na unidade da LINHA (a sub-unidade, quando a compra usou uma), como a pessoa digita.
                'comprado' => round($s['comprado'] / $multiplicador, 4),
                'vendido_ajustado' => round(($s['vendido'] + $s['ajustado'] + $s['usado']) / $multiplicador, 4),
                'devolvido' => round($s['devolvido'] / $multiplicador, 4),
                'saldo' => round($s['saldo'] / $multiplicador, 4),
                'saldo_outro_local' => round($s['saldo_outro_local'] / $multiplicador, 4),
                'preco' => round($preco, 4),
                'preco_texto' => $util->num_f($preco, true),
                'ja_voltou' => array_map(fn ($x) => ['numero' => $x['numero'], 'quantidade' => round($x['quantidade'] / $multiplicador, 4)], $porLinha[(int) $linha->id] ?? []),
            ];
        }

        return [
            'id' => (int) $compra->id,
            'ref_no' => (string) $compra->ref_no,
            'data' => $compra->transaction_date ? \Carbon::parse((string) $compra->transaction_date)->format('d/m/Y') : null,
            'status' => (string) $compra->status,
            'recebida' => $compra->status === 'received',
            'fornecedor' => trim((string) (($contato->supplier_business_name ?? '') ?: ($contato->name ?? ''))) ?: null,
            'cnpj' => $contato->tax_number ?? null,
            'local' => $local,
            'imposto' => $imposto === null ? null : ['nome' => (string) $imposto->name, 'aliquota' => (float) $imposto->amount],
            'linhas' => $linhas,
            'tem_saldo' => collect($linhas)->contains(fn ($l) => $l['saldo_outro_local'] > 0.00001),
        ];
    }

    /** @return array<string, mixed> */
    private function rascunho(int $businessId, int $id, int $compraId): array
    {
        $o = DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->where('area', DevolucaoOcorrencia::AREA_COMPRA)
            ->where('origem_transaction_id', $compraId)
            ->where('estado', DevolucaoOcorrencia::ESTADO_RASCUNHO)
            ->findOrFail($id);
        $itens = DB::table('devolucao_ocorrencia_itens as i')
            ->leftJoin('units as u', 'u.id', '=', 'i.sub_unit_id')
            ->where('i.business_id', $businessId)
            ->where('i.ocorrencia_id', $o->id)
            ->orderBy('i.id')
            ->get(['i.purchase_line_id', 'i.quantidade', 'i.destino_location_id', 'u.base_unit_multiplier'])
            ->map(fn ($i) => [
                'purchase_line_id' => (int) $i->purchase_line_id,
                'quantidade' => round((float) $i->quantidade / ((float) ($i->base_unit_multiplier ?? 1) ?: 1.0), 4),
                'local_id' => $i->destino_location_id === null ? null : (int) $i->destino_location_id,
            ])->all();

        return [
            'id' => (int) $o->id,
            'numero' => (string) $o->numero,
            'motivo_geral' => $o->motivo_geral,
            'itens' => $itens,
            'frete_volta' => $o->frete_volta,
            'fiscal' => is_array($o->fiscal_parametros) && $o->fiscal_parametros !== [] ? $o->fiscal_parametros : null,
        ];
    }

    /**
     * Onda 7 · o que a tela de registro precisa para a expedição e o acerto. Null com a chave
     * desligada (a tela segue como na onda 6).
     *
     * @return array<string, mixed>|null
     */
    private function expedicaoDaTela(int $businessId, Transaction $compra): ?array
    {
        if (! ExpedicaoDaDevolucaoCompra::ligadaPara($businessId)) {
            return null;
        }
        $permitidos = auth()->user()->permitted_locations($businessId);
        $locais = DB::table('business_locations')
            ->where('business_id', $businessId)
            ->when($permitidos !== 'all', fn ($q) => $q->whereIn('id', array_map('intval', (array) $permitidos)))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($l) => ['id' => (int) $l->id, 'nome' => (string) $l->name])
            ->all();
        $modo = app(ExpedicaoDaDevolucaoCompra::class)->modo($businessId, $compra);
        // A tela de compra não formata valor (charter): os números vão também em texto.
        $util = app(Util::class);
        $financeiro = app(FinanceiroDaDevolucaoCompra::class)->situacao($businessId, $compra);
        $dela = ContasDaPessoa::soAsDela($businessId, $financeiro['parcelas']); // US-FIN-102
        if (count($dela) < count($financeiro['parcelas'])) {
            $financeiro = ['parcelas' => $dela, 'em_aberto' => round(array_sum(array_column($dela, 'aberto')), 2)] + $financeiro;
        }
        $financeiro['em_aberto_texto'] = $util->num_f($financeiro['em_aberto'], true);
        $financeiro['saldo_fornecedor_texto'] = $util->num_f($financeiro['saldo_fornecedor'], true);
        $financeiro['parcelas'] = array_map(fn (array $p) => $p + [
            'aberto_texto' => $util->num_f($p['aberto'], true),
            'vencimento_texto' => \Carbon::parse($p['vencimento'])->format('d/m/Y'),
        ], $financeiro['parcelas']);

        return [
            'modo' => $modo,
            'texto' => $modo === DevolucaoOcorrencia::EXPEDICAO_NOTA
                ? 'Compra com NF-e: concluir separa a mercadoria; o estoque sai e o acerto entra no Financeiro quando a NF-e de devolução for autorizada.'
                : 'Compra sem nota: ao concluir, o estoque sai do local escolhido em cada item e o acerto entra no Financeiro.',
            'local_padrao' => (int) $compra->location_id,
            'locais' => $locais,
            // Frete lançado na compra: a tela pergunta se ele volta. Null = compra sem frete, nada a perguntar.
            'frete_texto' => (float) $compra->shipping_charges > 0 ? $util->num_f((float) $compra->shipping_charges, true) : null,
            'financeiro' => $financeiro,
        ];
    }

    private function compraDoUsuario(int $businessId, int $compraId): Transaction
    {
        $compra = Transaction::where('business_id', $businessId)->where('type', 'purchase')->findOrFail($compraId);
        $this->exigirLocal($businessId, (int) $compra->location_id);
        // Consignado do fornecedor volta pela tela dele: aqui viraria crédito do que não foi pago.
        $trava = \App\Services\Loja\ConsignadoDoFornecedor::trava($compra);
        abort_if($trava !== null, 422, (string) $trava);

        return $compra;
    }

    private function ocorrenciaDoUsuario(int $businessId, int $id): DevolucaoOcorrencia
    {
        $o = DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->where('area', DevolucaoOcorrencia::AREA_COMPRA)
            ->findOrFail($id);
        $local = Transaction::where('business_id', $businessId)->where('type', 'purchase')->whereKey($o->origem_transaction_id)->value('location_id');
        if ($local === null) {
            abort(404);
        }
        $this->exigirLocal($businessId, (int) $local);

        return $o;
    }

    private function exigirLocal(int $businessId, int $localId): void
    {
        // permitted_locations() devolve 'all' ou a lista de ids (o docblock dele diz só "string").
        $permitidos = auth()->user()->permitted_locations($businessId);
        if ($permitidos !== 'all' && ! in_array($localId, array_map('intval', (array) $permitidos), true)) {
            abort(403, 'Unauthorized action.');
        }
    }

    private function exigir(string $permissao): void
    {
        if (! auth()->user()->can($permissao)) {
            abort(403, 'Unauthorized action.');
        }
    }

    private function exigirTela(Request $request): void
    {
        if (! $this->telaLigada($request)) {
            abort(403, 'A tela nova de devolução de compra está desligada para esta empresa.');
        }
    }

    private function telaLigada(Request $request): bool
    {
        return app(FeatureFlagService::class)->isOn(PurchaseReturnController::FLAG_V2, ['business_id' => $this->empresa($request)]);
    }

    private function empresa(Request $request): int
    {
        return (int) $request->session()->get('user.business_id');
    }

    /**
     * Onda 9: painel "Não é devolução?" no modo compra (chave DEVOLUCAO_DESVIOS, desligada = null). Só informa.
     *
     * @return array<string, mixed>|null
     */
    private function desvios(Request $request): ?array
    {
        return app(DesviosDaDevolucao::class)->paraTela($this->empresa($request), DesviosDaDevolucao::MODO_COMPRA, $request->user());
    }
}
