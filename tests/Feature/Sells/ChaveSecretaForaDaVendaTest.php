<?php

declare(strict_types=1);

// Cobre UC-S21 (resources/js/Pages/Sells/Create.casos.md) e UC-SEDIT-53 (resources/js/Pages/Sells/Edit.casos.md).

use App\Business;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\EstoqueFixture;

/**
 * `business.pos_settings` guarda as chaves secretas de cartão (Stripe e Razorpay). As telas de venda mandavam o campo
 * inteiro na prop `posSettings`, e prop do Inertia fica no HTML: qualquer vendedor lia a chave da empresa. A busca é no
 * texto cru da resposta, e não numa prop: a chave não pode voltar por outro nome. Empresa fictícia 98 (ADR 0358).
 */
uses(DatabaseTransactions::class);

const CHAVES_FICTICIAS = ['stripe_secret_key' => 'sk_ficticia_stripe_98', 'razor_pay_key_secret' => 'rz_ficticia_razorpay_98'];

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    $empresa = $this->seededTenant();
    expect((int) $empresa->id)->toBe(98);
    $pos = (array) json_decode((string) DB::table('business')->where('id', 98)->value('pos_settings'), true);
    DB::table('business')->where('id', 98)->update(['pos_settings' => json_encode(CHAVES_FICTICIAS + $pos)]);

    $local = EstoqueFixture::locationId(98, '-CHAVE');
    $vendedor = $this->usuarioComPermissoes(['sell.create', 'sell.update', 'sell.view', 'so.create', 'direct_sell.access', 'direct_sell.view',
        'direct_sell.update', 'access_all_locations'], $empresa);
    $this->actingAs($vendedor);
    session(['user.business_id' => 98, 'user.id' => $vendedor->id, 'business' => Business::findOrFail(98),
        'currency' => ['id' => 1, 'code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ',']]);
    DB::table('cash_registers')->insert(['business_id' => 98, 'location_id' => $local, 'user_id' => $vendedor->id, 'status' => 'open',
        'created_at' => now(), 'updated_at' => now()]);

    $this->venda = EstoqueFixture::saleWithLine(EstoqueFixture::singleProduct(98), 0, $local, 2.0, 50.0)['transaction_id'];
    DB::table('transactions')->where('id', $this->venda)->update(['is_direct_sale' => 1, 'transaction_date' => now(),
        'contact_id' => DB::table('contacts')->where('business_id', 98)->orderBy('id')->value('id')]);

    /** Abre o endereço e confere a resposta inteira; devolve o texto para o caso provar que a tela certa abriu. */
    $this->semChave = function (string $uri, array $cabecalhos = []): string {
        $r = $this->flushHeaders()->withHeaders($cabecalhos)->get($uri);
        $r->assertOk();
        $texto = (string) $r->getContent();
        foreach (CHAVES_FICTICIAS as $nome => $valor) {
            expect(str_contains($texto, $valor))->toBeFalse("{$nome} saiu na resposta de {$uri}");
        }

        return $texto;
    };
    $this->inertia = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())];

    // Sem isto "não apareceu" seria verdade por a chave nem estar na sessão nem no banco.
    expect((string) session('business')->pos_settings)->toContain(CHAVES_FICTICIAS['stripe_secret_key']);
});

it('UC-S21 · a venda nova não leva a chave secreta de cartão ao navegador', function (string $uri) {
    expect(json_decode(($this->semChave)($uri, $this->inertia), true)['component'])->toBe('Sells/Create');
    expect(($this->semChave)($uri))->toContain('Sells\/Create'); // a página inteira, com as props no HTML
})->with(['venda nova' => '/sells/create', 'pedido de venda' => '/sells/create?sale_type=sales_order', 'PDV' => '/pos/create']);

it('UC-SEDIT-53 · a edição e o detalhe da venda não levam a chave secreta de cartão ao navegador', function () {
    $url = "/sells/{$this->venda}/edit";
    expect(($this->semChave)($url))->toContain('Sells\/Edit');
    $form = json_decode(($this->semChave)($url, $this->inertia + ['X-Inertia-Partial-Component' => 'Sells/Edit', 'X-Inertia-Partial-Data' => 'form']), true);
    expect($form['props']['form']['sellDetails'])->toHaveCount(1); // o formulário, que chega depois, veio de fato

    ($this->semChave)($url.'?classico=1');
    ($this->semChave)("/pos/{$this->venda}/edit");
    ($this->semChave)("/sells/{$this->venda}", $this->inertia);
    ($this->semChave)("/sells/{$this->venda}", $this->inertia + ['X-Inertia-Partial-Component' => 'Sells/Show', 'X-Inertia-Partial-Data' => 'detail']);
});
