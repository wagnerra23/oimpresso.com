<?php
// @covers-us US-COMVIS-068

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\ComunicacaoVisual\Services\Envelopamento;
use Modules\ComunicacaoVisual\Services\MudancasDaFicha;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;
use Tests\Support\WithSeededTenant;

/**
 * Envelopamento: vistoria assinada, vaga, devolução, painéis e histórico pela placa.
 * Contrato: `resources/js/Pages/ComunicacaoVisual/Ordem.casos.md` UC-CVENV-01..06.
 * Tudo pela rota de verdade. Tenant 98 contra 99 (ADR 0358). Nunca biz=1 nem biz=4.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('comvis_pecas_do_cliente', 'vistoria_em')) {
        $this->markTestSkipped('Requer MySQL com a migration do envelopamento.');
    }
    try {
        $this->biz = $this->seededTenant();
        $this->outra = $this->seededSupportClientTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }
    Storage::fake(config('arquivos.disk_default', 'local'));
    Storage::fake('arquivos');
    Carbon::setTestNow('2026-10-20 08:00:00');
    $this->user = $this->usuarioComPermissoes(['comvis.os.update_status', 'comvis.os.view'], $this->biz);
    $this->api = fn (string $m, string $rota, array $d = []) => $this->actingAs($this->user)
        ->withSession(['user.business_id' => $this->biz->id, 'business.id' => $this->biz->id, 'user.id' => $this->user->id])->json($m, "/comunicacao-visual/api/{$rota}", $d);
    $this->ligar = fn (string ...$r) => array_map(fn ($x) => app(RecursosDaGrafica::class)->definir($this->biz->id, $x, true, null), $r);
    $this->novaOs = fn (int $biz, string $etapa = 'finalizando') => (int) DB::table('comvis_os')->insertGetId(['business_id' => $biz, 'numero' => 'E-'.substr(uniqid(), -9), 'status_etapa' => $etapa, 'valor_total' => 100, 'created_at' => now(), 'updated_at' => now()]);
    $this->veiculo = fn (int $biz, int $os, string $placa = 'ABC1D23', array $x = []) => (int) DB::table('comvis_pecas_do_cliente')->insertGetId($x + ['business_id' => $biz, 'os_id' => $os, 'descricao' => 'Furgão branco', 'placa' => $placa, 'estado' => 'Risco na porta', 'conferido_com' => 'Motorista', 'created_at' => now(), 'updated_at' => now()]);
    $this->os = ($this->novaOs)($this->biz->id);
    $this->v = ($this->veiculo)($this->biz->id, $this->os);
    $this->assinatura = ['nome' => 'Cliente E', 'aceite' => true, 'png' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='];
});

afterEach(fn () => Carbon::setTestNow());

it('UC-CVENV-01 a vistoria guarda quilometragem, avaria com foto e a assinatura, e depois não muda', function () {
    ($this->api)('PUT', "veiculos/{$this->v}", ['km' => 84210])->assertNotFound();
    ($this->ligar)('envelopamento', 'pecas_do_cliente');
    ($this->api)('POST', "veiculos/{$this->v}/vistoria", $this->assinatura)->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'quilometragem'));
    ($this->api)('PUT', "veiculos/{$this->v}", ['km' => 84210])->assertOk();
    ($this->api)('POST', 'fotos', ['dono' => 'peca', 'dono_id' => $this->v, 'momento' => 'avaria', 'legenda' => 'Risco na porta', 'arquivo' => UploadedFile::fake()->image('r.jpg')])->assertCreated();
    ($this->api)('POST', "veiculos/{$this->v}/vistoria", ['aceite' => false] + $this->assinatura)->assertStatus(422);
    ($this->api)('POST', "veiculos/{$this->v}/vistoria", ['png' => 'x'] + $this->assinatura)->assertStatus(422);
    ($this->api)('POST', "veiculos/{$this->v}/vistoria", $this->assinatura)->assertCreated();
    ($this->api)('POST', "veiculos/{$this->v}/vistoria", $this->assinatura)->assertStatus(422);
    ($this->api)('PUT', "veiculos/{$this->v}", ['km' => 1])->assertStatus(422);
    $p = app(MudancasDaFicha::class)->montar($this->biz->id, $this->os, false, false)['pecas_do_cliente'][0];
    expect([$p['km'], $p['vistoria_por'], count($p['fotos']), $p['fotos'][0]['legenda']])->toBe([84210, 'Cliente E', 1, 'Risco na porta']);
});

it('UC-CVENV-02 sem a assinatura do cliente a aplicação não começa', function () {
    ($this->api)('POST', "os/{$this->os}/etapa", ['etapa' => 'entrega'])->assertOk();
    ($this->ligar)('envelopamento');
    ($this->api)('POST', "os/{$this->os}/etapa", ['etapa' => 'instalacao'])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'ABC1D23'));
    ($this->api)('PUT', "veiculos/{$this->v}", ['km' => 10])->assertOk();
    ($this->api)('POST', "veiculos/{$this->v}/vistoria", $this->assinatura)->assertCreated();
    ($this->api)('POST', "os/{$this->os}/etapa", ['etapa' => 'instalacao'])->assertOk();
});

it('UC-CVENV-03 dois veículos não ficam na mesma vaga no mesmo horário', function () {
    ($this->ligar)('envelopamento');
    $b = ($this->veiculo)($this->biz->id, $this->os, 'XYZ9A87');
    $vaga = fn (int $id, string $v, string $de, string $ate) => ($this->api)('POST', "veiculos/{$id}/vaga", ['vaga' => $v, 'de' => $de, 'ate' => $ate]);
    $vaga($this->v, 'Box 1', '2026-10-21 08:00', '2026-10-22 18:00')->assertOk();
    $vaga($b, 'box 1', '2026-10-22 08:00', '2026-10-23 18:00')->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'ABC1D23'));
    $vaga($b, 'Box 2', '2026-10-22 08:00', '2026-10-23 18:00')->assertOk();
    $vaga($b, 'Box 1', '2026-10-22 18:00', '2026-10-23 18:00')->assertOk(); // encostada passa
    $vaga($this->v, 'Box 1', '2026-10-21 09:00', '2026-10-22 18:00')->assertOk(); // a própria não conflita
    $vaga($b, 'Box 3', '2026-10-22 18:00', '2026-10-22 08:00')->assertStatus(422);
});

it('UC-CVENV-04 data de devolver com atraso à vista, e a devolução confere e passa os cuidados', function () {
    ($this->ligar)('envelopamento', 'pecas_do_cliente');
    ($this->api)('PUT', "veiculos/{$this->v}", ['devolver_em' => '2026-10-22 17:00'])->assertOk();
    $na = fn () => collect(($this->api)('GET', 'veiculos')->assertOk()->json('data'))->firstWhere('id', $this->v);
    expect($na()['atrasado'])->toBeFalse();
    Carbon::setTestNow('2026-10-22 17:01:00');
    expect($na()['atrasado'])->toBeTrue();
    ($this->api)('POST', "veiculos/{$this->v}/devolver", ['devolvida_a' => 'Cliente E', 'conferido' => ['sem_bolha']])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'bordas') && ! str_contains($m, 'bolhas'));
    ($this->api)('POST', "veiculos/{$this->v}/devolver", ['devolvida_a' => 'Cliente E', 'conferido' => array_keys(Envelopamento::CONFERIR), 'sem_vistoria' => true])->assertOk();
    expect($na())->toBeNull()->and(app(MudancasDaFicha::class)->montar($this->biz->id, $this->os, false, false)['pecas_do_cliente'][0]['cuidados'])->toBe(Envelopamento::CUIDADOS);
});

it('UC-CVENV-05 peça maior que a bobina vira painéis numerados, com sobreposição e o lugar de cada um', function () {
    // 3 m de lateral, bobina de 1,37 e 2 cm: 0–1,37 · 1,35–2,72 · 2,70–3,00.
    $m = Envelopamento::paineis(3, 1.5, 1.37, 0.02);
    expect(array_map(fn ($p) => [$p['numero'], $p['de_m'], $p['ate_m'], $p['sobrepoe_m']], $m))->toEqual([[1, 0, 1.37, 0], [2, 1.35, 2.72, 0.02], [3, 2.7, 3, 0.02]])
        ->and(Envelopamento::paineis(1.37, 1, 1.37))->toHaveCount(1);
    expect(fn () => Envelopamento::paineis(3, 1, 1, 1))->toThrow(DomainException::class);
    ($this->ligar)('envelopamento');
    ($this->api)('GET', 'paineis?largura=3&altura=1.5&bobina=1.37')->assertOk()->assertJsonCount(3, 'paineis');
});

it('UC-CVENV-06 [T0] a placa acha tudo o que já foi feito, só desta empresa', function () {
    ($this->ligar)('envelopamento');
    $antiga = ($this->novaOs)($this->biz->id, 'concluida');
    ($this->veiculo)($this->biz->id, $antiga, 'ABC1D23', ['km' => 50000, 'devolvida_em' => now()]);
    DB::table('comvis_os_itens')->insert(['business_id' => $this->biz->id, 'os_id' => $antiga, 'descricao' => 'Capô preto fosco', 'largura_m' => 1, 'altura_m' => 1, 'quantidade' => 1, 'area_m2' => 1, 'ordem' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $alheia = ($this->novaOs)($this->outra->id);
    $deles = ($this->veiculo)($this->outra->id, $alheia);
    $r = ($this->api)('GET', 'veiculos?placa=abc-1d23')->assertOk()->json('data');
    expect(array_column($r, 'os_id'))->toBe([$antiga, $this->os])->and($r[0]['feito'])->toBe(['Capô preto fosco'])->and($r[0]['km'])->toBe(50000);
    foreach ([['PUT', "veiculos/{$deles}", ['km' => 1]], ['POST', "veiculos/{$deles}/vistoria", $this->assinatura], ['POST', "veiculos/{$deles}/vaga", ['vaga' => 'x', 'de' => '2026-10-21', 'ate' => '2026-10-22']],
        ['POST', "veiculos/{$deles}/devolver", ['devolvida_a' => 'x', 'conferido' => array_keys(Envelopamento::CONFERIR)]], ['POST', 'fotos', ['dono' => 'peca', 'dono_id' => $deles, 'arquivo' => UploadedFile::fake()->image('a.jpg')]]] as [$m, $rota, $d]) {
        ($this->api)($m, $rota, $d)->assertNotFound();
    }
});

it('UC-CVFIC-12 a vaga diz o que está errado, o prazo respeita a saída, e devolver sem vistoria só com a pessoa ciente', function () {
    ($this->ligar)('envelopamento', 'pecas_do_cliente');
    $vaga = fn (string $de, string $ate) => ($this->api)('POST', "veiculos/{$this->v}/vaga", ['vaga' => 'Box 1', 'de' => $de, 'ate' => $ate]);
    $vaga('2026-10-28 08:00', '2026-10-27 18:00')->assertStatus(422)->assertJsonPath('message', 'A saída da vaga tem de ser depois da entrada.');
    $vaga('2026-10-28 08:00', '2026-10-28 18:00')->assertOk();
    ($this->api)('PUT', "veiculos/{$this->v}", ['devolver_em' => '2026-10-28 17:00'])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, '28/10 18:00'));
    ($this->api)('PUT', "veiculos/{$this->v}", ['devolver_em' => '2026-10-28 18:00'])->assertOk();
    $devolver = fn (array $x = []) => ($this->api)('POST', "veiculos/{$this->v}/devolver", $x + ['devolvida_a' => 'Cliente E', 'conferido' => array_keys(Envelopamento::CONFERIR)]);
    $devolver()->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'não assinou a vistoria'));
    $devolver(['sem_vistoria' => true])->assertOk();
    expect(json_decode((string) DB::table('comvis_pecas_do_cliente')->where('id', $this->v)->value('devolucao_json'), true)['sem_vistoria'])->toBeTrue();
});
