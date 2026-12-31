<?php

declare(strict_types=1);

use App\Contracts\Financeiro\TitulosDaPessoa;
use App\Services\Acesso\Alcance;
use App\Services\Acesso\ContasDaPessoa;
use App\Services\Acesso\LojasPermitidas;
use App\Services\Acesso\RegrasDaEmpresa;
use App\Services\Loja\RecebimentoDaDivida;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro;
use Spatie\Permission\Models\Permission;
use Tests\Support\CenarioDoDinheiro;
use Tests\Support\EstoqueFixture;
use Tests\Support\PessoaLimitada;

uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

/**
 * US-FIN-102 · conserto do filtro por loja: empresa de uma loja só não limita ninguém por loja. Loja desativada ou apagada que já
 * teve movimento conta como outra loja.
 */
beforeEach(function () {
    $this->travelTo('2031-04-15 10:00:00');
    $this->prepararDinheiro();
    $this->permissoes = ['financeiro.access', 'financeiro.dashboard.view', 'financeiro.contas_receber.view', 'financeiro.contas_pagar.view', 'financeiro.relatorios.view', 'recurringbilling.access',
        'recurringbilling.invoices.view', 'direct_sell.view', 'sell.payments', 'customer.view'];
    $this->eu = $this->usuarioComPermissoes([...$this->permissoes, 'access_all_locations'], $this->seededTenant());
    $this->outra = EstoqueFixture::locationId($this->biz, '-UL-'.uniqid());
    app(RecursosDoFinanceiro::class)->definir($this->biz, 'por_loja', true, (int) $this->eu->id);
    /** Só estas lojas ficam ativas na empresa. */
    $this->ativas = function (int ...$lojas): void {
        DB::table('business_locations')->where('business_id', $this->biz)->update(['is_active' => 0]);
        DB::table('business_locations')->whereIn('id', $lojas)->update(['is_active' => 1]);
    };
    $this->pessoa = function (?int $loja): User {
        $u = $this->usuarioComPermissoes($this->permissoes, $this->seededTenant());
        $loja === null || $u->givePermissionTo(Permission::findOrCreate("location.{$loja}", 'web'));

        return User::findOrFail($u->id);
    };
    $this->daqui = $this->transacao('sell', 100);
    $this->deLa = $this->transacao('sell', 777, ['location_id' => $this->outra]);
    /** O que a pessoa vê: as duas contas na lista, a tela que soma a empresa, a tela Faturas e a dívida do cliente. */
    $this->ve = function (User $u): array {
        $this->como($u);
        $ids = [$this->tituloDe($this->daqui)->id, $this->tituloDe($this->deLa)->id];

        return [
            'contas' => ContasDaPessoa::limitar(DB::table('fin_titulos')->where('business_id', $this->biz)->whereIn('id', $ids), $this->biz)->orderBy('id')->pluck('valor_total')->map(fn ($v) => (float) $v)->all(),
            'telas' => [$this->como($u)->get('/financeiro/fluxo')->status(), $this->como($u)->get('/recurring-billing/faturas')->status(), $this->como($u)->get("/financeiro/unificado/{$ids[1]}/anexos")->status()],
            'divida' => (float) app(RecebimentoDaDivida::class)->resumo($this->biz, (int) $this->daqui->contact_id, '2031-04-15')['total'],
            'turnos' => app(TitulosDaPessoa::class)->lojas($this->biz, $u) === null,
        ];
    };
    $this->tudo = ['contas' => [100.0, 777.0], 'telas' => [200, 200, 200], 'divida' => 877.0, 'turnos' => true];
    $this->pagar = fn (User $u) => $this->como($u)->post('/payments', ['transaction_id' => $this->deLa->id, 'amount' => '10,00', 'method' => 'cash', 'paid_on' => now()->format('d/m/Y H:i')])->status();
    $this->parte = fn (array $contas, float $divida): array => ['contas' => $contas, 'telas' => [403, 403, in_array(777.0, $contas, true) ? 200 : 404], 'divida' => $divida, 'turnos' => false];
    // Uma loja fechada que nunca teve nada, e só a daqui aberta.
    $this->vazia = EstoqueFixture::locationId($this->biz, '-UV-'.uniqid());
    $this->semMovimento = fn () => PessoaLimitada::movimentoSoEm($this->biz, $this->local);
    ($this->ativas)($this->local);
});
afterEach(fn () => $this->travelBack());

it('US-FIN-102 · conserto do filtro por loja · loja desativada sem movimento não limita, e a segunda ativa traz o limite na hora', function (bool $marcada) {
    ($this->semMovimento)();
    $u = ($this->pessoa)($marcada ? $this->local : null);
    expect(($this->ve)($u))->toBe($this->tudo)->and(($this->pagar)($u))->toBe(302);
    DB::table('transaction_payments')->where('transaction_id', $this->deLa->id)->delete();
    // Duas lojas ativas: o limite volta, sem entrar de novo nem ligar nada.
    ($this->ativas)($this->local, $this->vazia);
    expect(($this->ve)($u))->toBe(($this->parte)($marcada ? [100.0, 777.0] : [], $marcada ? 877.0 : 0.0));
    ($this->ativas)($this->local);
    expect(($this->ve)($u))->toBe($this->tudo)->and(($this->ve)($this->eu))->toBe($this->tudo);
    // A desativada volta a contar no primeiro lançamento dela.
    DB::table('transactions')->where('id', $this->deLa->id)->update(['location_id' => $this->outra]);
    expect(($this->ve)($u))->toBe(($this->parte)($marcada ? [100.0] : [], $marcada ? 100.0 : 0.0));
})->with(['com a loja marcada' => true, 'sem loja marcada' => false]);

it('US-FIN-102 · conserto do filtro por loja · loja fechada com lançamento segue separada', function (string $como) {
    if ($como === 'apagada') {
        DB::table('business_locations')->where('id', $this->outra)->update(['is_active' => 1, 'deleted_at' => now()]);
    }
    [$daqui, $soDela, $nenhuma] = [($this->pessoa)($this->local), ($this->pessoa)($this->outra), ($this->pessoa)(null)];
    expect(($this->ve)($daqui))->toBe(($this->parte)([100.0], 100.0))->and(($this->pagar)($daqui))->toBe(403)
        // Quem era só da fechada continua nela: não passa a ver a outra loja nem as telas que somam a empresa.
        ->and(($this->ve)($soDela))->toBe(($this->parte)([777.0], 777.0))
        ->and(($this->ve)($nenhuma))->toBe(($this->parte)([], 0.0))
        ->and(($this->ve)($this->eu))->toBe($this->tudo);
    // Marcar a pessoa na fechada é o que abre as contas de lá.
    $daqui->givePermissionTo("location.{$this->outra}");
    expect(($this->ve)(User::findOrFail($daqui->id))['contas'])->toBe([100.0, 777.0]);
})->with(['desativada', 'apagada']);

it('US-FIN-102 · conserto do filtro por loja · o que conta como movimento', function (string $tabela) {
    ($this->semMovimento)();
    $u = ($this->pessoa)($this->local);
    expect(LojasPermitidas::daPessoa($u, $this->biz))->toBeNull();
    $agora = ['created_at' => now(), 'updated_at' => now()];
    match ($tabela) {
        'compra', 'despesa' => $this->transacao($tabela === 'compra' ? 'purchase' : 'expense', 10, ['location_id' => $this->vazia]),
        'caixa' => DB::table('cash_registers')->insert($agora + ['business_id' => $this->biz, 'location_id' => $this->vazia, 'user_id' => $this->eu->id, 'status' => 'close']),
        'estoque' => EstoqueFixture::setStock(EstoqueFixture::singleProduct($this->biz), 0, $this->vazia, 3),
        'os da oficina' => DB::table('oficina_os_fichas')->insert($agora + ['business_id' => $this->biz, 'service_order_id' => 987654321, 'location_id' => $this->vazia]),
        'os da gráfica' => DB::table('comvis_os')->insert($agora + ['business_id' => $this->biz, 'numero' => 'UL-'.uniqid(), 'producao_location_id' => $this->vazia]),
    };
    expect(LojasPermitidas::daPessoa($u, $this->biz))->toBe([$this->local]);
    // O que é de outra empresa não muda nada aqui. Ela tem duas lojas, criadas pelo teste, para o limite valer lá.
    EstoqueFixture::locationId(99, '-U1-'.uniqid());
    EstoqueFixture::locationId(99, '-U2-'.uniqid());
    expect(LojasPermitidas::daPessoa($u, 99))->toBe([]);
})->with(['compra', 'despesa', 'caixa', 'estoque', 'os da oficina', 'os da gráfica']);

it('US-FIN-102 · conserto do filtro por loja · nenhuma loja ativa segue limitando', function () {
    ($this->semMovimento)();
    ($this->ativas)();
    expect(LojasPermitidas::daPessoa(($this->pessoa)($this->local), $this->biz))->toBe([$this->local]);
});

it('US-FIN-102 · conserto do filtro por loja · o centro de custo limita também com uma loja só', function () {
    ($this->semMovimento)();
    $u = ($this->pessoa)($this->local);
    app(Alcance::class)->salvar($u, [], [PessoaLimitada::centro($this->biz)]);
    $u = User::findOrFail($u->id);
    expect(ContasDaPessoa::limitada($this->biz, $u))->toBeTrue()->and(($this->ve)($u)['contas'])->toBe([])->and(($this->ve)($u)['telas'])->toBe([403, 403, 404]);
});

it('US-FIN-102 · conserto do filtro por loja · a regra de Segurança e o fechamento fiscal usam o mesmo ponto', function () {
    app(RecursosDoFinanceiro::class)->definir($this->biz, 'por_loja', false, (int) $this->eu->id);
    app(RegrasDaEmpresa::class)->salvar($this->biz, ['conferir_loja' => true]);
    // De quem é a loja da vez, a venda de lá e o fechamento fiscal, que soma a empresa. O aviso da trava é o que se procura.
    $barra = function (User $u): array {
        $fiscal = $this->como($u)->getJson('/fiscal/sped');

        return [LojasPermitidas::de($u), $this->como($u)->getJson("/payments/{$this->deLa->id}")->status() === 403,
            $fiscal->status() === 403 && str_contains((string) $fiscal->json('message'), 'soma a empresa inteira')];
    };
    [$nenhuma, $soDela] = [($this->pessoa)(null), ($this->pessoa)($this->outra)];
    expect($barra($nenhuma))->toBe([[], true, true])->and($barra($soDela))->toBe([[$this->outra], false, true]);
    ($this->semMovimento)();
    expect($barra($nenhuma))->toBe([null, false, false])->and($barra($soDela))->toBe([null, false, false]);
    ($this->ativas)($this->local, $this->outra);
    expect($barra($nenhuma))->toBe([[], true, true]);
});
