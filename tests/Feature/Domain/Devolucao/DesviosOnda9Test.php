<?php

// @covers-us US-SELL-066

declare(strict_types=1);

use App\Business;
use App\Domain\Devolucao\Services\DesviosDaDevolucao;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * Onda 9 do roteiro "Devolução V3.2 em produção" — Desvios ("Não é devolução?").
 * Chave própria DEVOLUCAO_DESVIOS (desligada por padrão; DEVOLUCAO_DESVIOS_BIZ = lista de empresas).
 *
 * Decisões do Luiz (2026-12-14): processo que ainda não existe = botão cinza com aviso; garantia só
 * informa (não abre chamado nem OS); modo compra com as mesmas linhas e o texto do lado da empresa;
 * chave própria desligada.
 *
 * O painel só INFORMA: não grava, não mexe em estoque nem em valor — por isso não há conta à mão de
 * estoque/valor aqui (REGRA MESTRE não se aplica). O que se prova:
 *   - chave desligada → a prop `desvios` é null nas duas telas (nada aparece);
 *   - ligada → as 5 linhas de remessa e retorno com os CFOPs, a garantia com 5.949 / 1.949;
 *   - o "Abrir" só leva a uma tela que existe E que a pessoa pode abrir; o resto vem cinza com o aviso;
 *   - [T0] ligada só para a outra empresa → o 98 não vê; a consignação ligada só para o 99 não abre no 98.
 *
 * UCs de tela: SellReturn/Create.casos.md (UC-SRCRE-13) e PurchaseReturn/Registrar.casos.md (UC-DCREG-22).
 *
 * Tenants: 98 (dono) × 99 (vítima). Nunca biz=4.
 * Não roda local (proibicoes.md: Pest só no CI). Lane: domain-pest.yml (MySQL, descobre a pasta).
 * Prefixo `dv9` nas funções (o escopo global do Pest é compartilhado).
 */
uses(DatabaseTransactions::class);

function dv9Usuario(int $bizId, array $permissoes): User
{
    $id = DB::table('users')->insertGetId([
        'first_name' => 'DV9 Desvios',
        'username' => 'dv9_'.uniqid(),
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

function dv9Como(object $test, User $user): void
{
    $negocio = Business::findOrFail((int) $user->business_id);
    $negocio->forceFill([
        'date_format' => 'd/m/Y',
        'time_format' => 24,
        'currency_precision' => 2,
        'quantity_precision' => 2,
        'enabled_modules' => [],
    ]);
    $test->actingAs($user)->withSession([
        'user' => ['id' => $user->id, 'business_id' => (int) $user->business_id],
        'business' => $negocio,
        'currency' => ['id' => 1, 'thousand_separator' => '.', 'decimal_separator' => ',', 'symbol' => 'R$', 'code' => 'BRL'],
    ]);
}

function dv9Inertia(): array
{
    $manifest = public_path('build-inertia/manifest.json');

    return [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => file_exists($manifest) ? md5_file($manifest) : '1',
        'X-Requested-With' => 'XMLHttpRequest',
    ];
}

/** @return array<string, mixed>|null */
function dv9DesviosDaVenda(object $test): ?array
{
    return $test->withHeaders(dv9Inertia())->get('/sell-return/create')->assertOk()->json('props.desvios');
}

/** @return array<string, mixed>|null */
function dv9DesviosDaCompra(object $test): ?array
{
    return $test->withHeaders(dv9Inertia())->get('/purchase-return/nova')->assertOk()->json('props.desvios');
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS ausente — roda na lane MySQL (domain-pest).');
    }
    if (! Schema::hasTable('users')) {
        $this->markTestSkipped('Tabela users ausente — roda na lane MySQL com as migrations.');
    }

    config([
        'sells.devolucao_desvios.ligada' => true,
        'sells.devolucao_desvios.business_ids' => [],
        'sells.consignacao.ligada' => false,
        'sells.consignacao.business_ids' => [],
        // A tela React da devolução de compra (onda 5) fica atrás desta flag.
        'feature-flags.forced_on' => 'useV2ComprasDevolucoes',
        'nfebrasil.entrada_xml_enabled' => false,
    ]);

    $this->bizId = (int) $this->seededTenant()->id;
    $this->outroBizId = (int) $this->seededSupportClientTenant()->id;
    // PRÉ-CONDIÇÃO: duas empresas DISTINTAS (senão o [T0] é tautológico).
    expect($this->outroBizId)->not->toBe($this->bizId);

    // Sem job_sheet.create e sem recurringbilling.access: a OS de reparo e o contrato não abrem para ele.
    $this->usuario = dv9Usuario($this->bizId, ['access_sell_return', 'sell.view', 'purchase.view', 'purchase.update', 'access_all_locations']);
    dv9Como($this, $this->usuario);
});

it('UC-SRCRE-13 · Nova devolução › "Não é devolução?" traz a garantia e as 5 remessas e retornos com os CFOPs', function () {
    $d = dv9DesviosDaVenda($this);

    expect($d)->not->toBeNull()
        ->and($d['modo'])->toBe('venda')
        ->and($d['garantia']['titulo'])->toContain('não desfaz a venda')
        ->and(collect($d['garantia']['itens'])->pluck('valor')->implode(' | '))->toContain('CFOP 5.949')->toContain('CFOP 1.949')
        // Decisão 2: a garantia só informa — o processo ainda não existe.
        ->and($d['garantia']['aviso'])->toContain('ainda não existe');

    $linhas = collect($d['retornos'])->keyBy('chave');
    expect($linhas->keys()->all())->toBe(['conserto', 'industrializacao', 'demonstracao', 'comodato', 'consignacao'])
        ->and($linhas['conserto']['cfops'])->toContain('1.915')->toContain('5.916')->toContain('5.915')->toContain('1.916')
        ->and($linhas['industrializacao']['cfops'])->toContain('1.901')->toContain('5.902')->toContain('5.124')
        ->and($linhas['demonstracao']['cfops'])->toBe('5.912 → 1.913')
        ->and($linhas['comodato']['cfops'])->toContain('5.908')->toContain('1.909')
        ->and($linhas['consignacao']['cfops'])->toBe('5.917 → 1.918 / 1.919');

    // Decisão 1: processo que não existe = sem destino, com o aviso.
    foreach (['industrializacao', 'demonstracao'] as $chave) {
        expect($linhas[$chave]['href'])->toBeNull()
            ->and($linhas[$chave]['aviso'])->toBe(DesviosDaDevolucao::AVISO_NAO_EXISTE);
    }
    // Existe, mas não para este usuário (sem job_sheet.create / recurringbilling.access): cinza com o motivo.
    expect($linhas['conserto']['href'])->toBeNull()
        ->and($linhas['conserto']['aviso'])->toContain('OS de reparo')
        ->and($linhas['comodato']['href'])->toBeNull()
        ->and($linhas['comodato']['aviso'])->toContain('cobrança recorrente');
    // Consignação desligada nesta empresa: cinza.
    expect($linhas['consignacao']['href'])->toBeNull()
        ->and($linhas['consignacao']['aviso'])->toContain('não está ligada');

    // Consignação (onda 8) ligada para o 98 → "Abrir" leva a Vendas › Consignações.
    config(['sells.consignacao.ligada' => true, 'sells.consignacao.business_ids' => [$this->bizId]]);
    $consig = collect(dv9DesviosDaVenda($this)['retornos'])->firstWhere('chave', 'consignacao');
    expect($consig['href'])->toBe('/vendas/consignacoes')
        ->and($consig['aviso'])->toBeNull();

    // [T0] a consignação ligada só para o 99 não abre no 98.
    config(['sells.consignacao.business_ids' => [$this->outroBizId]]);
    $consig = collect(dv9DesviosDaVenda($this)['retornos'])->firstWhere('chave', 'consignacao');
    expect($consig['href'])->toBeNull();
});

it('UC-SRCRE-13 · chave desligada (ou ligada só para outra empresa) → sem painel', function () {
    config(['sells.devolucao_desvios.ligada' => false]);
    expect(dv9DesviosDaVenda($this))->toBeNull()
        ->and(dv9DesviosDaCompra($this))->toBeNull();

    // [T0] ligada só para o 99: o 98 continua sem.
    config(['sells.devolucao_desvios.ligada' => true, 'sells.devolucao_desvios.business_ids' => [$this->outroBizId]]);
    expect(dv9DesviosDaVenda($this))->toBeNull()
        ->and(dv9DesviosDaCompra($this))->toBeNull();

    // Ligada só para o 98: aparece.
    config(['sells.devolucao_desvios.business_ids' => [$this->bizId]]);
    expect(dv9DesviosDaVenda($this))->not->toBeNull();
});

it('UC-DCREG-22 · Devolução de compra › "Não é devolução?" com as mesmas linhas, o texto do lado da empresa e sem destino', function () {
    $antes = Schema::hasTable('devolucao_ocorrencias') ? DB::table('devolucao_ocorrencias')->count() : 0;

    $d = dv9DesviosDaCompra($this);

    expect($d)->not->toBeNull()
        ->and($d['modo'])->toBe('compra')
        ->and($d['garantia']['titulo'])->toContain('não desfaz a compra')
        ->and($d['garantia']['texto'])->toContain('fornecedor')
        ->and(collect($d['garantia']['itens'])->pluck('valor')->implode(' | '))->toContain('CFOP 5.949')->toContain('CFOP 1.949');

    $linhas = collect($d['retornos'])->keyBy('chave');
    // Decisão 3: as mesmas 5 linhas da venda.
    expect($linhas->keys()->all())->toBe(['conserto', 'industrializacao', 'demonstracao', 'comodato', 'consignacao'])
        // O lado da empresa: ela remete para conserto e industrialização, e devolve o que recebeu.
        ->and($linhas['conserto']['cfops'])->toStartWith('Empresa envia 5.915 → volta 1.916')
        ->and($linhas['industrializacao']['cfops'])->toContain('5.901')->toContain('1.902')->toContain('1.124')
        ->and($linhas['demonstracao']['cfops'])->toBe('Recebido 1.912 → devolve 5.913')
        ->and($linhas['comodato']['cfops'])->toContain('1.908')->toContain('5.909')
        ->and($linhas['consignacao']['cfops'])->toContain('1.917')->toContain('5.918');

    // Nenhum processo do lado da compra existe ainda: tudo cinza com o aviso — mesmo com a consignação
    // de Vendas ligada (ela é do lado do cliente).
    config(['sells.consignacao.ligada' => true, 'sells.consignacao.business_ids' => []]);
    foreach (dv9DesviosDaCompra($this)['retornos'] as $linha) {
        expect($linha['href'])->toBeNull()
            ->and($linha['aviso'])->toBe(DesviosDaDevolucao::AVISO_NAO_EXISTE);
    }

    // Só informa: abrir o painel não grava nada.
    $depois = Schema::hasTable('devolucao_ocorrencias') ? DB::table('devolucao_ocorrencias')->count() : 0;
    expect($depois)->toBe($antes);
});
