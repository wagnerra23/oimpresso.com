<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\ColecaoDaPeca;
use App\Services\Loja\DesempenhoDaColecao;
use App\Services\Loja\LojaDoUsuario;
use App\Services\Loja\RegrasDaLoja;
use App\Services\Loja\Remanejamento;
use App\Utils\ModuleUtil;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Vestuario\Http\Controllers\RemarcacaoController;
use Modules\Vestuario\Services\VestuarioSettingsResolver;

/**
 * Desempenho da coleção, remanejamento entre lojas e recolhimento da coleção: uma tela, três abas. Só lê; a
 * transferência é gravada por POST /stock-transfers, como pendente.
 *
 * Cada aba depende da chave da empresa e da permissão de quem abre; sem nenhuma aba, 404 (chave) ou 403 (permissão).
 * Tier 0: empresa da sessão e só as lojas do usuário.
 */
class ColecaoController extends Controller
{
    public function __construct(
        private readonly RegrasDaLoja $regras,
        private readonly ColecaoDaPeca $colecao,
        private readonly LojaDoUsuario $lojas,
    ) {}

    public function index(Request $request, DesempenhoDaColecao $desempenho, Remanejamento $remanejamento): Response
    {
        $biz = (int) $request->session()->get('user.business_id');
        $abas = $this->abas($biz);
        $f = $request->validate([
            'aba' => ['nullable', 'string', 'max:20'],
            'colecao' => ['nullable', 'string', 'max:60'],
            'loja' => ['nullable', 'integer'],
            'dias' => ['nullable', 'integer', 'between:1,730'],
            'giro' => ['nullable', 'numeric', 'between:0,100'],
            'periodo' => ['nullable', 'integer', 'between:1,365'],
            'destino' => ['nullable', 'integer'],
        ]);
        $aba = in_array($f['aba'] ?? '', $abas, true) ? $f['aba'] : $abas[0];
        $colecao = trim((string) ($f['colecao'] ?? '')) ?: null;
        $ativas = $this->lojas->lojas($biz);
        // O relatório conta também a loja fechada, que recebeu e vendeu; transferência só entre lojas abertas.
        $todas = $this->lojas->lojas($biz, false);
        $loja = isset($f['loja']) && isset($todas[(int) $f['loja']]) ? (int) $f['loja'] : null;
        $destino = isset($f['destino']) && isset($ativas[(int) $f['destino']]) ? (int) $f['destino'] : null;
        $filtros = [
            'colecao' => $colecao ?? '', 'loja' => $loja, 'destino' => $destino,
            'dias' => (int) ($f['dias'] ?? DesempenhoDaColecao::DIAS_PADRAO), 'giro' => (float) ($f['giro'] ?? DesempenhoDaColecao::GIRO_PADRAO),
            'periodo' => (int) ($f['periodo'] ?? Remanejamento::DIAS_PADRAO),
        ];

        $semCusto = app(\App\Services\Estoque\CustoSoParaQuemVe::class)->ve($biz) ? [] : ['custo'];

        return Inertia::render('Loja/Colecao/Index', [
            'aba' => $aba, 'abas' => $abas, 'filtros' => $filtros,
            'colecoes' => $this->colecao->ligada($biz) ? $this->colecao->usadas($biz) : [],
            'lojas' => $this->opcoes($aba === 'desempenho' ? $todas : $ativas),
            'remarcarUrl' => $aba === 'desempenho' && $this->podeRemarcar($biz) ? '/vestuario/remarcacao' : null,
            'agora' => now()->format('Y-m-d H:i'),
            'dados' => Inertia::defer(fn () => match ($aba) {
                'desempenho' => $desempenho->montar($biz, $loja === null ? $todas : [$loja => $todas[$loja]],
                    ['colecao' => $colecao, 'dias' => $filtros['dias'], 'giro' => $filtros['giro']], (bool) auth()->user()->can('view_purchase_price')),
                'remanejar' => ['transferencias' => \App\Services\Estoque\CustoSoParaQuemVe::tirar($remanejamento->sugerir($biz, $ativas, $filtros['periodo'], $colecao), $semCusto)],
                default => ['transferencias' => $colecao === null || $destino === null ? [] : \App\Services\Estoque\CustoSoParaQuemVe::tirar($remanejamento->recolher($biz, $ativas, $colecao, $destino), $semCusto)],
            }),
        ]);
    }

    /** @return non-empty-list<string> */
    private function abas(int $biz): array
    {
        $colecao = $this->regras->ligada($biz, 'colecao');
        $remanejar = $this->regras->ligada($biz, 'remanejamento');
        abort_unless($colecao || $remanejar, 404);
        $user = auth()->user();
        $abas = [];
        if ($colecao && $user->can('stock_report.view')) {
            $abas[] = 'desempenho';
        }
        if ($remanejar && $user->can('purchase.create')) { // a mesma permissão de criar transferência
            $abas[] = 'remanejar';
            if ($colecao) {
                $abas[] = 'recolher';
            }
        }
        if ($abas === []) {
            abort(403, 'Sem permissão para esta tela.');
        }

        return $abas;
    }

    /** O atalho só aparece para quem chega ao fim dele: pacote, setting e permissão da remarcação. */
    private function podeRemarcar(int $biz): bool
    {
        $user = auth()->user();

        return ($user->can('superadmin') || $user->can(RemarcacaoController::PERMISSAO))
            && app(VestuarioSettingsResolver::class)->forBusiness($biz)->getBool('remarcacao.enabled', false)
            && (bool) app(ModuleUtil::class)->hasThePermissionInSubscription($biz, 'vestuario_module', 'superadmin_package');
    }

    /** @return list<array{id: int, nome: string}> */
    private function opcoes(array $lojas): array
    {
        return array_map(fn ($id, $nome) => ['id' => (int) $id, 'nome' => $nome], array_keys($lojas), array_values($lojas));
    }
}
