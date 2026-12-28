<?php

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;
use Spatie\Permission\Models\Permission;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * US-CONN-002 — cadastro de empresa nova pelo desktop (`processa-dados-cliente`).
 *
 * O desktop manda DT_CADASTRO em dia/mês/ano. Dia maior que 12 derrubava o cadastro e o Delphi recebia
 * "S;" sem empresa nem máquina gravadas. Decisão [W] 2026-12-28: quem já trabalhava assim entra liberado.
 * Tenants fictícios 98 × 99 (ADR 0358).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Requer schema MySQL UltimatePOS (ADR 0358).');
    }
    $this->seededSupportClientTenant();
    // A criação de empresa pede as permissões do papel Caixa; o banco do CI não as tem.
    foreach (['sell.view', 'sell.create', 'sell.update', 'sell.delete', 'access_all_locations', 'view_cash_register', 'close_cash_register'] as $permissao) {
        Permission::firstOrCreate(['name' => $permissao, 'guard_name' => 'web']);
    }
    $this->central = $this->usuarioComPermissoes([]);
    config(['connector.delphi_master_user_ids' => [$this->central->id]]);
    $this->cnpj = 'NOVO-'.substr(uniqid(), -10);
    $this->hd = 'HD-NOVO-'.uniqid();
});

/** Devolve o corpo exato que o Delphi lê, incluindo o que escapar por echo. */
function cadastroNovo(User $u, string $cnpj, string $hd, array $empresa = [], array $tirar = []): string
{
    Passport::actingAs($u, [], 'api');
    $dados = array_diff_key($empresa + [
        'NOME_TABELA' => 'EMPRESA', 'CNPJCPF' => $cnpj, 'RAZAOSOCIAL' => 'Empresa Ficticia', 'DT_CADASTRO' => '25/03/2019 14:30:00',
        'UF' => 'SC', 'CIDADE' => 'Cidade Ficticia', 'CEP' => '00000-000', 'BAIRRO' => 'Centro', 'ENDERECO' => 'Rua Ficticia', 'NUMERO' => '1',
    ], array_flip($tirar));
    ob_start();
    try {
        $r = test()->postJson('/connector/api/processa-dados-cliente', [$dados, ['NOME_TABELA' => 'LICENCIAMENTO', 'HD' => $hd, 'DESCRICAO' => 'CAIXA']]);
    } finally {
        $eco = (string) ob_get_clean();
    }
    $r->assertOk();

    return $eco.$r->getContent();
}

/** Chamada antiga respondida "liberado" sem cadastro, como o middleware `log.delphi` gravava. */
function chamadaSemCadastro(User $u, string $hd, array $mais = [], string $empresa = 'Empresa Ficticia'): void
{
    $corpo = '[{"NOME_TABELA": "EMPRESA", "RAZAOSOCIAL": '.json_encode($empresa, JSON_UNESCAPED_UNICODE).', "CNPJCPF": "[REDACTED:CNPJ]", "UF"…[truncado]';
    DB::table('licenca_log')->insert($mais + [
        'event' => 'api_call', 'business_id' => $u->business_id, 'user_id' => $u->id, 'licenca_id' => null,
        'endpoint' => 'connector/api/processa-dados-cliente', 'http_method' => 'POST', 'http_status' => 200,
        'source' => 'delphi_middleware', 'metadata' => json_encode(['hd' => $hd, 'body_format' => 'array_tabelas', 'body_preview' => $corpo]), 'created_at' => now()->subDays(3),
    ]);
}

it('lê a data do desktop como dia/mês/ano e responde só o texto do contrato', function (string $enviada, ?string $gravada) {
    expect(cadastroNovo($this->central, $this->cnpj, $this->hd, ['DT_CADASTRO' => $enviada]))->toBe('N;Motivo não informado');

    $empresa = DB::table('business')->where('cnpj', $this->cnpj)->get(['id', 'start_date']);
    expect($empresa)->toHaveCount(1)
        ->and(substr((string) $empresa[0]->start_date, 0, 10))->toBe($gravada ?? now()->toDateString());
    expect(DB::table('licenca_computador')->where('hd', $this->hd)->pluck('business_id')->all())->toEqual([$empresa[0]->id]);
})->with([
    'dia maior que 12' => ['25/03/2019 14:30:00', '2019-03-25'],
    'dia até 12 não troca com o mês' => ['05/06/2020 08:00:00', '2020-06-05'],
    'sem hora' => ['31/12/2021', '2021-12-31'],
    'formato do banco' => ['2022-02-28', '2022-02-28'],
    'vazia vira hoje' => ['', null],
    'data que não existe vira hoje' => ['31/02/2020', null],
]);

it('máquina que já trabalhava sem cadastro entra liberada; a que não trabalhava entra bloqueada', function () {
    chamadaSemCadastro($this->central, $this->hd);

    expect(cadastroNovo($this->central, $this->cnpj, $this->hd))->toBe('S;Cliente e equipamento liberados');
    expect((int) DB::table('licenca_computador')->where('hd', $this->hd)->value('bloqueado'))->toBe(0);

    // Segunda máquina antiga da mesma empresa, que só chama depois do cadastro: também não para.
    chamadaSemCadastro($this->central, $this->hd.'-B');
    expect(cadastroNovo($this->central, $this->cnpj, $this->hd.'-B'))->toBe('S;Cliente e equipamento liberados');

    expect(cadastroNovo($this->central, $this->cnpj, $this->hd.'-NOVA'))->toBe('N;Motivo não informado');
    expect(DB::table('business')->where('cnpj', $this->cnpj)->count())->toBe(1);
});

it('bloquear a máquina no painel vale mesmo para quem entrou liberado', function () {
    chamadaSemCadastro($this->central, $this->hd);
    cadastroNovo($this->central, $this->cnpj, $this->hd);
    DB::table('licenca_computador')->where('hd', $this->hd)->update(['bloqueado' => 1, 'motivo' => 'Contrato encerrado']); // SUPERADMIN: fixture

    expect(cadastroNovo($this->central, $this->cnpj, $this->hd))->toBe('N;Contrato encerrado');
});

it('não libera com chamada que não prova uso anterior', function (array $mais) {
    chamadaSemCadastro($this->central, $this->hd, $mais);

    expect(cadastroNovo($this->central, $this->cnpj, $this->hd))->toBe('N;Motivo não informado');
})->with([
    'de outra empresa (99)' => [['business_id' => 99]],
    'de máquina já cadastrada' => [['licenca_id' => 1]],
    'recusada' => [['http_status' => 401]],
    'antiga demais' => [['created_at' => '2020-01-01 00:00:00']],
    'depois do cadastro' => [['created_at' => '2037-01-01 00:00:00']],
]);

it('mesmo HD em outra empresa não libera a empresa nova', function () {
    // Em produção um mesmo número de HD aparece em 45 empresas: ele sozinho não prova uso anterior.
    chamadaSemCadastro($this->central, $this->hd, [], 'Outra Empresa Ficticia');

    expect(cadastroNovo($this->central, $this->cnpj, $this->hd))->toBe('N;Motivo não informado');
});

it('reconhece a empresa com acento, espaço a mais ou CPF no nome, pelo registro que o próprio middleware grava', function (string $nome) {
    // 1ª chamada real, ainda sem cadastro (falta a UF): quem grava o registro é o middleware, com o CPF apagado.
    $this->travel(-1)->days();
    expect(cadastroNovo($this->central, $this->cnpj, $this->hd, ['RAZAOSOCIAL' => $nome], ['UF']))->toBe('S;Cliente e equipamento liberados');
    $this->travelBack();
    expect(DB::table('licenca_log')->where('metadata->hd', $this->hd)->whereNull('licenca_id')->count())->toBe(1);

    expect(cadastroNovo($this->central, $this->cnpj, $this->hd, ['RAZAOSOCIAL' => $nome]))->toBe('S;Cliente e equipamento liberados');
    expect((int) DB::table('licenca_computador')->where('hd', $this->hd)->value('bloqueado'))->toBe(0);
})->with([
    'acento e espaço' => ['Confecções  São José Fictícia'],
    'MEI com CPF gerado' => ['Fulano Ficticio '.\Faker\Factory::create('pt_BR')->cpf()],
    'MEI com CPF gerado, sem pontuação' => ['Fulano Ficticio '.\Faker\Factory::create('pt_BR')->cpf(false)],
    'aspas no nome' => ['Loja "Ficticia" Ltda'],
]);

it('empresa que já tem cadastro não ganha máquina liberada', function () {
    DB::table('business')->where('id', 99)->update(['cnpj' => $this->cnpj, 'officeimpresso_bloqueado' => 0, 'created_at' => now()->subYear()]);
    chamadaSemCadastro($this->central, $this->hd);

    expect(cadastroNovo($this->central, $this->cnpj, $this->hd))->toBe('N;Motivo não informado');
});

it('cadastro que falha por outro motivo não para o cliente nem deixa empresa pela metade', function () {
    expect(cadastroNovo($this->central, $this->cnpj, $this->hd, [], ['UF']))->toBe('S;Cliente e equipamento liberados');
    expect(DB::table('business')->where('cnpj', $this->cnpj)->count())->toBe(0);
    expect(DB::table('licenca_computador')->where('hd', $this->hd)->count())->toBe(0);
});
