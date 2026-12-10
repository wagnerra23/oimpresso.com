<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

uses(Tests\TestCase::class);

/**
 * UC-NOV-01 · Financeiro/Unificado/Novo — todo cartão do hub "Novo lançamento" leva a uma
 * rota GET que existe.
 *
 * POR QUE: os dois cartões apontavam para /financeiro/contas-receber/novo e
 * /financeiro/contas-pagar/novo. Quando Contas a Receber e Contas a Pagar viraram abas da
 * Visão unificada (#12185/#12187, 2026-12-10) essas rotas sumiram e o hub — que é o destino
 * do "Novo lançamento" de Dashboard, DRE, Fluxo, Impostos, Plano de contas e Conciliação —
 * passou a dar 404 nos dois cliques. Achado da QA de tela de 2026-12-10.
 *
 * O QUE MEDE: lê os `href` declarados em `Novo.tsx` (a lista OPCOES) e pergunta ao ROTEADOR
 * real se cada caminho casa uma rota GET. Não reimplementa rota nenhuma.
 *
 * BRAÇO DISCRIMINATIVO (§5 2026-07-19): o mesmo casamento, feito com os dois caminhos
 * antigos, TEM de falhar — prova que a sonda sabe dizer "não existe" e não é verde por
 * construção. Com os `href` antigos de volta no `Novo.tsx`, o 1º caso fica vermelho.
 *
 * NÃO PROVA: que a gaveta abre (é o `useEffect` de `?novo=` no `Index.tsx`, medido no
 * navegador) nem nada de valor — a tela não grava dado.
 */
const NOVO_HUB_TSX = __DIR__ . '/../../../../resources/js/Pages/Financeiro/Unificado/Novo.tsx';

function novoHubHrefs(): array
{
    $src = file_get_contents(NOVO_HUB_TSX);
    preg_match_all("/href:\s*'([^']+)'/", $src, $m);

    return $m[1];
}

function novoHubCasaRotaGet(string $url): bool
{
    $path = parse_url($url, PHP_URL_PATH) ?: '/';
    try {
        app('router')->getRoutes()->match(Request::create($path, 'GET'));

        return true;
    } catch (NotFoundHttpException) {
        return false;
    }
}

it('UC-NOV-01 · os cartões do hub Novo lançamento levam a rotas GET que existem', function () {
    $hrefs = novoHubHrefs();

    // Pré-condição anti-vácuo: sem os dois cartões o loop abaixo passaria sem medir nada.
    expect($hrefs)->toHaveCount(2);

    foreach ($hrefs as $href) {
        expect(novoHubCasaRotaGet($href))->toBeTrue("o cartão aponta para {$href}, que não casa nenhuma rota GET");
    }

    // E vão para a criação da Visão unificada, no tipo do cartão.
    expect($hrefs)->toBe(['/financeiro/unificado?novo=receber', '/financeiro/unificado?novo=pagar']);
});

it('UC-NOV-01 · controle: os caminhos antigos do hub não existem mais (a sonda sabe dizer não)', function () {
    expect(novoHubCasaRotaGet('/financeiro/contas-receber/novo'))->toBeFalse();
    expect(novoHubCasaRotaGet('/financeiro/contas-pagar/novo'))->toBeFalse();
});
