<?php

declare(strict_types=1);
// @covers-us US-ASSOC-037
// Cobre UC-PACDOC-01..03 e UC-PACMEN-01 (Modules/Associacoes/Resources/js/Pages/Associacoes/Paciente.casos.md).

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\Consentimentos;
use Modules\Associacoes\Services\PedidoDeCarteirinha;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Ficha da associada — aba Documentos (canvas AssocAssociadaDocs) e o cartão da mensalidade
 * (canvas AssocAssociada), US-ASSOC-037. Tenant 98 contra o 99 (ADR 0358). Nomes fictícios.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS (LC-13). A lane é a de MySQL.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('assoc_consentimentos')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/Associacoes (ADR 0358).');
    }
    $this->t98 = $this->seededTenant();
    $this->t99 = $this->seededSupportClientTenant();
    $this->b98 = (int) $this->t98->id;
    $this->b99 = (int) $this->t99->id;

    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === AssociacoesAcesso::PACOTE && in_array((int) $biz, [$this->b98, $this->b99], true));
    app()->instance(ModuleUtil::class, $fake);

    // SUPERADMIN: a ficha da associação de cada empresa.
    $this->a98 = Associacao::withoutGlobalScopes()->create(['business_id' => $this->b98, 'nome' => 'Associação Ficha 98 '.uniqid(), 'cidade' => 'Cidade Fixture']);
    $this->editor98 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR], $this->t98);
    $this->editor99 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR], $this->t99);
});

function fichaDocAssociada(int $biz, int $associacaoId, string $nome): Associada
{
    $contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => $nome,
        'mobile' => '4890'.str_pad((string) random_int(0, 9999999), 7, '0', STR_PAD_LEFT),
        'contact_status' => 'active', 'created_by' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]);

    // SUPERADMIN: fixture direto no banco.
    return Associada::withoutGlobalScopes()->create([
        'business_id' => $biz, 'associacao_id' => $associacaoId, 'contact_id' => $contato,
        'entrou_em' => now()->subMonth()->toDateString(), 'situacao' => 'ativa',
    ]);
}

function fichaDocProps($t, int $id): array
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $t->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $versao, 'X-Requested-With' => 'XMLHttpRequest'])
        ->get("/associacoes/associados/{$id}");
    $r->assertOk();

    return (array) $r->json('props');
}

it('UC-PACDOC-01 · a aba Documentos traz os documentos da carteirinha com situação e validade', function () {
    $a = fichaDocAssociada($this->b98, (int) $this->a98->id, 'Maria Fictícia Souza');
    $this->actingAs($this->editor98);
    session(['user.business_id' => $this->b98]);

    $docs = fichaDocProps($this, (int) $a->id)['documentos'];
    expect(array_column($docs, 'chave'))->toBe(array_keys(PedidoDeCarteirinha::DOCUMENTOS_CARTEIRINHA))
        ->and(collect($docs)->every(fn ($d) => $d['entregue'] === false))->toBeTrue()
        ->and(collect($docs)->firstWhere('chave', 'residencia')['validade'])->toBe('90 dias da emissão');
});

it('UC-PACDOC-02 · "Pedir documentos que faltam" só sai com WhatsApp autorizado, e o sistema não envia', function () {
    $a = fichaDocAssociada($this->b98, (int) $this->a98->id, 'Maria Fictícia Souza');
    $this->actingAs($this->editor98);
    session(['user.business_id' => $this->b98]);

    expect(fichaDocProps($this, (int) $a->id)['pedido_documentos'])->toBeNull();

    app(Consentimentos::class)->conceder($a, Consentimentos::WHATSAPP, 'cadastro');
    $pedido = fichaDocProps($this, (int) $a->id)['pedido_documentos'];
    expect($pedido['mensagem'])->toStartWith('Olá, Maria.')
        ->and($pedido['mensagem'])->toContain('faltam 4 documentos')
        ->and($pedido['link'])->toStartWith('https://wa.me/?text=');

    // Regra pura: nada falta → sem pedido; sem WhatsApp → sem pedido.
    $todos = array_map(static fn ($d) => ['entregue' => true] + $d, PedidoDeCarteirinha::documentos(null));
    expect(PedidoDeCarteirinha::pedidoDeDocumentos('Maria', $todos, true))->toBeNull()
        ->and(PedidoDeCarteirinha::pedidoDeDocumentos('Maria', PedidoDeCarteirinha::documentos(null), false))->toBeNull();
});

it('UC-PACDOC-03 · a 99 não abre a ficha nem os documentos da associada da 98', function () {
    $a = fichaDocAssociada($this->b98, (int) $this->a98->id, 'Maria Fictícia Souza');
    $this->actingAs($this->editor99);
    session(['user.business_id' => $this->b99]);

    $this->get("/associacoes/associados/{$a->id}")->assertNotFound();
});

it('UC-PACMEN-01 · o cartão da mensalidade só lê o histórico do Financeiro: as chaves do título não mudaram', function () {
    $a = fichaDocAssociada($this->b98, (int) $this->a98->id, 'Ana Fictícia Lima');
    $this->actingAs($this->editor98);
    session(['user.business_id' => $this->b98]);

    $m = fichaDocProps($this, (int) $a->id)['mensalidade'];
    // Sem assinatura de mensalidade: nenhum título e nenhum total inventado pela tela.
    expect($m['situacao'])->toBe('sem_mensalidade')
        ->and($m['historico'])->toBe([])
        ->and(array_keys($m))->not->toContain('total')
        ->and(array_keys($m))->not->toContain('em_aberto');
});
