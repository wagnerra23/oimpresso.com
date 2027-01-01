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
