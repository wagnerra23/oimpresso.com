<?php

declare(strict_types=1);

// @covers-us US-SELL-066

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * UC-FAGR-02 · Decisão 6 do Luiz (2026-12-10): agrupar parcelas vale para quem já dá baixa em contas
 * a receber (mesmo nível de risco). A permissão própria `financeiro.titulo.agrupar` segue valendo.
 * A regra está na checagem (UnificadoController::podeAgrupar), não numa migration: nenhum papel
 * já cadastrado muda.
 *
 * Contrato: resources/js/Pages/Financeiro/Unificado/Index.casos.md#UC-FAGR-02.
 * Conta (regra mestre de valor, provada por dois caminhos): +1.600,00 − 350,00 = +1.250,00
 *   (a) o saldo gravado no agrupamento · (b) o valor da parcela nova; e as originais ficam com
 *   aberto 0 e valor_total intacto.
 *
 * Tenants: 98 (seededTenant) e 99 (seededSupportClientTenant). Pest só no CI (lane Financeiro · MySQL).
 */
function fagUsuario(int $bizId, array $permissoes): User
{
    $id = DB::table('users')->insertGetId([
        'first_name' => 'FAG Agrupar',
        'username' => 'fag_' . uniqid(),
        'password' => bcrypt('ci'),
        'business_id' => $bizId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $user = User::findOrFail($id);
    foreach ($permissoes as $p) {
        Permission::findOrCreate($p, 'web');
        $user->givePermissionTo($p);
    }
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

function fagComo(object $test, User $user): void
{
    $test->actingAs($user)->withSession([
        'user' => ['id' => $user->id, 'business_id' => (int) $user->business_id],
        'business' => [
            'id' => (int) $user->business_id,
            'date_format' => 'd/m/Y',
            'time_format' => 24,
            'currency_precision' => 2,
            'quantity_precision' => 2,
            'enabled_modules' => [],
        ],
        'currency' => ['thousand_separator' => '.', 'decimal_separator' => ',', 'symbol' => 'R$', 'code' => 'BRL'],
    ]);
    request()->setLaravelSession(app('session')->driver());
}

function fagTitulo(int $bizId, int $clienteId, int $userId, string $tipo, float $valor): int
{
    return (int) DB::table('fin_titulos')->insertGetId([
        'business_id' => $bizId,
        'numero' => 'FAG-' . substr(uniqid(), -8),
        'tipo' => $tipo,
        'status' => 'aberto',
        'cliente_id' => $clienteId,
        'valor_total' => $valor,
        'valor_aberto' => $valor,
        'moeda' => 'BRL',
        'emissao' => Carbon::today()->toDateString(),
        'vencimento' => Carbon::today()->addDays(30)->toDateString(),
        'competencia_mes' => Carbon::today()->format('Y-m'),
        'origem' => 'manual',
        'created_by' => $userId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function fagAberto(int $tituloId): float
{
    return round((float) DB::table('fin_titulos')->where('id', $tituloId)->value('valor_aberto'), 2);
}

function fagAjax(): array
{
    return ['X-Requested-With' => 'XMLHttpRequest'];
}

beforeEach(function () {
    if (! Schema::hasTable('fin_titulos') || ! Schema::hasTable('fin_titulo_agrupamentos')
        || ! class_exists(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class)) {
        $this->markTestSkipped('Agrupamento de parcelas ausente nesta lane (fin_titulo_agrupamentos).');
    }

    $this->bizId = (int) $this->seededTenant()->id;
    $this->outroBizId = (int) $this->seededSupportClientTenant()->id;
    // PRÉ-CONDIÇÃO: duas empresas DISTINTAS (senão o isolamento é tautológico).
    expect($this->outroBizId)->not->toBe($this->bizId);

    // A permissão própria existe no cadastro (senão `can()` nem consegue dizer "não").
    Permission::findOrCreate('financeiro.titulo.agrupar', 'web');
    $this->criador = fagUsuario($this->bizId, []);
    $this->cliente = (int) DB::table('contacts')->insertGetId([
        'business_id' => $this->bizId, 'type' => 'customer', 'name' => 'FAG Cliente ' . uniqid(),
        'contact_id' => 'FAG-' . uniqid(), 'balance' => '0.0000', 'is_default' => 0,
        'created_by' => $this->criador->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    // A receber da venda 1.600,00 e a pagar da devolução 350,00, mesmo cliente, empresa 98.
    $this->receber = fagTitulo($this->bizId, $this->cliente, $this->criador->id, 'receber', 1600.00);
    $this->pagar = fagTitulo($this->bizId, $this->cliente, $this->criador->id, 'pagar', 350.00);
    $this->grupos = fn () => DB::table('fin_titulo_agrupamentos')->where('business_id', $this->bizId)->count();
    $this->antes = ($this->grupos)();
});

it('UC-FAGR-02 [T0][V0] quem dá baixa em contas a receber agrupa 1.600,00 − 350,00 = 1.250,00 e desfaz, sem a permissão de agrupar', function () {
    $baixa = fagUsuario($this->bizId, ['financeiro.dashboard.view', 'financeiro.contas_receber.baixar']);
    expect($baixa->can('financeiro.titulo.agrupar'))->toBeFalse();
    fagComo($this, $baixa);

    $this->withHeaders(fagAjax())
        ->post('/financeiro/unificado/bulk', ['action' => 'agrupar', 'ids' => [$this->receber, $this->pagar]])
        ->assertRedirect();

    $grupo = DB::table('fin_titulo_agrupamentos')->where('business_id', $this->bizId)->orderByDesc('id')->first();
    expect(($this->grupos)())->toBe($this->antes + 1);
    // Caminho (a): o saldo gravado no agrupamento.
    expect(round((float) $grupo->saldo, 2))->toBe(round(1600.00 - 350.00, 2));
    // Caminho (b): a parcela nova, a receber, com o mesmo valor.
    $novo = DB::table('fin_titulos')->where('business_id', $this->bizId)->where('id', $grupo->titulo_id)->first();
    expect($novo->tipo)->toBe('receber')
        ->and(round((float) $novo->valor_total, 2))->toBe(1250.00);
    // As originais: aberto 0, valor intacto.
    expect(fagAberto($this->receber))->toBe(0.0)
        ->and(fagAberto($this->pagar))->toBe(0.0)
        ->and(round((float) DB::table('fin_titulos')->where('id', $this->receber)->value('valor_total'), 2))->toBe(1600.00)
        ->and(round((float) DB::table('fin_titulos')->where('id', $this->pagar)->value('valor_total'), 2))->toBe(350.00);

    // Desfazer: mesma regra de permissão; as originais voltam ao aberto de antes.
    $this->withHeaders(fagAjax())
        ->post("/financeiro/unificado/agrupamentos/{$grupo->id}/desfazer", ['motivo' => 'teste UC-FAGR-02'])
        ->assertRedirect();
    expect(DB::table('fin_titulo_agrupamentos')->where('id', $grupo->id)->value('desfeito_em'))->not->toBeNull()
        ->and(fagAberto($this->receber))->toBe(1600.00)
        ->and(fagAberto($this->pagar))->toBe(350.00);
});

it('UC-FAGR-02 [T0] quem não dá baixa a receber nem tem a permissão de agrupar: 403 e nada muda', function () {
    // Controle positivo no mesmo teste (mais abaixo): o mesmo pedido passa com a baixa a receber —
    // então o 403 vem da permissão, não de um bloqueio do módulo nesta lane.
    $semNada = fagUsuario($this->bizId, ['financeiro.dashboard.view', 'financeiro.contas_receber.view', 'financeiro.contas_pagar.pagar']);
    fagComo($this, $semNada);

    $this->withHeaders(fagAjax())
        ->post('/financeiro/unificado/bulk', ['action' => 'agrupar', 'ids' => [$this->receber, $this->pagar]])
        ->assertForbidden();
    expect(($this->grupos)())->toBe($this->antes)
        ->and(fagAberto($this->receber))->toBe(1600.00)
        ->and(fagAberto($this->pagar))->toBe(350.00);

    // Desfazer também é negado (o grupo é criado por quem pode).
    fagComo($this, fagUsuario($this->bizId, ['financeiro.dashboard.view', 'financeiro.contas_receber.baixar']));
    $this->withHeaders(fagAjax())
        ->post('/financeiro/unificado/bulk', ['action' => 'agrupar', 'ids' => [$this->receber, $this->pagar]])
        ->assertRedirect();
    $grupoId = (int) DB::table('fin_titulo_agrupamentos')->where('business_id', $this->bizId)->max('id');

    fagComo($this, $semNada);
    $this->withHeaders(fagAjax())
        ->post("/financeiro/unificado/agrupamentos/{$grupoId}/desfazer", ['motivo' => 'sem permissão'])
        ->assertForbidden();
    expect(DB::table('fin_titulo_agrupamentos')->where('id', $grupoId)->value('desfeito_em'))->toBeNull()
        ->and(fagAberto($this->receber))->toBe(0.0);
});

it('UC-FAGR-02 [T0] usuário da empresa 99 com a baixa a receber não agrupa nem desfaz parcelas da empresa 98', function () {
    $alheio = fagUsuario($this->outroBizId, ['financeiro.dashboard.view', 'financeiro.contas_receber.baixar']);
    fagComo($this, $alheio);

    $this->withHeaders(fagAjax() + ['Accept' => 'application/json'])
        ->post('/financeiro/unificado/bulk', ['action' => 'agrupar', 'ids' => [$this->receber, $this->pagar]])
        ->assertStatus(422);
    expect(($this->grupos)())->toBe($this->antes)
        ->and(DB::table('fin_titulo_agrupamentos')->where('business_id', $this->outroBizId)->where('cliente_id', $this->cliente)->count())->toBe(0)
        ->and(fagAberto($this->receber))->toBe(1600.00)
        ->and(fagAberto($this->pagar))->toBe(350.00);

    // Um grupo da empresa 98 (feito por quem pode lá) não é achado pela empresa 99: 404, segue ativo.
    fagComo($this, fagUsuario($this->bizId, ['financeiro.dashboard.view', 'financeiro.contas_receber.baixar']));
    $this->withHeaders(fagAjax())
        ->post('/financeiro/unificado/bulk', ['action' => 'agrupar', 'ids' => [$this->receber, $this->pagar]])
        ->assertRedirect();
    $grupoId = (int) DB::table('fin_titulo_agrupamentos')->where('business_id', $this->bizId)->max('id');

    fagComo($this, $alheio);
    $this->withHeaders(fagAjax() + ['Accept' => 'application/json'])
        ->post("/financeiro/unificado/agrupamentos/{$grupoId}/desfazer", ['motivo' => 'tentativa'])
        ->assertNotFound();
    expect(DB::table('fin_titulo_agrupamentos')->where('id', $grupoId)->value('desfeito_em'))->toBeNull();
});
