<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Repair\Services\OsDeGarantiaDaDevolucao;
use Modules\Repair\Tests\Support\JobSheetFixtures as Fx;
use Tests\Support\WithSeededTenant;

/**
 * OS de GARANTIA aberta pela devolução de venda (Devolução V3.2, onda 4).
 *
 * Quando a venda devolvida veio de uma OS da oficina, o item "Refazer" vira uma OS NOVA do Repair
 * ligada à original (`garantia_de_id`), e não uma OS da Produção. Prova:
 *  - a OS nasce com os dados da original, no status inicial, com o número do cadastro de OS;
 *  - pedir de novo devolve a mesma OS (uma por ocorrência);
 *  - OS de origem de outra empresa é recusada (Tier 0, ADR 0093);
 *  - cancelar só enquanto a OS está no status inicial; depois que anda na oficina, é recusado.
 *
 * TENANT: `seededTenant()` = 98 (fictício, dono) e `seededSupportClientTenant()` = 99 (a vítima).
 * biz=4 proibido (cliente real). Tudo roda numa transação desfeita no fim: nem a configuração de
 * status padrão do 98 nem o contador de OS ficam alterados.
 *
 * ⚠️ A lane sqlite pula (schema UltimatePOS é MySQL-only); a prova sai do MySQL (CI/CT 100).
 *
 * @see Modules\Repair\Services\OsDeGarantiaDaDevolucao
 * @see memory/decisions/0093-multi-tenant-isolation-tier-0.md
 * @see memory/decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md
 */
uses(Tests\TestCase::class, WithSeededTenant::class, DatabaseTransactions::class);

beforeEach(function () {
    if (($motivo = Fx::motivoDeSkip()) !== null) {
        $this->markTestSkipped($motivo);
    }
    if (! app(OsDeGarantiaDaDevolucao::class)->disponivel()) {
        $this->markTestSkipped('Migração 2026_12_09 do Repair (OS de garantia) não aplicada: rode migrate.');
    }
});

/**
 * Tenant 98 com três status (Recebido = padrão, Em reparo, Cancelado) e uma OS original já em
 * andamento, com marca, aparelho e modelo, para conferir a cópia.
 *
 * @return array{biz:int, user:int, contato:int, inicial:int, andamento:int, origem:int}
 */
function osGarantiaArranjo(): array
{
    $biz = (int) test()->seededTenant()->id;
    if ($biz === 4) {
        test()->markTestSkipped('O tenant de teste resolveu para biz=4 (cliente real): proibido (ADR 0358).');
    }

    $user = (int) Fx::usuario($biz, false)->id;
    $contato = Fx::cliente($biz, $user, 'Cliente Garantia');
    $inicial = Fx::status($biz, 'Recebido TEST garantia');
    $andamento = Fx::status($biz, 'Em reparo TEST garantia');
    Fx::status($biz, 'Cancelado TEST garantia');

    // O status padrão da oficina é o inicial da OS de garantia (desfeito no rollback do teste).
    $config = json_decode((string) (DB::table('business')->where('id', $biz)->value('repair_settings') ?: '[]'), true) ?: [];
    $config['default_status'] = $inicial;
    DB::table('business')->where('id', $biz)->update(['repair_settings' => json_encode($config)]);

    $marca = (int) DB::table('brands')->insertGetId([
        'business_id' => $biz, 'name' => 'Marca Garantia', 'created_by' => $user,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $aparelho = (int) DB::table('categories')->insertGetId([
        'business_id' => $biz, 'name' => 'Aparelho Garantia', 'parent_id' => 0, 'category_type' => 'device',
        'created_by' => $user, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $modelo = (int) DB::table('repair_device_models')->insertGetId([
        'business_id' => $biz, 'name' => 'Modelo Garantia', 'brand_id' => $marca, 'device_id' => $aparelho,
        'created_by' => $user, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $local = DB::table('business_locations')->where('business_id', $biz)->value('id');

    $origem = Fx::os($biz, $contato, $andamento, $user, [
        'location_id' => $local,
        'service_type' => 'pick_up',
        'pick_up_on_site_addr' => 'Rua da Garantia, 10',
        'brand_id' => $marca,
        'device_id' => $aparelho,
        'device_model_id' => $modelo,
        'serial_no' => 'SN-ORIGEM-GARANTIA',
    ]);

    return compact('biz', 'user', 'contato', 'inicial', 'andamento', 'origem');
}

/** @return array<string, mixed> */
function osGarantiaPedido(array $a, array $extra = []): array
{
    return array_merge([
        'ocorrencia_id' => random_int(900_000_000, 999_999_999),
        'ocorrencia_numero' => 'DEV-TEST-0001',
        'origem_id' => $a['origem'],
        'tipo' => OsDeGarantiaDaDevolucao::TIPO_GARANTIA,
        'motivo' => 'Impressão borrada',
        'itens' => [
            ['product_id' => 1, 'variation_id' => null, 'quantidade' => 2.0, 'descricao' => 'Banner 1x2'],
            ['product_id' => 2, 'variation_id' => 7, 'quantidade' => 1.5, 'descricao' => 'Adesivo m²'],
        ],
        'created_by' => $a['user'],
    ], $extra);
}

it('abre a OS de garantia ligada à OS original, com os dados dela, no status inicial e com número novo', function () {
    $a = osGarantiaArranjo();
    $servico = app(OsDeGarantiaDaDevolucao::class);
    $pedido = osGarantiaPedido($a);
    $contadorAntes = (int) DB::table('reference_counts')->where('business_id', $a['biz'])->where('ref_type', 'job_sheet')->value('ref_count');

    $id = $servico->abrir($a['biz'], $pedido);

    $origem = DB::table('repair_job_sheets')->where('id', $a['origem'])->first();
    $nova = DB::table('repair_job_sheets')->where('id', $id)->first();

    expect((int) $nova->business_id)->toBe($a['biz'])
        ->and((int) $nova->garantia_de_id)->toBe($a['origem'])
        ->and((int) $nova->devolucao_ocorrencia_id)->toBe($pedido['ocorrencia_id'])
        ->and($nova->retrabalho_tipo)->toBe('garantia')
        ->and($nova->retrabalho_motivo)->toBe('Impressão borrada')
        ->and((int) $nova->status_id)->toBe($a['inicial'])
        ->and((int) $nova->contact_id)->toBe($a['contato'])
        ->and($nova->location_id)->toBe($origem->location_id)
        ->and($nova->service_type)->toBe('pick_up')
        ->and($nova->pick_up_on_site_addr)->toBe('Rua da Garantia, 10')
        ->and((int) $nova->brand_id)->toBe((int) $origem->brand_id)
        ->and((int) $nova->device_id)->toBe((int) $origem->device_id)
        ->and((int) $nova->device_model_id)->toBe((int) $origem->device_model_id)
        ->and($nova->serial_no)->toBe('SN-ORIGEM-GARANTIA')
        ->and((int) $nova->created_by)->toBe($a['user']);

    // Número do cadastro de OS: contador `job_sheet` da empresa + 1, no formato {prefixo}{ano}/{0000}.
    $contador = (int) DB::table('reference_counts')->where('business_id', $a['biz'])->where('ref_type', 'job_sheet')->value('ref_count');
    expect($contador)->toBe($contadorAntes + 1)
        ->and((string) $nova->job_sheet_no)->toEndWith(now()->year.'/'.str_pad((string) $contador, 4, '0', STR_PAD_LEFT))
        ->and((string) $nova->job_sheet_no)->not->toBe((string) $origem->job_sheet_no);

    expect((string) $nova->defects)
        ->toContain("Retrabalho da devolução DEV-TEST-0001 (garantia da OS {$origem->job_sheet_no})")
        ->toContain('Motivo: Impressão borrada')
        ->toContain('- 2 x Banner 1x2')
        ->toContain('- 1,5 x Adesivo m²');

    // A OS original não se mexe.
    expect((int) $origem->status_id)->toBe($a['andamento']);

    $situacao = $servico->situacao($a['biz'], $id);
    expect($situacao['id'])->toBe($id)
        ->and($situacao['numero'])->toBe((string) $nova->job_sheet_no)
        ->and($situacao['situacao'])->toBe('Recebido TEST garantia');
});

it('é idempotente: a mesma ocorrência devolve a mesma OS, sem gastar outro número', function () {
    $a = osGarantiaArranjo();
    $servico = app(OsDeGarantiaDaDevolucao::class);
    $pedido = osGarantiaPedido($a);

    $primeira = $servico->abrir($a['biz'], $pedido);
    $contador = (int) DB::table('reference_counts')->where('business_id', $a['biz'])->where('ref_type', 'job_sheet')->value('ref_count');
    $segunda = $servico->abrir($a['biz'], $pedido);

    expect($segunda)->toBe($primeira)
        ->and(DB::table('repair_job_sheets')->where('business_id', $a['biz'])->where('devolucao_ocorrencia_id', $pedido['ocorrencia_id'])->count())->toBe(1)
        ->and((int) DB::table('reference_counts')->where('business_id', $a['biz'])->where('ref_type', 'job_sheet')->value('ref_count'))->toBe($contador);
});

it('Tier 0: recusa OS de origem de outra empresa e não grava nada em nenhuma das duas', function () {
    $a = osGarantiaArranjo();
    $vitima = (int) test()->seededSupportClientTenant()->id;
    expect($vitima)->not->toBe($a['biz'])->not->toBe(4);

    $donoVitima = (int) Fx::usuario($vitima, false)->id;
    $contatoVitima = Fx::cliente($vitima, $donoVitima, 'Cliente da Vítima');
    $statusVitima = Fx::status($vitima, 'Recebido Vítima');
    $osVitima = Fx::os($vitima, $contatoVitima, $statusVitima, $donoVitima, ['serial_no' => 'SN-VITIMA']);
    $antes = (array) DB::table('repair_job_sheets')->where('id', $osVitima)->first();

    $pedido = osGarantiaPedido($a, ['origem_id' => $osVitima]);
    $erro = null;
    try {
        app(OsDeGarantiaDaDevolucao::class)->abrir($a['biz'], $pedido);
    } catch (RuntimeException $e) {
        $erro = $e;
    }

    expect($erro)->toBeInstanceOf(RuntimeException::class)
        ->and($erro->getMessage())->toContain('não é desta empresa')
        ->and(DB::table('repair_job_sheets')->where('devolucao_ocorrencia_id', $pedido['ocorrencia_id'])->exists())->toBeFalse()
        ->and(DB::table('repair_job_sheets')->where('garantia_de_id', $osVitima)->exists())->toBeFalse()
        ->and((array) DB::table('repair_job_sheets')->where('id', $osVitima)->first())->toBe($antes);

    // E a OS da vítima também não se lê pela empresa dona.
    expect(app(OsDeGarantiaDaDevolucao::class)->situacao($a['biz'], $osVitima))->toBeNull();
});

it('cancela a OS de garantia enquanto ela está no status inicial (e cancelar de novo não faz nada)', function () {
    $a = osGarantiaArranjo();
    $servico = app(OsDeGarantiaDaDevolucao::class);
    $id = $servico->abrir($a['biz'], osGarantiaPedido($a));

    $servico->cancelar($a['biz'], $id);

    $os = DB::table('repair_job_sheets')->where('id', $id)->first();
    expect($os)->not->toBeNull();
    $status = DB::table('repair_statuses')->where('id', $os->status_id)->first();
    expect((int) $status->business_id)->toBe($a['biz'])
        ->and(mb_strtolower((string) $status->name))->toContain('cancel')
        ->and((bool) $status->is_completed_status)->toBeFalse();

    $servico->cancelar($a['biz'], $id);
    expect((int) DB::table('repair_job_sheets')->where('id', $id)->value('status_id'))->toBe((int) $os->status_id);
});

it('recusa cancelar a OS de garantia depois que ela saiu do status inicial', function () {
    $a = osGarantiaArranjo();
    $servico = app(OsDeGarantiaDaDevolucao::class);
    $id = $servico->abrir($a['biz'], osGarantiaPedido($a));

    // A oficina começou o trabalho (escrita direta: o teste mede o cancelamento, não a troca de status).
    DB::table('repair_job_sheets')->where('id', $id)->update(['status_id' => $a['andamento']]);

    $erro = null;
    try {
        $servico->cancelar($a['biz'], $id);
    } catch (RuntimeException $e) {
        $erro = $e;
    }

    expect($erro)->toBeInstanceOf(RuntimeException::class)
        ->and($erro->getMessage())->toContain('já saiu do status inicial')
        ->and((int) DB::table('repair_job_sheets')->where('id', $id)->value('status_id'))->toBe($a['andamento']);
});

it('sem status de cancelamento na empresa, recusa cancelar e não exclui a OS (decisão do Luiz, PR #12169)', function () {
    $a = osGarantiaArranjo();
    $servico = app(OsDeGarantiaDaDevolucao::class);
    $id = $servico->abrir($a['biz'], osGarantiaPedido($a));
    $antes = DB::table('repair_job_sheets')->where('id', $id)->first();

    // A empresa fica sem nenhum status de cancelamento (desfeito no rollback do teste).
    DB::table('repair_statuses')->where('business_id', $a['biz'])->whereRaw("LOWER(name) LIKE '%cancel%'")
        ->update(['name' => 'Encerrado TEST garantia']);

    $erro = null;
    try {
        $servico->cancelar($a['biz'], $id);
    } catch (RuntimeException $e) {
        $erro = $e;
    }

    expect($erro)->toBeInstanceOf(RuntimeException::class)
        ->and($erro->getMessage())->toContain('não tem um status de cancelamento');
    // A OS segue lá, igual: mesmo status, mesmo número.
    $depois = DB::table('repair_job_sheets')->where('id', $id)->first();
    expect($depois)->not->toBeNull()
        ->and((int) $depois->status_id)->toBe((int) $antes->status_id)
        ->and((string) $depois->job_sheet_no)->toBe((string) $antes->job_sheet_no);
});

it('Tier 0: não cancela OS de garantia pela empresa errada', function () {
    $a = osGarantiaArranjo();
    $servico = app(OsDeGarantiaDaDevolucao::class);
    $id = $servico->abrir($a['biz'], osGarantiaPedido($a));
    $vitima = (int) test()->seededSupportClientTenant()->id;

    $erro = null;
    try {
        $servico->cancelar($vitima, $id);
    } catch (RuntimeException $e) {
        $erro = $e;
    }

    expect($erro)->toBeInstanceOf(RuntimeException::class)
        ->and($erro->getMessage())->toContain('não encontrada nesta empresa')
        ->and((int) DB::table('repair_job_sheets')->where('id', $id)->value('status_id'))->toBe($a['inicial']);
});
