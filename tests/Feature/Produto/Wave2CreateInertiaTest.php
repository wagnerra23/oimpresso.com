<?php

declare(strict_types=1);

/**
 * Pest test F4 QA — Pages/Produto/Create Inertia (Wave 2 B4 Produto · Agent W2-C)
 */

if (! function_exists('repo_path')) {
    function repo_path(string $relative): string
    {
        return dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . ltrim($relative, '/\\');
    }
}

const CREATE_PAGE_PATH = 'resources/js/Pages/Produto/Create.tsx';

/**
 * O fonte da tela: a Page mais as seções do formulário, que desde 2026-10-16 moram em
 * `_components/formulario/` (compartilhadas com Edit.tsx). Sem isso, um texto que mudou de
 * arquivo (ex.: "Mais opções") reprovaria a tela sem a tela ter mudado.
 */
function readProdutoCreate(): string
{
    $fonte = file_get_contents(repo_path(CREATE_PAGE_PATH));
    foreach (glob(repo_path('resources/js/Pages/Produto/_components/formulario') . '/*.ts*') ?: [] as $arquivo) {
        $fonte .= "\n" . file_get_contents($arquivo);
    }

    return $fonte;
}

it('Page existe em Pages/Produto/Create.tsx', function () {
    expect(file_exists(repo_path(CREATE_PAGE_PATH)))->toBeTrue();
});

it('Page importa AppShellV2', function () {
    expect(readProdutoCreate())->toContain('@/Layouts/AppShellV2');
});

it('Page usa Persistent Layout .layout =', function () {
    expect(readProdutoCreate())->toMatch('/ProdutoCreate\\.layout\\s*=\\s*\\(page/');
});

it('Page declara interface ProdutoCreatePageProps', function () {
    $source = readProdutoCreate();
    expect($source)->toContain('ProdutoCreatePageProps');
    expect($source)->toContain('categories');
    expect($source)->toContain('brands');
    expect($source)->toContain('units');
    expect($source)->toContain('productTypes');
});

it('Page useForm tem defaults conservadores (type=single + enable_stock=1)', function () {
    $source = readProdutoCreate();
    expect($source)->toContain("type: (dup?.type ?? 'single')");
    expect($source)->toContain('enable_stock: dup?.enable_stock ?? 1');
});

it('Page NÃO usa sessionStorage', function () {
    expect(readProdutoCreate())->not->toContain('sessionStorage');
});

// Até 2026-11-04 a seção "Mais opções" era recolhível e lembrava aberta/fechada no navegador
// (chave `oimpresso.produto.advanced_open`). Na forma do protótipo (#10380, UI-0029) ela virou
// "Configurações" e fica sempre aberta: a tela não guarda mais estado no navegador. O teste antigo
// procurava o texto "Mais opções", que só sobrevivia num comentário.
// 2026-11-16 (UC-PCAD-30, pedido do [F]): o rascunho automático do Novo produto guarda o que a pessoa
// digita no navegador, de propósito, e só em `_components/formulario/rascunho.ts`. O que segue proibido
// é a tela guardar estado de layout (a seção aberta/fechada de antes) ou usar o navegador fora do rascunho.
it('Page não guarda estado de tela no navegador; só o rascunho (rascunho.ts) usa localStorage', function () {
    expect(readProdutoCreate())->not->toContain('oimpresso.produto.advanced_open');
    $pasta = repo_path('resources/js/Pages/Produto/_components/formulario');
    $comLocalStorage = [];
    foreach (array_merge([repo_path(CREATE_PAGE_PATH)], glob($pasta . '/*.ts*') ?: []) as $arquivo) {
        if (str_contains((string) file_get_contents($arquivo), 'localStorage')) {
            $comLocalStorage[] = basename($arquivo);
        }
    }
    expect($comLocalStorage)->toBe(['rascunho.ts']);
});

it('Page tem a seção "Configurações" aberta, sem bloco recolhível', function () {
    $source = readProdutoCreate();
    // Desde o #11477 os blocos do cadastro são `SecaoCadastro` (Widget do protótipo), não `Card`:
    // o título vem pela prop. O contrato é a seção existir sempre aberta, não a tag que a desenha.
    expect($source)->toContain('<SecaoCadastro titulo="Configurações"');
    expect($source)->not->toContain('<details');
    expect($source)->not->toContain('Collapsible');
});

it('Page NÃO usa cor crua', function () {
    expect(readProdutoCreate())->not->toMatch('/bg-(gray|indigo|purple|pink|yellow|red|green)-[0-9]+/');
});

it('Page NÃO usa `: any` (TypeScript estrito)', function () {
    expect(readProdutoCreate())->not->toMatch('/:\s*any\b/');
});

it('Charter ao lado existe (MWART F1)', function () {
    expect(file_exists(repo_path('resources/js/Pages/Produto/Create.charter.md')))->toBeTrue();
});

it('Charter declara pattern_reuse', function () {
    $charter = file_get_contents(repo_path('resources/js/Pages/Produto/Create.charter.md'));
    expect($charter)->toContain('mwart_pattern_reuse:');
});

it('RUNBOOK existe', function () {
    expect(file_exists(repo_path('memory/requisitos/Produto/_telas/RUNBOOK-produto-create.md')))->toBeTrue();
});
