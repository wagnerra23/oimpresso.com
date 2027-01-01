<?php

declare(strict_types=1);

// Contrato: resources/js/Layouts/AppShellV2.casos.md (UC-SHELL-44).

use App\Contracts\Fiscal\NotasEsperando;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** O número do que espera a pessoa, no menu do Fiscal. Empresas fictícias 98 e 99 (ADR 0358). */
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: as notas vêm do schema real.');
    }
    $this->biz = (int) $this->seededTenant()->id;
    $this->outra = (int) $this->seededSupportClientTenant()->id;
    foreach (['nfe_emissoes', 'nfse_emissoes', 'nfe_dfe_recebidos'] as $tabela) {
        DB::table($tabela)->whereIn('business_id', [$this->biz, $this->outra])->delete();
    }

    $numero = 990000;
    $this->nfe = function (string $status, ?int $biz = null) use (&$numero): void {
        DB::table('nfe_emissoes')->insert(['business_id' => $biz ?? $this->biz, 'modelo' => '55', 'serie' => '9', 'numero' => ++$numero, 'status' => $status,
            'valor_total' => 10, 'emitido_em' => now()->subMonths(4), 'created_at' => now(), 'updated_at' => now()]);
    };
    $this->nfse = function (string $status, ?int $biz = null): void {
        DB::table('nfse_emissoes')->insert(['business_id' => $biz ?? $this->biz, 'rps_numero' => uniqid(), 'idempotency_key' => uniqid(), 'serie' => '1', 'competencia' => now()->startOfMonth()->toDateString(),
            'tomador_nome' => 'Cliente Ficticio', 'lc116_codigo' => '24.01', 'descricao' => 'Placa', 'valor_servicos' => 100, 'aliquota_iss' => 0.03, 'valor_iss' => 3, 'status' => $status,
            'created_at' => now(), 'updated_at' => now()]);
    };
    $this->recebida = function (string $status, ?int $biz = null) use (&$numero): void {
        DB::table('nfe_dfe_recebidos')->insert(['business_id' => $biz ?? $this->biz, 'chave_44' => str_pad((string) ++$numero, 44, '7', STR_PAD_LEFT), 'nsu' => $numero, 'cnpj_emitente' => '00000000000000',
            'nome_emitente' => 'Fornecedor Ficticio', 'valor_total' => 10, 'data_emissao' => now(), 'status_manifestacao' => $status, 'created_at' => now(), 'updated_at' => now()]);
    };
    $this->entrar = function (array $permissoes) {
        $pessoa = $this->usuarioComPermissoes($permissoes);
        $this->actingAs($pessoa);
        session(['user.business_id' => $this->biz, 'business.id' => $this->biz, 'user.id' => $pessoa->id]);

        return $pessoa;
    };
    $this->contar = fn (array $permissoes): array => app(NotasEsperando::class)->daPessoa(($this->entrar)($permissoes), $this->biz);
    /** O número como o layout recebe, no endereço pedido. */
    $this->noLayout = function (string $endereco): ?array {
        $pedido = Request::create($endereco);
        $pedido->setLaravelSession(session()->driver());
        $pedido->setUserResolver(fn () => auth()->user());

        return value(app(HandleInertiaRequests::class)->share($pedido)['shell']['notas_esperando']);
    };
});

const TUDO_DO_FISCAL = ['fiscal.access', 'fiscal.nfe.view', 'fiscal.nfse.view', 'fiscal.dfe.manage'];

it('UC-SHELL-44 · conta a nota recusada de qualquer data e a recebida sem manifestação, e não conta a resolvida', function () {
    foreach (['rejeitada', 'denegada', 'autorizada', 'cancelada', 'pendente'] as $s) {
        ($this->nfe)($s);
    }
    ($this->nfse)('erro');
    ($this->nfse)('emitida');
    foreach (['pendente', 'pendente', 'ciencia', 'confirmada', 'desconhecida', 'nao_realizada'] as $s) {
        ($this->recebida)($s);
    }

    expect(($this->contar)(TUDO_DO_FISCAL))->toBe(['/fiscal' => 3, '/fiscal/dfe' => 3]);
});

it('UC-SHELL-44 · sem nada esperando não há número', function () {
    ($this->nfe)('autorizada');
    expect(($this->contar)(TUDO_DO_FISCAL))->toBe([]);
});

it('UC-SHELL-44 · a nota de outra empresa não entra na conta', function () {
    ($this->nfe)('rejeitada');
    ($this->nfe)('rejeitada', $this->outra);
    ($this->nfse)('erro', $this->outra);
    ($this->recebida)('pendente', $this->outra);
    expect(($this->contar)(TUDO_DO_FISCAL))->toBe(['/fiscal' => 1]);
});

it('UC-SHELL-44 · só conta o que a pessoa pode abrir', function (array $permissoes, array $esperado) {
    ($this->nfe)('rejeitada');
    ($this->nfe)('rejeitada');
    ($this->nfse)('erro');
    ($this->recebida)('pendente');
    expect(($this->contar)($permissoes))->toBe($esperado);
})->with([
    'só o painel' => [['fiscal.access'], []],
    'só NF-e' => [['fiscal.access', 'fiscal.nfe.view'], ['/fiscal' => 2]],
    'só NFS-e' => [['fiscal.access', 'fiscal.nfse.view'], ['/fiscal' => 1]],
    'só recebidas' => [['fiscal.access', 'fiscal.dfe.manage'], ['/fiscal/dfe' => 1]],
    'sem entrar no Fiscal' => [['fiscal.nfe.view', 'fiscal.dfe.manage'], []],
]);

it('UC-SHELL-44 · o layout recebe o número em toda tela do Fiscal, e fora dele nem consulta', function () {
    ($this->nfe)('rejeitada');
    ($this->entrar)(TUDO_DO_FISCAL);
    foreach (['/fiscal', '/fiscal/sped', '/fiscal/config?tab=series', '/nfse/12', '/nfe-brasil/tributacao'] as $endereco) {
        expect(($this->noLayout)($endereco))->toBe(['/fiscal' => 1]);
    }

    DB::enableQueryLog();
    expect(($this->noLayout)('/sells'))->toBeNull()->and(($this->noLayout)('/fiscalizacao'))->toBeNull();
    expect(collect(DB::getQueryLog())->pluck('query')->filter(fn (string $q) => str_contains($q, 'nfe_emissoes')))->toBeEmpty();
});
