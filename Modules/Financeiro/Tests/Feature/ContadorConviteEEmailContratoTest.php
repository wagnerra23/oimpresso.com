<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

/**
 * US-FIN-098 — dar acesso ao contador: a mensagem diz o que aconteceu de verdade, e e-mail já usado avisa.
 *
 * Empresa 98, fictícia.
 *
 * @covers-us US-FIN-098
 */
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Requer MySQL.');
    }
    Mail::fake();
    Notification::fake();
    $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
    $this->actingAs($this->usuarioComPermissoes(['financeiro.advisor.grant'], $this->seededTenant()));
    $this->conceder = fn (string $cnpj, string $email) => $this->from('/financeiro/configuracoes/contador')->post('/financeiro/configuracoes/contador/grant',
        ['cnpj_contador' => $cnpj, 'nome' => 'Contador Fictício', 'email' => $email, 'consent_lgpd' => 1])->assertRedirect('/financeiro/configuracoes/contador');
});

it('US-FIN-098 · sem convite por e-mail pronto, a mensagem não promete e-mail', function () {
    ($this->conceder)('11222333000181', 'contador-ccc@example.com')->assertSessionHasNoErrors();

    expect(session('success'))->toContain('nenhum e-mail foi enviado')->not->toContain('receberá')
        ->and(DB::table('advisor_business_access')->where('business_id', $this->seededTenant()->id)->whereNull('revoked_at')
            ->whereIn('advisor_id', DB::table('advisors')->where('email', 'contador-ccc@example.com')->select('id'))->count())->toBe(1);
    Mail::assertNothingOutgoing();
    Notification::assertNothingSent();
});

it('US-FIN-098 · e-mail já usado em outro CNPJ avisa no campo e não cria nada', function () {
    ($this->conceder)('11222333000181', 'contador-ccc@example.com');
    ($this->conceder)('11222333000262', 'contador-ccc@example.com')->assertSessionHasErrors('email');

    expect(DB::table('advisors')->where('email', 'contador-ccc@example.com')->pluck('cnpj_contador')->all())->toBe(['11222333000181'])
        ->and(DB::table('advisors')->where('cnpj_contador', '11222333000262')->exists())->toBeFalse();
});
