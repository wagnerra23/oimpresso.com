<?php

declare(strict_types=1);

/**
 * Gate A1 — toda tela Inertia (screen entrypoint) renderiza dentro do AppShellV2.
 *
 * Origem: handoff Cowork 2026-06-02 (PROMPT_PARA_CODE_REFORCO-APPSHELL-TESTES §A1).
 * Hoje a convenção vive em CLAUDE.md §10.3/§10.10 SEM enforcement — este teste
 * transforma a convenção em check automático (estrutural, sem DB nem browser).
 *
 * Ground-truth de "é uma tela": o backend a renderiza via `Inertia::render('X/Y')`
 * ou `inertia('X/Y')`. Sub-componentes (drawers, _lib, components) não são alvo de
 * render, então não entram no gate — evita falso-positivo.
 *
 * Allowlist = telas públicas/auth que legitimamente NÃO usam o shell do cockpit
 * (site de marketing, login/registro, aprovação pública de OS por link).
 *
 * Calibrado contra origin/main 2026-06-02 (8ce7ce1e4): 224 alvos → 0 violação.
 *
 * @see resources/js/Layouts/AppShellV2.tsx
 */

// Prefixos de telas públicas/auth isentas do shell cockpit.
const APPSHELL_ALLOWLIST_PREFIXES = [
    'Site/',                        // marketing + auth (Home, Login, Register, Pricing, Blog…)
    'Ponto/Publico/',               // privacidade/exclusão do app de ponto — exigência das lojas (sem login)
    'Fisio/Public/',                // portal do paciente por link + PIN (sem conta no sistema; US-FISIO-007a)
];

// Telas isentas por caminho exato (público sem login).
const APPSHELL_ALLOWLIST_EXACT = [
    'OficinaAuto/AprovacaoPublica', // aprovação de OS por link público (sem sessão)
    'ComunicacaoVisual/AceitePublico', // aceite do orçamento da gráfica por link com token (sem sessão; US-COMVIS-023)
    'ComunicacaoVisual/ExtraPublico', // cliente aceita o serviço a mais por link com token (sem sessão; US-COMVIS-065)
    'ComunicacaoVisual/LinkPublico', // cliente, loja e terceirizado abrem só o que é deles por link com token (sem sessão; US-COMVIS-072)
    'ComunicacaoVisual/AndamentoPublico', // andamento do pedido da gráfica por link com token (sem sessão; US-COMVIS-049)
    'ComunicacaoVisual/PedidoPublico', // pedido da gráfica pela internet por link da empresa (sem sessão; US-COMVIS-053)
    'Financeiro/Advisor/Senha',     // contador convidado cria a senha por link assinado (sem sessão; US-FIN-102)
    'Financeiro/Advisor/Cliente',   // portal do contador, login próprio e fora do sistema: não tem o menu da empresa (US-FIN-102)
    'Loja/Autoatendimento/Index',    // totem da loja, a cliente usa sozinha em tela cheia, sem login (UC-VLOJ-680)
    'Financeiro/PagamentoPublico',  // cliente paga o título por link com token (rota /pagar sem auth; US-FIN-081)
    'RecurringBilling/Portal/Index', // cliente da mensalidade vê contrato e faturas por link assinado (sem sessão; US-RB-074)
];

/**
 * Descobre todos os alvos de `Inertia::render('X/Y')` / `inertia('X/Y')`
 * em app/ e Modules/.
 *
 * @return array<int, string>
 */
function appShellRepoRoot(): string
{
    // tests/Feature/Architecture -> repo root (3 níveis acima). Sem depender de base_path()
    // (este é um teste estrutural de filesystem, não precisa do app bootstrapado).
    return dirname(__DIR__, 3);
}

function inertiaScreenTargets(): array
{
    $roots = [appShellRepoRoot().'/app', appShellRepoRoot().'/Modules'];
    $targets = [];

    foreach ($roots as $root) {
        if (! is_dir($root)) {
            continue;
        }

        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($it as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $code = file_get_contents($file->getPathname());
            if ($code === false || ! str_contains($code, 'nertia')) {
                continue;
            }

            if (preg_match_all(
                "/(?:Inertia::render|inertia)\(\s*'([A-Za-z0-9_\/]+)'/",
                $code,
                $m
            )) {
                foreach ($m[1] as $t) {
                    $targets[$t] = true;
                }
            }
        }
    }

    return array_keys($targets);
}

function isAppShellAllowlisted(string $target): bool
{
    if (in_array($target, APPSHELL_ALLOWLIST_EXACT, true)) {
        return true;
    }

    foreach (APPSHELL_ALLOWLIST_PREFIXES as $prefix) {
        if (str_starts_with($target, $prefix)) {
            return true;
        }
    }

    return false;
}

it('toda tela Inertia renderiza dentro do AppShellV2 (exceto allowlist pública/auth)', function () {
    $targets = inertiaScreenTargets();

    // Sanidade: o crawler tem que achar um volume realista de telas.
    expect(count($targets))->toBeGreaterThan(100);

    $violations = [];

    foreach ($targets as $target) {
        if (isAppShellAllowlisted($target)) {
            continue;
        }

        $tsx = appShellRepoRoot()."/resources/js/Pages/{$target}.tsx";
        if (! is_file($tsx)) {
            // Alvo sem .tsx correspondente (Blade legacy / nome dinâmico) — fora do gate.
            continue;
        }

        $content = file_get_contents($tsx);
        if ($content === false || ! str_contains($content, 'AppShellV2')) {
            $violations[] = $target;
        }
    }

    sort($violations);

    expect($violations)->toBe([], sprintf(
        "Telas Inertia sem AppShellV2 (%d). Envolva em <AppShellV2> ou, se for pública/auth, "
        ."adicione à allowlist em %s:\n  - %s",
        count($violations),
        'tests/Feature/Architecture/AppShellUsageGateTest.php',
        implode("\n  - ", $violations)
    ));
});

/**
 * Telas que ainda montam o shell dentro do próprio JSX (o menu é refeito a cada troca de página).
 * Só ENCOLHE: ao passar a tela para `Page.layout`, tire-a daqui. Termina em `/` = pasta inteira.
 */
const APPSHELL_LAYOUT_PENDENTES = [
    // Migradas em PRs irmãos (#13277 e o lote de Vendas e Oficina); saem na última leva.
    'Fiscal/', 'OficinaAuto/', 'Repair/', 'SellReturn/', 'Sells/', 'SalesOrder/', 'PurchaseReturn/', 'ImportSales/', 'Discount/',
    // Título ou trilha depende do dado aberto.
    'Associacoes/Paciente', 'Associacoes/Painel', 'Documentacao/Busca', 'Documentacao/Doc', 'Forja/Aprovacoes/Index',
    'Forja/Motor/Conferencia', 'Jana/Chat', 'Jana/TelaUnica', 'Nfse/Show', 'Spreadsheet/Editor',
    // Em mudança nos PRs de Chamados (#12979, #12987, #12994, #13233).
    'Forja/Roadmap/Gantt', 'Forja/Trabalho/Index', 'VozDoCliente/Caixa',
    // Rota piloto em remoção (#13198).
    'Ponto/Welcome',
];

/** O shell aparece antes de `Tela.layout = ...`, ou seja, dentro do JSX da tela? Comentário não conta. */
function montaShellNoJsx(string $tsx): bool
{
    $codigo = preg_replace(['#/\*.*?\*/#s', '#^\s*//.*$#m'], '', $tsx) ?? $tsx;
    $antesDoLayout = preg_split('/^\s*\(?\w+(?: as [^)]*\))?\.layout\s*=/m', $codigo, 2)[0] ?? $codigo;

    return preg_match('/<AppShellV2\b/', $antesDoLayout) === 1;
}

it('UC-SHELL-13 · tela declara o shell em Page.layout, não dentro do JSX', function () {
    // A sonda distingue os dois lados antes de julgar o repositório.
    expect(montaShellNoJsx("return (\n <AppShellV2>x</AppShellV2>\n);"))->toBeTrue()
        ->and(montaShellNoJsx("// <AppShellV2>\nX.layout = (p) => <AppShellV2>{p}</AppShellV2>;"))->toBeFalse();

    $lidas = 0;
    $violacoes = [];
    $raizes = [appShellRepoRoot().'/resources/js/Pages', ...glob(appShellRepoRoot().'/Modules/*/Resources/js/Pages')];

    foreach ($raizes as $raiz) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raiz, FilesystemIterator::SKIP_DOTS)) as $arquivo) {
            if ($arquivo->getExtension() !== 'tsx') {
                continue;
            }
            $lidas++;
            if (! montaShellNoJsx((string) file_get_contents($arquivo->getPathname()))) {
                continue;
            }
            $tela = str_replace('\\', '/', substr($arquivo->getPathname(), strlen($raiz) + 1, -4));
            $pendente = array_filter(
                APPSHELL_LAYOUT_PENDENTES,
                fn (string $p) => $tela === $p || (str_ends_with($p, '/') && str_starts_with($tela, $p)),
            );
            if ($pendente === []) {
                $violacoes[] = $tela;
            }
        }
    }

    expect($lidas)->toBeGreaterThan(500);
    sort($violacoes);
    expect($violacoes)->toBe([], 'Use `Tela.layout = (page) => <AppShellV2>{page}</AppShellV2>`: '.implode(', ', $violacoes));
});
