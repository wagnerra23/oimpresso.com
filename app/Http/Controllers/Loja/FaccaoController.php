<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\EnvioUnico;
use App\Services\Loja\FaccaoDaLoja;
use App\Services\Loja\LojaDoUsuario;
use App\Utils\ModuleUtil;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Confecção própria e facção (`/loja/faccao`, chave `faccao`): ordem com a grade, tecido, retorno e mão de obra. */
class FaccaoController extends Controller
{
    use BuscaDePecas;
    use TelaDaLoja;

    public function __construct(private readonly FaccaoDaLoja $faccao, private readonly LojaDoUsuario $lojas) {}

    public function index(Request $request): Response
    {
        $biz = $this->exigir($request);
        $lojas = $this->lojas->lojas($biz);
        $ver = (int) ($request->validate(['ver' => ['nullable', 'integer']])['ver'] ?? 0);

        return Inertia::render('Loja/Faccao/Index', [
            'ordens' => $this->faccao->lista($biz, array_keys($lojas)),
            'aberta' => $ver === 0 ? null : $this->faccao->detalhe($biz, $ver, array_keys($lojas), (bool) $request->user()?->can('view_purchase_price')),
            'lojas' => $lojas,
            'situacoes' => FaccaoDaLoja::SITUACOES,
            // UC-VLOJ-755: a ficha técnica é da Fabricação. Sem ela no plano, ou sem a permissão, o link daria 403.
            'fichas' => ['noPlano' => $noPlano = (bool) app(ModuleUtil::class)->hasThePermissionInSubscription($biz, 'manufacturing_module'),
                'url' => $noPlano && $request->user()?->can('manufacturing.access_recipe') ? '/manufacturing/recipe' : null],
            'faccoes' => DB::table('contacts')->where('business_id', $biz)->whereIn('type', ['supplier', 'both'])->whereNull('deleted_at')->where('contact_status', 'active')->orderBy('name')->limit(1000)
                ->get(['id', 'name', 'supplier_business_name'])->map(fn (object $c) => ['id' => (int) $c->id, 'nome' => (string) ($c->supplier_business_name ?: $c->name)])->all(),
        ]);
    }

    public function pecas(Request $request): JsonResponse
    {
        return response()->json($this->achadas($this->exigir($request), $this->texto($request, 'term')));
    }

    public function grade(Request $request, int $produto): JsonResponse
    {
        return response()->json($this->faccao->grade($this->exigir($request), $produto));
    }

    public function criar(Request $request): JsonResponse
    {
        $biz = $this->exigir($request);
        $d = $request->validate(['location_id' => ['required', Rule::in($this->minhasLojas($biz))],
            'contact_id' => ['required', 'integer', Rule::exists('contacts', 'id')->where('business_id', $biz)->whereIn('type', ['supplier', 'both'])->whereNull('deleted_at')],
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('business_id', $biz)], 'prazo' => ['nullable', 'date_format:Y-m-d'], 'observacao' => ['nullable', 'string', 'max:500'], 'sem_ficha' => ['nullable', 'boolean'],
            'grade' => ['required', 'array', 'max:200'], 'grade.*.variation_id' => ['required', 'integer', 'distinct'], 'grade.*.quantidade' => ['required', 'integer', 'min:0', 'max:99999'], 'grade.*.mao_de_obra' => ['required', 'numeric', 'min:0', 'max:9999']],
            ['contact_id.*' => 'Escolha a facção (um fornecedor).', 'product_id.*' => 'Escolha a peça.', 'location_id.*' => LojaDoUsuario::MENSAGEM]);
        $grade = [];
        foreach ($d['grade'] as $g) {
            $grade[(int) $g['variation_id']] = ['quantidade' => (float) $g['quantidade'], 'mao_de_obra' => round((float) $g['mao_de_obra'], 4)];
        }

        return app(EnvioUnico::class)->rodar($request, 'faccao.criar', fn () => $this->responder(fn () => ['id' => $this->faccao->criar($biz, ['location_id' => (int) $d['location_id'], 'contact_id' => (int) $d['contact_id'], 'product_id' => (int) $d['product_id'],
            'prazo' => $d['prazo'] ?? null, 'observacao' => $d['observacao'] ?? null], $grade, (int) $request->user()?->id, (bool) ($d['sem_ficha'] ?? false))]));
    }

    public function enviar(Request $request, int $ordem): JsonResponse
    {
        $biz = $this->minha($request, $ordem);
        $d = $request->validate(['materiais' => ['nullable', 'array'], 'materiais.*.variation_id' => ['required', 'integer'], 'materiais.*.quantidade' => ['required', 'numeric', 'gt:0', 'max:999999']]);

        return $this->responder(function () use ($biz, $ordem, $d, $request) {
            $this->faccao->enviar($biz, $ordem, array_map('floatval', array_column($d['materiais'] ?? [], 'quantidade', 'variation_id')), (int) $request->user()?->id);

            return ['ok' => true];
        });
    }

    public function retorno(Request $request, int $ordem): JsonResponse
    {
        $biz = $this->minha($request, $ordem);
        $d = $request->validate(['chave' => ['required', 'string', 'max:64'], 'vencimento' => ['nullable', 'date_format:Y-m-d'], 'pecas' => ['required', 'array', 'max:200'], 'pecas.*.item_id' => ['required', 'integer', 'distinct'],
            'pecas.*.boas' => ['required', 'integer', 'min:0'], 'pecas.*.perdidas' => ['required', 'integer', 'min:0']]);
        $pecas = [];
        foreach ($d['pecas'] as $p) {
            $pecas[(int) $p['item_id']] = ['boas' => (float) $p['boas'], 'perdidas' => (float) $p['perdidas']];
        }

        return $this->responder(fn () => $this->faccao->retornar($biz, $ordem, $pecas, $d['vencimento'] ?? null, $d['chave'], (int) $request->user()?->id));
    }

    public function cancelar(Request $request, int $ordem): JsonResponse
    {
        $biz = $this->minha($request, $ordem);

        return $this->responder(function () use ($biz, $ordem) {
            $this->faccao->cancelar($biz, $ordem);

            return ['ok' => true];
        });
    }

    /** Ordem da empresa numa loja da pessoa; fora disso, 404. */
    private function minha(Request $request, int $ordem): int
    {
        $biz = $this->exigir($request);
        abort_unless(DB::table('loja_faccao_ordens')->where('business_id', $biz)->where('id', $ordem)->whereIn('location_id', $this->minhasLojas($biz))->exists(), 404);

        return $biz;
    }

    private function exigir(Request $request): int
    {
        return $this->empresaCom($request, FaccaoDaLoja::CHAVE, ['manufacturing.access_production']);
    }
}
