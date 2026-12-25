<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\EnvioUnico;
use App\Services\Loja\AjustesDaLoja;
use App\Services\Loja\PedidosDaLoja;
use App\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

/** Ajuste e bainha (/loja/ajustes), UC-VLOJ-358 a 362. Chave `ajuste_de_peca`, desligada: 404. Quem vende usa. */
class AjustesController extends Controller
{
    use TelaDaLoja;

    private const PERMISSOES = ['sell.create', 'direct_sell.access'];

    public function __construct(private readonly AjustesDaLoja $ajustes) {}

    public function index(Request $request): Response
    {
        [$biz, $lojas] = $this->entrada($request);
        $f = $request->validate(['situacao' => ['nullable', 'string', 'max:15'], 'venda' => ['nullable', 'integer'], 'numero' => ['nullable', 'string', 'max:60']]);
        $situacao = in_array($f['situacao'] ?? '', ['costureira', 'pronto', 'entregue'], true) ? $f['situacao'] : 'costureira';
        $numero = trim((string) ($f['numero'] ?? ''));

        return Inertia::render('Loja/Ajustes/Index', [
            'situacao' => $situacao,
            'contagem' => $this->ajustes->contagem($biz, $lojas),
            'ajustes' => $this->ajustes->lista($biz, $lojas, $situacao),
            'venda' => ! empty($f['venda']) || $numero !== '' ? $this->ajustes->daVenda($biz, $lojas, empty($f['venda']) ? null : (int) $f['venda'], $numero) : null,
            'procurou' => ! empty($f['venda']) || $numero !== '',
            'servicos' => collect($this->ajustes->servicos($biz))->map(fn (array $s, int $id) => ['id' => $id] + $s)->values()->all(),
            'costureiras' => collect(User::forDropdown($biz, false))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => trim((string) $nome)])->values()->all(),
            'formas' => array_diff_key(PedidosDaLoja::FORMAS, ['credito' => 1]),
            'hoje' => Carbon::today()->toDateString(),
        ]);
    }

    public function mandar(Request $request): JsonResponse
    {
        [$biz, $lojas] = $this->entrada($request);
        $d = $request->validate(['linha' => ['required', 'integer'], 'o_que' => ['required', 'string', 'min:3', 'max:500'], 'prazo' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'costureira_id' => ['nullable', 'integer'], 'costureira' => ['nullable', 'string', 'max:120'], 'servico_id' => ['nullable', 'integer'], 'valor' => ['nullable', 'numeric', 'min:0', 'max:9999']],
            ['o_que.required' => 'Escreva o que fazer na peça.', 'prazo.after_or_equal' => 'O prazo não pode ser antes de hoje.']);

        return app(EnvioUnico::class)->rodar($request, 'ajuste.mandar', fn () => $this->responder(fn () => ['id' => $this->ajustes->mandar($biz, $lojas, $d, (int) $request->user()?->id)]));
    }

    public function situacao(Request $request, int $id): JsonResponse
    {
        [$biz, $lojas] = $this->entrada($request);
        $pronto = $request->validate(['pronto' => ['required', 'boolean']])['pronto'];

        return $this->responder(function () use ($biz, $lojas, $id, $pronto) {
            $this->ajustes->pronto($biz, $lojas, $id, (bool) $pronto);

            return ['ok' => true];
        });
    }

    public function entregar(Request $request, int $id): JsonResponse
    {
        [$biz, $lojas] = $this->entrada($request);
        $forma = (string) ($request->validate(['forma' => ['nullable', Rule::in(array_keys(PedidosDaLoja::FORMAS))]])['forma'] ?? 'dinheiro');

        return $this->responder(fn () => $this->ajustes->entregar($biz, $lojas, $id, $forma, (int) $request->user()?->id));
    }

    /** Papel da costureira, em bobina de 80 mm: vai preso na peça. Sem preço. */
    public function papel(Request $request, int $id): View
    {
        [$biz, $lojas] = $this->entrada($request);
        $ordem = collect(['costureira', 'pronto', 'entregue'])->flatMap(fn (string $s) => $this->ajustes->lista($biz, $lojas, $s))->firstWhere('id', $id);
        abort_if($ordem === null, 404);

        return view('vendas.ajuste_da_costureira', ['o' => $ordem, 'empresa' => (string) DB::table('business')->where('id', $biz)->value('name')]);
    }

    /** @return array{0: int, 1: list<int>} */
    private function entrada(Request $request): array
    {
        $biz = $this->empresaCom($request, 'ajuste_de_peca', self::PERMISSOES);

        return [$biz, $this->minhasLojas($biz)];
    }
}
