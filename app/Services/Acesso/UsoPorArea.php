<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/**
 * Em que dias cada pessoa usou cada área do sistema, e o que sobra na função dela. Grava no máximo uma
 * linha por pessoa, área e dia, depois da resposta. Só sugere.
 */
final class UsoPorArea
{
    public const DIAS = 60;

    /** Antes disto a empresa ainda não tem histórico que sustente a sugestão. */
    public const MINIMO_DIAS = 30;

    /** @var array<string, array{0: string, 1: string, 2: string}> área => nome, começo do endereço, começo da permissão */
    private const AREAS = [
        'vendas' => ['Vendas', '~^(sells?|pos|venda|orcamento|importar-vendas|sell-return)([-/]|$)~', '~^(sell|direct_sell|draft|quotation|sell_return|so)[._]~'],
        'compras' => ['Compras', '~^(purchases?|compras?)([-/]|$)~', '~^(purchase|purchase_order|purchase_requisition)\.~'],
        'produtos' => ['Produtos', '~^(products?|produtos?|units|brands|taxonomies|variation-templates|labels|warranties|selling-price-group)([-/]|$)~', '~^(product|unit|brand|category|variation|warranty)\.~'],
        'pessoas' => ['Clientes e fornecedores', '~^(contacts?|clientes?|fornecedor(es)?|customer-group)([-/]|$)~', '~^(customer|supplier)\.~'],
        'estoque' => ['Estoque', '~^(stock-adjustments|stock-transfers|estoque)([-/]|$)~', '~^estoque\.~'],
        'financeiro' => ['Financeiro', '~^(financeiro|expenses?|account|cash-register|payments)([-/]|$)~', '~^(financeiro|expense|account)\.~'],
        'relatorios' => ['Relatórios', '~^(reports?|relatorios?)([-/]|$)~', '~_report\.view$~'],
        'equipe' => ['Usuários e funções', '~^(users|usuarios|roles|sales-commission-agents)([-/]|$)~', '~^(user|roles|commission_agent)\.~'],
        'crm' => ['CRM', '~^crm([-/]|$)~', '~^crm\.~'],
        'rh' => ['Recursos humanos', '~^(hrm|essentials|ponto)([-/]|$)~', '~^(essentials|ponto)\.~'],
        'oficina' => ['Ordem de serviço', '~^(repair|oficina-auto|job-sheet)([-/]|$)~', '~^(repair|job_sheet|repair_status|oficina)\.~'],
    ];

    public function anotar(Request $request): void
    {
        $u = $request->user();
        if (! $u instanceof User || ! $request->hasSession() || $request->session()->has('acesso_plataforma_por')) {
            return;
        }
        $area = $this->areaDo($request->decodedPath());
        $dia = now()->toDateString();
        if ($area === null || ! app(RegrasDaEmpresa::class)->vale('contar_uso', (int) $u->business_id) || ! Cache::add("acesso.uso.{$u->id}.{$area}.{$dia}", 1, now()->endOfDay())) {
            return;
        }
        DB::table('acesso_uso')->insertOrIgnore(['business_id' => $u->business_id, 'user_id' => $u->id, 'area' => $area, 'dia' => $dia]);
    }

    public function areaDo(string $caminho): ?string
    {
        foreach (self::AREAS as $chave => [, $endereco]) {
            if (preg_match($endereco, $caminho) === 1) {
                return $chave;
            }
        }

        return null;
    }

    /**
     * Funções com área liberada que ninguém dela usou no período.
     *
     * @return array{desde: string|null, pronto: bool, funcoes: array<int, array{id: int, nome: string, pessoas: int, sobra: array<int, array{area: string, permissoes: int}>}>}
     */
    public function sugestoes(int $businessId): array
    {
        $desde = DB::table('acesso_uso')->where('business_id', $businessId)->min('dia');
        $pronto = $desde !== null && $desde <= now()->subDays(self::MINIMO_DIAS)->toDateString();
        if (! $pronto) {
            return ['desde' => $desde, 'pronto' => false, 'funcoes' => []];
        }
        $usadas = DB::table('acesso_uso')->where('business_id', $businessId)->where('dia', '>=', now()->subDays(self::DIAS)->toDateString())
            ->distinct()->get(['user_id', 'area'])->groupBy('user_id')->map(fn ($l) => $l->pluck('area')->all());
        $funcoes = [];
        foreach (Role::query()->where('business_id', $businessId)->where('name', '!=', 'Admin#'.$businessId)->with('permissions')->orderBy('name')->get() as $r) {
            $pessoas = User::query()->where('business_id', $businessId)->where('status', 'active')->where('allow_login', 1)
                ->whereHas('roles', fn ($q) => $q->where('roles.id', $r->id))->pluck('id');
            $ativas = $pessoas->filter(fn ($id) => $usadas->has($id));
            if ($ativas->isEmpty()) {
                continue; // ninguém usou o sistema: a falta de uso não diz nada sobre a função
            }
            $usou = $ativas->flatMap(fn ($id) => $usadas[$id])->unique();
            $sobra = [];
            foreach (self::AREAS as $chave => [$nome, , $permissao]) {
                $n = $r->permissions->filter(fn ($p) => preg_match($permissao, (string) $p->getAttribute('name')) === 1)->count();
                if ($n > 0 && ! $usou->contains($chave)) {
                    $sobra[] = ['area' => $nome, 'permissoes' => $n];
                }
            }
            if ($sobra !== []) {
                $funcoes[] = ['id' => (int) $r->id, 'nome' => (string) preg_replace('/#\d+$/', '', $r->name), 'pessoas' => $pessoas->count(), 'sobra' => $sobra];
            }
        }

        return ['desde' => $desde, 'pronto' => true, 'funcoes' => $funcoes];
    }
}
