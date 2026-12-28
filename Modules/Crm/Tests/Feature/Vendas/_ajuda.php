<?php

declare(strict_types=1);

use App\Business;
use App\User;
use Illuminate\Support\Facades\DB;
use Modules\Crm\Services\Vendas\AjustesDeVendas;
use Modules\Crm\Services\Vendas\RecursosDeVendas;
use Spatie\Permission\Models\Permission;

/** Peças dos testes de venda e implantação. Empresas fictícias 98 (a nossa) e 99 (a vizinha); nunca 1 nem 4. */
const VD_BIZ = 98;
const VD_OUTRA = 99;

function vdEmpresas(): void
{
    foreach ([VD_BIZ, VD_OUTRA] as $b) {
        if (! Business::whereKey($b)->exists()) {
            (new Business)->forceFill(['id' => $b, 'name' => "Empresa fictícia {$b}", 'currency_id' => 1, 'owner_id' => DB::table('users')->min('id')])->save();
        }
    }
}

/** @param list<string> $permissoes */
function vdPessoa(string $nome, array $permissoes = ['crm.funil.ver', 'crm.funil.editar'], int $biz = VD_BIZ): User
{
    $u = User::firstOrCreate(['username' => 'vd_'.$nome.'_'.$biz], ['email' => "vd_{$nome}_{$biz}@teste.local", 'password' => bcrypt('x'), 'business_id' => $biz, 'first_name' => ucfirst($nome), 'user_type' => 'user', 'allow_login' => 1]);
    $u->syncPermissions(array_map(fn ($p) => Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']), $permissoes));

    return $u;
}

function vdGerente(int $biz = VD_BIZ): User
{
    return vdPessoa('gerente', ['crm.funil.ver', 'crm.funil.editar', 'crm.vendas.gerir', 'crm.implantacao.ver', 'crm.implantacao.editar'], $biz);
}

/** @param array<string, mixed> $x */
function vdContato(array $x = [], int $biz = VD_BIZ): int
{
    return (int) DB::table('contacts')->insertGetId($x + ['business_id' => $biz, 'type' => 'customer', 'name' => 'Cliente Fictício', 'mobile' => '0', 'contact_id' => 'VD'.random_int(1, 99999999), 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()]);
}

/** @param array<string, mixed> $x */
function vdNegocio(User $dono, array $x = [], int $biz = VD_BIZ): int
{
    return (int) DB::table('crm_deals')->insertGetId($x + ['business_id' => $biz, 'contact_id' => $x['contact_id'] ?? vdContato([], $biz), 'titulo' => 'Sistema para a loja', 'stage' => 'lead', 'valor_estimado' => 100, 'owner_user_id' => $dono->id, 'created_at' => now(), 'updated_at' => now()]);
}

function vdLigar(string|array $recursos, int $biz = VD_BIZ): void
{
    foreach ((array) $recursos as $r) {
        DB::table('crm_recursos')->upsert([['business_id' => $biz, 'recurso' => $r, 'ligado' => true, 'created_at' => now(), 'updated_at' => now()]], ['business_id', 'recurso'], ['ligado']);
        expect(array_key_exists($r, RecursosDeVendas::CATALOGO))->toBeTrue();
    }
}

/** @param array<string, mixed> $valor */
function vdAjuste(string $chave, array $valor, int $biz = VD_BIZ): void
{
    app(AjustesDeVendas::class)->gravar($biz, $chave, $valor, null);
}

function vdD(int $id): object
{
    return DB::table('crm_deals')->where('id', $id)->first();
}

/** Pedido parcial como o navegador faz: devolve a prop adiada. */
function vdProp(User $u, string $url, string $tela, string $prop): mixed
{
    $v = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = test()->actingAs($u)->get($url, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $v, 'X-Inertia-Partial-Data' => $prop, 'X-Inertia-Partial-Component' => $tela]);
    $r->assertOk();

    return $r->json('props.'.$prop);
}

/** Proposta simples: um item por mês e um de uma vez. @param array<string, mixed> $x */
function vdProposta(array $x = [], float $desconto = 0): array
{
    return $x + ['titulo' => 'Proposta do sistema', 'texto' => 'Tudo o que combinamos.', 'valida_ate' => today()->addDays(10)->toDateString(), 'opcoes' => [['nome' => 'Completa', 'itens' => [
        ['descricao' => 'Plano mensal', 'tipo' => 'mensal', 'quantidade' => 3, 'preco' => 33.33, 'desconto_pct' => $desconto],
        ['descricao' => 'Implantação', 'tipo' => 'unico', 'quantidade' => 1, 'preco' => 1000, 'desconto_pct' => 0, 'horas' => 10],
    ]]]];
}

/** Cria a proposta, gera o link e devolve [id, token]. @return array{0: int, 1: string} */
function vdPropostaEnviada(User $u, int $negocio, ?array $dados = null): array
{
    vdLigar('proposta_com_itens');
    $s = app(\Modules\Crm\Services\Vendas\OfertaService::class);
    $id = $s->salvar(VD_BIZ, $negocio, null, $dados ?? vdProposta(), (int) $u->id);

    return [$id, substr($s->link(VD_BIZ, $id, (int) $u->id)['url'], -48)];
}

/** As props da primeira resposta da página. @return array<string, mixed> */
function vdPagina(User $u, string $url): array
{
    $v = (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

    return test()->actingAs($u)->get($url, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => $v])->assertOk()->json('props');
}
