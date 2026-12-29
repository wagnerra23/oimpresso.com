<?php

declare(strict_types=1);

use Modules\Jana\Drivers\Sql\CatalogoDeConsultas;
use Modules\Jana\Drivers\Sql\SqlDriver;

/**
 * O bind da empresa presente não é o mesmo que filtrar por ela (UC-JMETA-01, auditoria 2026-12-29 JS-03).
 */
it('UC-JMETA-01 · toda consulta do catálogo filtra pela empresa', function () {
    expect(CatalogoDeConsultas::nomes())->not->toBeEmpty()->and(CatalogoDeConsultas::sql('qualquer'))->toBeNull();
    foreach (CatalogoDeConsultas::nomes() as $nome) {
        expect(SqlDriver::filtraPelaEmpresa((string) CatalogoDeConsultas::sql($nome)))->toBeTrue($nome);
    }
});

it('UC-JMETA-01 · consulta que usa o bind sem filtrar é recusada', function (string $sql) {
    expect(SqlDriver::filtraPelaEmpresa($sql))->toBeFalse();
})->with([
    'bind solto' => 'SELECT SUM(x), :business_id FROM t',
    'filtro opcional' => 'SELECT 1 FROM t WHERE business_id = :business_id OR 1=1',
    'comparação do filtro' => 'SELECT 1 FROM t WHERE business_id = :business_id = 0',
    'filtro dentro de conta' => 'SELECT 1 FROM t WHERE (x AND business_id = :business_id) = 0',
    'negado' => 'SELECT 1 FROM t WHERE NOT (x = 1 AND business_id = :business_id)',
    'só no texto' => "SELECT ' WHERE business_id = :business_id' FROM t",
    'só no comentário' => 'SELECT 1 FROM t -- WHERE business_id = :business_id',
    'só na subconsulta' => 'SELECT SUM(x) FROM t WHERE x > (SELECT 1 FROM u WHERE business_id = :business_id)',
    'só na junção' => 'SELECT SUM(t.x) FROM t LEFT JOIN u ON u.id = t.id AND u.business_id = :business_id',
    'união' => 'SELECT 1 FROM t WHERE business_id = :business_id UNION SELECT x FROM t WHERE business_id = :business_id',
]);

it('UC-JMETA-01 · consulta legítima fora do catálogo continua passando', function (string $sql) {
    expect(SqlDriver::filtraPelaEmpresa($sql))->toBeTrue();
})->with([
    'junção' => 'SELECT SUM(l.q) FROM t JOIN l ON l.t_id = t.id WHERE t.business_id = :business_id AND t.x IS NOT NULL AND t.y IN (1, 2) GROUP BY t.z',
    'subconsulta filtrada' => 'SELECT COUNT(*) FROM (SELECT id FROM t WHERE business_id = :business_id) x WHERE business_id = :business_id',
]);
