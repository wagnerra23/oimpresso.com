<?php

declare(strict_types=1);

namespace Modules\Crm\Http\Controllers\Vendas;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Crm\Services\Vendas\AjustesDeVendas;
use Modules\Crm\Services\Vendas\NegocioService;
use Modules\Crm\Services\Vendas\OfertaPdf;
use Modules\Crm\Services\Vendas\OfertaService;
use Modules\Crm\Services\Vendas\RecursosDeVendas;

/** Montar, aprovar e mandar a proposta (US-CRM-104 a US-CRM-106). Função `proposta_com_itens`. */
class OfertaController extends VendasController
{
    public function __construct(private readonly OfertaService $ofertas, private readonly RecursosDeVendas $recursos) {}

    public function form(Request $request, int $id, ?int $oferta = null): Response
    {
        $biz = $this->empresa('crm.funil.editar', 'proposta_com_itens');
        $d = $this->negocio($biz, $id);
        $o = $oferta !== null ? $this->ofertas->paraEditar($biz, $id, $oferta) : null;
        abort_if($oferta !== null && $o === null, 404);
        $l = app(AjustesDeVendas::class)->ler($biz, 'desconto');
        // Começar de uma proposta que já foi feita: só as dos negócios que esta pessoa pode ver.
        $donos = $this->donos($biz);
        $feitas = DB::table('crm_ofertas as o')->join('crm_deals as n', 'n.id', '=', 'o.deal_id')->where('o.business_id', $biz)->where('n.business_id', $biz)->whereNull('n.deleted_at')->where('o.situacao', '!=', 'substituida')
            ->when($donos !== null, fn ($q) => $q->whereIn('n.owner_user_id', $donos ?: [0]));
        $de = $o === null && ctype_digit($this->texto($request, 'de')) ? (clone $feitas)->where('o.id', (int) $this->texto($request, 'de'))->first(['o.id', 'o.deal_id']) : null;
        $modelo = $de !== null ? $this->ofertas->paraEditar($biz, (int) $de->deal_id, (int) $de->id) : null;

        return Inertia::render('Crm/Proposta/Index', [
            'negocio' => ['id' => $id, 'titulo' => (string) $d->titulo, 'contato' => DB::table('contacts')->where('business_id', $biz)->where('id', $d->contact_id)->value('name'), 'uso' => DB::table('crm_funis')->where('business_id', $biz)->where('id', $d->funil_id)->value('uso') ?? 'venda'],
            'proposta' => $o, 'modelo' => $modelo !== null ? ['de' => (int) $de->id, 'texto' => $modelo['texto'], 'comparativo' => $modelo['comparativo'], 'opcoes' => $modelo['opcoes']] : null,
            'anteriores' => $o === null ? $feitas->orderByDesc('o.id')->limit(30)->get(['o.id', 'o.numero', 'o.titulo'])->map(fn ($a) => ['value' => (string) $a->id, 'label' => "{$a->titulo} (nº {$a->numero})"])->all() : [],
            'tabela' => DB::table('crm_tabela_precos')->where('business_id', $biz)->where('ativo', true)->orderBy('tipo')->orderBy('nome')->get(['id', 'nome', 'tipo', 'preco', 'horas'])->map(fn ($t) => ['id' => (int) $t->id, 'nome' => $t->nome, 'tipo' => $t->tipo, 'preco' => (float) $t->preco, 'horas' => $t->horas !== null ? (int) $t->horas : null])->all(),
            'so_tabela' => $this->recursos->ligado($biz, 'tabela_de_precos'),
            'limite_desconto' => $this->recursos->ligado($biz, 'aprovar_desconto') ? (float) $l['limite'] : null,
            'ia' => $this->recursos->ligado($biz, 'ajuda_da_ia'),
        ]);
    }

    public function salvar(Request $request, int $id, ?int $oferta = null): RedirectResponse|JsonResponse
    {
        $biz = $this->empresa('crm.funil.editar', 'proposta_com_itens');
        $this->negocio($biz, $id);
        $d = $request->validate([
            'edicao' => [Rule::requiredIf($oferta !== null), 'nullable', 'integer', 'min:0'], 'titulo' => ['required', 'string', 'max:191'], 'texto' => ['nullable', 'string', 'max:10000'], 'valida_ate' => ['required', 'date'], 'opcoes' => ['required', 'array', 'min:1', 'max:3'], 'opcoes.*.nome' => ['nullable', 'string', 'max:80'],
            'opcoes.*.itens' => ['required', 'array', 'min:1', 'max:60'], 'opcoes.*.itens.*.tabela_id' => ['nullable', 'integer'], 'opcoes.*.itens.*.descricao' => ['nullable', 'string', 'max:191'], 'opcoes.*.itens.*.tipo' => ['nullable', Rule::in(['mensal', 'unico'])],
            'opcoes.*.itens.*.loja' => ['nullable', 'string', 'max:120'], 'opcoes.*.itens.*.quantidade' => ['required', 'numeric', 'gt:0', 'max:999999'], 'opcoes.*.itens.*.preco' => ['nullable', 'numeric', 'min:0', 'max:99999999'], 'opcoes.*.itens.*.desconto_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'opcoes.*.itens.*.horas' => ['nullable', 'integer', 'min:0', 'max:9999'], 'comparativo' => ['nullable', 'array', 'max:20'], 'comparativo.*.item' => ['required', 'string', 'max:120'], 'comparativo.*.hoje' => ['nullable', 'string', 'max:200'], 'comparativo.*.depois' => ['nullable', 'string', 'max:200'],
        ], ['edicao.required' => 'Atualize a tela e confira a proposta antes de salvar.']);

        return $this->tentar(function () use ($biz, $id, $oferta, $d) {
            $novo = $this->ofertas->salvar($biz, $id, $oferta, $d, (int) $this->pessoa()->id);
            $espera = DB::table('crm_ofertas')->where('id', $novo)->value('situacao') === 'aprovacao';

            $feito = $espera ? 'Proposta salva. O desconto espera aprovação.' : 'Proposta salva.';

            return $this->porIntegracao() ? ['message' => $feito, 'id' => $novo] : redirect("/crm/negocios/{$id}")->with('success', $feito);
        }, '');
    }

    /** Devolve o link e o texto pronto. O vendedor é quem manda. */
    public function link(int $id): JsonResponse
    {
        $biz = $this->daOferta($id, 'crm.funil.editar');
        try {
            return response()->json(DB::transaction(function () use ($biz, $id) {
                $o = DB::table('crm_ofertas')->where('business_id', $biz)->where('id', $id)->first(['deal_id', 'enviada_em', 'opcoes']);
                $link = $this->ofertas->link($biz, $id, (int) $this->pessoa()->id);
                if ($o->enviada_em === null) { // só na primeira vez: outro link da mesma proposta não mexe no negócio
                    $emJogo = DB::table('crm_ofertas')->where('business_id', $biz)->where('deal_id', $o->deal_id)->whereNotIn('situacao', ['substituida', 'cancelada', 'recusada'])->count();
                    $valor = $emJogo === 1 ? (float) (((array) json_decode((string) $o->opcoes, true))[0]['valor_do_negocio'] ?? 0) : 0.0;
                    app(NegocioService::class)->propostaMandada($biz, (int) $o->deal_id, $valor, (int) $this->pessoa()->id);
                }

                return $link;
            }));
        } catch (\DomainException $e) {
            return response()->json(['success' => false, 'msg' => $e->getMessage()], 422);
        }
    }

    public function aprovar(Request $request, int $id): RedirectResponse|JsonResponse
    {
        $biz = $this->daOferta($id, 'crm.vendas.gerir');
        $x = $request->validate(['aprova' => ['required', 'boolean'], 'comentario' => ['nullable', 'string', 'max:500']]);

        return $this->tentar(function () use ($biz, $id, $x) {
            $this->ofertas->aprovar($biz, $id, (bool) $x['aprova'], $x['comentario'] ?? null, $this->pessoa());
        }, $x['aprova'] ? 'Desconto aprovado.' : 'Proposta devolvida ao vendedor.');
    }

    /** O cliente aceitou fora do link; a equipe registra quem aceitou e por onde. */
    public function aceite(Request $request, int $id): RedirectResponse|JsonResponse
    {
        $biz = $this->daOferta($id, 'crm.funil.editar');
        $x = $request->validate(['opcao' => ['required', 'integer', 'min:1', 'max:3'], 'nome' => ['required', 'string', 'min:3', 'max:60'], 'como' => ['required', Rule::in(array_keys(OfertaService::COMO))]]);

        return $this->tentar(function () use ($biz, $id, $x) {
            $this->ofertas->registrarAceite($biz, $id, (int) $x['opcao'], $x['nome'], $x['como'], $this->pessoa());
        }, 'Aceite registrado.');
    }

    public function cancelar(Request $request, int $id): RedirectResponse|JsonResponse
    {
        $biz = $this->daOferta($id, 'crm.funil.editar');
        $x = $request->validate(['motivo' => ['nullable', 'string', 'max:500']]);

        return $this->tentar(function () use ($biz, $id, $x) {
            $this->ofertas->cancelar($biz, $id, $x['motivo'] ?? null, (int) $this->pessoa()->id);
        }, 'Proposta cancelada.');
    }

    public function pdf(int $id): \Symfony\Component\HttpFoundation\Response
    {
        $biz = $this->daOferta($id, 'crm.funil.ver');

        return OfertaPdf::gerar($this->ofertas->documentoDa($biz, $id) ?? abort(404));
    }

    private function daOferta(int $id, string $permissao): int
    {
        $biz = $this->empresa($permissao, 'proposta_com_itens');
        $deal = DB::table('crm_ofertas')->where('business_id', $biz)->where('id', $id)->value('deal_id');
        abort_if($deal === null, 404);
        $this->negocio($biz, (int) $deal);

        return $biz;
    }
}
