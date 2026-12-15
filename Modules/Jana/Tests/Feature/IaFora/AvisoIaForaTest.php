<?php

declare(strict_types=1);

use App\Contracts\Atendimento\AvisaUsuarioWhatsapp;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Laravel\Ai\Exceptions\RateLimitedException;
use Modules\Jana\Mail\AvisoIaForaMail;
use Modules\Jana\Services\IaFora\MonitorDaIa;

uses(Tests\TestCase::class);

/**
 * IA fora (incidente 10/12 → 14/12/2026: ~1.000 HTTP 429 da OpenAI sem crédito e ninguém soube).
 * Contrato: falhas em série na IA viram UM aviso ao dono da conta quando começa e UM quando volta,
 * nunca um por falha. Destinatário no tenant fictício 98 (ADR 0358); nada sai de verdade: o
 * WhatsApp é um dublê e o e-mail é Mail::fake.
 */
beforeEach(function () {
    config([
        'cache.default' => 'array',
        'services.jana_ia_fora.ligado' => true,
        'copiloto.ia_fora.falhas_para_avisar' => 5,
        'copiloto.ia_fora.janela_minutos' => 10,
        'services.jana_ia_fora.avisar_user_id' => 7,
        'services.jana_ia_fora.avisar_business_id' => 98,
        'services.jana_ia_fora.avisar_email' => 'dono@ficticio.test',
    ]);
    Cache::flush();
    Mail::fake();

    $this->whatsapp = new class implements AvisaUsuarioWhatsapp {
        public array $enviados = [];

        public function avisarUsuario(int $businessId, int $userId, string $texto, string $gravado): array
        {
            $this->enviados[] = compact('businessId', 'userId', 'texto');

            return ['enviado' => true, 'motivo' => null];
        }
    };
    app()->instance(AvisaUsuarioWhatsapp::class, $this->whatsapp);

    $this->status = 429;
    Http::fake([
        'api.openai.com/*' => fn () => Http::response(['error' => ['code' => 'insufficient_quota']], $this->status),
        '*' => Http::response(['ok' => true], 500),
    ]);
});

afterEach(function () {
    CarbonImmutable::setTestNow();
    \Illuminate\Support\Carbon::setTestNow();
});

function chamarIa(int $vezes): void
{
    for ($i = 0; $i < $vezes; $i++) {
        Http::post('https://api.openai.com/v1/chat/completions', ['model' => 'x']);
    }
}

it('429 em série manda um só aviso, e outro quando a IA volta', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 14:00', 'America/Sao_Paulo')); // quinta

    chamarIa(4);
    expect($this->whatsapp->enviados)->toBeEmpty('abaixo do limite ainda não é queda');

    chamarIa(40);
    expect($this->whatsapp->enviados)->toHaveCount(1)
        ->and($this->whatsapp->enviados[0]['businessId'])->toBe(98)
        ->and($this->whatsapp->enviados[0]['texto'])->toContain('parou de responder')
        ->and($this->whatsapp->enviados[0]['texto'])->toContain('falta de crédito')
        ->and(app(MonitorDaIa::class)->estaFora())->toBeTrue();
    Mail::assertSent(AvisoIaForaMail::class, 1);

    $this->status = 200;
    chamarIa(5);

    expect($this->whatsapp->enviados)->toHaveCount(2)
        ->and($this->whatsapp->enviados[1]['texto'])->toContain('voltou a responder')
        ->and(app(MonitorDaIa::class)->estaFora())->toBeFalse();
    Mail::assertSent(AvisoIaForaMail::class, 2);

    // Nova queda depois da volta é outro aviso (um por queda, não um para sempre).
    $this->travelTo(CarbonImmutable::parse('2026-12-10 16:00', 'America/Sao_Paulo'));
    $this->status = 503;
    chamarIa(6);
    expect($this->whatsapp->enviados)->toHaveCount(3)
        ->and($this->whatsapp->enviados[2]['texto'])->toContain('fora do ar');
});

it('queda que começa de noite só é avisada quando abre o horário comercial, uma vez', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 22:30', 'America/Sao_Paulo'));
    chamarIa(10);

    expect(app(MonitorDaIa::class)->estaFora())->toBeTrue()
        ->and($this->whatsapp->enviados)->toBeEmpty();

    $this->travelTo(CarbonImmutable::parse('2026-12-11 08:05', 'America/Sao_Paulo'));
    $this->artisan('jana:ia-fora')->assertSuccessful();
    $this->artisan('jana:ia-fora')->assertSuccessful();
    chamarIa(3);

    expect($this->whatsapp->enviados)->toHaveCount(1);
});

it('volta sem aviso de começo não manda aviso de volta', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 23:00', 'America/Sao_Paulo'));
    chamarIa(10);
    $this->status = 200;
    chamarIa(1);

    expect($this->whatsapp->enviados)->toBeEmpty()
        ->and(app(MonitorDaIa::class)->estaFora())->toBeFalse();
});

it('falha de outro host e erro do nosso pedido (400) não contam', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 14:00', 'America/Sao_Paulo'));
    for ($i = 0; $i < 10; $i++) {
        Http::get('https://outro.exemplo.test/x');
    }
    $this->status = 400;
    chamarIa(10);

    expect(app(MonitorDaIa::class)->estaFora())->toBeFalse()
        ->and($this->whatsapp->enviados)->toBeEmpty();
});

it('classifica o motivo pelo status e reconhece a falha do provedor', function () {
    expect(MonitorDaIa::motivoDoStatus(429))->toBe(MonitorDaIa::SEM_CREDITO)
        ->and(MonitorDaIa::motivoDoStatus(402))->toBe(MonitorDaIa::SEM_CREDITO)
        ->and(MonitorDaIa::motivoDoStatus(401))->toBe(MonitorDaIa::CHAVE_INVALIDA)
        ->and(MonitorDaIa::motivoDoStatus(502))->toBe(MonitorDaIa::FORA_DO_AR)
        ->and(MonitorDaIa::motivoDoStatus(null))->toBe(MonitorDaIa::FORA_DO_AR)
        ->and(MonitorDaIa::motivoDoStatus(200))->toBeNull()
        ->and(MonitorDaIa::motivoDoStatus(400))->toBeNull()
        ->and(MonitorDaIa::ehFalhaDoProvedor(RateLimitedException::forProvider('openai')))->toBeTrue()
        ->and(MonitorDaIa::ehFalhaDoProvedor(new RuntimeException('bug nosso')))->toBeFalse()
        ->and(MonitorDaIa::MENSAGEM_NA_CONVERSA)->toStartWith('Não consigo responder agora');
});
