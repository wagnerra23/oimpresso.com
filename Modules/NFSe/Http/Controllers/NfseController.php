<?php

namespace Modules\NFSe\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Transaction;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Modules\Fiscal\Services\FiscalPacote;
use Modules\NFSe\Exceptions\NfseException;
use Modules\NFSe\Http\Requests\CancelarNfseRequest;
use Modules\NFSe\Http\Requests\IndexNfseRequest;
use Modules\NFSe\Http\Requests\StoreNfseRequest;
use Modules\NFSe\Models\NfseEmissao;
use Modules\NFSe\Models\NfseProviderConfig;
use Modules\NFSe\Services\Danfse;
use Modules\NFSe\Services\NfseEmissaoService;
use Modules\NFSe\Services\SaidaDaNfseRecusada;
use Modules\NFSe\Services\SubstituicaoNfse;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Services\Nfse\ListaServicoNacional;
use Modules\NfeBrasil\Exceptions\VendaNaoFechadaException;
use Modules\NfeBrasil\Services\SeparacaoNotasDaVenda;
use Modules\NfeBrasil\Services\Tributacao\NaturezaFiscalService;
use Modules\NfeBrasil\Support\AlcanceDaNota;
use Modules\NfeBrasil\Support\OndeResolver;

/**
 * Rotas operacionais NFSe — US-NFSE-006/008/009.
 */
class NfseController extends Controller
{
    public function __construct(private readonly NfseEmissaoService $service) {}

    // US-NFSE-008: listagem. `notas` vai deferida (paginate + filtro): a tela abre com o
    // esqueleto e a lista chega no 2º pedido. Index.tsx envolve a tabela em <Deferred>.
    public function index(IndexNfseRequest $request)
    {
        // D8.c Security Wave 17 — IndexNfseRequest valida whitelist status + date_format
        // de/ate + maxlen q. RBAC `nfse.view` segue via $this->authorize() (gate).
        $this->authorize('nfse.view');

        $filters = $request->validated();

        // Uma lista de NFS-e só: com o Fiscal liberado, /nfse é a aba NFS-e do Fiscal
        // (/fiscal/nfse, a mesma tabela na forma do protótipo, com a barra de abas).
        // Sem o pacote ou sem `fiscal.nfse.view`, as abas dariam 403 — fica esta lista.
        if ($this->abasDoFiscal()) {
            return redirect()->route('fiscal.nfse.index', $this->filtrosDaAbaFiscal($filters));
        }

        return Inertia::render('Nfse/Index', [
            'notas'   => Inertia::defer(fn () => $this->buildNotasPayload($filters)),
            'filters' => $filters,
        ]);
    }

    /**
     * A empresa tem o pacote Fiscal e o usuário vê a aba NFS-e do Fiscal — a mesma
     * condição de `FiscalLiberado` + `NfseCockpitController::index`.
     */
    private function abasDoFiscal(): bool
    {
        $user = auth()->user();
        if (! $user || (! $user->can('superadmin') && ! $user->can('fiscal.nfse.view'))) {
            return false;
        }

        return app(FiscalPacote::class)->ativo(session('user.business_id'));
    }

    /**
     * Filtros de /nfse (status da coluna, competência de/ate, busca q) traduzidos para os
     * da aba (chip, mês, busca). A aba filtra um mês só: vale o `de` (ou o `ate`).
     */
    private function filtrosDaAbaFiscal(array $filters): array
    {
        $chip = match ($filters['status'] ?? null) {
            'emitida'                  => 'autorizadas',
            'erro'                     => 'rejeitadas',
            'rascunho', 'processando'  => 'processando',
            'cancelada'                => 'canceladas',
            default                    => null,
        };

        return array_filter([
            'status' => $chip,
            'mes'    => $filters['de'] ?? $filters['ate'] ?? null,
            'search' => $filters['q'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    private function buildNotasPayload(array $filters)
    {
        // Só as colunas que a tabela mostra. xml_envio/xml_retorno (a DPS e a resposta da
        // Receita) e o resto da nota ficam fora da prop — charter Non-Goal "NÃO mostra
        // XML/RPS bruto na listagem" (UC-NFSL-05).
        $query = NfseEmissao::query()
            ->select([
                'id', 'numero', 'status', 'tomador_nome', 'valor_servicos', 'valor_iss',
                'competencia', 'pdf_url', 'erro_mensagem', 'created_at',
            ])
            ->latest('competencia')
            ->latest('id');

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        // Competência é mês: o filtro chega como AAAA-MM (o <input type="month"> da tela).
        if (!empty($filters['de'])) {
            $query->where('competencia', '>=', Carbon::createFromFormat('!Y-m', $filters['de'])->startOfMonth()->toDateString());
        }
        if (!empty($filters['ate'])) {
            $query->where('competencia', '<=', Carbon::createFromFormat('!Y-m', $filters['ate'])->endOfMonth()->toDateString());
        }
        if (!empty($filters['q'])) {
            $q = $filters['q'];
            $query->where(function ($sub) use ($q) {
                $sub->where('tomador_nome', 'like', "%{$q}%")
                    ->orWhere('numero', 'like', "%{$q}%");
            });
        }

        return $query->paginate(25)->withQueryString()->through(fn (NfseEmissao $n) => [
            // valor_iss é anulável na coluna; o cast decimal:2 esconde isso do Larastan,
            // por isso a leitura crua.
            'id'             => $n->id,
            'numero'         => $n->numero,
            'status'         => $n->status,
            'tomador_nome'   => $n->tomador_nome,
            'valor_servicos' => (float) $n->valor_servicos,
            'valor_iss'      => $n->getRawOriginal('valor_iss') === null ? null : (float) $n->getRawOriginal('valor_iss'),
            'competencia'    => $n->competencia?->format('m/Y'),
            'pdf_url'        => Danfse::disponivel($n) ? route('nfse.pdf', $n->id) : null,
            'erro_mensagem'  => $n->erro_mensagem,
            'created_at'     => $n->created_at?->format('d/m/Y H:i'),
        ]);
    }

    // US-NFSE-009: formulário de emissão
    public function create(Request $request)
    {
        $this->authorize('nfse.emit');

        $businessId = session('user.business_id');
        $config = NfseProviderConfig::where('business_id', $businessId)->first();
        // Certificado ativo da empresa — o mesmo da NF-e (/fiscal/config?tab=cert).
        $certificado = app(CertificadoService::class)->certificadoAtivo((int) $businessId);

        $venda = null;
        if ($request->filled('transaction_id')) {
            $tx = Transaction::with('contact')
                ->where('business_id', $businessId)
                ->where('type', 'sell')
                ->tap(AlcanceDaNota::venda($request->user()))
                ->find((int) $request->transaction_id);

            if ($tx) {
                $taxRaw   = $tx->contact?->tax_number ?? $tx->contact?->cpf_cnpj ?? '';
                $taxDigits = preg_replace('/\D/', '', $taxRaw);
                $venda = [
                    'transaction_id'  => $tx->id,
                    'invoice_no'      => $tx->invoice_no,
                    'transaction_date'=> $tx->transaction_date ? Carbon::parse($tx->transaction_date)->format('Y-m') : null,
                    'contact_nome'    => $tx->contact?->name ?? $tx->contact?->supplier_business_name ?? '',
                    'contact_cnpj'    => strlen($taxDigits) === 14 ? $taxRaw : null,
                    'contact_cpf'     => strlen($taxDigits) === 11 ? $taxRaw : null,
                    'contact_email'   => $tx->contact?->email,
                    'final_total'     => (float) $tx->final_total,
                ];

                // UC-NFSEM-08: `separada=1` (OS da gráfica) prepara só a parte serviço, com a mesma
                // separação de quem emite pela venda. Recusa vira aviso, sem sugerir valor nenhum.
                // Venda com mercadoria junto, ou com serviço de código próprio, também: o total dela não é uma nota só.
                if ($request->boolean('separada') || $this->temMercadoriaEServico((int) $businessId, (int) $tx->id) || $this->soServicoComCodigo((int) $businessId, (int) $tx->id)) {
                    $servico = $this->parteServico((int) $businessId, (int) $tx->id);
                    $venda['servico'] = $servico instanceof \Illuminate\Http\JsonResponse
                        ? ['recusa' => (string) ($servico->getData(true)['message'] ?? 'Não foi possível separar a parte de serviço.')]
                        // Um formulário é uma nota: com mais de um código de serviço, vem o primeiro que falta e quantos ficam.
                        : $servico[0] + ['restam' => count($servico) - 1, 'aliquota_iss' => $config?->aliquotaDoServico((string) $servico[0]['lc116'])];
                }
            } elseif (Transaction::where('business_id', $businessId)->whereKey((int) $request->transaction_id)->exists()) {
                // Da empresa, mas fora do alcance dela. Em branco, a pessoa digitaria a nota à mão, solta da venda, e a venda poderia sair em duas notas.
                abort(404, 'Venda não encontrada entre as que você vê. Peça a quem vê todas as vendas para emitir.');
            }
        }

        return Inertia::render('Nfse/Emitir', [
            'abasFiscal' => $this->abasDoFiscal(),
            // Só abre o cartão de INSS, imposto de renda e obra a quem ligou a função.
            'funcoes' => array_values(array_intersect(['nfse_inss_irrf', 'nfse_obra'], FuncoesDoFiscal::ligadas((int) $businessId))),
            'config'   => $config ? [
                'lc116_codigo_default' => $config->lc116_codigo_default,
                'aliquota_iss'         => $config->aliquota_iss,
                'ambiente'             => $config->ambiente,
                'cert_valido'          => $certificado?->isVencido() === false,
                'cert_expira'          => $certificado?->valido_ate?->format('d/m/Y'),
                // US-NFSE-025: com cIndOp de serviço presencial (0301xx) a tela oferece "atendimento domiciliar".
                'ibscbs_cindop'        => $config->ibscbs_cindop,
            ] : null,
            'venda'    => $venda,
            'flash'    => session('status'),
            // R-NFSE-006: subitens LC 116 com mais de um desdobro nacional (Anexo B). Arquivo
            // estático versionado, sem consulta ao banco — prop leve, não precisa de defer.
            'desdobrosNacionais' => app(ListaServicoNacional::class)->subitensComVariosDesdobros(),
        ]);
    }

    // US-NFSE-006: recebe POST, valida, dispara job assíncrono
    public function store(StoreNfseRequest $request)
    {
        // Autorização via gate `nfse.emit` + rules ABRASF/Município espelhadas no FormRequest.
        $data = $request->validated();

        $businessId = (int) session('user.business_id');
        if (! empty($data['transaction_id'])) {
            $this->recusarNotaAMais($businessId, (int) $data['transaction_id'], (float) $data['valor_servicos']);
            // Do servidor, nunca do formulário: a segunda nota igual à primeira, em outro código, é outra nota (UC-NFSEM-17).
            $data['uma_por_codigo'] = $this->temVariosCodigos($businessId, (int) $data['transaction_id']);
        }

        if (($recusa = app(SaidaDaNfseRecusada::class)->doCertificado($businessId)) !== null) {
            return back()->withInput()->with('status', ['success' => false, 'msg' => $recusa['message'], 'acao' => $recusa['acao']]);
        }

        // Service monta DTO (cert + RPS) + despacha job — Controller fica thin (apenas HTTP/auth/validate)
        $payload = $this->service->montarPayload($data, $businessId);
        $this->service->despacharEmissaoAsync($payload);

        return redirect()->route('nfse.index')
            ->with('status', [
                'success' => true,
                'msg'     => 'NFSe enviada para processamento. Acompanhe o status na listagem.',
            ]);
    }

    /**
     * Pelo formulário a venda pode ter mais de uma NFS-e (serviços com códigos LC 116 diferentes), mas
     * a soma delas não passa do total da venda. Venda que não está fechada não emite.
     */
    private function recusarNotaAMais(int $businessId, int $transactionId, float $valor): void
    {
        $venda = Transaction::where('business_id', $businessId)->tap(AlcanceDaNota::venda(auth()->user()))->findOrFail($transactionId);
        try {
            VendaNaoFechadaException::exigirFechada($venda);
        } catch (VendaNaoFechadaException $e) {
            throw ValidationException::withMessages(['transaction_id' => $e->getMessage()]);
        }

        $emitido = $this->service->valorJaEmitido($businessId, $transactionId);
        $total = (float) $venda->final_total;
        if ($emitido > 0 && round($emitido + $valor - $total, 2) > 0) {
            $reais = fn (float $v): string => 'R$ ' . number_format($v, 2, ',', '.');
            throw ValidationException::withMessages(['valor_servicos' => "Esta venda já tem {$reais($emitido)} em NFS-e e o total dela é {$reais($total)}. "
                . 'Cancele a NFS-e anterior ou diminua o valor desta.']);
        }
    }

    /**
     * TRAVA-SEGUNDA CU-4 — emissão NFS-e a partir de uma venda (JSON), simétrico ao
     * NfeEmissaoController::emitir. Chamado pelo botão "Emitir NFS-e" da tela de venda
     * (VdNfseEmitModal). Monta o payload a partir da Transaction + defaults do
     * NfseProviderConfig (mesmos campos do StoreNfseRequest), reusa o serviço real
     * (montarPayload + despacharEmissaoAsync) — emite em homologação por config.
     *
     * POST /nfse/transactions/{tx}/emitir
     * Body opcional: descricao, lc116_codigo, valor_servicos, aliquota_iss, iss_retido,
     * atendimento_domiciliar (US-NFSE-025: cIndOp 030102 só nesta nota).
     */
    public function emitirParaTransaction(Request $request, int $tx)
    {
        $this->authorize('nfse.emit');

        $businessId = (int) session('user.business_id');
        if ($businessId === 0) {
            return response()->json(['error' => 'no_business_context'], 400);
        }

        $transaction = Transaction::where('business_id', $businessId)
            ->where('type', 'sell')
            ->tap(AlcanceDaNota::venda($request->user()))
            ->find($tx);
        if (! $transaction) {
            return response()->json(['error' => 'transaction_not_found'], 404);
        }

        $payloads = $this->notasDaVenda($request, $businessId, $transaction);
        if ($payloads instanceof \Illuminate\Http\JsonResponse) {
            return $payloads;
        }
        // Antes da fila: sem certificado a tela dizia "enviada" e a recusa só aparecia depois, no Fiscal (UC-NFSEM-21).
        if (($recusa = app(SaidaDaNfseRecusada::class)->doCertificado($businessId)) !== null) {
            return response()->json($recusa, 422);
        }
        foreach ($payloads as $payload) {
            $this->service->despacharEmissaoAsync($payload);
        }
        // Duas com a mesma chave são uma nota só: a tela diz quantas saem.
        $n = count(array_unique(array_map(fn ($p): string => $p->idempotencyKey(), $payloads)));

        return response()->json([
            'status'         => 'processando',
            'message'        => ($n > 1 ? "{$n} NFS-e enviadas para processamento, uma por código de serviço." : 'NFS-e enviada para processamento.') . ' Acompanhe o status na listagem.',
            'rps'            => $payloads[0]->rpsNumero,
            'notas'          => $n,
            'transaction_id' => $transaction->id,
        ], 202);
    }

    /**
     * As notas de serviço desta venda prontas para a fila, ou a recusa com o botão que resolve. Só monta: quem envia é
     * `emitirParaTransaction`. A lista "Pronto para faturar" da gaveta faz a mesma pergunta (UC-SH-35).
     *
     * @return non-empty-list<\Modules\NFSe\DTO\NfseEmissaoPayload>|\Illuminate\Http\JsonResponse
     */
    public function notasDaVenda(Request $request, int $businessId, Transaction $transaction): array|\Illuminate\Http\JsonResponse
    {
        try {
            VendaNaoFechadaException::exigirFechada($transaction);
        } catch (VendaNaoFechadaException $e) {
            return response()->json(['error' => VendaNaoFechadaException::ERRO, 'message' => $e->getMessage()], 422);
        }

        $config = NfseProviderConfig::where('business_id', $businessId)->first();
        if (! $config) {
            return $this->recusar('nfse_nao_configurada', 'A NFS-e desta empresa ainda não foi configurada. Preencha a cidade, o CNPJ e o serviço uma vez e emita.', OndeResolver::nfse());
        }

        // Sem alíquota não se presume 5%: a nota sairia com o ISS errado (UC-NFSEM-15).
        $aliquotaInformada = $request->input('aliquota_iss') ?: null;
        if ($aliquotaInformada === null && $config->aliquota_iss === null) {
            return $this->recusar('aliquota_iss_ausente', 'Falta a alíquota do ISS desta empresa. Preencha na configuração da NFS-e: é a da tabela da sua prefeitura para o serviço, de 2% a 5%.', OndeResolver::nfse());
        }

        // Tomador via query builder (contact_id → contacts) — evita a relação
        // dinâmica que o Larastan não enxerga no legado App\Transaction.
        $tomador   = \Illuminate\Support\Facades\DB::table('contacts')->where('id', $transaction->contact_id)->first();
        $taxRaw    = $tomador?->tax_number ?? $tomador?->cpf_cnpj ?? '';
        $taxDigits = preg_replace('/\D/', '', (string) $taxRaw) ?? '';

        // US-NFE-069 · UC-FLX-27: venda separada emite só a parte serviço, com o total e o código
        // LC 116 que vêm da separação — o valor do corpo é ignorado (regra mestre de valor).
        // UC-NFSEM-17: a venda só de serviço segue o mesmo caminho quando o produto tem código próprio.
        // UC-NFSEM-20: e a venda com mercadoria e serviço sempre, porque mercadoria não entra em NFS-e.
        $notas = null;
        if ($request->boolean('separada') || $this->temMercadoriaEServico($businessId, $transaction->id) || (! $request->anyFilled(['valor_servicos', 'lc116_codigo', 'descricao']) && $this->soServicoComCodigo($businessId, $transaction->id))) {
            $notas = $this->parteServico($businessId, $transaction->id);
            if ($notas instanceof \Illuminate\Http\JsonResponse) {
                return $notas;
            }
        } elseif ($this->service->vendaTemNota($businessId, (int) $transaction->id)) {
            return $this->jaTemNota();
        }
        $notas ??= [['total' => (float) ($request->input('valor_servicos') ?: $transaction->final_total), 'descricao' => null, 'lc116' => null, 'uma_por_codigo' => false]];

        // Sem código não se presume serviço nenhum: até 31/12/2026 a nota saía como 1.01, desenvolvimento de software (UC-NFSEM-16).
        $padrao = (string) ($request->input('lc116_codigo') ?: $config->lc116_codigo_default);
        $aliquotas = [];
        foreach ($notas as $n) {
            $codigo = (string) ($n['lc116'] ?? '') ?: $padrao;
            if ($codigo === '') {
                return $this->recusar('codigo_servico_ausente', 'Falta o código do serviço desta empresa (lista da LC 116). Escolha na configuração da NFS-e: sem ele a nota sairia como outro serviço.', OndeResolver::nfse());
            }
            if (app(ListaServicoNacional::class)->desdobros($codigo) === []) {
                return $this->recusar('codigo_servico_invalido', "O código do serviço {$codigo} não está na lista nacional. Troque na configuração da NFS-e ou no produto.", OndeResolver::nfse());
            }
            // Outro serviço pode ter outra alíquota na tabela da cidade: sem ela a nota não sai com a do serviço padrão (UC-NFSEM-19).
            $aliquotas[$codigo] = $aliquotaInformada ?? $config->aliquotaDoServico($codigo);
            if ($aliquotas[$codigo] === null) {
                return $this->recusar('aliquota_iss_do_servico_ausente', "Falta o ISS do serviço {$codigo}, que pode ser diferente do ISS do serviço padrão. Preencha na configuração da NFS-e: está na tabela da sua prefeitura.", OndeResolver::nfse());
            }
        }

        $payloads = [];
        try {
            foreach ($notas as $n) {
                // Payload no MESMO formato validado do StoreNfseRequest — venda + defaults config.
                $payloads[] = $this->service->montarPayload([
                    // Mês da venda (a coluna vem como texto, sem cast): a competência é do serviço, não do clique.
                    'competencia'    => Carbon::parse($transaction->transaction_date ?? now())->format('Y-m'),
                    'tomador_nome'   => $tomador?->name ?? $tomador?->supplier_business_name ?? 'Consumidor',
                    'tomador_cnpj'   => strlen($taxDigits) === 14 ? $taxRaw : null,
                    'tomador_cpf'    => strlen($taxDigits) === 11 ? $taxRaw : null,
                    'tomador_email'  => $tomador?->email,
                    'descricao'      => $request->input('descricao') ?: ($n['descricao'] ?? 'Serviços referentes à venda '.$transaction->invoice_no),
                    'lc116_codigo'   => (string) ($n['lc116'] ?? '') ?: $padrao,
                    'valor_servicos' => (float) $n['total'],
                    'aliquota_iss'   => (float) $aliquotas[(string) ($n['lc116'] ?? '') ?: $padrao],
                    'iss_retido'     => (bool) $request->input('iss_retido', false),
                    'transaction_id' => $transaction->id,
                    'atendimento_domiciliar' => $request->boolean('atendimento_domiciliar'),
                    'uma_por_codigo' => $n['uma_por_codigo'],
                ], $businessId);
            }
        } catch (NfseException $e) {
            return $this->recusar(strtolower($e->codigo) ?: 'nfse_recusada', $e->getMessage(), $e->codigo === 'LOJA_DE_OUTRO_CNPJ' ? OndeResolver::lojas() : OndeResolver::nfse());
        } catch (\RuntimeException $e) {
            // O arquivo do certificado não abre: quem resolve é a tela do certificado, e não um erro 500.
            report($e);

            return $this->recusar('certificado_indisponivel', 'O certificado da empresa não pôde ser lido. Envie o certificado A1 de novo e emita.', OndeResolver::certificado());
        }

        return $payloads;
    }

    /** @param array{label:string,url:string} $acao o botão que resolve */
    private function recusar(string $erro, string $mensagem, array $acao): \Illuminate\Http\JsonResponse
    {
        return response()->json(['error' => $erro, 'message' => $mensagem, 'acao' => $acao], 422);
    }

    /** A venda sai em mais de uma NFS-e, uma por código de serviço. */
    private function temVariosCodigos(int $businessId, int $transactionId): bool
    {
        try {
            $sep = app(SeparacaoNotasDaVenda::class)->separar($businessId, $transactionId);
        } catch (\RuntimeException) {
            return false;
        }

        return count(SeparacaoNotasDaVenda::porCodigo($sep[SeparacaoNotasDaVenda::SERVICO], NfseProviderConfig::where('business_id', $businessId)->value('lc116_codigo_default'))) > 1;
    }

    /**
     * A venda inteira é serviço e algum produto tem código próprio (natureza do produto): cada código sai na sua nota. Pela
     * ficha, quem informou valor, código ou descrição na hora manda; a venda sem código próprio segue com o da empresa.
     */
    private function soServicoComCodigo(int $businessId, int $transactionId): bool
    {
        try {
            $sep = app(SeparacaoNotasDaVenda::class)->separar($businessId, $transactionId);
        } catch (\RuntimeException) {
            return false;
        }

        return $sep[SeparacaoNotasDaVenda::MERCADORIA]['linhas'] === []
            && array_filter(array_column($sep[SeparacaoNotasDaVenda::SERVICO]['linhas'], 'codigo_servico')) !== [];
    }

    /**
     * A venda tem serviço e tem mercadoria (ou produto ainda a decidir): a NFS-e leva só o serviço, com ou sem `separada`.
     * Empresa que nunca disse o que é serviço não tem serviço aqui, e segue como antes.
     */
    private function temMercadoriaEServico(int $businessId, int $transactionId): bool
    {
        try {
            $sep = app(SeparacaoNotasDaVenda::class)->separar($businessId, $transactionId);
        } catch (\RuntimeException) {
            return false;
        }

        return $sep[SeparacaoNotasDaVenda::SERVICO]['linhas'] !== [] && $sep[SeparacaoNotasDaVenda::MERCADORIA]['linhas'] !== [];
    }

    private function jaTemNota(): \Illuminate\Http\JsonResponse
    {
        return response()->json(['error' => 'nfse_ja_existe', 'message' => 'Esta venda já tem NFS-e emitida ou em processamento.'], 409);
    }

    /**
     * A parte serviço em uma nota por código da LC 116, ou a resposta de recusa. Recusa quando: natureza pendente
     * (D-NATUREZA), venda sem serviço, ou todas as notas dela já emitidas ou em curso. Se uma das notas falhou e a outra
     * saiu, só a que falta volta para a fila.
     *
     * @return non-empty-list<array{total:float,descricao:string,lc116:?string,uma_por_codigo:bool}>|\Illuminate\Http\JsonResponse
     */
    private function parteServico(int $businessId, int $transactionId)
    {
        try {
            $sep = app(SeparacaoNotasDaVenda::class)->separar($businessId, $transactionId);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => 'separacao_invalida', 'message' => $e->getMessage()], 422);
        }
        if ($sep['pendentes'] !== []) {
            return $this->recusar('natureza_pendente', NaturezaFiscalService::avisoDePendentes($businessId, $sep['pendentes']), OndeResolver::naturezaDosProdutos());
        }
        $parte = $sep[SeparacaoNotasDaVenda::SERVICO];
        if ($parte['total'] <= 0) {
            return response()->json(['error' => 'sem_servico', 'message' => 'A venda não tem parte serviço — emita só a NF-e.'], 422);
        }

        $padrao = NfseProviderConfig::where('business_id', $businessId)->value('lc116_codigo_default');
        $porCodigo = SeparacaoNotasDaVenda::porCodigo($parte, $padrao);
        $notas = array_map(fn (array $n): array => [
            'total'     => $n['total'],
            'descricao' => 'Serviços da venda: ' . implode('; ', array_map(
                fn (array $l) => $l['descricao'] . ' (' . rtrim(rtrim(number_format((float) $l['quantidade'], 3, ',', ''), '0'), ',') . ')',
                $n['linhas'],
            )),
            'lc116'     => $n['lc116'],
            // Pelo total de códigos da venda, e não pelo que ainda falta: a segunda tentativa tem de achar a mesma nota.
            'uma_por_codigo' => count($porCodigo) > 1,
        ], array_values(array_filter($porCodigo, fn (array $n): bool => $n['total'] > 0)));

        $emitido = $this->service->valorJaEmitido($businessId, $transactionId);
        if ($emitido > 0) {
            $vivas = $this->service->codigosJaEmitidos($businessId, $transactionId);
            $notas = array_values(array_filter($notas, fn (array $n): bool => ! in_array(SeparacaoNotasDaVenda::codigo((string) $n['lc116']), $vivas, true)));
            if ($notas === [] || round($emitido + array_sum(array_column($notas, 'total')) - $parte['total'], 2) > 0) {
                return $this->jaTemNota();
            }
        }

        return $notas === [] ? $this->jaTemNota() : $notas;
    }

    // US-NFSE-006: detalhe + status em tempo real
    public function show(NfseEmissao $nfse)
    {
        $this->authorize('nfse.view');

        // Tier 0: Transaction não tem escopo de empresa. A venda só entra na tela se for da
        // mesma empresa da nota — nota antiga gravada com venda alheia não a expõe.
        $tx = $nfse->transaction_id
            ? Transaction::query()
                ->where('business_id', $nfse->business_id)
                ->find($nfse->transaction_id)
            : null;

        $vendaData = null;
        if ($tx) {
            $contato = $tx->contact_id
                ? \App\Contact::where('business_id', $nfse->business_id)->find($tx->contact_id)
                : null;
            $vendaData = [
                'id'              => $tx->id,
                'invoice_no'      => $tx->invoice_no,
                'transaction_date'=> $tx->transaction_date ? Carbon::parse($tx->transaction_date)->format('d/m/Y') : null,
                'final_total'     => (float) $tx->final_total,
                'contact_nome'    => $contato?->name ?? $contato?->supplier_business_name ?? null,
            ];
        }

        // Ambiente do provedor da empresa da nota. A nota não grava o ambiente em que saiu
        // (xml_envio nunca é preenchido), então a tela mostra o configurado HOJE e diz isso.
        $ambiente = NfseProviderConfig::where('business_id', $nfse->business_id)->value('ambiente');

        return Inertia::render('Nfse/Show', [
            'abasFiscal' => $this->abasDoFiscal(),
            'nfse' => [
                'id'             => $nfse->id,
                'numero'         => $nfse->numero,
                'status'         => $nfse->status,
                'tomador_nome'   => $nfse->tomador_nome,
                'tomador_cnpj'   => $nfse->tomador_cnpj,
                'tomador_cpf'    => $nfse->tomador_cpf,
                'tomador_email'  => $nfse->tomador_email,
                'valor_servicos' => $nfse->valor_servicos,
                'valor_iss'      => $nfse->valor_iss,
                'competencia'    => $nfse->competencia?->format('m/Y'),
                'lc116_codigo'   => $nfse->lc116_codigo,
                'descricao'      => $nfse->descricao,
                'pdf_url'        => Danfse::disponivel($nfse) ? route('nfse.pdf', $nfse->id) : null,
                'erro_mensagem'  => $nfse->erro_mensagem,
                'created_at'     => $nfse->created_at?->format('d/m/Y H:i'),
                // Cancelada é terminal: depois da troca de status nada mais grava na linha, então
                // o updated_at é o momento do cancelamento. O MOTIVO não é guardado em coluna
                // nenhuma (só no log do canal nfse) — fica para o evento de cancelamento (lote 2.4).
                'cancelada_em'   => $nfse->isCancelada() ? $nfse->updated_at?->format('d/m/Y H:i') : null,
                'transaction_id' => $nfse->transaction_id,
            ],
            'venda'    => $vendaData,
            'ambiente' => $ambiente,
            'podeSubstituir' => $nfse->isEmitida() && FuncoesDoFiscal::ligada((int) $nfse->business_id, 'substituir_nfse')
                && auth()->user()->can('nfse.emit') && auth()->user()->can('nfse.cancel'),
            // Sem 'flash' próprio: o aviso de sucesso/erro do cancelamento sai pelo flash
            // compartilhado (HandleInertiaRequests) e vira toast no app.tsx, como nas outras telas.
        ]);
    }

    // US-NFSE-006: cancelamento
    public function cancelar(CancelarNfseRequest $request, NfseEmissao $nfse)
    {
        // D8.c Security Wave 17 — CancelarNfseRequest valida motivo (ABRASF 15..255).
        // RBAC `nfse.cancel` checado via FormRequest::authorize() (compat com gate).
        try {
            $this->service->cancelar($nfse, $request->validated()['motivo']);
        } catch (NfseException $e) {
            return back()->with('status', ['success' => false, 'msg' => $e->getMessage()]);
        }

        return back()->with('status', ['success' => true, 'msg' => 'NFSe cancelada com sucesso.']);
    }

    /** Troca a nota por outra (SubstituicaoNfse). A nova vai para a fila; a antiga só sai quando ela for autorizada. */
    public function substituir(Request $request, SubstituicaoNfse $substituicao, NfseEmissao $nfse)
    {
        $this->authorize('nfse.emit');
        $this->authorize('nfse.cancel');
        abort_unless(FuncoesDoFiscal::ligada((int) $nfse->business_id, 'substituir_nfse'), 404);
        $d = $request->validate([
            'descricao' => ['required', 'string', 'max:2000'],
            'valor_servicos' => ['required', 'numeric', 'min:0.01'],
            'motivo' => ['required', 'string', 'min:15', 'max:255'],
        ]);
        if (($recusa = app(SaidaDaNfseRecusada::class)->doCertificado((int) $nfse->business_id)) !== null) {
            return back()->with('status', ['success' => false, 'msg' => $recusa['message']]);
        }
        try {
            $this->service->despacharEmissaoAsync($substituicao->preparar($nfse, $d['descricao'], (float) $d['valor_servicos'], $d['motivo']));
        } catch (NfseException $e) {
            return back()->with('status', ['success' => false, 'msg' => $e->getMessage()]);
        }

        return redirect()->route('nfse.index')
            ->with('status', ['success' => true, 'msg' => 'Nota nova enviada. A antiga é cancelada quando a prefeitura autorizar a nova.']);
    }

    /** UC-NFSD-12 · O PDF do provedor, quando ele devolve; no Sistema Nacional, o que sai daqui, do XML autorizado. */
    public function pdf(NfseEmissao $nfse, Danfse $danfse)
    {
        $this->authorize('nfse.view');
        abort_unless(Danfse::disponivel($nfse), 404, 'PDF não disponível para esta nota.');
        if (filled($nfse->pdf_url)) {
            return redirect($nfse->pdf_url);
        }

        return response($danfse->pdf($nfse), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="nfse-' . preg_replace('/\D+/', '', (string) $nfse->numero) . '.pdf"',
        ]);
    }

    /**
     * Baixa o XML da NFS-e autorizada.
     *
     * `xml_retorno` guarda o XML da nota quando o provedor o devolve (Sistema Nacional:
     * `nfseXmlGZipB64` já descompactado no SnNfseAdapter). Sem a nota, ele guarda o corpo
     * bruto da resposta (JSON) — isso NÃO é o XML da nota, então responde 404 em vez de
     * entregar outra coisa com nome de .xml. O tenant vem do global scope do model
     * (route model binding): nota de outra empresa também é 404.
     */
    public function xml(NfseEmissao $nfse)
    {
        $this->authorize('nfse.view');

        if (! self::temXmlDaNota($nfse->xml_retorno)) {
            abort(404, 'XML não disponível para esta nota.');
        }

        $numero = preg_replace('/[^0-9]/', '', (string) ($nfse->numero ?: $nfse->id));

        return response($nfse->xml_retorno, 200, [
            'Content-Type'        => 'application/xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="nfse-' . $numero . '.xml"',
        ]);
    }

    /** O retorno guardado é o XML da nota (e não o corpo JSON da resposta)? */
    public static function temXmlDaNota(?string $xml): bool
    {
        return $xml !== null && str_starts_with(ltrim($xml), '<');
    }
}
