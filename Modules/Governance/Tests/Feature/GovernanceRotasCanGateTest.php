<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

uses(Tests\TestCase::class);

/**
 * Governance — gate `can:` por ROTA (ADR 0392 §D-D passo 2, aplicado 2026-09-08).
 *
 * O QUE ESTE TESTE MEDE, e por que assim:
 *   Ele pergunta ao REGISTRY DE ROTAS do Laravel (`Route::getRoutes()` +
 *   `gatherMiddleware()`), não ao TEXTO do `routes.php`. Registro é pergunta do
 *   registry vivo — grep de arquivo mediria o disco, não o que a aplicação
 *   resolveu (§5 2026-07-28, "teste que afirma registrado medindo o disco").
 *
 *   Roda na lane sqlite (`.github/ci-sqlite-pest.list`), que sobe SEM migrate:
 *   por isso o teste não usa `actingAs` nem toca banco. Ele prova que o
 *   middleware está ARMADO na rota; quem executa a decisão é o Laravel.
 *
 * O QUE ELE NÃO PROVA: a recusa em si. Quem não tem a permission é coberto por
 *   tests/Feature/Governance/DashboardAcessoGateTest.php; o dono de uma empresa
 *   (`Admin#{business_id}`), pela HTTP em GovernanceTenantIsolationTest.php e pela
 *   lista de plataforma em GovernancePlataformaTest.php (ADR 0508).
 *
 * ⚠️ POR QUE NENHUM `toContain(needle, mensagem)` AQUI:
 *   `toContain` do Pest é VARIÁDICO — o 2º argumento vira outro needle, não
 *   mensagem, e o assert passa a procurar a própria frase de erro dentro do
 *   array. Foi o que derrubou a 1ª versão deste arquivo no CI. Onde há mensagem,
 *   usa-se assert do PHPUnit, que tem posição própria pra ela (§5 2026-09-05).
 *
 * Refs:
 *   - memory/decisions/0392-fronteira-governance-audiencia-enforcement-na-concessao.md
 *   - memory/decisions/0393-governanca-da-empresa-aparece-no-fluxo.md
 *   - memory/decisions/0508-governance-so-da-plataforma.md
 */

/** Middleware efetivo da rota nomeada, resolvido pelo registry (não pelo arquivo). */
function govMiddlewareDaRota(string $nome): array
{
    $rota = Route::getRoutes()->getByName($nome);

    test()->assertNotNull($rota, "rota `{$nome}` não está registrada no router");

    return $rota->gatherMiddleware();
}

describe('Governance — gate can: armado por rota', function () {

    it('cada tela sem gate próprio passa a exigir a permission da sidebar', function () {
        $esperado = [
            'governance.admin.dashboard.legacy' => 'can:governance.dashboard.view',
            'governance.policies.index'      => 'can:governance.dashboard.view',
            'governance.policies.toggle'     => 'can:governance.policies.edit',
            'governance.audit.index'         => 'can:governance.audit.view',
            'governance.drift.index'         => 'can:governance.dashboard.view',
            'governance.ds-rollout.index'    => 'can:governance.dashboard.view',
        ];

        foreach ($esperado as $nome => $middleware) {
            $this->assertContains(
                $middleware,
                govMiddlewareDaRota($nome),
                "rota `{$nome}` deveria exigir `{$middleware}` (ADR 0392 §D-D passo 2)"
            );
        }
    });

    it('as permissions usadas são as que a lista de plataforma DECLARA (nenhuma inventada)', function () {
        // Criar permission nova exige ADR + migration própria — regra explícita
        // registrada no docblock do QualidadeIaController. Este teste trava a
        // reincidência: rota gateada com permission que ninguém declarou.
        // Desde a ADR 0508 quem declara é AuthServiceProvider::permissoesDePlataforma();
        // o DataController deixou de ofertá-las no editor de papéis da empresa.
        $declaradas = \App\Providers\AuthServiceProvider::permissoesDePlataforma();

        $usadas = collect([
            'governance.admin.dashboard.legacy', 'governance.policies.index', 'governance.policies.toggle', 'governance.audit.index',
            'governance.drift.index', 'governance.ds-rollout.index',
        ])
            ->flatMap(fn (string $n) => govMiddlewareDaRota($n))
            ->filter(fn (string $m) => str_starts_with($m, 'can:governance.'))
            ->map(fn (string $m) => substr($m, strlen('can:')))
            ->unique()
            ->values()
            ->all();

        $this->assertNotEmpty($usadas, 'nenhuma rota gateada — o teste estaria vazio');

        foreach ($usadas as $permission) {
            $this->assertContains(
                $permission,
                $declaradas,
                "`{$permission}` não está em AuthServiceProvider::permissoesDePlataforma() — "
                . 'permission inventada, ou aberta ao dono de qualquer empresa (ADR 0508)'
            );
        }
    });

    it('CONTROLE NEGATIVO: a redirect de entrada segue sem gate (senão o teste acima passaria por acidente)', function () {
        // `/governance` é um redirect 302 pra /ia (Wagner 2026-05-22) e NÃO deve
        // exigir permission — se alguém gatear, quem não tem a permission perde
        // o redirect em vez de ser levado ao hub. Este caso existe para provar
        // que o teste de cima distingue rota gateada de não-gateada.
        $comCan = collect(govMiddlewareDaRota('governance.admin.dashboard'))
            ->filter(fn (string $m) => str_starts_with($m, 'can:'))
            ->values()
            ->all();

        $this->assertEmpty($comCan, 'a redirect de entrada não deve exigir permission');
    });
});
