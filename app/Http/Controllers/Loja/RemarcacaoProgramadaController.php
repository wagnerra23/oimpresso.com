<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\LojaException;
use App\Services\Loja\RemarcacaoProgramada;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Vestuario\Http\Controllers\RemarcacaoController;

/** Remarcação programada (`/loja/remarcacao-programada`). A permissão é a mesma de remarcar preço. Ver App\Services\Loja\RemarcacaoProgramada. */
class RemarcacaoProgramadaController extends Controller
{
    use TelaDaLoja;

    private const PERMISSOES = [RemarcacaoController::PERMISSAO, 'superadmin'];

    public function __construct(private readonly RemarcacaoProgramada $remarcacoes) {}

    public function index(Request $request): Response
    {
        $biz = $this->empresaCom($request, RemarcacaoProgramada::REGRA, self::PERMISSOES);

        return Inertia::render('Loja/RemarcacaoProgramada/Index', ['faixas' => $this->remarcacoes->faixas($biz), 'agenda' => $this->remarcacoes->agenda($biz), 'hoje' => today()->toDateString(),
            'sugestoes' => Inertia::defer(fn () => $this->remarcacoes->sugerir($biz))]);
    }

    public function faixas(Request $request): JsonResponse
    {
        $biz = $this->empresaCom($request, RemarcacaoProgramada::REGRA, self::PERMISSOES);
        $d = $request->validate(['faixas' => ['present', 'array', 'max:20'], 'faixas.*.dias' => ['required', 'integer', 'between:1,1000'], 'faixas.*.giro_ate' => ['required', 'numeric', 'between:0,100'], 'faixas.*.desconto' => ['required', 'numeric', 'between:1,90']],
            ['faixas.*.dias.*' => 'Dias na loja: de 1 a 1000.', 'faixas.*.giro_ate.*' => 'Vendeu até: de 0 a 100%.', 'faixas.*.desconto.*' => 'Desconto: de 1 a 90%.']);

        return $this->responder(function () use ($biz, $d) {
            $chaves = array_map(fn ($f) => (int) $f['dias'].'|'.round((float) $f['giro_ate'], 2), $d['faixas']);
            if (count($chaves) !== count(array_unique($chaves))) {
                throw new LojaException('Há duas faixas com os mesmos dias e o mesmo giro.');
            }
            $this->remarcacoes->salvarFaixas($biz, array_values($d['faixas']));

            return ['ok' => true];
        });
    }

    public function aprovar(Request $request): JsonResponse
    {
        $biz = $this->empresaCom($request, RemarcacaoProgramada::REGRA, self::PERMISSOES);
        $d = $request->validate(['nome' => ['required', 'string', 'max:80'], 'dia' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before:+1 year'],
            'pecas' => ['required', 'array', 'min:1', 'max:300'], 'pecas.*.product_id' => ['required', 'integer', 'distinct'], 'pecas.*.desconto' => ['required', 'numeric', 'between:1,90']],
            ['nome.required' => 'Dê um nome à remarcação.', 'dia.*' => 'Escolha um dia de hoje em diante.', 'pecas.required' => 'Escolha ao menos uma peça.', 'pecas.*.desconto.*' => 'Desconto: de 1 a 90%.']);

        return $this->responder(fn () => ['id' => $this->remarcacoes->aprovar($biz, (int) $request->user()?->id, trim($d['nome']), Carbon::parse($d['dia']),
            array_map('floatval', array_column($d['pecas'], 'desconto', 'product_id')))]);
    }

    public function cancelar(Request $request, int $id): JsonResponse
    {
        $biz = $this->empresaCom($request, RemarcacaoProgramada::REGRA, self::PERMISSOES);

        return $this->responder(function () use ($biz, $id) {
            $this->remarcacoes->cancelar($biz, $id);

            return ['ok' => true];
        });
    }
}
