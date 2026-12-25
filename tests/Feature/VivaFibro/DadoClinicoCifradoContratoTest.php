<?php

declare(strict_types=1);
// @covers-us US-ASSOC-033

use App\Casts\CifradoEmRepouso;
use App\Casts\CifradoEmRepousoJson;
use App\Support\Clinico\CamposCifrados;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Tests\Support\FisioFixtures as F;

uses(DatabaseTransactions::class);

/**
 * PR C1 · C1-09 — campo clínico gravado não aparece em texto puro no banco (ADR 0473).
 * Tenant fictício 98 (ADR 0358); texto clínico é frase de fixture, nenhum paciente real.
 */
it('C1-09 todo campo do catálogo clínico é cifrado pelo Model dono da linha', function () {
    foreach (CamposCifrados::MAPA as $model => $mapa) {
        $casts = (new $model)->getCasts();
        expect((new $model)->getTable())->toBe($mapa['tabela']);
        foreach ($mapa['campos'] as $campo) {
            expect($casts[$campo] ?? null)->toBeIn([CifradoEmRepouso::class, CifradoEmRepousoJson::class], "{$model}::{$campo} sem cifra");
        }
    }
});

it('C1-09 campo clínico gravado não aparece em texto puro no banco', function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('fisio_patients')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Fisio (ADR 0358).');
    }
    $biz = (int) $this->seededTenant()->id;
    $dono = (int) DB::table('business')->where('id', $biz)->value('owner_id');
    $queixa = 'Queixa fixture C1-09 dor difusa ao acordar';
    $p = F::paciente($biz, $dono, ['main_complaint' => $queixa]);

    $cru = (string) DB::table('fisio_patients')->where('id', $p->id)->value('main_complaint');
    expect($cru)->not->toContain('Queixa fixture')
        ->and(CifradoEmRepouso::pareceCifrado($cru))->toBeTrue()
        ->and(Patient::withoutGlobalScopes()->find($p->id)->main_complaint)->toBe($queixa); // SUPERADMIN: teste lê a própria fixture

    // Legado em texto puro continua legível e o comando o cifra (sem mostrar conteúdo).
    DB::table('fisio_patients')->where('id', $p->id)->update(['main_complaint' => 'Legado fixture em texto puro']);
    expect(Patient::withoutGlobalScopes()->find($p->id)->main_complaint)->toBe('Legado fixture em texto puro'); // SUPERADMIN: idem

    Artisan::call('clinico:cifrar-legado');
    expect(Artisan::output())->not->toContain('Legado fixture')
        ->and(DB::table('fisio_patients')->where('id', $p->id)->value('main_complaint'))->toBe('Legado fixture em texto puro'); // simulação não grava

    Artisan::call('clinico:cifrar-legado', ['--aplicar' => true]);
    $depois = (string) DB::table('fisio_patients')->where('id', $p->id)->value('main_complaint');
    expect(CifradoEmRepouso::pareceCifrado($depois))->toBeTrue()
        ->and(Patient::withoutGlobalScopes()->find($p->id)->main_complaint)->toBe('Legado fixture em texto puro'); // SUPERADMIN: idem
});

it('C1-09 o RIPD publica exatamente os campos cifrados do catálogo, gerados dele', function () {
    $tabelas = array_map(fn (array $m) => $m['tabela'], array_values(CamposCifrados::MAPA));
    expect(array_keys(CamposCifrados::ROTULOS))->toEqualCanonicalizing($tabelas);
    foreach (CamposCifrados::MAPA as $mapa) {
        expect(array_keys(CamposCifrados::ROTULOS[$mapa['tabela']]['campos']))->toEqualCanonicalizing($mapa['campos']);
    }

    $linhas = CamposCifrados::linhasParaLeitura();
    expect($linhas)->toHaveCount(count(CamposCifrados::MAPA));
    $pagina = $this->get('https://vivafibro.com.br/documentos/ripd')->assertOk()->assertSee('Textos cifrados', false);
    foreach ($linhas as $linha) {
        $pagina->assertSee($linha);
    }
    // o arquivo só tem o marcador: a lista não é escrita à mão
    $cru = (string) file_get_contents(resource_path('vivafibro/documentos/ripd.md'));
    expect($cru)->toContain('{{campos_cifrados}}')
        ->and($pagina->getContent())->not->toContain('{{campos_cifrados}}');
});

it('C1-09 toda coluna de texto livre dos módulos clínicos, do Direitos e do Jurídico tem lugar no RIPD (cifrada ou em claro)', function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Lê o schema real (information_schema): só MySQL (ADR 0358).');
    }
    $catalogo = [];
    foreach (CamposCifrados::MAPA as $mapa) {
        foreach ($mapa['campos'] as $campo) {
            $catalogo[] = $mapa['tabela'].'.'.$campo;
        }
    }
    $emClaro = array_merge(...array_map('array_keys', array_values(\App\Support\Clinico\CamposEmClaro::emClaro())));
    $conhecidas = array_flip(array_merge($catalogo, array_keys(\App\Support\Clinico\CamposEmClaro::CIFRADOS_NO_MODULO), array_keys(\App\Support\Clinico\CamposEmClaro::CIFRADOS_PELO_SERVICO), $emClaro, array_keys(\App\Support\Clinico\CamposEmClaro::tecnicos())));

    $colunas = DB::select("SELECT TABLE_NAME AS t, COLUMN_NAME AS c, DATA_TYPE AS d FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND DATA_TYPE IN ('text', 'tinytext', 'mediumtext', 'longtext', 'json', 'varchar', 'char')");
    // VARCHAR/CHAR só entra quando o nome é de texto livre (motivo, descrição, observação, nota...)
    $colunas = array_filter($colunas, fn ($col) => ! in_array($col->d, ['varchar', 'char'], true) || preg_match(\App\Support\Clinico\CamposEmClaro::NOMES_DE_TEXTO_LIVRE, (string) $col->c));
    $semLugar = [];
    foreach ($colunas as $col) {
        $prefixado = array_filter(\App\Support\Clinico\CamposEmClaro::prefixos(), fn (string $p) => str_starts_with((string) $col->t, $p));
        if ($prefixado !== [] && ! isset($conhecidas[$col->t.'.'.$col->c])) {
            $semLugar[] = $col->t.'.'.$col->c;
        }
    }
    expect($semLugar)->toBe([], 'colunas de texto sem lugar no RIPD (CamposCifrados ou CamposEmClaro): '.implode(', ', $semLugar));

    // nada listado que não exista (lista velha também mente)
    foreach (array_keys($conhecidas) as $tc) {
        [$t, $c] = explode('.', $tc, 2);
        expect(Schema::hasColumn($t, $c))->toBeTrue("{$tc} está na lista, mas não existe no banco");
    }
    // o que se diz cifrado pelo módulo é mesmo cifrado pelo Model
    foreach (\App\Support\Clinico\CamposEmClaro::CIFRADOS_NO_MODULO as $tc => [$model, $atributo]) {
        $cast = (string) ((new $model)->getCasts()[$atributo] ?? '');
        expect(str_starts_with($cast, 'encrypted') || str_contains($cast, 'Cifrado'))->toBeTrue("{$tc} não tem cast de cifra em {$model}");
    }

    // o que se diz cifrado pelo serviço passa pela cifra em todo ponto em que ele grava a coluna
    foreach (\App\Support\Clinico\CamposEmClaro::CIFRADOS_PELO_SERVICO as $tc => [$classe]) {
        $coluna = explode('.', $tc, 2)[1];
        $fonte = (string) file_get_contents((new ReflectionClass($classe))->getFileName());
        preg_match_all("/(?:insert|insertGetId|update|updateOrInsert)\((?:(?!;\n).)*?'{$coluna}' => ([^\n]{0,90})/s", $fonte, $m);
        expect($m[1])->not->toBeEmpty("{$classe} não grava {$tc}");
        foreach ($m[1] as $valor) {
            expect($valor)->toContain('Crypt::encryptString');
        }
    }

    // e o RIPD publicado mostra as duas listas, geradas dessas constantes
    $pagina = $this->get('https://vivafibro.com.br/documentos/ripd')->assertOk();
    foreach ([...\App\Support\Clinico\CamposEmClaro::linhasEmClaro(), ...\App\Support\Clinico\CamposEmClaro::linhasCifradasNoModulo()] as $linha) {
        $pagina->assertSee($linha);
    }
    expect($pagina->getContent())->not->toContain('{{campos_');
});

it('C1-09 o backup leva os anexos (Arquivos, vault, fiscal) e nunca o .env', function () {
    $inclui = array_map('realpath', array_filter((array) config('backup.backup.source.files.include'), 'is_string'));
    $inclui = array_merge($inclui, (array) config('backup.backup.source.files.include'));
    foreach (['arquivos', 'vault', 'nfe_fiscal', 'local'] as $disk) {
        expect(in_array(config("filesystems.disks.{$disk}.root"), $inclui, true))->toBeTrue("o backup não leva o disk {$disk}");
    }
    expect(in_array(base_path('.env'), (array) config('backup.backup.source.files.include'), true))->toBeFalse();
});

it('C1-09 lista clínica (JSON) é gravada cifrada e o legado em JSON puro continua legível', function () {
    $cast = new CifradoEmRepousoJson;
    $model = new \Modules\Nutricao\Entities\Recordatorio;
    $itens = [['refeicao' => 'café', 'alimento' => 'Pão fixture C1-09', 'quantidade' => '1 unidade']];

    $gravado = (string) $cast->set($model, 'itens', $itens, []);
    expect($gravado)->not->toContain('Pão fixture')
        ->and(CifradoEmRepouso::pareceCifrado($gravado))->toBeTrue()
        ->and($cast->get($model, 'itens', $gravado, []))->toBe($itens)
        ->and($cast->get($model, 'itens', json_encode($itens, JSON_UNESCAPED_UNICODE), []))->toBe($itens)
        ->and($cast->get($model, 'itens', null, []))->toBeNull()
        ->and($cast->set($model, 'itens', null, []))->toBeNull();
});

it('C1-09 as colunas do catálogo cabem o texto cifrado (LONGTEXT/TEXT, nunca VARCHAR ou JSON)', function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Lê o schema real (information_schema): só MySQL (ADR 0358).');
    }
    $conferidas = 0;
    foreach (CamposCifrados::MAPA as $mapa) {
        if (! Schema::hasTable($mapa['tabela'])) {
            continue;
        }
        foreach ($mapa['campos'] as $campo) {
            $tipo = (string) DB::table('information_schema.columns')
                ->where('table_schema', DB::connection()->getDatabaseName())
                ->where('table_name', $mapa['tabela'])->where('column_name', $campo)->value('data_type');
            expect($tipo)->toBeIn(['text', 'mediumtext', 'longtext'], "{$mapa['tabela']}.{$campo} é {$tipo}");
            $conferidas++;
        }
    }
    expect($conferidas)->toBeGreaterThan(0);
});
