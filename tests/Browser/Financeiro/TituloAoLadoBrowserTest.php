<?php

declare(strict_types=1);

/**
 * Pest 4 Browser · o título a receber (UC-FUNI-18) e a pagar (UC-FUNI-19) aberto ao lado da conversa da Jana.
 *
 * A aba "Tela" do painel da Jana abre o endereço da ficha do título
 * (`Modules/Financeiro/Services/Jana/TituloAoLado.php`) com `lado=1`, num quadro de cerca de 576px.
 * Este teste pega o endereço da própria ficha, de um título que vence no mês que vem (a lista abre no
 * mês corrente), espera a linha dele pelo nome (o número só aparece na gaveta e no campo de busca) e
 * mede o layout resolvido: sem o menu do sistema, sem rolagem lateral na página e nada passando da
 * largura. Só tabela larga, dentro de um contêiner que rola e cabe no quadro, não conta como vazamento; o que vazar sai
 * listado pelo nome.
 *
 * Usuário e empresa como o `ConciliacaoIndexTest` (o tenant do VisregTenantSeeder, que tem o
 * Financeiro). Outras chaves desligadas por stub; a moldura vale para toda empresa. Cria e apaga um título marcado: `fin_titulos`
 * alimenta a baseline de pixel do Unificado, por isso o step roda depois da captura e o
 * `afterEach` apaga. Valores são constantes de fixture; nenhum cálculo é tocado.
 * Roda só no CI (step do visual-regression.yml).
 */

use App\Business;
use App\User;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\Jana\TituloAoLado;

const TAL_NUMERO = 'E2E-AOLADO-TIT';
const TAL_NOMES = ['receber' => 'Cliente E2E ao lado', 'pagar' => 'Fornecedor E2E ao lado'];
const TAL_ORIGEM_ID = 987656; // ≠ 987654 (seed do fluxo) e ≠ 987655 (Conciliacao)

beforeEach(function () {
    config([
        'database.default' => 'mysql',
        'database.connections.mysql.database' => 'oimpresso_test',
    ]);
    DB::purge('mysql');

    app()->instance(\App\Services\FeatureFlagService::class, new class extends \App\Services\FeatureFlagService
    {
        public function __construct() {}

        public function isOn(string $flag, array $attrs = []): bool
        {
            return false; // As chaves da Jana saíram em 2026-12-17 (decisão [W]); as outras seguem desligadas.
        }
    });

    talLimpar();
});

afterEach(function () {
    talLimpar();
    app()->forgetInstance(\App\Services\FeatureFlagService::class);
});

function talLimpar(): void
{
    DB::table('fin_titulos')->where('origem', 'manual')->whereIn('origem_id', [TAL_ORIGEM_ID, TAL_ORIGEM_ID + 1])->delete();
}

/** Admin do tenant do gate. Falha alto: sem fixture não pode virar verde silencioso. */
function talAdmin(): User
{
    $business = Business::orderBy('id')->first();
    if (! $business) {
        throw new RuntimeException('Sem business seedado: o VisregTenantSeeder não rodou.');
    }
    $admin = User::where('business_id', $business->id)->orderBy('id')->first();
    if (! $admin) {
        throw new RuntimeException('Sem user no business seedado: não dá pra autenticar.');
    }

    return $admin;
}

function talTitulo(User $admin, string $tipo): int
{
    $vence = now()->addMonthNoOverflow();

    return (int) DB::table('fin_titulos')->insertGetId([
        'business_id' => $admin->business_id, 'origem' => 'manual', 'origem_id' => $tipo === 'pagar' ? TAL_ORIGEM_ID + 1 : TAL_ORIGEM_ID,
        'numero' => TAL_NUMERO, 'tipo' => $tipo, 'status' => 'aberto',
        'cliente_descricao' => TAL_NOMES[$tipo], 'valor_total' => 150.00, 'valor_aberto' => 150.00,
        'moeda' => 'BRL', 'emissao' => now()->toDateString(), 'vencimento' => $vence->toDateString(),
        'competencia_mes' => $vence->format('Y-m'), 'parcela_numero' => 1, 'parcela_total' => 1,
        'created_by' => $admin->id, 'updated_by' => $admin->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Abre o endereço da ficha no quadro de 576px e espera a linha do título. */
function talAbrir(string $tipo = 'receber')
{
    $admin = talAdmin();
    $ficha = app(TituloAoLado::class)->ficha($admin, (int) $admin->business_id, talTitulo($admin, $tipo))?->paraTela();
    if ($ficha === null) {
        throw new RuntimeException('A ficha do título não abriu para o admin do tenant do gate.');
    }
    $alvo = $ficha['href'].'&lado=1';
    $page = visit('/_visreg-login/'.$admin->id.'?to='.urlencode($alvo))->resize(576, 900);
    for ($i = 0; $i < 60; $i++) {
        if ($page->script("(document.querySelector('[data-contract=\"tabela-linhas\"] tbody')?.innerText ?? '').includes('".TAL_NOMES[$tipo]."')") === true) {
            return $page;
        }
        $page->wait(0.25);
    }

    throw new RuntimeException('O título não apareceu na lista aberta ao lado. Endereço: '.$alvo.' · na tela: '
        .mb_substr((string) $page->script('location.href + " · " + document.body.innerText'), 0, 600));
}

/** Moldura, menu, rolagem lateral e o que passa da largura fora de contêiner com rolagem. */
function talMedir($page): array
{
    return json_decode((string) $page->script(<<<'JS'
        (() => {
          const largura = document.documentElement.clientWidth;
          const rolaPorDentro = (el) => {
            // Só tabela larga pode passar da largura, e só se o contêiner que a rola couber no quadro.
            const tabela = el.closest('table');
            if (!tabela) return false;
            for (let a = tabela.parentElement; a && a !== document.body; a = a.parentElement) {
              if (getComputedStyle(a).overflowX !== 'visible') return a.getBoundingClientRect().right <= largura + 1;
            }
            return false;
          };
          const vazam = [];
          for (const el of document.querySelectorAll('body *')) {
            const r = el.getBoundingClientRect();
            if (r.width === 0 || r.right <= largura + 1) continue;
            const pai = el.parentElement?.getBoundingClientRect();
            if (pai && pai.right > largura + 1) continue;
            if (rolaPorDentro(el)) continue;
            vazam.push(`${el.tagName.toLowerCase()}${el.dataset.contract ? '[' + el.dataset.contract + ']' : ''}.${String(el.className).slice(0, 60)} → ${Math.round(r.right)}`);
            if (vazam.length >= 8) break;
          }
          return JSON.stringify({
            moldura: document.querySelector('[data-moldura]')?.getAttribute('data-moldura') ?? null,
            menu: !!document.querySelector('aside.sb'),
            lado: new URLSearchParams(location.search).get('lado'),
            rolagem: document.documentElement.scrollWidth > largura,
            vazam,
          });
        })()
    JS), true);
}

it('UC-FUNI-18 · o título a receber abre ao lado: sem menu e cabe em 576px', function () {
    $m = talMedir(talAbrir());

    expect($m['lado'])->toBe('1')
        ->and($m['moldura'])->toBe('lado')
        ->and($m['menu'])->toBeFalse()
        ->and($m['vazam'])->toBe([])
        ->and($m['rolagem'])->toBeFalse();
});

it('UC-FUNI-18 · o título ao lado abre sem erro de JS e no axe', function () {
    talAbrir()->assertNoJavaScriptErrors()->assertNoAccessibilityIssues(level: 1);
});

it('UC-FUNI-19 · o título a pagar abre ao lado: sem menu e cabe em 576px', function () {
    $m = talMedir(talAbrir('pagar'));

    expect($m['lado'])->toBe('1')
        ->and($m['moldura'])->toBe('lado')
        ->and($m['menu'])->toBeFalse()
        ->and($m['vazam'])->toBe([])
        ->and($m['rolagem'])->toBeFalse();
});

it('UC-FUNI-19 · o título a pagar ao lado abre sem erro de JS e no axe', function () {
    talAbrir('pagar')->assertNoJavaScriptErrors()->assertNoAccessibilityIssues(level: 1);
});
