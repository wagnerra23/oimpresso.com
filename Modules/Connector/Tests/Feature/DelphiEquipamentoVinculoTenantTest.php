<?php

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;
use Spatie\Permission\Models\Permission;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Tier 0 (ADR 0093) — `processa-dados-cliente` (com EMPRESA) e `oimpresso/registrar`.
 *
 * Contrato: grava equipamento no negócio do CNPJ só o dono do negócio ou um usuário central de
 * `connector.delphi_master_user_ids` (o desktop autentica com ele). O formato que o Delphi lê não
 * muda (memory/reference/contrato-delphi-inviolavel.md). Tenants fictícios 98 × 99 (ADR 0358).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Requer schema MySQL UltimatePOS (ADR 0358).');
    }
    $this->seededSupportClientTenant();
    DB::table('business')->where('id', 98)->update(['cnpj' => 'FICTICIO-98', 'officeimpresso_bloqueado' => 0]);
    DB::table('business')->where('id', 99)->update(['cnpj' => 'FICTICIO-99', 'officeimpresso_bloqueado' => 0]);
    config(['connector.delphi_master_user_ids' => []]);
    $this->hd = 'HD-VINCULO-'.uniqid();
    $this->usuario98 = $this->usuarioComPermissoes([]);
});

function delphiProcessa(User $u, string $cnpj, string $hd)
{
    Passport::actingAs($u, [], 'api');

    return test()->postJson('/connector/api/processa-dados-cliente', [
        ['NOME_TABELA' => 'EMPRESA', 'CNPJCPF' => $cnpj, 'RAZAOSOCIAL' => 'Empresa Ficticia',
            'UF' => 'SC', 'CIDADE' => 'Cidade Ficticia', 'CEP' => '00000-000', 'BAIRRO' => 'Centro', 'ENDERECO' => 'Rua Ficticia', 'NUMERO' => '1'],
        ['NOME_TABELA' => 'LICENCIAMENTO', 'HD' => $hd, 'DESCRICAO' => 'VINCULO'],
    ]);
}

function delphiRegistra(User $u, string $cnpj, string $hd)
{
    Passport::actingAs($u, [], 'api');

    return test()->postJson('/connector/api/oimpresso/registrar', ['cnpj' => $cnpj, 'serial_hd' => $hd, 'hostname' => 'VINCULO']);
}

function delphiLiberaMaquina(int $biz, string $hd): void
{
    DB::table('licenca_computador')->insert(['business_id' => $biz, 'hd' => $hd, 'user_win' => 'VINCULO', 'bloqueado' => 0]); // SUPERADMIN: fixture
}

/** A criação de empresa pede as permissões do papel Caixa; o banco do CI não as tem e o erro desfaria tudo. */
function delphiPermiteCriarEmpresa(): void
{
    foreach (['sell.view', 'sell.create', 'sell.update', 'sell.delete', 'access_all_locations', 'view_cash_register', 'close_cash_register'] as $permissao) {
        Permission::firstOrCreate(['name' => $permissao, 'guard_name' => 'web']);
    }
}

it('processa-dados-cliente: token de outra empresa não grava equipamento e recebe N;', function () {
    $r = delphiProcessa($this->usuario98, 'FICTICIO-99', $this->hd);

    expect(DB::table('licenca_computador')->where('hd', $this->hd)->count())->toBe(0);
    $r->assertOk();
    expect($r->getContent())->toBe('N;Acesso negado para este cliente');
});

it('processa-dados-cliente: CNPJ novo com token comum não cria empresa', function () {
    delphiPermiteCriarEmpresa();
    $antes = DB::table('business')->count();

    $r = delphiProcessa($this->usuario98, 'FICTICIO-NOVO', $this->hd);

    expect(DB::table('business')->count())->toBe($antes);
    expect(DB::table('licenca_computador')->where('hd', $this->hd)->count())->toBe(0);
    expect($r->assertOk()->getContent())->toBe('N;Acesso negado para este cliente');
});

it('processa-dados-cliente: CNPJ novo com usuário central cria empresa e computador, como hoje', function () {
    delphiPermiteCriarEmpresa();
    config(['connector.delphi_master_user_ids' => [$this->usuario98->id]]);
    $antes = DB::table('business')->count();

    $r = delphiProcessa($this->usuario98, 'FICTICIO-NOVO', $this->hd);

    expect(DB::table('business')->count())->toBe($antes + 1);
    $empresa = DB::table('business')->where('cnpj', 'FICTICIO-NOVO')->value('id');
    expect(DB::table('licenca_computador')->where('hd', $this->hd)->pluck('business_id')->all())->toEqual([$empresa]);
    // Computador novo sempre nasce bloqueado: a primeira resposta é N; com o motivo.
    expect($r->assertOk()->getContent())->toBe('N;Motivo não informado');

    // Liberada a máquina, o mesmo CNPJ não cria outra empresa e recebe S;.
    DB::table('licenca_computador')->where('hd', $this->hd)->update(['bloqueado' => 0]); // SUPERADMIN: fixture
    expect(delphiProcessa($this->usuario98, 'FICTICIO-NOVO', $this->hd)->getContent())->toBe('S;Cliente e equipamento liberados');
    expect(DB::table('business')->count())->toBe($antes + 1);
});

it('registrar: token de outra empresa não grava e recebe a mesma resposta de CNPJ inexistente', function () {
    $r = delphiRegistra($this->usuario98, 'FICTICIO-99', $this->hd);

    expect(DB::table('licenca_computador')->where('hd', $this->hd)->count())->toBe(0);
    $r->assertOk();
    expect($r->json())->toBe(delphiRegistra($this->usuario98, 'FICTICIO-INEXISTENTE', $this->hd)->json());
    expect($r->json('autorizado'))->toBe('N');
    expect($r->json('business_id'))->toBe(0);
});

it('usuário central (desktop) grava em outra empresa e recebe a resposta de sempre', function () {
    config(['connector.delphi_master_user_ids' => [$this->usuario98->id]]);
    delphiLiberaMaquina(99, $this->hd);

    expect(delphiProcessa($this->usuario98, 'FICTICIO-99', $this->hd)->assertOk()->getContent())
        ->toBe('S;Cliente e equipamento liberados');

    $r = delphiRegistra($this->usuario98, 'FICTICIO-99', $this->hd)->assertOk();
    expect(array_keys($r->json()))->toBe(['success', 'autorizado', 'message', 'licenca_id', 'business_id', 'dias_restantes', 'data_expiracao']);
    expect([$r->json('autorizado'), $r->json('business_id')])->toBe(['S', 99]);
});

it('dono do negócio grava no próprio negócio', function () {
    delphiLiberaMaquina(98, $this->hd);

    expect(delphiProcessa($this->usuario98, 'FICTICIO-98', $this->hd)->getContent())->toBe('S;Cliente e equipamento liberados');
    expect(delphiRegistra($this->usuario98, 'FICTICIO-98', $this->hd)->json('autorizado'))->toBe('S');
});

it('a config de produção mantém o usuário central medido (id 1)', function () {
    expect((require base_path('Modules/Connector/Config/config.php'))['delphi_master_user_ids'])->toContain(1);
});
