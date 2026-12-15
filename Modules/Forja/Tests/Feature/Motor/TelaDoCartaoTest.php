<?php

declare(strict_types=1);

use Modules\Forja\Services\Motor\TelaDoCartao;

/**
 * UC-MOTOR-377 · o cartão leva à tela onde o dono age (onda E, "telas da gráfica no ar").
 *
 * `TelaDoCartao::para()` é um mapa puro (sem banco): ação do cartão → caminho interno da tela do
 * módulo dono. O que se prova: cada cartão fiscal da onda D tem o seu destino, o link é sempre
 * interno (começa com `/`), o id da nota só entra quando a explicação diz que é uma NF-e, e ação fora
 * do mapa não ganha link. A tela de destino refaz o filtro da empresa (provado em
 * Modules/Fiscal/Tests/Feature/OndaETelasFiscaisTest.php, UC-FNFE-86 e UC-FDFE-19).
 */
it('UC-MOTOR-377 · nota de fornecedor sem manifestação abre a Manifestação, prazo mais curto primeiro', function () {
    expect(TelaDoCartao::para('manifestar_nota_recebida', []))
        ->toBe(['rotulo' => 'Abrir as notas recebidas', 'href' => '/fiscal/dfe?status=pendentes&ordem=prazo']);
});

it('UC-MOTOR-377 · NF-e rejeitada abre a gaveta daquela nota; NFS-e abre a lista de serviço', function () {
    expect(TelaDoCartao::para('corrigir_nfe_rejeitada', ['tabela' => 'nfe_emissoes', 'emissao_id' => 4711]))
        ->toBe(['rotulo' => 'Abrir a nota', 'href' => '/fiscal/nfe?tab=todos&status=rejeitadas&nota=4711'])
        ->and(TelaDoCartao::para('corrigir_nfe_rejeitada', ['tabela' => 'nfse_emissoes', 'emissao_id' => 12]))
        ->toBe(['rotulo' => 'Abrir as notas de serviço', 'href' => '/fiscal/nfse?status=rejeitadas']);
});

it('UC-MOTOR-377 · sem id válido, o cartão de nota rejeitada abre a lista, sem id na URL', function () {
    foreach ([[], ['tabela' => 'nfe_emissoes'], ['tabela' => 'nfe_emissoes', 'emissao_id' => 'x; drop']] as $explicacao) {
        expect(TelaDoCartao::para('corrigir_nfe_rejeitada', $explicacao))
            ->toBe(['rotulo' => 'Abrir as notas', 'href' => '/fiscal/nfe?tab=todos&status=rejeitadas']);
    }
});

it('UC-MOTOR-377 · certificado vencendo abre a aba do certificado; ação fora do mapa não tem link', function () {
    expect(TelaDoCartao::para('renovar_certificado', []))
        ->toBe(['rotulo' => 'Abrir o certificado', 'href' => '/fiscal/config?tab=cert'])
        ->and(TelaDoCartao::para('avisar_cliente_whatsapp', []))->toBeNull()
        ->and(TelaDoCartao::para('', []))->toBeNull();
});

it('UC-MOTOR-377 · todo link do mapa é interno (nunca outro site)', function () {
    $casos = [
        ['manifestar_nota_recebida', []],
        ['corrigir_nfe_rejeitada', ['tabela' => 'nfe_emissoes', 'emissao_id' => 1]],
        ['corrigir_nfe_rejeitada', ['tabela' => 'nfse_emissoes']],
        ['renovar_certificado', []],
    ];
    foreach ($casos as [$acao, $explicacao]) {
        $href = TelaDoCartao::para($acao, $explicacao)['href'];
        expect($href)->toStartWith('/')->and($href)->not->toStartWith('//');
    }
});

it('UC-MOTOR-418 · o cartão de cobrança leva os títulos que pesaram; sem título, nada', function () {
    expect(TelaDoCartao::ligadas(['titulos' => [2231 => 400.0, '2240' => 250]]))->toBe([
        ['tipo' => 'titulo', 'id' => 2231, 'rotulo' => 'Título', 'valor' => 400.0, 'destaque' => 'vencimento'],
        ['tipo' => 'titulo', 'id' => 2240, 'rotulo' => 'Título', 'valor' => 250.0, 'destaque' => 'vencimento'],
    ])
        ->and(TelaDoCartao::ligadas([]))->toBe([])
        ->and(TelaDoCartao::ligadas(['titulos' => ['x' => 10, 5 => 'abc']]))->toBe([]);
});

it('UC-MOTOR-418 · o cliente vem antes dos títulos; a última compra só pesa em quem parou de comprar', function () {
    $cliente = ['tipo' => 'cliente', 'id' => 7, 'rotulo' => 'Cliente: Fictício', 'valor' => null, 'destaque' => null];

    expect(array_column(TelaDoCartao::ligadas(['cliente_id' => 7, 'titulos' => [2231 => 400.0]]), 'tipo'))->toBe(['cliente', 'titulo'])
        ->and(TelaDoCartao::ligadas(['cliente_id' => 7, 'cliente' => 'Fictício']))->toBe([$cliente])
        ->and(TelaDoCartao::ligadas(['cliente_id' => 7, 'cliente' => 'Fictício', 'dias_sem_comprar' => 200]))->toBe([array_merge($cliente, ['destaque' => 'ultima_compra'])])
        ->and(TelaDoCartao::ligadas(['cliente_id' => null, 'cliente' => 'Sem cadastro']))->toBe([]);
});
