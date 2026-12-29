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
    'comentário que o banco executa' => 'SELECT 1 FROM t WHERE business_id = :business_id /*! OR 1=1 */',
    'comentário executável no MariaDB' => 'SELECT 1 FROM t WHERE business_id = :business_id /*M! OR 1=1 */',
    'tabela em comentário executável' => 'SELECT SUM(x) /*! FROM t */',
    'aspa dentro de comentário' => "SELECT 1 FROM t WHERE business_id = :business_id /* ' */ OR 1=1 /* ' */",
    'dois hífens sem espaço' => 'SELECT 1 FROM t WHERE business_id = :business_id --1 OR 1=1',
    'tabela sem filtro' => 'SELECT 1 FROM t',
    'WITH sem filtro' => 'WITH b AS (SELECT id FROM t) SELECT COUNT(*) FROM b WHERE business_id = :business_id',
    'WITH com o nome da tabela' => 'WITH t AS (SELECT id FROM t) SELECT COUNT(*) FROM t',
    'WITH junto com tabela' => 'WITH b AS (SELECT id FROM t WHERE business_id = :business_id) SELECT COUNT(*) FROM b JOIN t ON 1 = 1',
    'WITH e vírgula' => 'WITH b AS (SELECT id FROM t WHERE business_id = :business_id) SELECT COUNT(*) FROM b, t',
    'WITH e outra tabela' => 'WITH b AS (SELECT id FROM t WHERE business_id = :business_id) SELECT COUNT(*) FROM t',
    'união' => 'SELECT 1 FROM t WHERE business_id = :business_id UNION SELECT x FROM t WHERE business_id = :business_id',
]);

it('UC-JMETA-01 · consulta legítima fora do catálogo continua passando', function (string $sql) {
    expect(SqlDriver::filtraPelaEmpresa($sql))->toBeTrue();
})->with([
    'junção' => 'SELECT SUM(l.q) FROM t JOIN l ON l.t_id = t.id WHERE t.business_id = :business_id AND t.x IS NOT NULL AND t.y IN (1, 2) GROUP BY t.z',
    'número fixo, sem tabela' => 'SELECT 123.45 AS valor, :business_id AS biz',
    'comentário comum' => "-- soma do mês, d'agora\nSELECT 1 FROM t WHERE business_id = :business_id /* fim */",
    'WITH filtrado' => 'WITH b AS (SELECT id FROM t WHERE business_id = :business_id) SELECT COUNT(*) FROM b WHERE :data_ini <= :data_fim',
    'dois WITH filtrados' => 'WITH a AS (SELECT id FROM t WHERE business_id = :business_id), b AS (SELECT id FROM u WHERE business_id = :business_id) SELECT COUNT(*) FROM b',
    'subconsulta filtrada' => 'SELECT COUNT(*) FROM (SELECT id FROM t WHERE business_id = :business_id) x WHERE business_id = :business_id',
]);
