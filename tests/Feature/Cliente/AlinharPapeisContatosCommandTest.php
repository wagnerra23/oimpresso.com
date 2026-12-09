<?php

declare(strict_types=1);

use App\Console\Commands\AlinharPapeisContatosCommand as Alinhar;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * UC-CIDX-46 — `contatos:alinhar-papeis` corrige os cadastros já gravados com `type` e papéis
 * em desacordo (ROTA LIVRE, 2026-12-08). Simulação por padrão, idempotente, desfazível, e só
 * mexe na empresa pedida. Tenant de teste 98, adversário 99 (ADR 0358). Não toca valor nem estoque.
 */
uses(DatabaseTransactions::class);

function estadoPapel(string $type, int $cli, int $forn): array
{
    return ['type' => $type, 'is_customer' => $cli, 'is_supplier' => $forn];
}

it('UC-CIDX-46 · regra: cadastro antigo sem papel ganha o papel do tipo', function () {
    expect(Alinhar::alinhar(estadoPapel('supplier', 0, 0), false))->toBe(estadoPapel('supplier', 0, 1))
        ->and(Alinhar::alinhar(estadoPapel('customer', 0, 0), false))->toBe(estadoPapel('customer', 1, 0))
        ->and(Alinhar::alinhar(estadoPapel('both', 0, 0), false))->toBe(estadoPapel('both', 1, 1));
});

it('UC-CIDX-46 · regra: fornecedor marcado em Papéis antes da correção passa a aparecer na compra', function () {
    expect(Alinhar::alinhar(estadoPapel('customer', 1, 1), false))->toBe(estadoPapel('both', 1, 1))
        ->and(Alinhar::alinhar(estadoPapel('customer', 0, 1), false))->toBe(estadoPapel('supplier', 0, 1));
});

it('UC-CIDX-46 · regra: fornecedor da compra nunca some — vira cliente e fornecedor', function () {
    expect(Alinhar::alinhar(estadoPapel('supplier', 1, 0), false))->toBe(estadoPapel('both', 1, 1));
});

it('UC-CIDX-46 · regra: só funcionário/representante/outros não é tocado', function () {
    expect(Alinhar::alinhar(estadoPapel('customer', 0, 0), true))->toBe(estadoPapel('customer', 0, 0));
});

it('UC-CIDX-46 · regra: lead e cadastros já certos ficam iguais', function () {
    expect(Alinhar::alinhar(estadoPapel('lead', 0, 0), false))->toBe(estadoPapel('lead', 0, 0))
        ->and(Alinhar::alinhar(estadoPapel('customer', 1, 0), false))->toBe(estadoPapel('customer', 1, 0))
        ->and(Alinhar::alinhar(estadoPapel('both', 1, 1), false))->toBe(estadoPapel('both', 1, 1));
});

describe('no banco', function () {
    beforeEach(function () {
        if (! Schema::hasTable('contacts') || ! Schema::hasColumn('contacts', 'is_supplier')) {
            $this->markTestSkipped('Schema de contatos com papéis ausente — rode com DB_CONNECTION=mysql.');
        }
        $this->biz = $this->seededTenant();
        $this->outra = DB::table('business')->where('id', 99)->exists() ? 99 : null;
    });

    function contatoAntigo(int $biz, string $type, int $cli, int $forn): int
    {
        return (int) DB::table('contacts')->insertGetId([
            'business_id' => $biz,
            'created_by' => (int) DB::table('users')->min('id'),
            'name' => 'Alinhar UC46 '.uniqid(),
            'mobile' => '',
            'contact_status' => 'active',
            'type' => $type,
            'is_customer' => $cli,
            'is_supplier' => $forn,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    function lidoPapel(int $id): array
    {
        $l = DB::table('contacts')->where('id', $id)->first();

        return estadoPapel((string) $l->type, (int) $l->is_customer, (int) $l->is_supplier);
    }

    it('UC-CIDX-46 · simulação não grava nada', function () {
        $id = contatoAntigo($this->biz->id, 'supplier', 0, 0);

        $this->artisan('contatos:alinhar-papeis', ['--business-id' => $this->biz->id])->assertSuccessful();

        expect(lidoPapel($id))->toBe(estadoPapel('supplier', 0, 0));
    });

    it('UC-CIDX-46 · --aplicar alinha, é idempotente e --desfazer volta ao antes', function () {
        $forn = contatoAntigo($this->biz->id, 'supplier', 0, 0);
        $marcado = contatoAntigo($this->biz->id, 'customer', 1, 1);
        $certo = contatoAntigo($this->biz->id, 'customer', 1, 0);

        $this->artisan('contatos:alinhar-papeis', ['--business-id' => $this->biz->id, '--aplicar' => true])->assertSuccessful();

        expect(lidoPapel($forn))->toBe(estadoPapel('supplier', 0, 1))
            ->and(lidoPapel($marcado))->toBe(estadoPapel('both', 1, 1))
            ->and(lidoPapel($certo))->toBe(estadoPapel('customer', 1, 0));

        $arquivo = collect(glob(storage_path('logs/alinhar-papeis-*.json')))->sortByDesc(fn ($f) => filemtime($f))->first();
        expect($arquivo)->not->toBeNull();

        // Segunda rodada: nada a alinhar.
        $this->artisan('contatos:alinhar-papeis', ['--business-id' => $this->biz->id, '--aplicar' => true])
            ->expectsOutputToContain('Nada a alinhar')
            ->assertSuccessful();

        $this->artisan('contatos:alinhar-papeis', ['--desfazer' => $arquivo])->assertSuccessful();
        expect(lidoPapel($forn))->toBe(estadoPapel('supplier', 0, 0))
            ->and(lidoPapel($marcado))->toBe(estadoPapel('customer', 1, 1));
        @unlink($arquivo);
    });

    it('UC-CIDX-46 · --business-id não mexe em outra empresa', function () {
        if ($this->outra === null) {
            $this->markTestSkipped('Empresa adversária 99 ausente neste ambiente.');
        }
        $daOutra = contatoAntigo($this->outra, 'supplier', 0, 0);

        $this->artisan('contatos:alinhar-papeis', ['--business-id' => $this->biz->id, '--aplicar' => true])->assertSuccessful();

        expect(lidoPapel($daOutra))->toBe(estadoPapel('supplier', 0, 0));
        foreach (glob(storage_path('logs/alinhar-papeis-*.json')) ?: [] as $f) {
            @unlink($f);
        }
    });
});
