<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Http\Controllers;

use App\Http\Controllers\Controller;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Modules\RecurringBilling\Http\Controllers\Concerns\ExigePermissaoRb;
use Modules\RecurringBilling\Models\Cupom;
use Modules\RecurringBilling\Models\Lancamento;
use Modules\RecurringBilling\Models\Plan;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Services\AcordoDeDivida;
use Modules\RecurringBilling\Services\BloqueioPorAtraso;
use Modules\RecurringBilling\Services\ContratoDaMensalidade;
use Modules\RecurringBilling\Services\ContratosParados;
use Modules\RecurringBilling\Services\CrescimentoDaCarteira;
use Modules\RecurringBilling\Services\FaturaEmAberto;
use Modules\RecurringBilling\Services\FaturaEncerrada;
use Modules\RecurringBilling\Services\FuncoesDaMensalidade;
use Modules\RecurringBilling\Services\IaDaCarteira;
use Modules\RecurringBilling\Services\IndicesDeReajuste;
use Modules\RecurringBilling\Services\MensagensDoContrato;
use Modules\RecurringBilling\Services\NumerosDosContratos;
use Modules\RecurringBilling\Services\PlanilhaDeContratos;
use Modules\RecurringBilling\Services\ReajusteDosContratos;

/**
 * US-RB-072 — a tela Contratos e o bloco Contrato da assinatura.
 *
 * O HTTP só valida, confere permissão e traduz `DomainException` em 422 com a frase da recusa: a regra mora nos
 * serviços. Tier 0: a empresa vem da sessão, nunca do pedido.
 */
class ContratosController extends Controller
{
    use ExigePermissaoRb;

    public function __construct(
        private readonly FuncoesDaMensalidade $funcoes,
        private readonly ContratoDaMensalidade $contratos,
        private readonly NumerosDosContratos $numeros,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        $this->exigirPermissao('recurringbilling.access', $request);
        $biz = $this->empresa();
        $hoje = Carbon::today();
        $mes = $hoje->format('Y-m');

        return Inertia::render('RecurringBilling/Contratos/Index', [
            'aba' => in_array($request->query('aba'), ['agenda', 'atrasados', 'numeros', 'conferencia', 'funcoes'], true) ? $request->query('aba') : 'agenda',
            'podeLigar' => $this->pode('recurringbilling.configuracoes.manage'),
            'podeMexer' => $this->pode('recurringbilling.subscriptions.manage'),
            'funcoes' => $this->catalogo($biz),
            'podeReajustar' => $this->pode('recurringbilling.plans.manage'),
            'eu' => (int) $request->user()?->getAuthIdentifier(),
            'agenda' => Inertia::defer(fn () => $this->numeros->agenda($biz, $hoje) + ['licencas' => $this->numeros->licencasAcima($biz), 'risco' => array_slice($this->numeros->risco($biz, $hoje), 0, 50),
                'lotes' => $this->funcoes->ligada($biz, 'reajuste') ? app(ReajusteDosContratos::class)->lotes($biz) : [], 'indice_ate' => app(IndicesDeReajuste::class)->ultimoMes()]),
            'atrasados' => Inertia::defer(fn () => $this->numeros->atrasados($biz, $hoje) + [
                'bloqueio' => $this->funcoes->ligada($biz, 'bloqueio') ? app(BloqueioPorAtraso::class)->lista($biz, $hoje) : [],
                'protesto' => $this->numeros->paraProtesto($biz, $hoje),
            ], 'atraso'),
            'numeros' => Inertia::defer(fn () => ['previsao' => $this->numeros->previsaoSeparada($biz, $hoje), 'medias' => app(CrescimentoDaCarteira::class)->medias($biz, $hoje),
                'permanencia' => app(CrescimentoDaCarteira::class)->permanencia($biz, $hoje), 'contas' => app(CrescimentoDaCarteira::class)->contasDeGasto($biz), 'motivos' => $this->numeros->motivos($biz, $hoje->copy()->subMonthsNoOverflow(12), $hoje),
                'movimento' => $this->numeros->movimento($biz, $hoje->copy()->subMonthNoOverflow()->format('Y-m')), 'entrada' => $this->numeros->porEntrada($biz),
                'competencia' => $this->numeros->porCompetencia($biz, $hoje->copy()->startOfMonth()->subMonths(5)->format('Y-m'), $mes), 'comissoes' => $this->numeros->comissoes($biz, $mes)], 'numeros'),
            'cupons' => Inertia::defer(fn () => $this->funcoes->ligada($biz, 'cupom') ? Cupom::query()->where('business_id', $biz)->orderByDesc('id')->limit(100)->get()->map(fn (Cupom $c) => ['id' => (int) $c->id, 'codigo' => $c->codigo,
                'percentual' => $c->percentual === null ? null : (float) $c->percentual, 'centavos' => $c->valor_centavos, 'vezes' => $c->vezes, 'usados' => $c->usados, 'limite' => $c->limite,
                'valido_ate' => $c->valido_ate?->toDateString(), 'vale' => $c->vale()])->all() : [], 'cupons'),
            'conferencia' => Inertia::defer(fn () => $this->numeros->conferencia($biz, $hoje), 'conferencia'),
        ]);
    }

    public function funcoes(Request $request): JsonResponse
    {
        $this->exigirPermissao('recurringbilling.configuracoes.manage', $request);
        $d = $request->validate(['funcao' => ['nullable', Rule::in(array_keys(FuncoesDaMensalidade::CATALOGO))], 'ligar' => ['required_with:funcao', 'boolean'],
            'parametros' => ['nullable', 'array'], 'parametros.*' => ['nullable', 'numeric', 'min:0', 'max:365']]);
        $biz = $this->empresa();
        if (($d['funcao'] ?? null) === 'bloqueio' && $biz !== (int) config('officeimpresso.mensalidade_business_id', 0)) {
            return response()->json(['ok' => false, 'msg' => 'Só a empresa que cobra as licenças do sistema pode bloquear por atraso.'], 422);
        }

        return $this->responder(function () use ($biz, $d): array {
            try {
                $this->funcoes->definir($biz, isset($d['funcao']) ? [$d['funcao'] => (bool) $d['ligar']] : [], array_map(fn ($v) => $v === null ? null : (float) $v, $d['parametros'] ?? []));
            } catch (\InvalidArgumentException $e) {
                throw new DomainException($e->getMessage());
            }

            return ['msg' => isset($d['funcao']) ? ($d['ligar'] ? 'Função ligada nesta empresa.' : 'Função desligada nesta empresa.') : 'Valores gravados.', 'funcoes' => $this->catalogo($biz)];
        });
    }

    /** O contrato inteiro, para o bloco da assinatura. */
    public function show(Request $request, int $id): JsonResponse
    {
        $this->exigirPermissao('recurringbilling.access', $request);
        $s = $this->contrato($id);
        $biz = (int) $s->business_id;
        $data = fn (string $c) => $s->{$c}?->toDateString();

        return response()->json([
            'funcoes' => $this->funcoes->todas($biz), 'mensalidade' => $this->contratos->mensalidade($s), 'status' => $s->status, 'proxima' => $data('next_due_date'),
            'licencas' => $s->licencas_contratadas, 'teste_ate' => $data('trial_ends_at'), 'vigencia_fim' => $data('vigencia_fim'), 'renovacao' => $s->renovacao,
            'vigencia_meses' => $s->vigencia_meses, 'fidelidade_ate' => $data('fidelidade_ate'), 'multa_fidelidade' => $this->contratos->multaDeFidelidade($biz, $id),
            'multa_fidelidade_percentual' => $s->multa_fidelidade_percentual, 'cancelar_em' => $data('cancelar_em'), 'reajuste_indice' => $s->reajuste_indice, 'reajuste_em' => $data('reajuste_em'),
            'reajuste_percentual' => $s->reajuste_percentual, 'reajuste_teto' => $s->reajuste_teto, 'preco_por_licenca_centavos' => $s->preco_por_licenca_centavos,
            'pagador_contact_id' => $s->pagador_contact_id, 'revenda_contact_id' => $s->revenda_contact_id, 'revenda' => $this->nome($biz, $s->revenda_contact_id), 'repasse_percentual' => $s->repasse_percentual,
            'vendedor_id' => $s->vendedor_id, 'comissao_percentual' => $s->comissao_percentual,
            'vendedores' => DB::table('users')->where('business_id', $biz)->whereNull('deleted_at')->where('status', 'active')->orderBy('first_name')->limit(300)->get(['id', 'first_name', 'last_name'])
                ->map(fn ($u) => ['id' => (int) $u->id, 'nome' => trim($u->first_name.' '.$u->last_name)]),
            'pedido_do_cliente' => $s->pedido_do_cliente, 'nivel_atendimento' => $s->nivel_atendimento, 'valores_futuros' => $s->metadata['valores_futuros'] ?? [],
            'ofertas' => $s->metadata['ofertas'] ?? [], 'arquivo' => $s->metadata['contrato_assinado']['nome'] ?? null,
            'pagador' => $this->nome($biz, $s->pagador_contact_id), 'principal' => $s->contrato_principal_id,
            'lancamentos' => Lancamento::query()->where('business_id', $biz)->where('subscription_id', $id)->whereNull('encerrado_em')->orderBy('id')->get()
                ->filter(fn ($l) => $l->tipo === 'credito' ? $l->consumido_centavos < $l->valor_centavos : ($l->vezes === null || $l->usadas < $l->vezes))
                ->map(fn ($l) => ['id' => $l->id, 'tipo' => $l->tipo, 'descricao' => $l->descricao, 'centavos' => $l->tipo === 'credito' ? $l->valor_centavos - $l->consumido_centavos : $l->valor_centavos,
                    'percentual' => $l->percentual === null ? null : (float) $l->percentual, 'restam' => $l->vezes === null ? null : $l->vezes - $l->usadas, 'espera' => $l->aguarda_aprovacao])->values(),
            'planos' => Plan::query()->where('business_id', $biz)->where('ativo', true)->orderBy('name')->get(['id', 'name', 'valor', 'ciclo'])
                ->map(fn ($p) => ['id' => $p->id, 'nome' => $p->name, 'centavos' => (int) round((float) $p->valor * 100), 'ciclo' => $p->ciclo]),
            'link_do_cliente' => $this->funcoes->ligada($biz, 'portal') ? URL::temporarySignedRoute('mensalidade.portal.show', now()->addDays(30), ['empresa' => $biz, 'cliente' => $s->contact_id]) : null,
        ]);
    }

    /** Regras de cada ação: o que o pedido traz. Ação fora daqui é 404. */
    private const REGRAS = [
        'lancar' => ['tipo' => 'required|in:item,unico,desconto,credito', 'descricao' => 'required|string|max:150', 'valor_centavos' => 'nullable|integer|min:1|max:999999999',
            'percentual' => 'nullable|numeric|min:0.01|max:100', 'vezes' => 'nullable|integer|min:1|max:120', 'a_partir_de' => 'nullable|date_format:Y-m-d', 'envio' => 'nullable|string|max:64'],
        'encerrar_lancamento' => ['lancamento' => 'required|integer'],
        'aprovar' => ['lancamento' => 'required|integer'],
        'cupom' => ['codigo' => 'required|string|max:30'],
        'uso' => ['mes' => 'required|date_format:Y-m', 'quantidade' => 'required|integer|min:0|max:999999999'],
        'trocar' => ['plan_id' => 'nullable|integer', 'valor_centavos' => 'nullable|integer|min:1|max:999999999', 'licencas' => 'nullable|integer|min:1|max:999'],
        'dia' => ['dia' => 'required|integer|min:1|max:31'],
        'combinar' => ['vigencia_fim' => 'sometimes|nullable|date_format:Y-m-d', 'renovacao' => 'sometimes|nullable|in:automatica,encerra', 'vigencia_meses' => 'sometimes|nullable|integer|min:1|max:120',
            'fidelidade_ate' => 'sometimes|nullable|date_format:Y-m-d', 'multa_fidelidade_percentual' => 'sometimes|nullable|numeric|min:0|max:100', 'preco_por_licenca_centavos' => 'sometimes|nullable|integer|min:1',
            'reajuste_indice' => 'sometimes|nullable|in:ipca,igpm,fixo,nenhum', 'reajuste_em' => 'sometimes|nullable|date_format:Y-m-d',
            'reajuste_percentual' => 'sometimes|nullable|numeric|min:0.01|max:100', 'reajuste_teto' => 'sometimes|nullable|numeric|min:0.01|max:100', 'pagador_contact_id' => 'sometimes|nullable|integer',
            'contrato_principal_id' => 'sometimes|nullable|integer', 'pedido_do_cliente' => 'sometimes|nullable|string|max:60', 'vendedor_id' => 'sometimes|nullable|integer',
            'comissao_percentual' => 'sometimes|nullable|numeric|min:0|max:100', 'revenda_contact_id' => 'sometimes|nullable|integer', 'repasse_percentual' => 'sometimes|nullable|numeric|min:0|max:100',
            'nivel_atendimento' => 'sometimes|nullable|string|max:60'],
        'agendar_valor' => ['a_partir_de' => 'required|date_format:Y-m-d', 'valor_centavos' => 'required|integer|min:1|max:999999999'],
        'cancelar_no_fim' => ['churn_reason' => 'required|in:preço,loja fechou,inadimplência,trocou fornecedor,serviço insatisfatório,outro', 'multa' => 'nullable|in:cobrar,dispensar'],
        'desistir_do_cancelamento' => [],
        'reabrir' => ['proxima' => 'required|date_format:Y-m-d'],
        'voltar_a_cobrar' => [],
        'oferta' => ['oferta' => 'required|string|max:150', 'aceita' => 'required|boolean', 'percentual' => 'nullable|numeric|min:0.01|max:100', 'vezes' => 'nullable|integer|min:1|max:36'],
    ];

    public function agir(Request $request, int $id, string $acao): JsonResponse
    {
        abort_unless(isset(self::REGRAS[$acao]), 404);
        $s = $this->contrato($id);
        Gate::authorize($acao === 'cancelar_no_fim' ? 'cancel' : 'update', $s);
        $d = $request->validate(self::REGRAS[$acao] + ['simular' => 'nullable|boolean']);
        $simular = (bool) ($d['simular'] ?? false);
        unset($d['simular']);
        $biz = (int) $s->business_id;
        $eu = (int) $request->user()?->getAuthIdentifier();
        $reais = ContratoDaMensalidade::reais(...);

        return $this->responder(function () use ($acao, $d, $simular, $biz, $id, $eu, $reais): array {
            if ($simular) {
                return match ($acao) {
                    'trocar' => ['previa' => $this->frasesDaTroca($this->contratos->simularTroca($biz, $id, $d))],
                    'dia' => ['previa' => $this->frasesDoDia($this->contratos->simularDia($biz, $id, (int) $d['dia']))],
                    default => throw new DomainException('Esta ação não tem prévia.'),
                };
            }
            $mensagem = match ($acao) {
                'lancar' => $this->contratos->lancar($biz, $id, $d, $eu)->aguarda_aprovacao ? 'Lançado. Vale depois que outra pessoa aprovar.' : 'Lançado: entra na próxima fatura.',
                'encerrar_lancamento' => $this->doContrato($biz, $id, (int) $d['lancamento'], fn ($l) => $this->contratos->encerrarLancamento($biz, $l, $eu), 'Encerrado: não entra nas próximas faturas.'),
                'aprovar' => $this->doContrato($biz, $id, (int) $d['lancamento'], fn ($l) => $this->contratos->aprovar($biz, $l, $eu), 'Desconto aprovado.'),
                'cupom' => ($l = $this->contratos->aplicarCupom($biz, $id, $d['codigo'], $eu))->descricao.($l->aguarda_aprovacao ? ' lançado. Vale depois que outra pessoa aprovar.' : ' aplicado: entra na próxima fatura.'),
                'uso' => ($l = $this->contratos->registrarUso($biz, $id, $d['mes'], (int) $d['quantidade'], $eu)) === null ? 'Dentro do limite: nada a cobrar.' : 'Excedente lançado: '.$reais($l->valor_centavos).'.',
                'trocar' => implode(' ', $this->frasesDaTroca($this->contratos->trocar($biz, $id, $d, $eu))),
                'dia' => implode(' ', $this->frasesDoDia($this->contratos->mudarDia($biz, $id, (int) $d['dia'], $eu))),
                'combinar' => $this->feito(fn () => $this->contratos->combinar($biz, $id, $d, $eu), 'Contrato atualizado.'),
                'agendar_valor' => $this->contratos->agendarValor($biz, $id, $d['a_partir_de'], (int) $d['valor_centavos'], $eu),
                'cancelar_no_fim' => 'Cancela em '.Carbon::parse($this->contratos->cancelarNoFim($biz, $id, $d['churn_reason'], $eu, $d['multa'] ?? null))->format('d/m/Y').', no fim do período já cobrado.',
                'desistir_do_cancelamento' => $this->feito(fn () => $this->contratos->desistirDoCancelamento($biz, $id, $eu), 'Cancelamento desfeito: o contrato segue.'),
                'reabrir' => 'Contrato reaberto. Próxima cobrança em '.Carbon::parse($this->contratos->reabrir($biz, $id, $d['proxima'], $eu)->next_due_date)->format('d/m/Y').'.',
                'voltar_a_cobrar' => app(ContratosParados::class)->voltar($biz, $id, $eu),
                'oferta' => $this->feito(fn () => $this->contratos->ofertaParaFicar($biz, $id, $d['oferta'], (bool) $d['aceita'], isset($d['percentual']) ? (float) $d['percentual'] : null, $d['vezes'] ?? null, $eu), 'Oferta registrada.'),
            };

            return ['msg' => $mensagem];
        });
    }

    public function mensagem(Request $request, int $id, string $tipo, MensagensDoContrato $mensagens): JsonResponse
    {
        $this->exigirPermissao('recurringbilling.access', $request);
        $s = $this->contrato($id);

        return $this->responder(fn () => ['msg' => 'Mensagem pronta para copiar. Nada foi enviado.', 'texto' => $mensagens->preparar((int) $s->business_id, $s, $tipo)]);
    }

    /** A mesma mensagem, reescrita pela IA com os mesmos valores e datas. Só copia. */
    public function reescrever(Request $request, int $id, string $tipo, IaDaCarteira $ia): JsonResponse
    {
        $this->exigirPermissao('recurringbilling.subscriptions.manage', $request);
        $s = $this->contrato($id);

        return $this->responder(fn () => ['msg' => 'Mensagem reescrita. Confira antes de mandar. Nada foi enviado.', 'texto' => $ia->reescrever((int) $s->business_id, $s, $tipo, (int) $request->user()?->getAuthIdentifier())]);
    }

    public function explicarRisco(Request $request, IaDaCarteira $ia): JsonResponse
    {
        $this->exigirPermissao('recurringbilling.subscriptions.manage', $request);

        return $this->responder(fn () => ['clientes' => $ia->risco($this->empresa(), Carbon::today(), (int) $request->user()?->getAuthIdentifier())]);
    }

    /** Quanto custou trazer cada cliente novo no período, pelo gasto informado ou por uma conta de despesa. */
    public function custo(Request $request, CrescimentoDaCarteira $crescimento): JsonResponse
    {
        $this->exigirPermissao('recurringbilling.access', $request);
        $d = $request->validate(['de' => 'required|date_format:Y-m', 'ate' => 'required|date_format:Y-m|after_or_equal:de', 'gasto_centavos' => 'nullable|integer|min:1|required_without:conta', 'conta' => 'nullable|integer']);

        return $this->responder(fn () => ['custo' => $crescimento->custoPorCliente($this->empresa(), Carbon::createFromFormat('!Y-m', $d['de']), Carbon::createFromFormat('!Y-m', $d['ate'])->endOfMonth(),
            $d['gasto_centavos'] ?? null, $d['conta'] ?? null)]);
    }

    public function acordo(Request $request, AcordoDeDivida $acordos): JsonResponse
    {
        $this->exigirPermissao('recurringbilling.invoices.charge', $request);
        $d = $request->validate(['faturas' => 'required|array|min:1|max:200', 'faturas.*' => 'integer', 'parcelas' => 'required|integer|min:1|max:36', 'primeira' => 'required|date_format:Y-m-d',
            'desconto' => 'nullable|numeric|min:0|max:100', 'simular' => 'nullable|boolean']);
        $args = [$this->empresa(), array_map('intval', $d['faturas']), (int) $d['parcelas'], $d['primeira'], (float) ($d['desconto'] ?? 0)];

        return $this->responder(function () use ($acordos, $args, $d, $request): array {
            if ($d['simular'] ?? false) {
                return ['acordo' => $acordos->simular(...$args)];
            }
            // Fechar cancela as faturas antigas: precisa também de quem pode cancelar.
            $this->exigirPermissao('recurringbilling.invoices.cancel', $request);
            $r = $acordos->fechar(...$args, usuario: (int) $request->user()?->getAuthIdentifier());

            return ['msg' => "Acordo {$r['acordo']->id} fechado em {$r['acordo']->parcelas} parcelas.".($r['nao_canceladas'] === [] ? ''
                : ' O banco não cancelou: '.implode(', ', $r['nao_canceladas']).'. Cancele na tela Faturas.')];
        });
    }

    public function confiar(Request $request, int $contato, BloqueioPorAtraso $bloqueio): JsonResponse
    {
        $this->exigirPermissao('recurringbilling.subscriptions.manage', $request);

        return $this->responder(fn () => ['msg' => 'Liberado até '.Carbon::parse($bloqueio->confiar($this->empresa(), $contato, (string) ($request->user()?->first_name ?? 'sistema')))->format('d/m/Y')
            .'. Sem pagamento até lá, bloqueia de novo.']);
    }

    /** Bloqueado por engano: volta na hora, com o aviso pronto para copiar. */
    public function desbloquear(Request $request, int $contato, BloqueioPorAtraso $bloqueio): JsonResponse
    {
        $this->exigirPermissao('recurringbilling.subscriptions.manage', $request);

        return $this->responder(fn () => ['msg' => 'Desbloqueado. Não bloqueia de novo antes de '.Carbon::parse($bloqueio->desfazerEngano($this->empresa(), $contato, (string) ($request->user()?->first_name ?? 'sistema')))->addDay()->format('d/m/Y').'.',
            'texto' => 'Olá! O seu acesso ao sistema foi bloqueado por engano nosso e já está liberado. Pedimos desculpas. Se algo ainda não abrir, responda esta mensagem.']);
    }

    /** Busca agora o IPCA e o IGP-M no Banco Central. A rotina busca sozinha todo mês. */
    public function indices(Request $request, IndicesDeReajuste $indices): JsonResponse
    {
        $this->exigirPermissao('recurringbilling.plans.manage', $request);

        return $this->responder(function () use ($indices): array {
            if (! $this->funcoes->ligada($this->empresa(), 'reajuste')) {
                throw new DomainException('Função desligada nesta empresa: reajuste pelo índice.');
            }
            try {
                array_map(fn (string $i) => $indices->atualizar($i), ['ipca', 'igpm']);
            } catch (\Throwable $e) {
                Log::warning('rb.indices: Banco Central não respondeu', ['erro' => $e->getMessage()]);
                throw new DomainException('O Banco Central não respondeu agora. Tente de novo em alguns minutos.');
            }

            return ['msg' => 'IPCA e IGP-M atualizados até '.Carbon::createFromFormat('!Y-m', $indices->ultimoMes() ?? now()->format('Y-m'))->format('m/Y').'.'];
        });
    }

    public function vencimento(Request $request, int $fatura, FaturaEmAberto $faturas): JsonResponse
    {
        $this->exigirPermissao('recurringbilling.invoices.charge', $request);
        $d = $request->validate(['vencimento' => 'required|date_format:Y-m-d']);

        return $this->responder(fn () => ['msg' => 'Vencimento mudou para '.$faturas->mudarVencimento($this->empresa(), $fatura, $d['vencimento'], (int) $request->user()?->getAuthIdentifier())
            ->vencimento->format('d/m/Y').'. O contrato segue no dia dele.']);
    }

    public function perda(Request $request, int $fatura, FaturaEncerrada $encerrada): JsonResponse
    {
        $this->exigirPermissao('recurringbilling.invoices.cancel', $request);
        $d = $request->validate(['motivo' => 'required|string|max:150']);

        return $this->responder(fn () => ['msg' => 'Fatura '.$encerrada->perder($this->empresa(), $fatura, $d['motivo'], (int) $request->user()?->getAuthIdentifier())->numero_documento.' dada como perda. Ela não conta como recebida.']);
    }

    public function devolver(Request $request, int $fatura, FaturaEncerrada $encerrada): JsonResponse
    {
        $this->exigirPermissao('recurringbilling.invoices.cancel', $request);
        $d = $request->validate(['valor_centavos' => 'required|integer|min:1|max:999999999', 'modo' => 'required|in:credito,dinheiro', 'motivo' => 'required|string|max:150', 'envio' => 'nullable|string|max:64']);

        return $this->responder(function () use ($encerrada, $fatura, $d, $request): array {
            $r = $encerrada->devolver($this->empresa(), $fatura, (int) $d['valor_centavos'], $d['modo'], $d['motivo'], (int) $request->user()?->getAuthIdentifier(), $d['envio'] ?? null);

            return ['msg' => ContratoDaMensalidade::reais($r['centavos']).($d['modo'] === 'dinheiro' ? ' em contas a pagar, no nome do cliente. O financeiro faz o pagamento.'
                : ($r['espera'] ? ' de crédito, que vale depois que outra pessoa aprovar.' : ' de crédito na próxima fatura.'))];
        });
    }

    /** Reajuste pelo índice do contrato: prévia, gravação com a soma vista, aprovação, recusa e desfazer. */
    public function reajuste(Request $request, ReajusteDosContratos $reajuste): JsonResponse
    {
        $this->exigirPermissao('recurringbilling.plans.manage', $request);
        $d = $request->validate(['contratos' => ['required', 'array', 'min:1', 'max:1000'], 'contratos.*' => ['integer', 'min:1'], 'baixar' => ['nullable', 'boolean'], 'soma' => ['nullable', 'integer', 'min:1']]);
        [$biz, $baixar] = [$this->empresa(), (bool) ($d['baixar'] ?? false)];

        return $this->responder(function () use ($reajuste, $biz, $baixar, $d, $request): array {
            if (! isset($d['soma'])) {
                return ['linhas' => $reajuste->previa($biz, $d['contratos'], $baixar)];
            }
            $r = $reajuste->aplicar($biz, $d['contratos'], (int) $d['soma'], $baixar, (int) $request->user()?->getAuthIdentifier());
            $n = $r['contratos'].($r['contratos'] === 1 ? ' contrato' : ' contratos');

            return ['msg' => $r['espera'] ? "Reajuste de {$n} esperando a aprovação de outra pessoa." : "Reajuste de {$n} vale da próxima fatura."];
        });
    }

    public function loteDoReajuste(Request $request, string $lote, string $acao, ReajusteDosContratos $reajuste): JsonResponse
    {
        $this->exigirPermissao('recurringbilling.plans.manage', $request);
        [$biz, $eu] = [$this->empresa(), (int) $request->user()?->getAuthIdentifier()];

        return $this->responder(fn () => ['msg' => match ($acao) {
            'aprovar' => $reajuste->aprovar($biz, $lote, $eu).' contrato(s) com o valor novo na próxima fatura.',
            'recusar' => $reajuste->recusar($biz, $lote, $eu).' contrato(s) ficam como estavam.',
            default => (fn (array $r) => $r['desfeitos'].' contrato(s) voltaram ao valor anterior.'.($r['ficaram'] > 0 ? ' '.$r['ficaram'].' já faturou ou mudou de valor, e ficou como está.' : ''))($reajuste->desfazer($biz, $lote, $eu)),
        }]);
    }

    public function cupom(Request $request): JsonResponse
    {
        $this->exigirPermissao('recurringbilling.plans.manage', $request);
        $biz = $this->empresa();
        if (is_string($request->input('codigo'))) {
            $request->merge(['codigo' => mb_strtoupper(trim($request->input('codigo')))]);
        }
        $d = $request->validate(['codigo' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9-]+$/', Rule::unique('rb_cupons', 'codigo')->where('business_id', $biz)],
            'percentual' => 'nullable|required_without:valor_centavos|numeric|min:0.01|max:100', 'valor_centavos' => 'nullable|integer|min:1', 'vezes' => 'nullable|integer|min:1|max:120',
            'valido_ate' => 'nullable|date_format:Y-m-d|after_or_equal:today', 'limite' => 'nullable|integer|min:1'],
            ['codigo.unique' => 'Já existe um cupom com esse código.', 'codigo.regex' => 'O código usa só letras, números e hífen.', 'percentual.required_without' => 'Informe o percentual ou o valor.']);

        return $this->responder(function () use ($biz, $d): array {
            if (! $this->funcoes->ligada($biz, 'cupom')) {
                throw new DomainException('Função desligada nesta empresa: cupom de desconto.');
            }
            Cupom::create($d + ['business_id' => $biz]);

            return ['msg' => "Cupom {$d['codigo']} criado."];
        });
    }

    /** Ninguém mais aplica o cupom. Quem já aplicou segue com o desconto. */
    public function encerrarCupom(Request $request, int $id): JsonResponse
    {
        $this->exigirPermissao('recurringbilling.plans.manage', $request);
        $cupom = Cupom::query()->where('business_id', $this->empresa())->findOrFail($id);

        return $this->responder(function () use ($cupom): array {
            $cupom->update(['valido_ate' => Carbon::yesterday()->toDateString()]);

            return ['msg' => "Cupom {$cupom->codigo} encerrado. Quem já aplicou segue com o desconto."];
        });
    }

    public function exportar(Request $request, string $o, PlanilhaDeContratos $planilha): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $this->exigirPermissao($o === 'faturas' ? 'recurringbilling.invoices.view' : 'recurringbilling.access', $request);
        $biz = $this->empresa();

        return response()->streamDownload(function () use ($planilha, $biz, $o): void {
            $s = fopen('php://output', 'wb');
            fwrite($s, "\xEF\xBB\xBF");
            foreach ($planilha->exportar($biz, $o) as $linha) {
                fputcsv($s, $linha, ';', '"', '');
            }
            fclose($s);
        }, $o.'-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function importar(Request $request, PlanilhaDeContratos $planilha): JsonResponse
    {
        $this->exigirPermissao('recurringbilling.subscriptions.manage', $request);
        $request->validate(['arquivo' => 'required|file|max:2048|mimes:csv,txt', 'gravar' => 'nullable|boolean'], ['arquivo.mimes' => 'Envie a planilha em CSV.']);
        $gravar = $request->boolean('gravar');

        return $this->responder(function () use ($request, $planilha, $gravar): array {
            $r = $planilha->importar($this->empresa(), (string) file_get_contents($request->file('arquivo')->getRealPath()), $gravar);
            if ($r['problema'] !== null) {
                throw new DomainException($r['problema']);
            }

            return ['msg' => $gravar ? "{$r['criadas']} contratos criados." : 'Conferido. Nada foi gravado ainda.', 'planilha' => $r];
        });
    }

    /** O contrato assinado fica em disco privado, fora da pasta pública, e só sai por esta rota. */
    public function anexar(Request $request, int $id): JsonResponse
    {
        $s = $this->contrato($id);
        Gate::authorize('update', $s);
        $request->validate(['arquivo' => 'required|file|max:10240|mimes:pdf,jpg,jpeg,png'], ['arquivo.mimes' => 'Envie PDF ou foto.', 'arquivo.max' => 'O arquivo passa de 10 MB.']);
        $arquivo = $request->file('arquivo');
        $caminho = $arquivo->store("contratos/{$s->business_id}/{$s->id}", 'local');
        $s->update(['metadata' => ['contrato_assinado' => ['caminho' => $caminho, 'nome' => mb_substr($arquivo->getClientOriginalName(), 0, 120), 'em' => now()->toDateTimeString(),
            'por' => (int) $request->user()?->getAuthIdentifier()]] + (array) $s->metadata]);

        return response()->json(['ok' => true, 'msg' => 'Contrato assinado guardado.']);
    }

    public function arquivo(Request $request, int $id): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $this->exigirPermissao('recurringbilling.access', $request);
        $a = $this->contrato($id)->metadata['contrato_assinado'] ?? null;
        abort_if($a === null || ! Storage::disk('local')->exists($a['caminho']), 404);

        return Storage::disk('local')->download($a['caminho'], $a['nome']);
    }

    /** @return list<string> */
    private function frasesDaTroca(array $r): array
    {
        $reais = ContratoDaMensalidade::reais(...);

        return array_filter([
            "A mensalidade passa de {$reais($r['antes'])} para {$reais($r['depois'])}, a partir da fatura de ".Carbon::parse($r['proxima_fatura'])->format('d/m/Y').'.',
            $r['acerto'] === 0 ? null : ($r['acerto'] > 0 ? 'Essa fatura cobra mais ' : 'Essa fatura abate ').$reais(abs($r['acerto']))." pelos {$r['dias_restantes']} dias que faltam de {$r['dias_do_ciclo']}.",
        ]);
    }

    private function feito(\Closure $acao, string $frase): string
    {
        $acao();

        return $frase;
    }

    /** @return list<string> */
    private function frasesDoDia(array $r): array
    {
        return array_filter([
            'A próxima cobrança passa de '.Carbon::parse($r['de'])->format('d/m/Y').' para '.Carbon::parse($r['para'])->format('d/m/Y').'.',
            $r['acerto'] === 0 ? null : ($r['acerto'] > 0 ? 'Ela cobra ' : 'Ela abate ').ContratoDaMensalidade::reais(abs($r['acerto'])).' por '.abs($r['dias']).' dias a '.($r['dias'] > 0 ? 'mais.' : 'menos.'),
            ! isset($r['desfaz']) ? null : ($r['desfaz'] > 0 ? 'A cobrança' : 'O abatimento').' de '.ContratoDaMensalidade::reais(abs($r['desfaz'])).' da troca anterior deixa de valer.',
        ]);
    }

    private function doContrato(int $biz, int $id, int $lancamento, \Closure $fazer, string $mensagem): string
    {
        if (! Lancamento::query()->where('business_id', $biz)->where('subscription_id', $id)->whereKey($lancamento)->exists()) {
            throw new DomainException('Lançamento não encontrado neste contrato.');
        }
        $fazer($lancamento);

        return $mensagem;
    }

    private function responder(\Closure $fazer): JsonResponse
    {
        try {
            return response()->json(['ok' => true] + $fazer());
        } catch (DomainException $e) {
            return response()->json(['ok' => false, 'msg' => $e->getMessage()], 422);
        }
    }

    private function catalogo(int $biz): array
    {
        $on = $this->funcoes->todas($biz);
        $dona = $biz === (int) config('officeimpresso.mensalidade_business_id', 0);

        return ['lista' => array_values(array_filter(array_map(fn ($f, $t) => $f === 'bloqueio' && ! $dona ? null : ['nome' => $f, 'texto' => $t, 'ligada' => $on[$f]],
            array_keys(FuncoesDaMensalidade::CATALOGO), FuncoesDaMensalidade::CATALOGO))),
            'parametros' => array_combine($p = array_keys(FuncoesDaMensalidade::PADROES), array_map(fn ($n) => $this->funcoes->parametro($biz, $n), $p))];
    }

    private function nome(int $biz, mixed $contato): ?string
    {
        return $contato === null ? null : DB::table('contacts')->where('business_id', $biz)->where('id', $contato)->value('name');
    }

    private function contrato(int $id): Subscription
    {
        return Subscription::query()->where('business_id', $this->empresa())->with('plan')->findOrFail($id);
    }

    private function empresa(): int
    {
        return (int) session('user.business_id');
    }

    private function pode(string $permissao): bool
    {
        $u = auth()->user();

        return $u !== null && ($u->can('superadmin') || $u->can($permissao));
    }
}
