<?php

declare(strict_types=1);

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\WithSeededTenant;

uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

/**
 * Contrato da TELA de orçamento por m² (`/comunicacao-visual`).
 *
 * Os UC derivam do SDD §6, NUNCA do `Index.tsx` (teste derivado do código é tautológico e trava o
 * desvio em vez de pegá-lo — proibicoes §5 2026-06-05).
 *
 * Cobre:
 *   UC-CV-07  ·  CU-CV-09  ·  US-COMVIS-002 — a calculadora recebe o catálogo do business
 *   UC-CV-09  ·  CU-CV-10  ·  US-COMVIS-006 — substrato nasce com os campos fiscais do CNAE 1813
 *   UC-CV-10  ·  CU-CV-01                  — o hub abre com permissão e renderiza a calculadora
 *
 * Tenant 98 contra 99 (ADR 0358 — substitui o biz=1 desta versão anterior). O pacote é fixado por
 * mock do ModuleUtil, como no PacoteRotasContratoTest: no CI a tabela `system` não tem
 * `superadmin_version`. Os casos HTTP pulam em SQLite e rodam na lane MySQL `verticais-pest.yml`;
 * o UC-CV-09 lê o fonte da migration e roda em qualquer lane. Leia assertions, não "0 failed" (LC-13).
 *
 * @covers-us US-COMVIS-002
 * @covers-us US-COMVIS-006
 *
 * @see memory/requisitos/ComunicacaoVisual/SDD-tela-orcamento-m2-v1.0.md §5.4.1 · §6 CU-CV-01/CU-CV-09/CU-CV-10
 * @see resources/js/Pages/ComunicacaoVisual/Index.casos.md UC-CV-07 · UC-CV-09 · UC-CV-10
 * @see memory/decisions/0093-multi-tenant-isolation-tier-0.md
 * @see memory/decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md
 */

// `partialMock` é protegido no TestCase: a closure nasce no beforeEach (ligada ao teste) e o
// helper global só a chama. Nada aqui toca banco, então o UC-CV-09 (sem DB) segue rodando em sqlite.
beforeEach(function () {
    $this->liberarPacote = function (): void {
        $this->partialMock(ModuleUtil::class)
            ->shouldReceive('hasThePermissionInSubscription')
            ->andReturnUsing(fn ($biz, $permissao = null, ...$resto) => true);
    };
});

// Helpers com prefixo: Pest carrega todos os arquivos no MESMO processo.

/** Raiz do repo a partir de Modules/ComunicacaoVisual/Tests/Feature/. */
function contratoTelaCvPath(string $rel): string
{
    return dirname(__DIR__, 4) . '/' . ltrim($rel, '/');
}

/** Prepara 98/99, o pacote liberado e um operador da 98 com a permissão dada. Pula fora do MySQL. */
function contratoTelaCvArranjo($t, array $permissoes = ['comvis.orcamento.view']): \App\User
{
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('comvis_materiais')) {
        $t->markTestSkipped('Requer MySQL com o schema do módulo (lane verticais-pest).');
    }
    try {
        $t->biz = $t->seededTenant();
        $t->outra = $t->seededSupportClientTenant();
    } catch (\Throwable $e) {
        $t->markTestSkipped('Tenant de teste ausente: ' . $e->getMessage());
    }

    ($t->liberarPacote)();

    return $permissoes === []
        ? \App\User::factory()->create(['business_id' => $t->biz->id, 'allow_login' => 1])
        : $t->usuarioComPermissoes($permissoes, $t->biz);
}

function contratoTelaCvAbrir($t, \App\User $user)
{
    return $t->actingAs($user)->withSession([
        'user.business_id' => $t->biz->id, 'business.id' => $t->biz->id, 'user.id' => $user->id,
        'business.name' => $t->biz->name, 'business.currency_symbol' => 'R$',
    ])->get('/comunicacao-visual');
}

function contratoTelaCvMaterial(int $biz, string $nome, bool $ativo = true): int
{
    $agora = Carbon::now();

    return (int) DB::table('comvis_materiais')->insertGetId([
        'business_id' => $biz, 'nome' => $nome, 'categoria' => 'lona', 'unidade' => 'm2',
        'preco_custo_m2' => 20.00, 'preco_venda_m2' => 60.00, 'ativo' => $ativo ? 1 : 0,
        'created_at' => $agora, 'updated_at' => $agora,
    ]);
}

// ------------------------------------------------------------------
// UC-CV-10 — o hub abre com permissão e renderiza a calculadora (CU-CV-01 itens 1-2)
// ------------------------------------------------------------------

it('UC-CV-10 · com permissão o hub abre e renderiza ComunicacaoVisual/Index; sem nenhuma das permissões, 403', function () {
    $operador = contratoTelaCvArranjo($this);

    $pagina = contratoTelaCvAbrir($this, $operador)->assertOk()->viewData('page');
    expect($pagina['component'] ?? null)->toBe('ComunicacaoVisual/Index');

    // Quem só tem comvis.os.view também abre (CU-CV-01 item 1 lista as três).
    $soOs = $this->usuarioComPermissoes(['comvis.os.view'], $this->biz);
    contratoTelaCvAbrir($this, $soOs)->assertOk();

    // Mesma requisição, mesmo pacote, usuário da mesma empresa sem nenhuma das permissões: 403.
    $semPermissao = \App\User::factory()->create(['business_id' => $this->biz->id, 'allow_login' => 1]);
    contratoTelaCvAbrir($this, $semPermissao)->assertStatus(403);
});

// ------------------------------------------------------------------
// UC-CV-07 — a calculadora recebe o catálogo do business (CU-CV-09)
// ------------------------------------------------------------------

it('UC-CV-07 · UC-CV-10 — a pagina do hub entrega o catalogo ativo do business a calculadora', function () {
    $operador = contratoTelaCvArranjo($this);

    // Marcador único: o assert é sobre o CONTEÚDO chegar, não sobre o nome da prop (SDD §6 CU-CV-09, nota).
    $ativo = 'Lona front-light CONTRATO-' . uniqid();
    $inativo = 'Lona INATIVA-' . uniqid();
    contratoTelaCvMaterial($this->biz->id, $ativo);
    contratoTelaCvMaterial($this->biz->id, $inativo, false);
    DB::table('comvis_materiais')->where('nome', $ativo)->update(['minimo_m2' => 0.25, 'perda_pct' => 10, 'largura_bobina_m' => 1.6, 'preco_solda_m' => 10]);

    $resposta = contratoTelaCvAbrir($this, $operador);
    $resposta->assertOk(); // pré-condição anti-vácuo: sem 200 o teste mediu o gate, não o contrato

    $pagina = $resposta->viewData('page');
    expect($pagina['component'] ?? null)->toBe('ComunicacaoVisual/Index');
    $payload = json_encode($pagina['props'] ?? [], JSON_UNESCAPED_UNICODE) ?: '';

    expect(str_contains($payload, $ativo))->toBeTrue('O catálogo ativo do business não chega à calculadora (CU-CV-09 item 1).');
    // UC-CVFAC-14: sem estes a prévia mostra um total e o servidor outro.
    expect(collect($pagina['props']['materiais'])->firstWhere('nome', $ativo))->toMatchArray(['minimo_m2' => 0.25, 'perda_pct' => 10.0, 'largura_bobina_m' => 1.6, 'preco_solda_m' => 10.0]);
    expect(str_contains($payload, $inativo))->toBeFalse('Material inativo chegou à calculadora (CU-CV-09 item 1: catálogo ATIVO).');
});

it('UC-CV-07 controle-negativo — catalogo de OUTRO business nunca chega a pagina', function () {
    $operador = contratoTelaCvArranjo($this);

    $proprio = 'Vinil PROPRIO-' . uniqid();
    $alheio = 'Vinil ALHEIO-' . uniqid();
    contratoTelaCvMaterial($this->biz->id, $proprio);
    contratoTelaCvMaterial($this->outra->id, $alheio);

    $resposta = contratoTelaCvAbrir($this, $operador);
    $resposta->assertOk(); // pré-condição anti-vácuo

    $payload = json_encode($resposta->viewData('page')['props'] ?? [], JSON_UNESCAPED_UNICODE) ?: '';

    // Controle positivo no mesmo render: sem ele, "não contém" passaria com catálogo vazio.
    expect(str_contains($payload, $proprio))->toBeTrue('Controle: o material da própria empresa deveria chegar.');
    expect(str_contains($payload, $alheio))->toBeFalse('Vazamento cross-tenant Tier 0 (ADR 0093): material da empresa 99 apareceu na página da 98 (CU-CV-09 item 2).');
});

// ------------------------------------------------------------------
// UC-CV-09 — substrato nasce com os campos fiscais do CNAE 1813 (CU-CV-10)
// ------------------------------------------------------------------
//
// Classe deste caso: GUARD ESTRUTURAL (lê o fonte da migration, não exercita runtime).
// Aqui o nome da coluna É o contrato — `ncm`/`cfop_padrao`/`csosn_padrao` são campos
// fiscais definidos por SEFAZ/CONFAZ, não chaves arbitrárias de payload; logo isto NÃO é
// o "assert acoplado à chave literal" que a ADR 0351 bane. Roda em qualquer lane.

it('UC-CV-09 — o schema de substratos carrega ncm, cfop_padrao e csosn_padrao (CNAE 1813)', function () {
    $migration = contratoTelaCvPath(
        'Modules/ComunicacaoVisual/Database/Migrations/2026_05_12_000010_create_cv_substratos_table.php'
    );

    // Pré-condição anti-vácuo: se a migration sumiu/renomeou, o teste falha dizendo isso —
    // não passa calado por não ter o que ler.
    expect(file_exists($migration))->toBeTrue(
        "Migration de substratos não encontrada em {$migration} — a US-COMVIS-006 aponta pra ela."
    );

    $fonte = (string) file_get_contents($migration);

    // Mesmo defeito da linha ~141: a explicação ia como 2º NEEDLE, não como mensagem.
    // Este caso é o que derrubou a lane em 2026-07-28 — e acusava a migration, que está
    // CORRETA (3.260 bytes, os 3 campos presentes). Falso-vermelho: o assert é que estava
    // errado. Ver `vendor/pestphp/pest/src/Mixins/Expectation.php:184`.
    foreach (['ncm', 'cfop_padrao', 'csosn_padrao'] as $campoFiscal) {
        expect(str_contains($fonte, $campoFiscal))->toBeTrue(
            "O substrato precisa carregar `{$campoFiscal}` pra emitir NFC-e/NFe de impresso " .
            'publicitário sem contador configurar item a item (US-COMVIS-006 DoD / CU-CV-10 item 1).'
        );
    }
});
