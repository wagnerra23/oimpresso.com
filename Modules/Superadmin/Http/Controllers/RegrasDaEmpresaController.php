<?php

declare(strict_types=1);

namespace Modules\Superadmin\Http\Controllers;

use App\Business;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ModuloDoPlano;
use App\Contracts\Acesso\PlanoDaEmpresa;
use App\Services\Acesso\RegistroDeAcesso;
use App\Services\Acesso\RegrasDaEmpresa;
use App\Services\Support\SupportAuditService;
use App\Utils\ModuleUtil;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Superadmin\Entities\Subscription;

/** Regras de acesso que só a plataforma liga, uma empresa por vez, vendo antes o que muda. */
class RegrasDaEmpresaController extends Controller
{
    public function __construct(private readonly RegrasDaEmpresa $regras) {}

    public function update(Request $request, int $business): JsonResponse
    {
        abort_unless($request->user()->can('superadmin'), 403);
        $businessId = $business;
        // SUPERADMIN: a empresa é escolhida na lista de clientes da plataforma.
        $empresa = Business::query()->findOrFail($businessId);
        $dados = $request->validate([
            'regra' => ['required', 'string', Rule::in(RegrasDaEmpresa::DA_PLATAFORMA)],
            'ligada' => 'required|boolean',
        ]);
        app(SupportAuditService::class)->recordAlteracaoAlheia($request->user(), $businessId, SupportAuditService::ACTION_ALTEROU_EMPRESA);
        $antes = $this->regras->de($businessId);
        $depois = $this->regras->salvar($businessId, [$dados['regra'] => (bool) $dados['ligada']]);
        app(RegistroDeAcesso::class)->mudou($empresa, 'regra_de_acesso_alterada', $antes, $depois, $businessId);

        return response()->json(['success' => true, 'regras' => self::da($businessId)]);
    }

    /**
     * Situação das regras e o que cada uma mudaria hoje nesta empresa.
     *
     * @return array<int, array{chave: string, titulo: string, ligada: bool, para_todas: bool, muda: string}>
     */
    public static function da(int $businessId): array
    {
        $regras = app(RegrasDaEmpresa::class);
        $de = $regras->de($businessId);
        $ativa = Business::query()->whereKey($businessId)->where('is_active', 1)->exists();
        /** @var Subscription|null $plano */
        $plano = Subscription::active_subscription($businessId);
        $fora = array_keys(array_filter(ModuloDoPlano::MODULOS, fn (string $c) => empty($plano?->package_details[$c]) && app(ModuleUtil::class)->isModuleInstalled((string) array_search($c, ModuloDoPlano::MODULOS, true))));

        return array_map(fn (array $r) => ['chave' => $r[0], 'titulo' => $r[1], 'ligada' => (bool) $de[$r[0]], 'para_todas' => (bool) config('acesso.'.$r[0]), 'muda' => $r[2]], [
            ['encerrar_empresa_desativada', 'Empresa desativada sai na hora', $ativa ? 'Ativa hoje: ninguém sai.' : 'Desativada: quem ainda está dentro sai no clique seguinte.'],
            ['conferir_modulos_do_plano', 'Módulo fora do plano não abre pelo endereço', $fora === [] ? 'Todos os módulos estão no plano.' : 'Deixam de abrir: '.implode(', ', $fora).'.'],
            ['somente_leitura_vencido', 'Plano vencido fica em somente leitura', $plano === null ? 'Sem plano vigente: a empresa para de gravar.' : 'Plano vigente: nada muda hoje.'],
            ['cota_na_equipe', 'A equipe da clínica conta no limite de usuários', 'Cadastrar gente na equipe para quando o limite do plano enche.'],
            ['avisar_plano', 'Avisa no menu que o plano acaba ou o limite enche', ($aviso = app(PlanoDaEmpresa::class)->aviso($businessId)) === null ? 'Hoje não há aviso para mostrar.' : 'O administrador passa a ver: '.$aviso['titulo'].'.'],
            ['troca_de_plano', 'A empresa pede a troca de plano sozinha', 'Em Minha assinatura, ela vê a conta e registra o pedido. Nada é cobrado nem avisado; espera a confirmação aqui.'],
            ['avisos_proprios', 'A empresa cadastra os sistemas que recebem aviso dela', 'Em Segurança, o administrador dela cadastra o endereço e escolhe os avisos: venda, mensalidade ou auditoria.'],
        ]);
    }
}
