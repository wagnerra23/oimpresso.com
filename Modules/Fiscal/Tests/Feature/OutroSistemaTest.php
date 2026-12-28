<?php

declare(strict_types=1);

// @covers-us US-FISCAL-016 — API de notas e aviso a outro sistema.

use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\Passport;
use Modules\Connector\Entities\WebhookDestino;
use Modules\Connector\Entities\WebhookEntrega;
use Modules\Connector\Jobs\EnviarWebhookSaidaJob;
use Modules\Connector\Services\WebhookSaida\ResolvedorDns;
use Modules\Fiscal\Services\FiscalPacote;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Services\NfeService;
use Tests\Support\EstoqueFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/** Empresas fictícias 98 (a do token) e 99 (a vizinha). Nada sai para a rede: a fila e o HTTP são falsos. */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('connector_webhook_destinos')) {
        $this->markTestSkipped('MySQL-only: notas, vendas e destinos vêm do schema real.');
    }
    Http::fake();
    Queue::fake();
    Storage::fake('nfe_fiscal');
    $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    $this->biz = (int) $this->seededTenant()->id;
    $this->outra = (int) $this->seededSupportClientTenant()->id;
    WebhookDestino::withoutGlobalScopes()->whereIn('business_id', [$this->biz, $this->outra])->delete();
    app()->instance(ResolvedorDns::class, new class extends ResolvedorDns {
        public function __construct() {}
        public function ips(string $host): array
        {
            return $host === 'interno.exemplo.com.br' ? ['10.0.0.5'] : ['93.184.216.34'];
        }
    });
    app()->instance(FiscalPacote::class, Mockery::mock(FiscalPacote::class, ['ativo' => true]));
});

/** @param array<string,mixed> $campos */
function osNota(int $biz, array $campos = []): NfeEmissao
{
    static $n = 640000;
    $n++;

    return NfeEmissao::withoutGlobalScopes()->create($campos + ['business_id' => $biz, 'modelo' => '55', 'serie' => '1', 'numero' => $n, 'status' => 'autorizada', 'cstat' => '100', 'valor_total' => 150,
        'chave_44' => str_pad((string) $n, 44, '4', STR_PAD_LEFT), 'emitido_em' => now()]);
}

/** @param list<string> $permissoes */
function osToken(object $t, array $permissoes): void
{
    config(['passport.private_key' => $t->chaves ??= (function () {
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), $k);

        return $k;
    })(), 'passport.public_key' => openssl_pkey_get_details(openssl_pkey_get_private($t->chaves))['key']]);
    Passport::actingAs($t->usuarioComPermissoes($permissoes), [], 'api');
}

it('UC-FNFE-134 · outro sistema lista, consulta e baixa o XML só das notas da empresa do token, com a função ligada', function () {
    Storage::disk('nfe_fiscal')->put('os/1.xml', '<nfeProc/>');
    $minha = osNota($this->biz, ['xml_path' => 'os/1.xml']);
    $recusada = osNota($this->biz, ['status' => 'rejeitada', 'cstat' => '539', 'motivo' => 'Duplicidade']);
    $alheia = osNota($this->outra);
    osToken($this, ['fiscal.nfe.view']);
    FuncoesDoFiscal::definir($this->biz, []);
    $this->getJson('/api/fiscal/notas')->assertNotFound();

    FuncoesDoFiscal::definir($this->biz, ['api_notas']);
    $ids = array_column($this->getJson('/api/fiscal/notas?desde=' . now()->format('Y-m-d'))->assertOk()->json('notas'), 'id');
    expect($ids)->toContain($minha->id)->toContain($recusada->id)->not->toContain($alheia->id);
    expect(array_column($this->getJson('/api/fiscal/notas?situacao=rejeitada')->json('notas'), 'id'))->toContain($recusada->id)->not->toContain($minha->id);
    $this->getJson("/api/fiscal/notas/{$minha->id}")->assertOk()->assertJson(['numero' => $minha->numero, 'situacao' => 'autorizada', 'chave' => $minha->chave_44, 'valor' => 150, 'motivo' => null]);
    $this->getJson("/api/fiscal/notas/{$recusada->id}")->assertJson(['chave' => null, 'codigo_sefaz' => '539', 'motivo' => 'Duplicidade']);
    expect($this->get("/api/fiscal/notas/{$minha->id}/xml")->assertOk()->getContent())->toBe('<nfeProc/>');
    $this->getJson("/api/fiscal/notas/{$recusada->id}/xml")->assertNotFound();
    $this->getJson("/api/fiscal/notas/{$alheia->id}")->assertNotFound();
    $this->getJson("/api/fiscal/notas/{$alheia->id}/xml")->assertNotFound();
    $this->getJson('/api/fiscal/notas?desde=ontem')->assertStatus(422);

    osToken($this, ['sell.view']);
    $this->getJson('/api/fiscal/notas')->assertForbidden();
});

it('UC-FNFE-135 · pedir a nota pela API usa a mesma emissão da tela, e pedir de novo devolve a mesma', function () {
    $venda = fn (int $biz, string $status = 'final') => (int) DB::table('transactions')->insertGetId(['business_id' => $biz, 'location_id' => DB::table('business_locations')->where('business_id', $biz)->value('id'), 'type' => 'sell',
        'status' => $status, 'payment_status' => 'paid', 'transaction_date' => now(), 'total_before_tax' => 150, 'final_total' => 150, 'created_by' => EstoqueFixture::userId($biz), 'essentials_duration' => 0,
        'created_at' => now(), 'updated_at' => now()]);
    $minha = $venda($this->biz);
    $aberta = $venda($this->biz, 'draft');
    $nfe = Mockery::mock(NfeService::class);
    $nfe->shouldReceive('emitirParaTransaction')->once()->withArgs(fn (Transaction $t, string $m) => $t->id === $minha && $m === '65')
        ->andReturnUsing(fn () => osNota($this->biz, ['transaction_id' => $minha, 'modelo' => '65']));
    app()->instance(NfeService::class, $nfe);
    FuncoesDoFiscal::definir($this->biz, ['api_notas']);

    osToken($this, ['fiscal.nfe.view']);
    $this->postJson("/api/fiscal/vendas/{$minha}/nota", ['modelo' => '65'])->assertForbidden();
    osToken($this, ['fiscal.nfe.acoes']);
    $id = $this->postJson("/api/fiscal/vendas/{$minha}/nota", ['modelo' => '65'])->assertCreated()->assertJson(['venda_id' => $minha, 'ja_existia' => false])->json('id');
    $this->postJson("/api/fiscal/vendas/{$minha}/nota", ['modelo' => '65'])->assertOk()->assertJson(['id' => $id, 'ja_existia' => true]);
    $this->postJson("/api/fiscal/vendas/{$aberta}/nota", ['modelo' => '65'])->assertStatus(422);
    $this->postJson("/api/fiscal/vendas/{$minha}/nota", ['modelo' => '57'])->assertStatus(422);
    $outra = DB::table('business_locations')->where('business_id', $this->outra)->exists() ? $venda($this->outra) : 999999999;
    $this->postJson("/api/fiscal/vendas/{$outra}/nota", ['modelo' => '65'])->assertNotFound();
});

it('UC-FCFG-29 · o aviso vai para o endereço da empresa quando a nota muda, sem nome nem valor, e uma vez só', function () {
    $this->actingAs($this->usuarioComPermissoes(['fiscal.access', 'fiscal.config.edit']))->withSession(['business.id' => $this->biz, 'user.business_id' => $this->biz]);
    $salvar = fn (array $d) => $this->from('/fiscal/config')->post('/fiscal/config/funcoes', $d);
    $salvar(['ligadas' => ['aviso_nota'], 'aviso_url' => 'https://interno.exemplo.com.br/aviso'])->assertSessionHasErrors('aviso_url');
    expect(FuncoesDoFiscal::ligada($this->biz, 'aviso_nota'))->toBeFalse();
    osNota($this->biz);
    expect(WebhookEntrega::withoutGlobalScopes()->where('business_id', $this->biz)->where('evento', 'like', 'nota.%')->count())->toBe(0);

    $salvar(['ligadas' => ['aviso_nota'], 'aviso_url' => 'https://sistema.exemplo.com.br/aviso'])->assertSessionHasNoErrors();
    $entregas = fn (int $biz) => WebhookEntrega::withoutGlobalScopes()->where('business_id', $biz)->whereIn('evento', ['nota.autorizada', 'nota.recusada', 'nota.cancelada'])->orderBy('id')->get();
    $nota = osNota($this->biz, ['status' => 'enviando', 'motivo' => null]);
    osNota($this->outra);
    osNota($this->biz, ['metadata' => ['teste' => 'r1']]); // nota de teste não avisa
    expect($entregas($this->biz))->toHaveCount(0);
    $nota->update(['status' => 'autorizada']);
    $nota->update(['motivo' => 'Autorizado']); // não mudou a situação
    $nota->update(['status' => 'cancelada']);
    $e = $entregas($this->biz);
    expect($e->pluck('evento')->all())->toBe(['nota.autorizada', 'nota.cancelada'])->and($entregas($this->outra))->toHaveCount(0)
        ->and($e[0]->payload['dados'])->toEqual(['nota_id' => $nota->id, 'tipo' => 'nfe', 'serie' => '1', 'numero' => (string) $nota->numero, 'situacao' => 'autorizada', 'venda_id' => null]);
    Queue::assertPushed(EnviarWebhookSaidaJob::class, 2);

    $salvar(['ligadas' => []])->assertSessionHasNoErrors(); // desligou: não avisa mais
    osNota($this->biz);
    expect($entregas($this->biz))->toHaveCount(2);
});
