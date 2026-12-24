<?php

declare(strict_types=1);

// @covers-us US-FISCAL-001 — filtro repetido na URL não derruba tela do Fiscal.

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

uses(Tests\TestCase::class, DatabaseTransactions::class);

it('UC-FCKP-28 · filtro repetido na URL é ignorado, e a tela do Fiscal abre em vez de dar erro 500', function (string $tela) {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: as telas leem o schema real.');
    }
    $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    $biz = (int) $this->seededTenant()->id;
    $this->actingAs($this->usuarioComPermissoes(['fiscal.access', 'fiscal.nfe.view', 'fiscal.nfse.view', 'fiscal.dfe.view', 'fiscal.dfe.manage', 'fiscal.eventos.view', 'fiscal.config.manage', 'fiscal.sped.export',
        'nfse.view', 'nfse.emit', 'nfe.view', 'nfe.manifestacao.view', 'nfe.tributacao.manage']))
        ->withSession(['business.id' => $biz, 'user.business_id' => $biz]);
    $filtros = array_fill_keys(['search', 'cliente', 'status', 'tab', 'focus', 'nota', 'por_pagina', 'mes', 'ordem', 'kind', 'dias', 'competencia', 'anexo', 'q', 'tipo'], ['x', 'y']);

    // baseResponse: a exportação responde em fluxo, sem o atalho status().
    $codigo = fn (string $url): int => $this->get($url)->baseResponse->getStatusCode();
    $limpa = $codigo($tela);
    expect($limpa)->toBeLessThan(400, "{$tela} respondeu {$limpa}")->and($codigo($tela . '?' . http_build_query($filtros)))->toBe($limpa);
})->with(['/fiscal', '/fiscal/nfe', '/fiscal/nfse', '/fiscal/dfe', '/fiscal/eventos', '/fiscal/eventos/export', '/fiscal/config', '/fiscal/contabilidade/resumo', '/fiscal/sped', '/fiscal/palette/search', '/nfe-brasil/inutilizacoes', '/nfe-brasil/manifestacao', '/nfe-brasil/tributacao', '/nfse', '/nfse/emitir']);
