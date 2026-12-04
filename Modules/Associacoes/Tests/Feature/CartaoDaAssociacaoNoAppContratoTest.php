<?php

declare(strict_types=1);
// @covers-us US-NP-018

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Assembleia;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\LinkDoAppDaAssociada;
use Modules\Associacoes\Services\MensalidadesDaAssociada;
use Modules\Associacoes\Services\Portal\CartaoDaAssociacao;
use Modules\NucleoPaciente\Entities\Paciente;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * US-NP-018 passo (b) · ADR 0488 D2: o cartão da associação no início do app do paciente (protótipo aprovado
 * por [W] em 2026-12-04, PR #11961).
 *
 * Contrato: (1) a associada ativa vê o cartão com a origem (nome da associação), a carteirinha, a mensalidade
 * e a próxima assembleia marcada para o portal; (2) mensalidade em aberto aparece como alerta, com os meses;
 * (3) o cartão nunca leva dado de saúde; (4) quem não é associada, a desligada e a empresa sem o pacote não
 * veem o cartão; (5) Tier 0: o cartão usa só a empresa do paciente, e a assembleia de outra empresa nunca
 * aparece. Tenants 98 × 99 (ADR 0358).
 *
 * ⚠️ SKIP em SQLite (LC-13). A lane é verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite'
        || ! Schema::hasTable('assoc_assembleias') || ! Schema::hasTable('np_pacientes') || ! Schema::hasTable('fisio_portal_tokens')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Associacoes, NucleoPaciente e Fisio (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;

    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === AssociacoesAcesso::PACOTE && (int) $biz === $this->b98);
    app()->instance(ModuleUtil::class, $fake);

    $this->u98 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->seededTenant());
    $this->a98 = assocCartaoAssociada($this->b98, (int) $this->u98->id);
    $this->paciente = Paciente::garantir($this->b98, (int) $this->a98->contact_id);
    $this->cartao = fn (Paciente $p): ?array => app(CartaoDaAssociacao::class)->cartao($p, 'token-fixture');
});

/** Associação (nome conhecido) + associada ativa (contato fictício) no business dado. */
function assocCartaoAssociada(int $biz, int $userId, string $nome = 'Associação Cartão Fixture'): Associada
{
    // SUPERADMIN: fixture grava na empresa do teste; o isolamento é provado nos asserts.
    $assoc = Associacao::withoutGlobalScopes()->create(['business_id' => $biz, 'nome' => $nome, 'cidade' => 'Cidade Fixture']);
    $contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Associada Cartão Fixture '.uniqid(),
        'mobile' => '48999990000', 'contact_status' => 'active', 'created_by' => $userId,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    // SUPERADMIN: idem.
    $a = Associada::withoutGlobalScopes()->create([
        'business_id' => $biz, 'associacao_id' => $assoc->id, 'contact_id' => $contato, 'entrou_em' => now()->subYear()->toDateString(),
    ]);

    // SUPERADMIN: recarrega com a situação default do banco.
    return Associada::withoutGlobalScopes()->findOrFail($a->id);
}

function assocCartaoAssembleia(int $biz, int $associacaoId, bool $noPortal = true): Assembleia
{
    // SUPERADMIN: fixture direto no banco.
    return Assembleia::withoutGlobalScopes()->create([
        'business_id' => $biz, 'associacao_id' => $associacaoId, 'tipo' => 'ordinaria',
        'data' => now()->addDays(8)->setTime(14, 0), 'local' => 'Sede Fixture', 'pauta' => 'Contas', 'situacao' => 'convocada',
        'mostrar_no_portal' => $noPortal,
    ]);
}

it('a associada ativa vê o cartão da associação com a origem, a carteirinha e a assembleia do portal', function () {
    $a = assocCartaoAssembleia($this->b98, (int) $this->a98->associacao_id);
    assocCartaoAssembleia($this->b98, (int) $this->a98->associacao_id, false); // fora do portal: não aparece

    $c = ($this->cartao)($this->paciente);

    expect($c)->not->toBeNull()
        ->and($c['chave'])->toBe('associacao')
        ->and($c['origem'])->toBe('Associação Cartão Fixture · associação')
        ->and($c['href'])->toBe('/associacoes/m/token-fixture')
        ->and(collect($c['itens'])->pluck('rotulo')->all())->toBe(['Carteirinha', 'Assembleia · '.$a->data->format('d/m, H\h'), 'Meus direitos', 'Minha aposentadoria'])
        ->and($c['itens'][0])->toMatchArray(['valor' => 'Ativa', 'tom' => 'pos', 'href' => '/associacoes/m/token-fixture#assoc-carteirinha'])
        ->and($c['itens'][3]['href'])->toBe('/associacoes/m/token-fixture/aposentadoria')
        ->and($c['alerta'])->toBeFalse();
});

it('mensalidade em aberto vira alerta, com os meses; em dia aparece em dia', function () {
    $contato = (int) $this->a98->contact_id;
    $falso = fn (string $sit, int $meses) => new class($contato, $sit, $meses)
    {
        public function __construct(private int $c, private string $s, private int $m) {}

        /** @return array<int, array{situacao: string, meses: int}> */
        public function situacoes(int $biz, array $contatos): array
        {
            return [$this->c => ['situacao' => $this->s, 'meses' => $this->m]];
        }
    };

    app()->instance(MensalidadesDaAssociada::class, $falso('atrasada', 3));
    $c = ($this->cartao)($this->paciente);
    expect($c['alerta'])->toBeTrue()
        ->and($c['itens'][1])->toMatchArray(['rotulo' => 'Mensalidade', 'valor' => '3 meses em aberto', 'tom' => 'neg']);

    app()->instance(MensalidadesDaAssociada::class, $falso('em_dia', 0));
    $c = ($this->cartao)($this->paciente);
    expect($c['alerta'])->toBeFalse()
        ->and($c['itens'][1])->toMatchArray(['rotulo' => 'Mensalidade', 'valor' => 'Em dia', 'tom' => 'pos']);
});

it('o cartão nunca leva dado de saúde', function () {
    $texto = mb_strtolower(json_encode(($this->cartao)($this->paciente), JSON_UNESCAPED_UNICODE));

    // Palavras inteiras ("aposentadoria" contém "dor" e é dado da associação, não de saúde).
    foreach (['cid', 'dor', 'laudo', 'diagnóstico', 'm79'] as $palavra) {
        expect(preg_match('/\b'.preg_quote($palavra, '/').'\b/u', $texto))->toBe(0);
    }
});

it('quem não é associada, a desligada e a empresa sem pacote não veem o cartão', function () {
    $outro = (int) DB::table('contacts')->insertGetId([
        'business_id' => $this->b98, 'type' => 'customer', 'name' => 'Paciente sem associação '.uniqid(),
        'contact_status' => 'active', 'created_by' => $this->u98->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    expect(($this->cartao)(Paciente::garantir($this->b98, $outro)))->toBeNull();

    // SUPERADMIN: fixture na empresa do teste.
    Associada::withoutGlobalScopes()->whereKey($this->a98->id)->update(['situacao' => 'desligada']);
    expect(($this->cartao)($this->paciente))->toBeNull();

    $u99 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->seededSupportClientTenant());
    $a99 = assocCartaoAssociada($this->b99, (int) $u99->id);
    expect(($this->cartao)(Paciente::garantir($this->b99, (int) $a99->contact_id)))->toBeNull();
});

it('Tier 0: o cartão usa só a empresa do paciente, e a assembleia de outra empresa nunca aparece', function () {
    $u99 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->seededSupportClientTenant());
    $a99 = assocCartaoAssociada($this->b99, (int) $u99->id, 'Associação da 99');
    assocCartaoAssembleia($this->b99, (int) $a99->associacao_id);

    $c = ($this->cartao)($this->paciente);

    expect($c['origem'])->toBe('Associação Cartão Fixture · associação')
        ->and(collect($c['itens'])->pluck('rotulo')->all())->toBe(['Carteirinha', 'Meus direitos', 'Minha aposentadoria']);
});

it('o cartão aparece no início do app, depois do PIN e da autorização', function () {
    config(['associacoes.portal.link_do_nucleo' => true]);
    $g = app(LinkDoAppDaAssociada::class)->emitir($this->a98);
    $token = substr($g['link'], strrpos($g['link'], '/paciente/') + strlen('/paciente/'));

    $this->postJson('/paciente/'.$token.'/pin', ['pin' => $g['pin']])->assertOk();
    $this->postJson('/paciente/'.$token.'/consentimentos', ['purpose' => 'teleatendimento', 'aceito' => true])->assertStatus(201);

    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $this->get('/paciente/'.$token, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao]);
    $r->assertOk();
    expect($r->json('props.etapa'))->toBe('inicio')
        ->and(collect($r->json('props.cartoes'))->pluck('chave')->all())->toContain('associacao');
});
