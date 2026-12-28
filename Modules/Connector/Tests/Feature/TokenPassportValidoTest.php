<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\TokenPassport;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Token emitido pelo Passport é aceito pelo `auth:api` e responde pela empresa dele.
 * Tenants fictícios 98 × 99 (ADR 0358).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Schema UltimatePOS + Passport exigem MySQL (ADR 0358).');
    }
    $this->u98 = $this->usuarioComPermissoes([]);
    $this->u99 = $this->usuarioComPermissoes([], $this->seededSupportClientTenant());
    expect([(int) $this->u98->business_id, (int) $this->u99->business_id])->toBe([98, 99]);
});

it('cada token responde pelo seu usuário e pela sua empresa, na mesma execução', function () {
    $tokens = [TokenPassport::emitir($this->u98), TokenPassport::emitir($this->u99)];

    foreach ([[0, $this->u98], [1, $this->u99], [0, $this->u98]] as [$i, $u]) {
        $r = TokenPassport::json($this, $tokens[$i], 'GET', '/connector/api/user/loggedin')->assertOk();
        expect([$r->json('data.id'), $r->json('data.business_id')])->toEqual([$u->id, $u->business_id]);
    }
});

it('token vale mesmo quando o client tem o mesmo id do usuário, desde que tenha dono', function () {
    // Era a causa do 401 que manteve 3 casos do contrato Delphi fora da lane desde 2026-10-01.
    $id = (int) $this->u98->id;
    DB::table('oauth_clients')->where('id', $id)->delete();
    TokenPassport::criarClient($id, ['id' => $id, 'created_at' => now()->addHour()]);

    $token = $this->u98->createToken('teste')->accessToken;

    expect((int) DB::table('oauth_access_tokens')->where('user_id', $id)->value('client_id'))->toBe($id);
    TokenPassport::json($this, $token, 'GET', '/connector/api/user/loggedin')->assertOk()->assertJsonPath('data.id', $id);
});

it('token revogado recebe 401', function () {
    $token = TokenPassport::emitir($this->u98);
    TokenPassport::json($this, $token, 'GET', '/connector/api/user/loggedin')->assertOk();

    DB::table('oauth_access_tokens')->where('user_id', $this->u98->id)->update(['revoked' => 1]);

    TokenPassport::json($this, $token, 'GET', '/connector/api/user/loggedin')->assertStatus(401);
});
