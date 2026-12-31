<?php

declare(strict_types=1);

use App\Contracts\Ia\LimiteDeIa;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Jobs\EnviarLinkAprovacaoWhatsappJob;
use Modules\OficinaAuto\Services\Recursos\RecursosDaOficina;
use Tests\Support\OficinaFixture;
use Tests\Support\WithSeededTenant;
use Tests\TestCase;

uses(TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

/**
 * Tela da plataforma que liga as funções da oficina por empresa, sem prender OS em andamento.
 *
 * @covers-us US-OFICINA-050
 */
beforeEach(function () {
    if (! OficinaFixture::pronto()) {
        $this->markTestSkipped('Precisa do MySQL com o schema do UltimatePOS (lane oficinaauto-pest).');
    }
    Bus::fake([EnviarLinkAprovacaoWhatsappJob::class]);
    $this->withoutVite();
    $this->f = new OficinaFixture($this);
    config(['constants.administrator_usernames' => $this->f->gerente->username]);
    $this->outra = (int) DB::table('business')->where('id', '!=', $this->f->biz)->value('id');
    $this->iaCom = function (bool $parada) {
        $this->mock(LimiteDeIa::class)->shouldReceive('estado')->andReturn(['respostas' => 0, 'franquia' => $parada ? null : 100, 'parada' => $parada, 'conversa_parada' => false, 'volta_em' => '']);
    };
    ($this->iaCom)(false);
});

function funcoesDa($teste, int $empresa): array
{
    $props = $teste->get('/oficina-auto/funcoes?busca='.$empresa)->assertOk()->viewData('page')['props'];

    return collect(collect($props['empresas'])->firstWhere('id', $empresa)['funcoes'])->keyBy('chave')->all();
}

it('UC-OFE-01 · só quem cuida da plataforma abre e muda; o dono da oficina não', function () {
    $url = '/oficina-auto/funcoes/'.$this->f->biz;
    config(['constants.administrator_usernames' => 'outra-pessoa']);
    $this->get('/oficina-auto/funcoes')->assertForbidden();
    $this->putJson($url, ['ligar' => ['controle']])->assertForbidden();
    expect(app(RecursosDaOficina::class)->ligados($this->f->biz))->toBe([]);
});

it('UC-OFE-02 · liga e desliga na empresa escolhida, e em nenhuma outra', function () {
    $url = '/oficina-auto/funcoes/'.$this->f->biz;
    $this->putJson($url, ['ligar' => ['controle', 'venda']])->assertOk()->assertJsonPath('empresa.id', $this->f->biz);
    expect(app(RecursosDaOficina::class)->ligados($this->f->biz))->toBe(['controle', 'venda'])
        ->and(app(RecursosDaOficina::class)->ligados($this->outra))->toBe([]);

    $this->putJson($url, ['desligar' => ['controle']])->assertOk();
    app()->forgetScopedInstances();
    expect(app(RecursosDaOficina::class)->ligados($this->f->biz))->toBe(['venda']);
    $eventos = DB::table('oficina_os_eventos')->where('business_id', $this->f->biz)->where('tipo', 'funcoes_mudadas')->orderBy('id')->get();
    expect($eventos)->toHaveCount(2)->and((int) $eventos[0]->user_id)->toBe((int) $this->f->gerente->id)
        ->and(json_decode($eventos[1]->dados, true))->toBe(['antes' => ['controle', 'venda'], 'depois' => ['venda']]);
    $this->putJson('/oficina-auto/funcoes/'.$this->f->biz, ['ligar' => ['inventada']])->assertUnprocessable();
    $this->putJson('/oficina-auto/funcoes/99999999', ['ligar' => ['controle']])->assertNotFound();
});

it('UC-OFE-03 · carro pronto com valor a receber segura a função Entrega, até receber', function () {
    [$os] = $this->f->osOrcada('pronto_retirada');
    expect($this->f->linha($os)->status)->toBe('concluida')
        ->and(funcoesDa($this, $this->f->biz)['entrega']['motivo'])->toContain('valor a receber');
    $url = '/oficina-auto/funcoes/'.$this->f->biz;
    $this->putJson($url, ['ligar' => ['controle', 'entrega']])->assertUnprocessable()->assertJsonPath('message', fn ($m) => str_contains($m, 'fica desligada'));
    app()->forgetScopedInstances();
    expect(app(RecursosDaOficina::class)->ligados($this->f->biz))->toBe([]);

    // A prova de que a recusa não é à toa: com a função ligada à força, este carro não sai.
    $this->f->ligar('entrega');
    $this->f->acao($os, 'entregar')->assertUnprocessable();
    $this->f->ligar();

    $this->f->receber((int) $this->f->venda($os)->id);
    expect(funcoesDa($this, $this->f->biz)['entrega']['motivo'])->toBeNull();
    $this->putJson($url, ['ligar' => ['entrega']])->assertOk();
    $this->f->acao($os, 'entregar')->assertOk();
});

it('UC-OFE-04 · Equipe espera quando esconderia o preço de alguém', function () {
    $atendente = $this->f->usuario(['oficinaauto.service_order.view']);
    expect($atendente)->toBeInstanceOf(User::class)
        ->and(funcoesDa($this, $this->f->biz)['equipe']['motivo'])->toContain('ver preço');
    $atendente->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('oficinaauto.valores.view', 'web'));
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    expect((string) funcoesDa($this, $this->f->biz)['equipe']['motivo'])->not->toContain('1 pessoa deixaria');
});

it('UC-OFE-05 · sem limite de IA a função IA espera; com uma unidade só, Unidades também', function () {
    ($this->iaCom)(true);
    $url = '/oficina-auto/funcoes/'.$this->f->biz;
    expect(funcoesDa($this, $this->f->biz)['ia']['motivo'])->toContain('IA');
    $this->putJson($url, ['ligar' => ['ia']])->assertUnprocessable();
    // Duas unidades e alguém sem nenhuma marcada: a pessoa deixaria de ver as OS novas.
    \Tests\Support\EstoqueFixture::locationId($this->f->biz, '-OFY');
    DB::table('business_locations')->where('business_id', $this->f->biz)->update(['is_active' => 1]);
    $this->f->usuario(['oficinaauto.service_order.view']);
    expect(funcoesDa($this, $this->f->biz)['unidades']['motivo'])->toContain('sem unidade no cadastro');
    DB::table('business_locations')->where('business_id', $this->f->biz)->where('id', '!=', $this->f->loc)->update(['is_active' => 0]);
    expect(funcoesDa($this, $this->f->biz)['unidades']['motivo'])->toContain('uma unidade só');
    DB::table('business_locations')->where('business_id', $this->f->biz)->update(['is_active' => 0]);
    expect(funcoesDa($this, $this->f->biz)['venda']['motivo'])->toContain('não tem loja ativa');
});

it('UC-OFE-06 · a lista traz só quem contratou a oficina, mesmo para superadmin; procurar acha as outras e avisa', function () {
    $lista = fn (string $busca = '') => collect($this->get('/oficina-auto/funcoes'.$busca)->assertOk()->viewData('page')['props']['empresas'])->keyBy('id');
    expect($lista()->has($this->f->biz))->toBeFalse()
        ->and($lista('?busca='.$this->f->biz)[$this->f->biz]['pacote'])->toBeFalse();

    $pacote = DB::table('packages')->insertGetId(['name' => 'Oficina Exemplo', 'description' => '', 'location_count' => 0, 'user_count' => 0, 'product_count' => 0,
        'invoice_count' => 0, 'interval' => 'months', 'interval_count' => 1, 'trial_days' => 0, 'price' => 0, 'created_by' => $this->f->gerente->id, 'custom_permissions' => '']);
    DB::table('subscriptions')->insert(['business_id' => $this->f->biz, 'package_id' => $pacote, 'start_date' => now()->subDay()->toDateString(), 'end_date' => now()->addMonth()->toDateString(),
        'package_price' => 0, 'package_details' => json_encode(['oficina_auto_module' => 1]), 'created_id' => $this->f->gerente->id, 'status' => 'approved']);
    expect($lista()->has($this->f->biz))->toBeTrue()->and($lista()[$this->f->biz]['pacote'])->toBeTrue()
        ->and($lista()->has($this->outra))->toBeFalse();
});
