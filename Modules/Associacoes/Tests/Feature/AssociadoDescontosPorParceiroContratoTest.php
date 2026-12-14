<?php

declare(strict_types=1);
// @covers-us US-ASSOC-051
// Cobre UC-AMB-71 (Public/Membro.casos.md) e UC-PARAAS-10 (ParaOAssociado.casos.md), em
// Modules/Associacoes/Resources/js/Pages/Associacoes/.

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\ParceiroExame;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\DescontosDaAssociacao;
use Modules\Associacoes\Services\LinkDoAppDaAssociada;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * A lista de descontos agrupada por parceiro (US-ASSOC-051), para o associado e para a associação.
 * O servidor entrega a lista ordenada por parceiro (e, na associação, os ativos antes dentro de cada
 * parceiro); as telas agrupam por esse nome. Tenant 98 × 99 (ADR 0358), nomes fictícios; nunca biz=4.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS (LC-13). A lane é verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('assoc_parceiros_exame', 'tipo')) {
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

    $editor98 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->t98);
    // SUPERADMIN: fixture grava a associação e a associada na empresa do teste.
    $this->assoc98 = Associacao::withoutGlobalScopes()->create(['business_id' => $this->b98, 'nome' => 'Associação Grupos 98', 'cidade' => 'Cidade Fixture']);
    $assoc99 = Associacao::withoutGlobalScopes()->create(['business_id' => $this->b99, 'nome' => 'Associação Grupos 99', 'cidade' => 'Cidade Fixture']);
    $contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $this->b98, 'type' => 'customer', 'name' => 'Associada Grupos Fixture',
        'mobile' => '4899'.random_int(1000000, 9999999), 'contact_status' => 'active', 'created_by' => (int) $editor98->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    // SUPERADMIN: idem.
    $this->a98 = Associada::withoutGlobalScopes()->create(['business_id' => $this->b98, 'associacao_id' => (int) $this->assoc98->id, 'contact_id' => $contato, 'entrou_em' => now()->subYear()->toDateString()])->refresh();

    // Fora de ordem de propósito: o servidor é quem agrupa por parceiro.
    $linhas = [
        ['Provida Fixture', 'consulta', 'Reumatologia', true],
        ['Laboratório Fixture', 'exame', 'Hemograma', true],
        ['Provida Fixture', 'consulta', 'Clínica médica', true],
        ['Laboratório Fixture', 'exame', 'Vitamina D', false],
        ['Laboratório Fixture', 'exame', 'Ferritina', true],
        ['Provida Fixture', 'exame', 'Raio X', true],
    ];
    foreach ($linhas as [$parceiro, $tipo, $exame, $ativo]) {
        // SUPERADMIN: fixture direto no banco.
        ParceiroExame::withoutGlobalScopes()->create(['business_id' => $this->b98, 'associacao_id' => (int) $this->assoc98->id, 'parceiro' => $parceiro, 'tipo' => $tipo, 'exame' => $exame, 'preco_desconto' => 100, 'ativo' => $ativo]);
    }
    // SUPERADMIN: um parceiro da 99 com nome que ordenaria no meio da lista da 98.
    ParceiroExame::withoutGlobalScopes()->create(['business_id' => $this->b99, 'associacao_id' => (int) $assoc99->id, 'parceiro' => 'Mesma Rua Fixture 99', 'tipo' => 'exame', 'exame' => 'Hemograma', 'preco_desconto' => 1]);
});

function gruposPares(array $lista): array
{
    return array_map(fn ($l) => $l['parceiro'].' / '.$l['exame'], $lista);
}

it('UC-AMB-71 · o associado vê os descontos agrupados por parceiro: cada parceiro junto, consultas antes dos exames, só os ativos', function () {
    $esperado = [
        'Laboratório Fixture / Ferritina',
        'Laboratório Fixture / Hemograma',
        'Provida Fixture / Clínica médica',
        'Provida Fixture / Reumatologia',
        'Provida Fixture / Raio X',
    ];
    expect(gruposPares(app(DescontosDaAssociacao::class)->doAssociado($this->a98)))->toBe($esperado);

    // A mesma ordem chega à tela do app.
    $g = app(LinkDoAppDaAssociada::class)->emitir($this->a98);
    $this->postJson('/paciente/'.$g['token'].'/pin', ['pin' => $g['pin']])->assertOk();
    $r = $this->get('/associacoes/m/'.$g['token'].'/descontos', ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])->assertOk();
    expect(gruposPares((array) $r->json('props.descontos')))->toBe($esperado);
});

it('UC-PARAAS-10 · a associação vê a lista agrupada por parceiro, com os inativos no fim do grupo, e sem o parceiro da 99 [T0]', function () {
    $lista = app(DescontosDaAssociacao::class)->daAssociacao($this->b98, [(int) $this->assoc98->id]);

    expect(gruposPares($lista))->toBe([
        'Laboratório Fixture / Ferritina',
        'Laboratório Fixture / Hemograma',
        'Laboratório Fixture / Vitamina D',
        'Provida Fixture / Clínica médica',
        'Provida Fixture / Reumatologia',
        'Provida Fixture / Raio X',
    ])->and(array_column($lista, 'ativo'))->toBe([true, true, false, true, true, true]);
});

it('UC-AMB-71 · UC-PARAAS-10 · lista com mais de 300 serviços chega inteira ao associado e à associação, com o parceiro que vem depois no alfabeto', function () {
    $agora = now();
    $linhas = [];
    for ($i = 1; $i <= 320; $i++) {
        $linhas[] = ['business_id' => $this->b98, 'associacao_id' => (int) $this->assoc98->id, 'parceiro' => 'Clinica Grande Fixture', 'tipo' => 'exame',
            'exame' => sprintf('Exame %03d', $i), 'preco_desconto' => 10, 'ativo' => true, 'created_at' => $agora, 'updated_at' => $agora];
    }
    DB::table('assoc_parceiros_exame')->insert($linhas);

    $doAssociado = gruposPares(app(DescontosDaAssociacao::class)->doAssociado($this->a98));
    expect($doAssociado)->toHaveCount(325)
        ->and($doAssociado)->toContain('Clinica Grande Fixture / Exame 320')
        ->and(end($doAssociado))->toBe('Provida Fixture / Raio X');

    $daAssociacao = gruposPares(app(DescontosDaAssociacao::class)->daAssociacao($this->b98, [(int) $this->assoc98->id]));
    expect($daAssociacao)->toHaveCount(326)
        ->and(end($daAssociacao))->toBe('Provida Fixture / Raio X');
});
