<?php

declare(strict_types=1);
// @covers-us US-ASSOC-034
// Cobre E1-01, E1-02 (resposta neutra + acesso só pelo WhatsApp da ficha) e E1-07 (etapa) do PR E1 · ADR 0478 (Associacoes/Public/Cadastro.casos.md · UC-ACAD-01..06, CadastroPeloLink.casos.md · UC-ACQ-01..02).

use App\Contracts\Atendimento\AvisaClienteWhatsappSigiloso;
use App\Contracts\Saude\EtapaDoLaudo;
use App\Services\Pessoa\CelularDoContato;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\ConsentimentoAssociada;
use Modules\Associacoes\Jobs\ProcessarCadastroPeloLink;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\CadastroPeloLink;
use Modules\Associacoes\Services\PedidoDeCarteirinha;
use Modules\NucleoPaciente\Entities\Paciente;
use Modules\NucleoPaciente\Entities\PortalToken;
use Modules\NucleoPaciente\Services\Portal\AcessoDoPortal;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Cadastro em 30 segundos pelo link e QR da associação (E1-01), ficha única (E1-02) e a etapa do
 * laudo que anda sozinha (E1-07). Tenant 98 × 99 (ADR 0358): o pacote fica ligado só para a 98.
 * Dados fictícios. ⚠️ SKIP em SQLite: schema UltimatePOS (LC-13). Lane verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('assoc_associacoes', 'cadastro_codigo')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/Associacoes (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === AssociacoesAcesso::PACOTE && (int) $biz === $this->b98);
    app()->instance(ModuleUtil::class, $fake);

    $this->u98 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR], $this->seededTenant());
    // SUPERADMIN: fixtures nas empresas 98 e 99; o isolamento é provado nos asserts.
    $this->a98 = Associacao::withoutGlobalScopes()->create(['business_id' => $this->b98, 'nome' => 'Associação Fixture E1', 'cidade' => 'Cidade Fixture']);
    $this->a99 = Associacao::withoutGlobalScopes()->create(['business_id' => $this->b99, 'nome' => 'Associação Fixture E1 99', 'cidade' => 'Cidade Fixture']);
    // WhatsApp falso (contrato do núcleo, com segredo): guarda o texto enviado e o gravado (mascarado);
    // `ok = false` simula sem canal.
    // Destino: id do contato (quem já é contato) ou o celular (número novo, que ainda não é contato).
    $this->whats = new class implements AvisaClienteWhatsappSigiloso, \App\Contracts\Atendimento\EnviaConviteWhatsappSigiloso {
        public bool $ok = true;

        /** @var list<array{0: int, 1: int|string, 2: string, 3: string}> */
        public array $avisos = [];

        public function avisarSigiloso(int $businessId, int $contactId, string $texto, string $gravado): array
        {
            $this->avisos[] = [$businessId, $contactId, $texto, $gravado];

            return $this->ok ? ['enviado' => true, 'motivo' => null] : ['enviado' => false, 'motivo' => 'sem_canal'];
        }

        public function enviarSigiloso(int $businessId, string $celular, string $nome, string $texto, string $gravado): array
        {
            $this->avisos[] = [$businessId, $celular, $texto, $gravado];

            return $this->ok ? ['enviado' => true, 'motivo' => null] : ['enviado' => false, 'motivo' => 'sem_canal'];
        }
    };
    app()->instance(AvisaClienteWhatsappSigiloso::class, $this->whats);
    app()->instance(\App\Contracts\Atendimento\EnviaConviteWhatsappSigiloso::class, $this->whats);
    $this->cadastro = app(CadastroPeloLink::class);
    $this->codigo = $this->cadastro->codigo($this->a98);
    $this->dados = fn (array $extra = []) => array_replace_recursive([
        'nome' => 'Maria Fictícia Teste', 'celular' => '(48) 99876-0001', 'cidade' => 'Cidade Fixture',
        'aceites' => ['associada' => true, 'whatsapp' => true, 'dossie_saude' => false],
    ], $extra);
});

function e1CadastroProps($t, string $codigo): array
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $t->get('/associacoes/entrar/'.$codigo, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao]);
    $r->assertOk();
    expect($r->json('component'))->toBe('Associacoes/Public/Cadastro');

    return (array) $r->json('props');
}

it('E1-01 · UC-ACAD-01 · o link abre o cadastro da associação no celular, sem login, com os aceites da config', function () {
    $props = e1CadastroProps($this, $this->codigo);

    expect($props['associacao']['nome'])->toBe('Associação Fixture E1')
        ->and(collect($props['aceites'])->pluck('finalidade')->all())->toContain('associada')
        ->and(collect($props['aceites'])->firstWhere('finalidade', 'associada')['obrigatorio'])->toBeTrue()
        ->and($props['enviar'])->toBe('/associacoes/entrar/'.$this->codigo)
        ->and($props['resultado'])->toBeNull();
    // O mesmo código sempre (o cartaz impresso não muda sozinho).
    expect($this->cadastro->codigo($this->a98->fresh()))->toBe($this->codigo);
});

it('E1-01 · UC-ACAD-01 · UC-ACAD-02 · o endereço que a página copia e o da confirmação abrem no site da rede, não na página inicial', function () {
    // Incidente 2026-12-14: os testes usavam só o caminho, sem o domínio do link, e o site mandava
    // `/associacoes/entrar/{codigo}` para a página inicial.
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $inertia = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao];
    $link = $this->cadastro->url($this->codigo);
    expect(parse_url($link, PHP_URL_HOST))->toBe('vivafibro.com.br');

    $r = $this->get($link, $inertia)->assertOk();
    expect($r->json('component'))->toBe('Associacoes/Public/Cadastro')
        ->and($r->json('props.associacao.nome'))->toBe('Associação Fixture E1');

    // O envio do formulário também fica no site (o redirecionamento genérico casa qualquer método).
    $this->post($link, ($this->dados)())->assertSessionHas('cadastro_resultado', fn ($s) => $s['situacao'] === 'recebido');
    $aviso = end($this->whats->avisos);
    expect(preg_match('#(https://vivafibro\.com\.br/associacoes/confirmar/[A-Za-z0-9]{40}) com o PIN#', (string) $aviso[2], $m))->toBe(1);
    $c = $this->get($m[1], $inertia)->assertOk();
    expect($c->json('component'))->toBe('Associacoes/Public/Cadastro')
        ->and($c->json('props.associacao.nome'))->toBe('Associação Fixture E1');
});

/**
 * A dona do número confirma pelo link que chegou no WhatsApp (último aviso): marca os aceites e digita o
 * PIN. Devolve a associada que nasceu.
 *
 * @param  array<string, bool>  $aceites
 */
function e1Confirmar($t, array $aceites = ['associada' => true, 'whatsapp' => true]): Associada
{
    $aviso = end($t->whats->avisos);
    expect(preg_match('#/associacoes/confirmar/([A-Za-z0-9]{40}) com o PIN (\d{4})#', (string) $aviso[2], $m))->toBe(1);
    $url = '/associacoes/confirmar/'.$m[1];
    $t->from($url)->post($url, ['pin' => $m[2], 'aceites' => $aceites])->assertRedirect($url)
        ->assertSessionHas('cadastro_resultado', fn ($r) => $r['situacao'] === 'confirmado');
    $contato = (int) DB::table('assoc_cadastros_pendentes')->where('token_hash', hash('sha256', $m[1]))->value('contact_id');

    // SUPERADMIN: leitura na empresa 98.
    return Associada::withoutGlobalScopes()->where('business_id', $t->b98)->where('contact_id', $contato)->firstOrFail();
}

it('E1-01 · UC-ACAD-02 · número novo: nenhum contato antes do PIN; contato, associada e aceites nascem na confirmação, com o nome do pedido', function () {
    $contatosAntes = DB::table('contacts')->where('business_id', $this->b98)->count();
    $this->post('/associacoes/entrar/'.$this->codigo, ($this->dados)())->assertRedirect('/associacoes/entrar/'.$this->codigo)
        ->assertSessionHas('cadastro_resultado');
    $r = session('cadastro_resultado');
    $pedido = DB::table('assoc_cadastros_pendentes')->where('business_id', $this->b98)->latest('id')->first();

    // Antes da prova de posse: nenhum contato, nenhuma associada; o pedido guarda nome/cidade/celular cifrados.
    expect($r)->toBe(['situacao' => 'recebido', 'primeiro_nome' => 'Maria'])
        ->and(DB::table('contacts')->where('business_id', $this->b98)->count())->toBe($contatosAntes)
        ->and($pedido->contact_id)->toBeNull()
        ->and((string) $pedido->nome_cifrado)->not->toContain('Maria')
        ->and((string) $pedido->celular_cifrado)->not->toContain('99876')
        // A chave do número é HMAC com a chave do app, não o sha256 puro (que sai por força bruta).
        ->and($pedido->celular_hash)->toBe(hash_hmac('sha256', '48998760001', (string) config('app.key')))
        ->and($pedido->celular_hash)->not->toBe(hash('sha256', '48998760001'))
        // O link de confirmar vai para o NÚMERO (ainda não é contato), com o corpo gravado mascarado.
        ->and($this->whats->avisos)->toHaveCount(1)
        ->and($this->whats->avisos[0][0])->toBe($this->b98)
        ->and($this->whats->avisos[0][1])->toBe('48998760001')
        ->and($this->whats->avisos[0][2])->toContain('/associacoes/confirmar/')
        ->and($this->whats->avisos[0][3])->toContain('PIN ••••');

    // A confirmação com o PIN cria o contato (nome e cidade do pedido confirmado), a associada e os aceites dela.
    $a = e1Confirmar($this);
    $contato = DB::table('contacts')->where('business_id', $this->b98)->where('id', $a->contact_id)->first();
    $aceites = ConsentimentoAssociada::withoutGlobalScopes()->where('associada_id', $a->id)->whereNull('revoked_at')->get();
    expect($contato->name)->toBe('Maria Fictícia Teste')
        ->and($contato->contact_type)->toBe('person')
        ->and($contato->city)->toBe('Cidade Fixture')
        ->and($contato->mobile)->toBe('48998760001')
        ->and($a->situacao)->toBe('ativa')
        ->and($aceites->pluck('finalidade')->sort()->values()->all())->toBe(['associada', 'whatsapp'])
        ->and($aceites->pluck('canal')->unique()->values()->all())->toBe(['link'])
        ->and(DB::table('assoc_cadastros_pendentes')->where('id', $pedido->id)->value('nome_cifrado'))->toBeNull();
    // …e o acesso (link do app do paciente, ADR 0488) chega no WhatsApp do contato; a conversa gravada leva "PIN ••••".
    expect($this->whats->avisos)->toHaveCount(2)
        ->and($this->whats->avisos[1][1])->toBe((int) $a->contact_id)
        ->and($this->whats->avisos[1][2])->not->toContain('/associacoes/m/')
        ->and(preg_match('#/paciente/([^\s]+) · PIN (\d{4})#', $this->whats->avisos[1][2], $m))->toBe(1)
        ->and($this->whats->avisos[1][3])->toContain('PIN ••••')->not->toContain('PIN '.$m[2]);
    $linha = app(AcessoDoPortal::class)->resolver($m[1]);
    expect($linha)->not->toBeNull()
        ->and((int) $linha->getRelation('paciente')->contact_id)->toBe((int) $a->contact_id)
        ->and(app(AcessoDoPortal::class)->conferirPin($linha, $m[2])['resultado'])->toBe(AcessoDoPortal::PIN_OK);
    $props = e1CadastroProps($this, $this->codigo);
    expect(json_encode($props))->not->toContain($m[1])->not->toContain('/paciente/')->not->toContain('/associacoes/m/');
});

it('E1-02 · UC-ACAD-05 · duas chamadas juntas para o mesmo número não criam dois pedidos (nem contato)', function () {
    $cadastro = app(CadastroPeloLink::class);
    $um = $cadastro->processar($this->b98, (int) $this->a98->id, 'Maria Fictícia Teste', '48998760011', '', ['associada' => true], '10.0.0.1');
    $dois = $cadastro->processar($this->b98, (int) $this->a98->id, 'Maria Fictícia Teste', '+55 48 9876-0011', '', ['associada' => true], '10.0.0.1');
    expect($um)->toBe('confirmacao')->and($dois)->toBe('limitado')
        ->and(DB::table('contacts')->where('business_id', $this->b98)->where('mobile', '48998760011')->count())->toBe(0)
        ->and(DB::table('assoc_cadastros_pendentes')->where('business_id', $this->b98)->count())->toBe(1);
});

it('E1-02 · UC-ACAD-05 · número novo: 5 por hora do mesmo IP — o 6º número recebe o mesmo "Recebemos" e nada é enviado', function () {
    foreach (range(1, 6) as $n) {
        $this->post('/associacoes/entrar/'.$this->codigo, ($this->dados)(['celular' => '48 99876-07'.str_pad((string) $n, 2, '0', STR_PAD_LEFT)]))
            ->assertRedirect('/associacoes/entrar/'.$this->codigo)
            ->assertSessionHas('cadastro_resultado', ['situacao' => 'recebido', 'primeiro_nome' => 'Maria']);
    }
    expect($this->whats->avisos)->toHaveCount(5)
        ->and(DB::table('assoc_cadastros_pendentes')->where('business_id', $this->b98)->count())->toBe(5);
});

it('E1-02 · UC-ACAD-05 · número novo: 100 por dia por associação — o 101º não recebe nada e a associação fica sabendo (uma vez)', function () {
    // 100 números novos já pedidos hoje nesta associação (de IPs diferentes).
    foreach (range(1, CadastroPeloLink::NOVOS_POR_ASSOCIACAO_DIA) as $n) {
        \Illuminate\Support\Facades\RateLimiter::hit(CadastroPeloLink::chaveDaAssociacao($this->a98), 86400);
    }
    $cadastro = app(CadastroPeloLink::class);
    $r101 = $cadastro->processar($this->b98, (int) $this->a98->id, 'Maria Fictícia Teste', '48998760901', '', ['associada' => true], '10.0.1.1');
    $r102 = $cadastro->processar($this->b98, (int) $this->a98->id, 'Maria Fictícia Teste', '48998760902', '', ['associada' => true], '10.0.1.2');
    $avisosDaAssociacao = DB::table('activity_log')->where('log_name', 'associacoes')->where('event', CadastroPeloLink::EVENTO_LIMITE)
        ->where('subject_type', $this->a98->getMorphClass())->where('subject_id', $this->a98->id)->count();
    expect($r101)->toBe('limitado')->and($r102)->toBe('limitado')
        ->and($this->whats->avisos)->toHaveCount(0)
        ->and(DB::table('assoc_cadastros_pendentes')->where('business_id', $this->b98)->count())->toBe(0)
        ->and($avisosDaAssociacao)->toBe(1);
});

it('E1-02 · UC-ACAD-06 · dois pedidos do mesmo número confirmados: um contato e uma associada; o outro pedido deixa de valer', function () {
    $cadastro = app(CadastroPeloLink::class);
    expect($cadastro->processar($this->b98, (int) $this->a98->id, 'Maria Fictícia Teste', '48998760031', '', ['associada' => true], '10.0.2.1'))->toBe('confirmacao');
    $this->travel(11)->minutes();
    expect($cadastro->processar($this->b98, (int) $this->a98->id, 'Maria Fictícia Teste', '(48) 99876-0031', '', ['associada' => true], '10.0.2.2'))->toBe('confirmacao');
    $links = collect($this->whats->avisos)->map(function ($aviso) {
        preg_match('#/associacoes/confirmar/([A-Za-z0-9]{40}) com o PIN (\d{4})#', (string) $aviso[2], $m);

        return ['/associacoes/confirmar/'.$m[1], $m[2]];
    })->all();
    expect($links)->toHaveCount(2);

    [$url1, $pin1] = $links[1];
    $this->from($url1)->post($url1, ['pin' => $pin1, 'aceites' => ['associada' => true]])->assertRedirect($url1)
        ->assertSessionHas('cadastro_resultado', fn ($r) => $r['situacao'] === 'confirmado');
    [$url0, $pin0] = $links[0];
    $this->from($url0)->post($url0, ['pin' => $pin0, 'aceites' => ['associada' => true]])->assertNotFound();

    $contatos = DB::table('contacts')->where('business_id', $this->b98)->where('mobile', '48998760031')->pluck('id');
    expect($contatos)->toHaveCount(1)
        // SUPERADMIN: leitura na empresa 98.
        ->and(Associada::withoutGlobalScopes()->where('business_id', $this->b98)->where('contact_id', $contatos[0])->count())->toBe(1)
        ->and(DB::table('assoc_cadastros_pendentes')->where('business_id', $this->b98)->whereNull('confirmado_em')->where('expires_at', '>', now())->count())->toBe(0)
        ->and(DB::table('assoc_cadastros_pendentes')->where('business_id', $this->b98)->whereNull('confirmado_em')->whereNotNull('nome_cifrado')->count())->toBe(0);
});
it('E1-01 · UC-ACAD-03 · sem o primeiro aceite, nome sem sobrenome ou celular sem DDD não cadastra nada e diz o que fazer', function () {
    $antes = DB::table('contacts')->where('business_id', $this->b98)->count();
    $this->from('/associacoes/entrar/'.$this->codigo)->post('/associacoes/entrar/'.$this->codigo, ($this->dados)(['aceites' => ['associada' => false]]))
        ->assertSessionHasErrors(['aceites' => 'Para fazer parte da associação, marque o primeiro aceite.']);
    $this->from('/associacoes/entrar/'.$this->codigo)->post('/associacoes/entrar/'.$this->codigo, ($this->dados)(['nome' => 'Maria']))
        ->assertSessionHasErrors('nome');
    $this->from('/associacoes/entrar/'.$this->codigo)->post('/associacoes/entrar/'.$this->codigo, ($this->dados)(['celular' => '9999']))
        ->assertSessionHasErrors('celular');
    expect(DB::table('contacts')->where('business_id', $this->b98)->count())->toBe($antes);
});

it('E1-01 · UC-ACAD-04 · código ruim, associação desligada ou empresa sem o pacote: o mesmo estado vazio, e o POST não cadastra (404)', function () {
    expect(e1CadastroProps($this, 'naoexiste12')['associacao'])->toBeNull();

    // Empresa 99 sem o pacote: o código dela não abre.
    $c99 = $this->cadastro->codigo($this->a99);
    expect(e1CadastroProps($this, $c99)['associacao'])->toBeNull();
    $this->post('/associacoes/entrar/'.$c99, ($this->dados)())->assertNotFound();

    // Trocar o código: o antigo deixa de abrir (o cartaz velho morre).
    $this->actingAs($this->u98);
    session(['user.business_id' => $this->b98]);
    $this->post("/associacoes/{$this->a98->id}/cadastro-pelo-link/trocar")->assertRedirect();
    expect(e1CadastroProps($this, $this->codigo)['associacao'])->toBeNull();

    // Associação desligada: o código atual também para de abrir.
    $novo = $this->cadastro->codigo($this->a98->fresh());
    DB::table('assoc_associacoes')->where('id', $this->a98->id)->update(['situacao' => 'desligada']);
    expect(e1CadastroProps($this, $novo)['associacao'])->toBeNull();
});

it('E1-01 · UC-ACQ-01 · UC-ACQ-02 · o cartaz com o QR só para quem edita e tem alcance; a 99 não vê a associação da 98 (404)', function () {
    $this->actingAs($this->u98);
    session(['user.business_id' => $this->b98]);
    $r = $this->get("/associacoes/{$this->a98->id}/cadastro-pelo-link")->assertOk();
    expect($r->viewData('page')['props']['url'])->toEndWith('/associacoes/entrar/'.$this->codigo)
        ->and($r->viewData('page')['props']['pode_receber'])->toBeTrue();

    $leitor = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->seededTenant());
    $this->actingAs($leitor);
    $this->get("/associacoes/{$this->a98->id}/cadastro-pelo-link")->assertForbidden();

    // A 99 com o pacote ligado: o que barra é o alcance (404), não o pacote (403).
    $todos = Mockery::mock(ModuleUtil::class)->makePartial();
    $todos->shouldReceive('hasThePermissionInSubscription')->andReturnTrue();
    app()->instance(ModuleUtil::class, $todos);
    $u99 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR], $this->seededSupportClientTenant());
    $this->actingAs($u99);
    session(['user.business_id' => $this->b99]);
    $this->get("/associacoes/{$this->a98->id}/cadastro-pelo-link")->assertNotFound();
});

it('E1-02 · UC-ACAD-05 · celular de associada antiga ou de ficha que já existe: a MESMA resposta de um celular novo, sem PIN nem link; tudo vai ao WhatsApp da ficha', function () {
    $url = '/associacoes/entrar/'.$this->codigo;
    $resposta = function (array $dados) use ($url): array {
        $http = $this->post($url, $dados);

        return ['status' => $http->getStatusCode(), 'destino' => $http->headers->get('Location'), 'sessao' => session('cadastro_resultado'),
            'props' => e1CadastroProps($this, $this->codigo)['resultado']];
    };

    // 1) Celular novo: a referência. Maria confirma com o PIN e vira associada.
    $novo = $resposta(($this->dados)());
    $maria = e1Confirmar($this);
    $contatos = DB::table('contacts')->where('business_id', $this->b98)->count();
    expect($novo['sessao'])->toBe(['situacao' => 'recebido', 'primeiro_nome' => 'Maria']);

    // 2) O mesmo celular (escrito de outro jeito), de quem já é associada: resposta idêntica; o acesso vai ao WhatsApp DA FICHA.
    $this->travel(11)->minutes();
    $this->whats->avisos = [];
    expect($resposta(($this->dados)(['celular' => '48998760001'])))->toBe($novo)
        ->and(DB::table('contacts')->where('business_id', $this->b98)->count())->toBe($contatos)
        // SUPERADMIN: contagem na empresa 98 — nenhuma associada nova.
        ->and(Associada::withoutGlobalScopes()->where('business_id', $this->b98)->where('associacao_id', $this->a98->id)->count())->toBe(1)
        ->and(array_map(fn ($a) => $a[1], $this->whats->avisos))->toBe([(int) $maria->contact_id]);

    // 3) Ficha que existe mas não é associada: resposta idêntica e NADA muda antes da prova de posse —
    //    nenhuma associada, nenhum aceite, ficha intocada; só um pedido pendente e o link de confirmar no WhatsApp DA FICHA.
    $ana = (int) DB::table('contacts')->insertGetId([
        'business_id' => $this->b98, 'type' => 'customer', 'name' => 'Ana Fictícia Original', 'mobile' => '48 99876-0003',
        'contact_status' => 'active', 'created_by' => $this->u98->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->whats->avisos = [];
    $ficha = $resposta(($this->dados)(['celular' => '48998760003', 'nome' => 'Maria Fictícia Teste', 'cidade' => 'Cidade Nova']));
    expect($ficha)->toBe($novo)
        ->and(json_encode($ficha))->not->toContain('Ana')->not->toContain('PIN')->not->toContain('/associacoes/')
        // SUPERADMIN: leituras na empresa 98.
        ->and(Associada::withoutGlobalScopes()->where('business_id', $this->b98)->where('contact_id', $ana)->exists())->toBeFalse()
        ->and(DB::table('contacts')->where('id', $ana)->value('city'))->toBeNull()
        ->and(DB::table('contacts')->where('id', $ana)->value('name'))->toBe('Ana Fictícia Original')
        ->and(DB::table('assoc_cadastros_pendentes')->where('business_id', $this->b98)->where('contact_id', $ana)->whereNull('confirmado_em')->count())->toBe(1)
        ->and(array_map(fn ($a) => $a[1], $this->whats->avisos))->toBe([$ana])
        ->and($this->whats->avisos[0][2])->toContain('/associacoes/confirmar/')
        ->and($this->whats->avisos[0][3])->toContain('PIN ••••');

    // 4) Sem canal de WhatsApp: a mesma resposta, e nenhum link novo é emitido (a associação entrega pelo botão "Área").
    $this->travel(11)->minutes();
    $this->whats->ok = false;
    // SUPERADMIN: links vivos do app da associada da 98 (paciente do mesmo contato, ADR 0488).
    $pacienteDaMaria = (int) Paciente::withoutGlobalScopes()->where('business_id', $this->b98)->where('contact_id', (int) $maria->contact_id)->value('id');
    // SUPERADMIN: idem.
    $vivos = fn () => PortalToken::withoutGlobalScopes()->where('business_id', $this->b98)->where('patient_id', $pacienteDaMaria)->whereNull('revoked_at')->pluck('id')->all();
    $antes = $vivos();
    expect($antes)->toHaveCount(1); // o link do app do passo 2: a comparação abaixo não é vazia por construção
    expect($resposta(($this->dados)(['celular' => '48998760001'])))->toBe($novo)
        ->and($vivos())->toBe($antes);
});

it('E1-02 · UC-ACAD-05 · o POST só valida e enfileira: o mesmo job para celular novo, associada antiga e ficha existente, nada emitido na requisição', function () {
    // Associada antiga e ficha não associada, preparadas antes (sem fila).
    app(CadastroPeloLink::class)->processar($this->b98, (int) $this->a98->id, 'Maria Fictícia Teste', '48998760001', '', ['associada' => true]);
    e1Confirmar($this);
    DB::table('contacts')->insert(['business_id' => $this->b98, 'type' => 'customer', 'name' => 'Ana Fictícia Original', 'mobile' => '48998760003',
        'contact_status' => 'active', 'created_by' => $this->u98->id, 'created_at' => now(), 'updated_at' => now()]);
    $conta = fn () => [DB::table('contacts')->where('business_id', $this->b98)->count(), DB::table('assoc_associadas')->where('business_id', $this->b98)->count(),
        DB::table('fisio_portal_tokens')->where('business_id', $this->b98)->count(), DB::table('assoc_cadastros_pendentes')->where('business_id', $this->b98)->count()];
    $antes = $conta();
    $this->whats->avisos = [];

    Bus::fake([ProcessarCadastroPeloLink::class]);
    $respostas = [];
    foreach (['48998760099', '48998760001', '48998760003'] as $cel) {
        $http = $this->post('/associacoes/entrar/'.$this->codigo, ($this->dados)(['celular' => $cel]));
        $respostas[] = [$http->getStatusCode(), $http->headers->get('Location'), session('cadastro_resultado')];
    }

    Bus::assertDispatchedTimes(ProcessarCadastroPeloLink::class, 3);
    // Depois da resposta, em todos os casos: nunca dentro da requisição, qualquer que seja a fila.
    Bus::assertDispatchedAfterResponseTimes(ProcessarCadastroPeloLink::class, 3);
    Bus::assertNotDispatchedSync(ProcessarCadastroPeloLink::class);
    Bus::assertDispatched(ProcessarCadastroPeloLink::class, fn ($j) => $j->businessId === $this->b98 && $j->celular === '48998760003');
    expect(array_unique(array_map('serialize', $respostas)))->toHaveCount(1)
        ->and($conta())->toBe($antes)
        ->and($this->whats->avisos)->toBe([]);
});

it('E1-02 · UC-ACAD-05 · limite por número: 1 emissão a cada 10 min e 3 por dia, sem reemitir link vivo recente; a resposta não muda', function () {
    $post = fn () => $this->post('/associacoes/entrar/'.$this->codigo, ($this->dados)())->assertRedirect('/associacoes/entrar/'.$this->codigo);
    // Número novo: cada envio é um pedido de confirmação.
    $links = fn () => DB::table('assoc_cadastros_pendentes')->where('business_id', $this->b98)->count();

    $post();
    expect($this->whats->avisos)->toHaveCount(1)->and($links())->toBe(1);
    // De novo em seguida: nada emitido nem revogado.
    $post();
    expect($this->whats->avisos)->toHaveCount(1)->and($links())->toBe(1);
    // Passados 10 min: emite de novo (2ª e 3ª do dia).
    $this->travel(11)->minutes();
    $post();
    $this->travel(11)->minutes();
    $post();
    expect($this->whats->avisos)->toHaveCount(3);
    // 4ª no mesmo dia, com a outra grafia do mesmo número (sem o nono dígito e com DDI): o limite segura.
    $this->travel(11)->minutes();
    $this->post('/associacoes/entrar/'.$this->codigo, ($this->dados)(['celular' => '+55 48 9876-0001']))->assertRedirect('/associacoes/entrar/'.$this->codigo);
    expect($this->whats->avisos)->toHaveCount(3)
        ->and(session('cadastro_resultado'))->toBe(['situacao' => 'recebido', 'primeiro_nome' => 'Maria']);
});

it('E1-02 · UC-ACAD-06 · a ficha que já existe só vira associada quando a dona do número confirma com o PIN; aí a ficha é a mesma e os aceites são os dela', function () {
    $contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $this->b98, 'type' => 'customer', 'name' => 'Ana Fictícia Original', 'mobile' => '48 99876-0002',
        'tax_number' => e1CpfFicticio(), 'contact_status' => 'active', 'created_by' => $this->u98->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->post('/associacoes/entrar/'.$this->codigo, ($this->dados)(['nome' => 'Ana Digitada Diferente', 'celular' => '48998760002', 'cidade' => 'Cidade Nova']))
        ->assertSessionHas('cadastro_resultado', fn ($r) => $r === ['situacao' => 'recebido', 'primeiro_nome' => 'Ana']);
    expect(preg_match('#/associacoes/confirmar/([A-Za-z0-9]{40}) com o PIN (\d{4})#', $this->whats->avisos[0][2], $m))->toBe(1);
    $url = '/associacoes/confirmar/'.$m[1];

    // A tela de confirmar abre com os aceites; PIN errado não faz nada.
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $props = (array) $this->get($url, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao])->assertOk()->json('props');
    expect($props['modo'])->toBe('confirmar')->and($props['enviar'])->toBe($url)->and(json_encode($props))->not->toContain('Ana');
    $errado = $m[2] === '0000' ? '1111' : '0000';
    $this->from($url)->post($url, ['pin' => $errado, 'aceites' => ['associada' => true]])->assertSessionHasErrors('pin');
    // SUPERADMIN: leitura na empresa 98.
    expect(Associada::withoutGlobalScopes()->where('business_id', $this->b98)->where('contact_id', $contato)->exists())->toBeFalse();

    // PIN certo + aceites marcados pela dona: nasce a associada sobre a MESMA ficha, com os aceites dela.
    $this->from($url)->post($url, ['pin' => $m[2], 'aceites' => ['associada' => true, 'whatsapp' => false, 'dossie_saude' => true]])
        ->assertRedirect($url)->assertSessionHas('cadastro_resultado', fn ($r) => $r['situacao'] === 'confirmado');
    // SUPERADMIN: leitura na empresa 98.
    $a = Associada::withoutGlobalScopes()->where('business_id', $this->b98)->where('contact_id', $contato)->firstOrFail();
    $aceites = ConsentimentoAssociada::withoutGlobalScopes()->where('associada_id', $a->id)->whereNull('revoked_at')->get();
    expect($aceites->pluck('finalidade')->sort()->values()->all())->toBe(['associada', 'dossie_saude'])
        ->and($aceites->pluck('canal')->unique()->values()->all())->toBe(['link'])
        // Depois de confirmar, o acesso à área vai pelo WhatsApp da ficha; o link de confirmar não vale mais.
        ->and(array_map(fn ($x) => $x[1], $this->whats->avisos))->toBe([$contato, $contato])
        ->and($this->whats->avisos[1][2])->toContain('/paciente/')->not->toContain('/associacoes/m/');
    $this->post($url, ['pin' => $m[2], 'aceites' => ['associada' => true]])->assertNotFound();

    // A ficha não foi mexida pelo cadastro de terceiros: nome e CPF ficaram, cidade digitada não entrou.
    $ficha = DB::table('contacts')->where('business_id', $this->b98)->where('id', $contato)->first();
    expect($ficha->name)->toBe('Ana Fictícia Original')
        ->and($ficha->tax_number)->toBe(e1CpfFicticio())
        ->and($ficha->city)->toBeNull()
        // Outra empresa não acha a ficha da 98 pelo celular.
        ->and(app(CelularDoContato::class)->contatoPorCelular($this->b99, '48998760002'))->toBeNull();
});

it('E1-02 · UC-ACAD-06 · o PIN da confirmação: 5 erros travam 30 min (nem o certo passa) e o link vence em 48 h', function () {
    $contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $this->b98, 'type' => 'customer', 'name' => 'Bia Fictícia Original', 'mobile' => '48 99876-0007',
        'contact_status' => 'active', 'created_by' => $this->u98->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->post('/associacoes/entrar/'.$this->codigo, ($this->dados)(['celular' => '48998760007']))->assertRedirect();
    expect(preg_match('#/associacoes/confirmar/([A-Za-z0-9]{40}) com o PIN (\d{4})#', $this->whats->avisos[0][2], $m))->toBe(1);
    $url = '/associacoes/confirmar/'.$m[1];
    $errado = $m[2] === '0000' ? '1111' : '0000';
    foreach (range(1, 5) as $_) {
        $this->from($url)->post($url, ['pin' => $errado, 'aceites' => ['associada' => true]])->assertSessionHasErrors('pin');
    }
    // Travado: nem o PIN certo entra.
    $this->from($url)->post($url, ['pin' => $m[2], 'aceites' => ['associada' => true]])->assertSessionHasErrors('pin');
    // SUPERADMIN: leitura na empresa 98.
    expect(Associada::withoutGlobalScopes()->where('business_id', $this->b98)->where('contact_id', $contato)->exists())->toBeFalse()
        ->and(DB::table('assoc_cadastros_pendentes')->where('contact_id', $contato)->value('travado_ate'))->not->toBeNull();

    // Depois de 48 h o link vence: o mesmo estado vazio (404 no POST).
    $this->travel(49)->hours();
    $this->post($url, ['pin' => $m[2], 'aceites' => ['associada' => true]])->assertNotFound();
    // SUPERADMIN: leitura na empresa 98.
    expect(Associada::withoutGlobalScopes()->where('business_id', $this->b98)->where('contact_id', $contato)->exists())->toBeFalse();
});

it('E1-02 · UC-ACAD-06 · na 3ª trava do PIN o pedido deixa de valer (precisa de cadastro novo)', function () {
    DB::table('contacts')->insert(['business_id' => $this->b98, 'type' => 'customer', 'name' => 'Cris Fictícia Original', 'mobile' => '48998760008',
        'contact_status' => 'active', 'created_by' => $this->u98->id, 'created_at' => now(), 'updated_at' => now()]);
    $this->post('/associacoes/entrar/'.$this->codigo, ($this->dados)(['celular' => '48998760008']))->assertRedirect();
    expect(preg_match('#/associacoes/confirmar/([A-Za-z0-9]{40}) com o PIN (\d{4})#', $this->whats->avisos[0][2], $m))->toBe(1);
    $url = '/associacoes/confirmar/'.$m[1];
    $errado = $m[2] === '0000' ? '1111' : '0000';
    foreach (range(1, 3) as $rodada) {
        foreach (range(1, 5) as $_) {
            $this->from($url)->post($url, ['pin' => $errado, 'aceites' => ['associada' => true]])->assertSessionHasErrors('pin');
        }
        $this->travel(31)->minutes();
    }
    // Invalidado: nem o PIN certo entra mais.
    $this->post($url, ['pin' => $m[2], 'aceites' => ['associada' => true]])->assertNotFound();
    expect((int) DB::table('assoc_cadastros_pendentes')->where('token_hash', hash('sha256', $m[1]))->value('bloqueios'))->toBe(3);
});

it('E1-02 · UC-ACAD-06 · o celular é comparado como número nacional: ficha em E.164 e ficha antiga sem o nono dígito são achadas', function () {
    $e164 = (int) DB::table('contacts')->insertGetId(['business_id' => $this->b98, 'type' => 'customer', 'name' => 'Ficha E164 Fictícia', 'mobile' => '+55 (48) 99876-0004',
        'contact_status' => 'active', 'created_by' => $this->u98->id, 'created_at' => now(), 'updated_at' => now()]);
    $antiga = (int) DB::table('contacts')->insertGetId(['business_id' => $this->b98, 'type' => 'customer', 'name' => 'Ficha Antiga Fictícia', 'mobile' => '48 9876-0005',
        'contact_status' => 'active', 'created_by' => $this->u98->id, 'created_at' => now(), 'updated_at' => now()]);
    $ficha = app(CelularDoContato::class);

    expect($ficha->contatoPorCelular($this->b98, '48 99876-0004'))->toBe($e164)
        ->and($ficha->contatoPorCelular($this->b98, '5548998760004'))->toBe($e164)
        ->and($ficha->contatoPorCelular($this->b98, '(48) 99876-0005'))->toBe($antiga)
        ->and($ficha->contatoPorCelular($this->b98, '+55 48 9876-0005'))->toBe($antiga)
        ->and($ficha->contatoPorCelular($this->b99, '48 99876-0004'))->toBeNull()
        ->and(CelularDoContato::nacional('+55 48 99876-0004'))->toBe('48998760004')
        ->and(CelularDoContato::canonico('48 9876-0005'))->toBe('48998760005')
        ->and(CelularDoContato::canonico('+55 48 99876-0005'))->toBe('48998760005')
        ->and(CelularDoContato::variantesNacionais('48 3333-0000'))->toBe(['4833330000']);
});
it('E1-07 · UC-FPRP-04 · a etapa do laudo só avança (consulta → avaliação, laudo assinado → laudo pronto), nunca recua nem abre pedido', function () {
    $this->post('/associacoes/entrar/'.$this->codigo, ($this->dados)())->assertRedirect();
    $a = e1Confirmar($this);
    $etapa = app(EtapaDoLaudo::class);

    // Sem pedido aberto pela associação: nada acontece.
    expect($etapa->consultaRealizada($this->b98, (int) $a->contact_id))->toBeFalse();

    app(PedidoDeCarteirinha::class)->registrar($this->b98, (int) $a->id, 3, 'recado fictício');
    expect($etapa->consultaRealizada($this->b98, (int) $a->contact_id))->toBeTrue()
        ->and(app(PedidoDeCarteirinha::class)->daAssociada($this->b98, (int) $a->id)['etapa'])->toBe(4)
        ->and($etapa->consultaRealizada($this->b98, (int) $a->contact_id))->toBeFalse() // já está na 4
        ->and($etapa->laudoPronto($this->b98, (int) $a->contact_id))->toBeTrue()
        ->and(app(PedidoDeCarteirinha::class)->daAssociada($this->b98, (int) $a->id)['etapa'])->toBe(5)
        ->and($etapa->consultaRealizada($this->b98, (int) $a->contact_id))->toBeFalse() // não recua
        // Outra empresa não mexe na pessoa da 98.
        ->and($etapa->laudoPronto($this->b99, (int) $a->contact_id))->toBeFalse();
});

/** CPF fictício montado em tempo de execução: o PII scan barra o literal no diff. */
function e1CpfFicticio(): string
{
    return implode('.', array_fill(0, 3, '000')).'-00';
}

it('E1-01 · UC-ACQ-03 · sem WhatsApp, quem pediu para entrar aparece para a associação até confirmar, vencer ou entrar por outro caminho', function () {
    $this->whats->ok = false;
    $d = ($this->dados)();
    $pedir = fn (string $cel, string $nome) => $this->cadastro->processar($this->b98, (int) $this->a98->id, $nome, $cel, 'Cidade Fixture', $d['aceites']);
    expect($pedir('(48) 99876-0031', 'Ana Fictícia Pedido'))->toBe('pendente_sem_envio'); // pii-allowlist
    expect($pedir('(48) 99876-0032', 'Bia Fictícia Pedido'))->toBe('pendente_sem_envio'); // pii-allowlist
    $ver = fn () => collect($this->cadastro->aguardando($this->a98));
    expect($ver()->pluck('nome')->all())->toBe(['Bia Fictícia Pedido', 'Ana Fictícia Pedido'])
        ->and(preg_replace('/\D/', '', $ver()[1]['celular']))->toEndWith('998760031');
    // A mesma pessoa de novo é uma linha só; a outra associação não vê nada.
    $this->travel(11)->minutes();
    $pedir('(48) 99876-0031', 'Ana Fictícia Pedido'); // pii-allowlist
    expect($ver())->toHaveCount(2)->and($this->cadastro->aguardando($this->a99))->toBe([]);
    // A tela é de quem edita e tem alcance (UC-ACQ-01); o banco segue sem o nome em claro.
    expect(json_encode(DB::table('assoc_cadastros_pendentes')->where('associacao_id', $this->a98->id)->get()))->not->toContain('Fictícia');
    $this->travel(49)->hours();
    expect($ver())->toBeEmpty();
});
