<?php

declare(strict_types=1);

// Contrato: resources/js/Pages/Fiscal/Cockpit.casos.md (UC-FCKP-32) e Nfse.casos.md (UC-FNFSE-24 e 25).

use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Fiscal\Services\NotasUnifiedService;
use Modules\NFSe\Models\NfseEmissao;

/** A nota de serviço recusada continua à vista até sair outra no lugar. Empresas fictícias (ADR 0358). */
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: as notas vêm do schema real.');
    }
    $this->travelTo(Carbon::parse('2027-01-01 08:00:00'));
    $this->biz = (int) $this->seededTenant()->id;
    DB::table('nfse_emissoes')->where('business_id', $this->biz)->delete();
    $this->actingAs($this->usuarioComPermissoes(['fiscal.access', 'fiscal.nfse.view', 'nfse.view']));
    session(['user.business_id' => $this->biz, 'business.id' => $this->biz, 'user.id' => auth()->id()]);
    $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())]);

    $this->nota = fn (string $status, string $quando = '2026-12-31 15:00:00', array $x = []): int => (int) DB::table('nfse_emissoes')->insertGetId($x + [
        'business_id' => $this->biz, 'transaction_id' => null, 'rps_numero' => uniqid(), 'idempotency_key' => uniqid(), 'serie' => '1', 'competencia' => '2026-12-01', 'tomador_nome' => 'Cliente Ficticio',
        'lc116_codigo' => '24.01', 'descricao' => 'Placa', 'valor_servicos' => 100, 'aliquota_iss' => 0.03, 'valor_iss' => 3, 'status' => $status,
        'erro_mensagem' => $status === 'erro' ? 'Certificado A1 inválido ou expirado. Faça upload de um novo certificado em Configurações → NFSe.' : null, 'created_at' => $quando, 'updated_at' => $quando]);
    $this->venda = fn (float $total): int => (int) DB::table('transactions')->insertGetId(['business_id' => $this->biz, 'location_id' => DB::table('business_locations')->where('business_id', $this->biz)->value('id'),
        'type' => 'sell', 'status' => 'final', 'payment_status' => 'paid', 'transaction_date' => '2026-12-31 14:00:00', 'final_total' => $total, 'total_before_tax' => $total, 'created_by' => auth()->id()]);
    $this->abertas = fn (): array => NfseEmissao::query()->recusadaEmAberto()->orderBy('id')->pluck('id')->all();
});

it('UC-FCKP-32 · a nota de serviço recusada conta em "Pra resolver hoje" e em "requerem ação"', function () {
    ($this->nota)('erro');
    ($this->nota)('erro');
    ($this->nota)('emitida');
    $tela = $this->get('/fiscal')->assertOk();
    expect($tela->json('props.savedViewCounts.resolver'))->toBe(2)
        ->and($tela->json('props.nfseEmAberto'))->toBe(2)
        ->and(collect($tela->json('props.notas'))->where('emAberto', true))->toHaveCount(2);
});

it('UC-FCKP-32 · sai da conta quando outra nota do mesmo serviço da venda saiu, e fica quando a que saiu é de outro serviço', function () {
    $venda = ['transaction_id' => 987001];
    $a = ($this->nota)('erro', '2026-12-31 15:00:00', $venda);
    ($this->nota)('emitida', '2026-12-31 16:00:00', ['lc116_codigo' => '7.10', 'valor_servicos' => 40] + $venda);
    expect(($this->abertas)())->toBe([$a]);
    ($this->nota)('cancelada', '2026-12-31 17:00:00', $venda);
    expect(($this->abertas)())->toBe([$a]);
    ($this->nota)('emitida', '2026-12-31 18:00:00', $venda);
    expect(($this->abertas)())->toBe([]);

    $b = ($this->nota)('erro', '2026-12-31 15:00:00'); // sem venda, a de outra pessoa não a encerra
    ($this->nota)('emitida', '2026-12-31 18:00:00');
    expect(($this->abertas)())->toBe([$b]);
    ($this->nota)('erro', '2026-09-20 10:00:00'); // mais de 90 dias
    expect(($this->abertas)())->toBe([$b]);
});

it('UC-FCKP-32 · dois serviços de mesmo valor na venda: o que saiu não esconde a recusa do outro', function (array $recusado, array $queSaiu) {
    $venda = ['transaction_id' => ($this->venda)(200)];
    $a = ($this->nota)('erro', '2026-12-31 15:00:00', $recusado + $venda);
    ($this->nota)('emitida', '2026-12-31 15:01:00', $queSaiu + $venda);
    expect(($this->abertas)())->toBe([$a]);
    $tela = $this->get('/fiscal')->assertOk();
    expect($tela->json('props.savedViewCounts.resolver'))->toBe(1)->and($tela->json('props.nfseEmAberto'))->toBe(1)
        ->and($this->get('/fiscal/nfse')->json('props.recusadasAntes'))->toBe([['mes' => '2026-12', 'total' => 1]]);

    ($this->nota)('emitida', '2026-12-31 16:00:00', $recusado + $venda);
    expect(($this->abertas)())->toBe([]);
})->with([
    'códigos diferentes' => [['lc116_codigo' => '24.01', 'descricao' => 'Placa'], ['lc116_codigo' => '7.10', 'descricao' => 'Limpeza']],
    'códigos diferentes, mesma descrição' => [['lc116_codigo' => '24.01'], ['lc116_codigo' => '7.10']],
    'mesmo código' => [['descricao' => 'Placa da frente'], ['descricao' => 'Placa do fundo']],
    'tudo igual, de outro mês' => [['competencia' => '2026-11-01'], ['competencia' => '2026-12-01']],
]);

it('UC-FCKP-32 · reenviada com outro código, texto ou valor, a recusa sai da conta quando a venda está toda em nota', function () {
    $venda = ['transaction_id' => ($this->venda)(90)];
    $a = ($this->nota)('erro', '2026-12-31 15:00:00', ['lc116_codigo' => '07.10'] + $venda);
    ($this->nota)('emitida', '2026-12-31 16:00:00', ['lc116_codigo' => '7.10', 'descricao' => 'Placa com o texto corrigido', 'valor_servicos' => 90] + $venda);
    expect(($this->abertas)())->toBe([]);

    // Com o código corrigido também: não sobrou serviço sem nota.
    $venda2 = ['transaction_id' => ($this->venda)(100)];
    $c = ($this->nota)('erro', '2026-12-31 15:00:00', ['lc116_codigo' => '1.01'] + $venda2);
    expect(($this->abertas)())->toBe([$c]);
    ($this->nota)('emitida', '2026-12-31 16:00:00', $venda2);
    expect(($this->abertas)())->toBe([]);

    // O total de venda de outra empresa não serve de medida.
    DB::table('transactions')->where('id', $venda['transaction_id'])->update(['business_id' => (int) $this->seededSupportClientTenant()->id]);
    expect(($this->abertas)())->toBe([$a]);
});

it('UC-FCKP-33 · a NF-e recusada há pouco conta uma vez só, também na virada do mês', function () {
    DB::table('nfe_emissoes')->where('business_id', $this->biz)->delete();
    $nfe = fn (string $quando) => DB::table('nfe_emissoes')->insert(['business_id' => $this->biz, 'modelo' => '55', 'serie' => '988', 'numero' => random_int(100000, 999999),
        'status' => 'rejeitada', 'cstat' => '539', 'valor_total' => 10, 'emitido_em' => $quando, 'created_at' => $quando, 'updated_at' => $quando]);
    $nfe('2027-01-01 07:00:00'); // do mês
    array_map($nfe, ['2026-12-30 10:00:00', '2026-12-29 10:00:00', '2026-12-28 10:00:00']); // dos últimos 7 dias, no mês passado
    $nfe('2026-12-20 10:00:00'); // mais antiga
    \Illuminate\Support\Facades\Cache::flush();
    $tela = $this->get('/fiscal')->assertOk();
    $rejeicoes = collect($tela->json('props.alerts'))->where('goto', 'nfe');
    expect($tela->json('props.kpis.rejeitadas'))->toBe(1)->and($tela->json('props.nfeEmAberto'))->toBe(5)
        ->and($rejeicoes)->toHaveCount(2)->and($rejeicoes->every(fn ($a) => $a['contada'] ?? false))->toBeTrue();
});

it('UC-FCKP-35 · o topo conta a NF-e que pede ação de qualquer data, igual ao chip, e só da empresa', function () {
    DB::table('nfe_emissoes')->where('business_id', $this->biz)->delete();
    $vizinha = (int) $this->seededSupportClientTenant()->id;
    $nfe = fn (string $status, string $quando, ?int $biz = null) => DB::table('nfe_emissoes')->insert(['business_id' => $biz ?? $this->biz, 'modelo' => '55', 'serie' => '987', 'numero' => random_int(100000, 999999),
        'status' => $status, 'valor_total' => 10, 'emitido_em' => $quando, 'created_at' => $quando, 'updated_at' => $quando]);
    $nfe('rejeitada', '2026-08-10 10:00:00');
    $nfe('denegada', '2026-09-10 10:00:00');
    $nfe('erro_envio', '2027-01-01 07:00:00');
    $nfe('autorizada', '2026-08-10 10:00:00');
    $nfe('inutilizada', '2026-08-10 10:00:00');
    $nfe('rejeitada', '2026-08-10 10:00:00', $vizinha);
    \Illuminate\Support\Facades\Cache::flush();
    $tela = $this->get('/fiscal')->assertOk();
    expect($tela->json('props.nfeEmAberto'))->toBe(3)->and($tela->json('props.savedViewCounts.resolver'))->toBe(3);
});

it('UC-FCKP-35 · a recusada antiga segue na lista quando há mais de 50 notas mais novas', function () {
    DB::table('nfe_emissoes')->where('business_id', $this->biz)->delete();
    $linha = fn (int $numero, string $status, string $quando) => ['business_id' => $this->biz, 'modelo' => '55', 'serie' => '986', 'numero' => $numero,
        'status' => $status, 'valor_total' => 10, 'emitido_em' => $quando, 'created_at' => $quando, 'updated_at' => $quando];
    DB::table('nfe_emissoes')->insert(array_map(fn ($i) => $linha(860000 + $i, 'autorizada', '2026-12-31 10:00:00'), range(1, 55)));
    DB::table('nfe_emissoes')->insert($linha(860100, 'rejeitada', '2026-08-10 10:00:00'));
    ($this->nota)('erro', '2026-11-10 10:00:00');
    \Illuminate\Support\Facades\Cache::flush();
    $tela = $this->get('/fiscal')->assertOk();
    expect($tela->json('props.notas'))->toHaveCount(52) // as 50 mais novas, a NF-e e a NFS-e que pedem ação
        ->and(collect($tela->json('props.notas'))->pluck('num'))->toContain('860100')
        ->and($tela->json('props.savedViewCounts.resolver'))->toBe($tela->json('props.nfeEmAberto') + $tela->json('props.nfseEmAberto'))->toBe(2);
});

it('UC-FCKP-32 · não conta a recusada de outra empresa', function () {
    ($this->nota)('erro', '2026-12-31 15:00:00', ['business_id' => (int) $this->seededSupportClientTenant()->id]);
    expect($this->get('/fiscal')->json('props.nfseEmAberto'))->toBe(0)
        ->and($this->get('/fiscal/nfse')->json('props.recusadasAntes'))->toBe([]);
});

it('UC-FNFSE-24 · na virada do mês a aba NFS-e avisa das recusadas de antes, mês a mês', function () {
    foreach (['2026-12-31 23:59:00', '2026-12-10 10:00:00', '2026-11-05 10:00:00'] as $quando) {
        ($this->nota)('erro', $quando);
    }
    $tela = $this->get('/fiscal/nfse')->assertOk();
    expect($tela->json('props.filters.mes'))->toBe('2027-01')->and($tela->json('props.counts.rejeitadas'))->toBe(0)
        ->and($tela->json('props.recusadasAntes'))->toBe([['mes' => '2026-12', 'total' => 2], ['mes' => '2026-11', 'total' => 1]]);
    expect($this->get('/fiscal/nfse?mes=2026-12')->json('props.recusadasAntes'))->toBe([['mes' => '2026-11', 'total' => 1]])
        ->and($this->get('/fiscal/nfse?mes=qualquer')->assertOk()->json('props.recusadasAntes'))->toBe([]);
});

it('UC-FNFSE-25 · a linha em Notas fiscais traz o mesmo motivo da gaveta, e não a frase antiga gravada', function () {
    ($this->nota)('erro');
    $linha = collect(app(NotasUnifiedService::class)->listar())->firstWhere('kind', 'nfse');
    expect($linha['rejMsg'])->toBe($linha['recusa']['texto'])->not->toContain('Configurações → NFSe');
});
