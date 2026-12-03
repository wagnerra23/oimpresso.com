<?php

declare(strict_types=1);
// @covers-us US-LC-001
// @covers-us US-ASSOC-006

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Cada associação é uma empresa (ADR 0464 D1): o isolamento entre associações é o Tier 0 que já
 * existe (business_id + HasBusinessScope, ADR 0093). Este teste é o coração do lote T1 e prova, para
 * TODO Model de TODO módulo da linha de cuidado, que a empresa A não vê nada da empresa B.
 *
 * Não lista Model à mão: varre `Modules/<M>/Entities/*.php` dos módulos abaixo, então Model novo
 * entra no teste sozinho. Para cada um:
 *   1. usa HasBusinessScope e a tabela tem `business_id`;
 *   2. grava UMA linha fictícia na empresa 99 (a "associação B") — colunas obrigatórias preenchidas
 *      pelo tipo lido do information_schema, FK desligada só nesta conexão e só durante o insert;
 *   3. logado na empresa 98 (a "associação A"), a linha não aparece em query, find nem count;
 *   4. controle: logado na 99, a mesma linha aparece (sem isto o passo 3 passaria com tabela vazia).
 *
 * Tudo dentro da transação do teste (DatabaseTransactions): nada fica no banco. Dado fictício,
 * nunca pessoa real. ⚠️ SKIP em SQLite (schema UltimatePOS, LC-13). Lane: verticais-pest (MySQL).
 */
const LC_ISOLAMENTO_MODULOS = [
    'LinhaCuidado', 'Medicina', 'Psicologia', 'Nutricao', 'ServicoSocial', 'EducacaoFisica',
    'TerapiaOcupacional', 'Direitos', 'Juridico', 'NucleoPaciente', 'Associacoes',
];

/** @return list<class-string<Model>> */
function lcIsolamentoModels(): array
{
    $models = [];
    // Model global declarado no contrato do Tier 0 (com razão e ADR) não tem business_id por desenho: fica fora.
    $globais = array_keys((array) (json_decode((string) file_get_contents(base_path('governance/multi-tenant-global-model-contract.json')), true)['models'] ?? []));
    foreach (LC_ISOLAMENTO_MODULOS as $modulo) {
        foreach (glob(base_path("Modules/{$modulo}/Entities/*.php")) ?: [] as $arquivo) {
            if (in_array("Modules/{$modulo}/Entities/".basename($arquivo), $globais, true)) {
                continue;
            }
            $classe = "Modules\\{$modulo}\\Entities\\".basename($arquivo, '.php');
            if (class_exists($classe) && is_subclass_of($classe, Model::class) && ! (new ReflectionClass($classe))->isAbstract()) {
                $models[] = $classe;
            }
        }
    }

    return $models;
}

/** Valor fictício para uma coluna obrigatória, pelo tipo do information_schema. */
function lcIsolamentoValor(object $col, int $biz): mixed
{
    $nome = (string) $col->COLUMN_NAME;
    $tipo = strtolower((string) $col->DATA_TYPE);
    $coluna = strtolower((string) $col->COLUMN_TYPE);
    if ($nome === 'business_id') {
        return $biz;
    }
    if (in_array($tipo, ['enum', 'set'], true) && preg_match("/'([^']*)'/", $coluna, $m)) {
        return $m[1];
    }
    if (in_array($tipo, ['tinyint', 'smallint', 'mediumint', 'int', 'bigint', 'decimal', 'float', 'double', 'bit'], true)) {
        return str_contains($coluna, 'tinyint(1)') ? 0 : 1;
    }
    if ($tipo === 'json') {
        return '{}';
    }
    if ($tipo === 'date') {
        return now()->toDateString();
    }
    if (in_array($tipo, ['datetime', 'timestamp'], true)) {
        return now()->toDateTimeString();
    }
    if ($tipo === 'time') {
        return '08:00:00';
    }
    if ($tipo === 'year') {
        return (int) now()->format('Y');
    }
    $max = (int) ($col->CHARACTER_MAXIMUM_LENGTH ?? 32);

    // Único por linha: evita colidir com índice unique (uuid, fhir_id, token...).
    return substr('iso'.str_replace('-', '', (string) \Illuminate\Support\Str::uuid()), 0, max(1, min($max, 36)));
}

/** Grava uma linha fictícia na empresa $biz e devolve o id. */
function lcIsolamentoLinha(string $tabela, int $biz): int
{
    $cols = DB::select(
        'SELECT COLUMN_NAME, DATA_TYPE, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA, CHARACTER_MAXIMUM_LENGTH
           FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION',
        [$tabela]
    );
    $linha = [];
    foreach ($cols as $col) {
        $obrigatoria = $col->IS_NULLABLE === 'NO' && $col->COLUMN_DEFAULT === null
            && ! str_contains((string) $col->EXTRA, 'auto_increment') && ! str_contains((string) $col->EXTRA, 'GENERATED');
        if ($obrigatoria || $col->COLUMN_NAME === 'business_id') {
            $linha[$col->COLUMN_NAME] = lcIsolamentoValor($col, $biz);
        }
    }
    foreach (['created_at', 'updated_at'] as $c) {
        if (Schema::hasColumn($tabela, $c)) {
            $linha[$c] = now()->toDateTimeString();
        }
    }

    // FK desligada SÓ nesta conexão e SÓ durante o insert da fixture: a linha aponta para pais
    // fictícios. Isolamento é sobre business_id, não sobre integridade referencial.
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
    try {
        return (int) DB::table($tabela)->insertGetId($linha);
    } finally {
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }
}

function lcIsolamentoComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id, 'user' => ['business_id' => (int) $user->business_id, 'id' => $user->id]]);
}

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('lc_planos')) {
        $this->markTestSkipped('Exige MySQL com as migrations dos módulos da linha de cuidado (ADR 0358).');
    }
    $this->a = $this->seededTenant();
    $this->b = $this->seededSupportClientTenant();
    $this->userA = $this->usuarioComPermissoes([], $this->a);
    $this->userB = $this->usuarioComPermissoes([], $this->b);
});

it('LC-ISO-01 · todo Model da linha de cuidado usa HasBusinessScope e a tabela tem business_id', function () {
    $models = lcIsolamentoModels();
    // Controle: a varredura achou os Models (sem isto o laço abaixo passaria vazio).
    expect(count($models))->toBeGreaterThan(40);

    $semEscopo = [];
    foreach ($models as $classe) {
        $tabela = (new $classe)->getTable();
        if (! in_array(HasBusinessScope::class, class_uses_recursive($classe), true) || ! Schema::hasColumn($tabela, 'business_id')) {
            $semEscopo[] = $classe;
        }
    }
    expect($semEscopo)->toBe([]);
});

it('LC-ISO-02 · a empresa A não vê nenhuma linha da empresa B, em nenhum Model da linha', function () {
    $vazou = [];
    $semControle = [];
    foreach (lcIsolamentoModels() as $classe) {
        /** @var Model $m */
        $m = new $classe;
        $tabela = $m->getTable();
        if (! Schema::hasTable($tabela)) {
            continue; // migration do módulo ainda não rodou nesta base
        }
        $id = lcIsolamentoLinha($tabela, (int) $this->b->id);

        lcIsolamentoComo($this, $this->userA);
        if ($classe::query()->whereKey($id)->exists() || $classe::query()->find($id) !== null) {
            $vazou[] = $classe;
        }

        lcIsolamentoComo($this, $this->userB);
        if (! $classe::query()->whereKey($id)->exists()) {
            $semControle[] = $classe;
        }
    }

    expect($vazou)->toBe([]);
    // Controle positivo: a dona da linha a enxerga.
    expect($semControle)->toBe([]);
});

it('LC-ISO-03 · o vínculo associação↔empresa não abre uma associação para a outra', function () {
    if (! Schema::hasColumn('assoc_associacoes', 'vinculada_em')) {
        $this->markTestSkipped('Exige as migrations do vínculo (empresa_id do #11766 + adesão da ADR 0464).');
    }
    // A federação é uma terceira empresa? Aqui a 98 faz o papel da federação E a B é a associação:
    // mesmo com a B vinculada à 98, o plano da B não aparece na 98 (só o AgregadoDaRede conta).
    // SUPERADMIN: fixture da ficha na federação.
    $ficha = \Modules\Associacoes\Entities\Associacao::withoutGlobalScopes()->create([
        'business_id' => (int) $this->a->id, 'nome' => 'Associação Isolamento '.uniqid(), 'cidade' => 'Cidade Isolamento',
    ]);
    app(\Modules\Associacoes\Services\VinculoDaAssociacao::class)->vincular($ficha, (int) $this->b->id);
    $plano = lcIsolamentoLinha('lc_planos', (int) $this->b->id);
    $prontuario = Schema::hasTable('med_registros') ? lcIsolamentoLinha('med_registros', (int) $this->b->id) : null;

    lcIsolamentoComo($this, $this->userA);
    expect(\Modules\LinhaCuidado\Entities\Plano::query()->whereKey($plano)->exists())->toBeFalse();
    if ($prontuario !== null) {
        expect(\Modules\Medicina\Entities\Registro::query()->whereKey($prontuario)->exists())->toBeFalse();
    }
});
