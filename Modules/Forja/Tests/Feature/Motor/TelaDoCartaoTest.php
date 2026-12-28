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
        ['cobrar_aprovacao_oficina', []],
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

it('UC-MOTOR-418 · a OS e a venda da decisão abrem ao lado; o prazo só pesa na OS atrasada', function () {
    $tipos = fn (array $e) => array_map(fn (array $l) => [$l['tipo'], $l['id'], $l['rotulo'], $l['destaque']], TelaDoCartao::ligadas($e));

    expect($tipos(['os_tipo' => 'pcp_ordem', 'os_id' => 4, 'numero' => 'OP 4']))->toBe([['op', 4, 'OP 4', 'prazo']])
        ->and($tipos(['os_tipo' => 'comvis_os', 'os_id' => 4, 'numero' => 'OS-4']))->toBe([['os_grafica', 4, 'OS-4', 'prazo']])
        ->and($tipos(['instalacao_id' => 9, 'os_id' => 4, 'numero' => 'OS-4']))->toBe([['os_grafica', 4, 'OS-4', null]])
        ->and($tipos(['instalacao_id' => 9, 'os_id' => null]))->toBe([])
        ->and($tipos(['venda_id' => 3, 'numero' => '1164']))->toBe([['venda', 3, 'Venda 1164', null]])
        ->and($tipos(['origem' => 'venda', 'orcamento_id' => 3, 'numero' => '508']))->toBe([['venda', 3, 'Orçamento 508', null]])
        ->and($tipos(['origem' => 'grafica', 'orcamento_id' => 3, 'numero' => '508']))->toBe([])
        ->and($tipos(['emissao_id' => 8, 'transaction_id' => 3, 'numero' => '900']))->toBe([['venda', 3, 'Venda', null]])
        // `pedido_id` é o pedido de compra ou o de aprovação da arte, nunca a venda.
        ->and($tipos(['ordem_id' => 4, 'numero' => 'OP 4', 'pedido_id' => 77]))->toBe([['op', 4, 'OP 4', null]])
        ->and($tipos(['origem' => 'pedido_compra', 'pedido_id' => 77]))->toBe([]);
});

it('UC-MOTOR-418 · produto e caixa da decisão abrem ao lado; o mesmo produto em dois locais aparece uma vez', function () {
    $tipos = fn (array $e) => array_map(fn (array $l) => [$l['tipo'], $l['id'], $l['rotulo'], $l['destaque']], TelaDoCartao::ligadas($e));

    expect($tipos(['product_id' => 5, 'produto' => 'Lona']))->toBe([['produto', 5, 'Lona', 'preco']])
        ->and($tipos(['itens' => [['product_id' => 5, 'produto' => 'Lona'], ['product_id' => 5, 'produto' => 'Lona'], ['product_id' => 6, 'produto' => 'Ilhós']]]))
        ->toBe([['produto', 5, 'Lona', 'estoque'], ['produto', 6, 'Ilhós', 'estoque']])
        ->and($tipos(['itens' => 3]))->toBe([])
        ->and($tipos(['furo' => 100.0, 'horizonte_dias' => 30]))->toBe([['caixa', 30, 'Caixa previsto', 'pior_dia']])
        ->and($tipos(['descoberto' => 10.0, 'dias_projecao' => 7, 'titulo_id' => 9, 'numero' => '55']))
        ->toBe([['caixa', 7, 'Caixa previsto', 'pior_dia'], ['titulo', 9, 'Título', 'vencimento']]);
});
