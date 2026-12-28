<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\FranqueadosDaRede;
use App\Services\Loja\LojaDoUsuario;
use App\Services\Loja\PedidoDoFranqueado;
use App\Services\Loja\RoyaltiesDoMes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Franquias (`/loja/franquias`, chave `franquia`, UC-VLOJ-688 a 697).
 *
 * A rede (`business_settings.access` e todas as lojas) cadastra, aprova, manda e fecha o mês. O franqueado é a pessoa que tem
 * todas as lojas dele: vê a conta do mês com `purchase_n_sell_report.view` e pede mercadoria com `purchase.create`. Franqueado
 * que a pessoa não pode ver responde 404, como se não existisse.
 */
class FranquiasController extends Controller
{
    use BuscaDePecas, TelaDaLoja;

    private const PEDE = 'purchase.create';

    private const VE_A_CONTA = 'purchase_n_sell_report.view';

    public function __construct(private readonly FranqueadosDaRede $franqueados, private readonly RoyaltiesDoMes $royalties, private readonly PedidoDoFranqueado $pedidos, private readonly LojaDoUsuario $lojas) {}

    public function index(Request $request): Response
    {
        [$biz, $rede, $visiveis] = $this->entrada($request);
        $f = $request->validate(['mes' => ['nullable', 'date_format:Y-m'], 'ver' => ['nullable', 'integer']]);
        $mes = $f['mes'] ?? now()->subMonthNoOverflow()->format('Y-m');
        $conta = $rede || (bool) $request->user()?->can(self::VE_A_CONTA);
        $lista = $this->franqueados->lista($biz, $visiveis);
        $aberto = null;
        if (! empty($f['ver'])) {
            abort_unless(in_array((int) $this->pedidos->pedido($biz, (int) $f['ver'])->franqueado_id, $visiveis, true), 404);
            $aberto = $this->pedidos->detalhe($biz, (int) $f['ver'], $rede);
        }

        return Inertia::render('Loja/Franquias/Index', [
            'rede' => $rede, 'mes' => $mes, 'mesAtual' => now()->format('Y-m'), 'hoje' => now()->toDateString(),
            // Contrato e mínimo são do dono da loja, não de quem só faz pedido.
            'franqueados' => $conta ? $lista : array_map(fn (array $x) => array_intersect_key($x, array_flip(['id', 'nome', 'lojas', 'de_fora'])), $lista),
            'contas' => $conta ? $this->royalties->doMes($biz, $lista, $mes) : null, 'fundoDoAno' => $conta ? $this->royalties->fundoDoAno($biz, $visiveis, substr($mes, 0, 4)) : null,
            'pedidos' => $this->pedidos->lista($biz, $visiveis), 'aberto' => $aberto, 'situacoes' => PedidoDoFranqueado::SITUACOES,
            'lojas' => $rede ? (object) $this->lojas->lojas($biz) : (object) [], 'tabelas' => $rede ? (object) DB::table('selling_price_groups')->where('business_id', $biz)->whereNull('deleted_at')->where('is_active', 1)->orderBy('name')->pluck('name', 'id')->all() : (object) [],
            'podePedir' => (bool) $request->user()?->can(self::PEDE),
        ]);
    }

    public function salvar(Request $request, ?int $franqueado = null): JsonResponse
    {
        $biz = $this->daRede($request);
        $d = $request->validate([
            'contact_id' => ['required', 'integer'], 'lojas' => ['present', 'array', 'max:200'], 'lojas.*' => ['integer', 'distinct', Rule::in($this->minhasLojas($biz))], 'de_fora' => ['required', 'boolean'],
            'royalties_pct' => ['required', 'numeric', 'between:0,100', 'decimal:0,2'], 'fundo_pct' => ['required', 'numeric', 'between:0,100', 'decimal:0,2'], 'minimo' => ['required', 'numeric', 'between:0,99999999', 'decimal:0,2'],
            'dia_vencimento' => ['required', 'integer', 'between:1,28'], 'tabela' => ['nullable', 'integer'], 'inicio' => ['required', 'date_format:Y-m-d'], 'fim' => ['nullable', 'date_format:Y-m-d'],
        ], ['contact_id.*' => 'Escolha o franqueado no cadastro de clientes.', 'royalties_pct.*' => 'Royalties: use de 0 a 100, com até 2 casas.', 'fundo_pct.*' => 'Fundo de propaganda: use de 0 a 100, com até 2 casas.',
            'minimo.*' => 'Confira o mínimo por mês.', 'dia_vencimento.*' => 'O dia de vencer vai de 1 a 28.', 'inicio.*' => 'Informe quando o contrato começa.', 'fim.*' => 'Confira quando o contrato acaba.']);

        return $this->responder(fn () => ['id' => $this->franqueados->salvar($biz, $franqueado, ['contact_id' => (int) $d['contact_id'], 'lojas' => array_values(array_map('intval', $d['lojas'])), 'de_fora' => (bool) $d['de_fora'],
            'royalties_pct' => (float) $d['royalties_pct'], 'fundo_pct' => (float) $d['fundo_pct'], 'minimo' => (float) $d['minimo'], 'dia_vencimento' => (int) $d['dia_vencimento'], 'tabela' => isset($d['tabela']) ? (int) $d['tabela'] : null,
            'inicio' => $d['inicio'], 'fim' => $d['fim'] ?? null], (int) $request->user()?->id)]);
    }

    public function clientes(Request $request): JsonResponse
    {
        $biz = $this->daRede($request);
        $q = addcslashes($this->texto($request, 'q'), '%_\\');

        return response()->json(['revendedores' => mb_strlen($q) < 2 ? [] : DB::table('contacts')->where('business_id', $biz)->whereIn('type', ['customer', 'both'])->where('is_default', 0)->whereNull('deleted_at')
            ->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('supplier_business_name', 'like', "%{$q}%")->orWhere('contact_id', 'like', "%{$q}%"))->orderBy('name')->limit(20)->get(['id', 'name'])
            ->map(fn ($c) => ['id' => (int) $c->id, 'nome' => (string) $c->name])->all()]);
    }

    public function relatorio(Request $request, int $franqueado): JsonResponse
    {
        $biz = $this->daRede($request);
        $d = $request->validate(['mes' => ['required', 'date_format:Y-m'], 'arquivo' => ['nullable', 'file', 'max:5120', 'extensions:csv,txt,xlsx,xls'], 'vendas' => ['required_without:arquivo', 'nullable', 'numeric', 'between:0,999999999', 'decimal:0,2'], 'devolucoes' => ['nullable', 'numeric', 'between:0,999999999', 'decimal:0,2']],
            ['vendas.*' => 'Informe quanto a loja vendeu no mês.', 'arquivo.*' => 'Envie uma planilha ou CSV de até 5 MB.']);
        $this->franqueados->um($biz, $franqueado);
        $quem = (int) $request->user()?->id;

        return $this->responder(function () use ($biz, $franqueado, $d, $quem) {
            if (isset($d['arquivo'])) {
                return $this->royalties->importar($biz, $franqueado, $d['mes'], $d['arquivo'], $quem);
            }
            $this->royalties->relatorio($biz, $franqueado, $d['mes'], (float) $d['vendas'], (float) ($d['devolucoes'] ?? 0), 'digitado', $quem);

            return ['ok' => true];
        });
    }

    public function fechar(Request $request, int $franqueado): JsonResponse
    {
        $biz = $this->daRede($request);
        $d = $request->validate(['mes' => ['required', 'date_format:Y-m']]);

        return $this->responder(fn () => ['id' => $this->royalties->fechar($biz, $franqueado, $d['mes'], (int) $request->user()?->id)]);
    }

    public function desfazer(Request $request, int $fechamento): JsonResponse
    {
        $biz = $this->daRede($request);
        $d = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:200']], ['motivo.*' => 'Diga por que está desfazendo.']);

        return $this->fazer(fn () => $this->royalties->desfazer($biz, $fechamento, $d['motivo'], (int) $request->user()?->id));
    }

    public function pecas(Request $request): JsonResponse
    {
        [$biz] = $this->quePede($request);

        return response()->json($this->achadas($biz, $this->texto($request, 'term')));
    }

    public function grade(Request $request, int $franqueado, int $produto): JsonResponse
    {
        [$biz, , $visiveis] = $this->quePede($request);
        abort_unless(in_array($franqueado, $visiveis, true), 404);

        return response()->json($this->pedidos->grade($biz, $franqueado, $produto), 200, [], JSON_PRESERVE_ZERO_FRACTION);
    }

    public function pedir(Request $request): JsonResponse
    {
        [$biz, , $visiveis] = $this->quePede($request);
        $d = $request->validate(['franqueado_id' => ['required', Rule::in($visiveis)], 'destino_id' => ['nullable', 'integer'], 'observacao' => ['nullable', 'string', 'max:500'], 'chave' => ['required', 'string', 'min:8', 'max:64'],
            'itens' => ['required', 'array', 'min:1', 'max:500'], 'itens.*.variation_id' => ['required', 'integer', 'distinct'], 'itens.*.quantidade' => ['required', 'integer', 'between:1,99999']],
            ['itens.required' => 'Escolha ao menos uma peça.', 'itens.*.quantidade.*' => 'Confira as quantidades.', 'itens.*.variation_id.distinct' => 'A mesma peça aparece duas vezes: junte as quantidades.', 'franqueado_id.*' => 'Escolha o franqueado.']);

        return $this->responder(fn () => ['id' => $this->pedidos->criar($biz, (int) $d['franqueado_id'], isset($d['destino_id']) ? (int) $d['destino_id'] : null,
            array_map(fn (array $i) => ['variation_id' => (int) $i['variation_id'], 'quantidade' => (float) $i['quantidade']], array_values($d['itens'])), $d['observacao'] ?? null, $d['chave'], (int) $request->user()?->id)]);
    }

    public function aprovar(Request $request, int $pedido): JsonResponse
    {
        $biz = $this->daRede($request);
        $q = $this->quantidades($request);

        return $this->fazer(fn () => $this->pedidos->aprovar($biz, $pedido, $q, (int) $request->user()?->id));
    }

    public function separar(Request $request, int $pedido): JsonResponse
    {
        $biz = $this->daRede($request);
        $d = $request->validate(['origem_id' => ['required', Rule::in($this->minhasLojas($biz))]], ['origem_id.*' => 'Escolha de que loja sai a mercadoria.']);
        $q = $this->quantidades($request);

        return $this->fazer(fn () => $this->pedidos->separar($biz, $pedido, (int) $d['origem_id'], $q, (int) $request->user()?->id));
    }

    public function concluir(Request $request, int $pedido): JsonResponse
    {
        $biz = $this->daRede($request);
        $d = $request->validate(['vencimento' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today']], ['vencimento.*' => 'O vencimento não pode ser antes de hoje.']);

        return $this->responder(fn () => $this->pedidos->concluir($biz, $pedido, $d['vencimento'] ?? null, (int) $request->user()?->id));
    }

    public function encerrar(Request $request, int $pedido): JsonResponse
    {
        [$biz, $rede, $visiveis] = $this->entrada($request);
        abort_unless(in_array((int) $this->pedidos->pedido($biz, $pedido)->franqueado_id, $visiveis, true), 404);
        abort_unless($rede || (bool) $request->user()?->can(self::PEDE), 403);
        $d = $request->validate(['motivo' => [$rede ? 'required' : 'nullable', 'string', 'min:3', 'max:200']], ['motivo.*' => 'Diga por que está recusando.']);

        return $this->fazer(fn () => $this->pedidos->encerrar($biz, $pedido, $rede, $d['motivo'] ?? null));
    }

    /** @return array<int, float> */
    private function quantidades(Request $request): array
    {
        $d = $request->validate(['itens' => ['required', 'array', 'max:500'], 'itens.*.id' => ['required', 'integer', 'distinct'], 'itens.*.quantidade' => ['required', 'numeric', 'between:0,99999']], ['itens.*' => 'Confira as quantidades.']);

        return array_map('floatval', array_column($d['itens'], 'quantidade', 'id'));
    }

    private function fazer(callable $acao): JsonResponse
    {
        return $this->responder(function () use ($acao) {
            $acao();

            return ['ok' => true];
        });
    }

    /** @return array{0: int, 1: bool, 2: list<int>} empresa, é da rede?, franqueados que enxerga */
    private function entrada(Request $request): array
    {
        $biz = $this->empresaCom($request, FranqueadosDaRede::CHAVE, FranqueadosDaRede::PERMISSOES);
        $u = $request->user();

        // Quem não é da rede nem de um franqueado abre a tela vazia (o item do menu não leva a erro) e não alcança nada.
        return [$biz, $this->franqueados->ehDaRede($u, $biz), $this->franqueados->visiveis($u, $biz)];
    }

    /** @return array{0: int, 1: bool, 2: list<int>} */
    private function quePede(Request $request): array
    {
        $e = $this->entrada($request);
        abort_unless((bool) $request->user()?->can(self::PEDE), 403);

        return $e;
    }

    private function daRede(Request $request): int
    {
        [$biz, $rede] = $this->entrada($request);
        abort_unless($rede, 403);

        return $biz;
    }
}
