<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Jana\Services\Modulos\FichasAoLado;

uses(Tests\TestCase::class);

/**
 * O título do Financeiro ao lado da conversa da Jana (ADR 0501 · UC-JUNICA-16). Passa pela etiqueta do
 * ServiceProvider, como a rota faz. Empresas fictícias 98 e 99 (ADR 0358).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->markTestSkipped('Cria tabela sintética: só no sqlite em memória.');
    }
    $this->travelTo('2026-12-14 10:00:00');
    session()->flush();
    Schema::dropIfExists('fin_titulos');
    Schema::create('fin_titulos', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        foreach (['numero', 'tipo', 'status', 'cliente_descricao'] as $c) {
            $t->string($c)->nullable();
        }
        $t->decimal('valor_total', 22, 4);
        $t->decimal('valor_aberto', 22, 4);
        $t->date('vencimento')->nullable();
        $t->unsignedInteger('parcela_numero')->nullable();
        $t->unsignedInteger('parcela_total')->nullable();
        $t->timestamps();
        $t->softDeletes();
    });
    $base = ['business_id' => 98, 'numero' => '2231', 'tipo' => 'receber', 'status' => 'aberto', 'cliente_descricao' => 'Cliente Fictício',
        'valor_total' => 1234.5, 'valor_aberto' => 1234.5, 'vencimento' => '2026-12-02', 'parcela_numero' => 1, 'parcela_total' => 1, 'deleted_at' => null];
    DB::table('fin_titulos')->insert([
        ['id' => 1] + $base,
        ['id' => 2, 'business_id' => 99] + $base,
        ['id' => 3, 'tipo' => 'pagar', 'status' => 'parcial', 'valor_aberto' => 34.5, 'vencimento' => '2026-12-14', 'parcela_numero' => 2, 'parcela_total' => 3] + $base,
        ['id' => 4, 'deleted_at' => '2026-12-01 00:00:00'] + $base,
    ]);
});

afterEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        Schema::dropIfExists('fin_titulos');
    }
});

function falUsuario(string ...$pode): Authorizable
{
    return new class($pode) implements Authorizable
    {
        public function __construct(private array $pode) {}

        public function can($abilities, $arguments = [])
        {
            return in_array($abilities, $this->pode, true);
        }
    };
}

function falAbrir(int $id, Authorizable $u, int $empresa = 98, string $tipo = 'titulo'): ?array
{
    return app(FichasAoLado::class)->abrir($u, $empresa, $tipo, $id)?->paraTela();
}

it('UC-JUNICA-16: o título vencido mostra cliente, valor e vencimento, e leva à tela dele', function () {
    $f = falAbrir(1, falUsuario('financeiro.contas_receber.view'));

    expect($f['titulo'])->toBe('Título 2231')
        ->and($f['caminho'])->toBe('Finanças › Contas a receber')
        ->and($f['href'])->toBe('/financeiro/unificado?lente=receber&busca=2231')
        ->and(array_column($f['campos'], 'valor', 'rotulo'))->toBe([
            'Cliente' => 'Cliente Fictício', 'Valor' => 'R$ 1.234,50', 'Em aberto' => 'R$ 1.234,50',
            'Venceu em' => '02/12/2026', 'Situação' => 'Vencido',
        ])
        ->and(array_column($f['campos'], 'chave'))->toContain('vencimento');
});

it('UC-JUNICA-16: o que vence hoje ainda não está vencido, e a parcela aparece', function () {
    $campos = array_column(falAbrir(3, falUsuario('financeiro.contas_pagar.view'))['campos'], 'valor', 'rotulo');

    expect($campos)->toBe([
        'Fornecedor' => 'Cliente Fictício', 'Parcela' => '2 de 3', 'Valor' => 'R$ 1.234,50', 'Em aberto' => 'R$ 34,50',
        'Vencimento' => '14/12/2026', 'Situação' => 'Pago em parte',
    ]);
});

it('UC-JUNICA-16: o link acha o título que vence em outro mês e o cancelado, que a lista do mês esconde', function () {
    $link = function (array $campos): string {
        DB::table('fin_titulos')->where('id', 1)->update($campos);

        return falAbrir(1, falUsuario('financeiro.contas_receber.view'))['href'];
    };
    $base = '/financeiro/unificado?lente=receber&busca=2231';

    expect($link(['vencimento' => '2027-01-10']))->toBe($base.'&data_inicio=2027-01-10&data_fim=2027-01-10')
        ->and($link(['vencimento' => '2026-11-30', 'status' => 'quitado']))->toBe($base.'&data_inicio=2026-11-30&data_fim=2026-11-30')
        ->and($link(['vencimento' => '2026-12-31', 'status' => 'aberto']))->toBe($base)
        ->and($link(['status' => 'cancelado']))->toBe($base.'&arquivados=1');
});

it('UC-JUNICA-16 [T0]: outra empresa, sem permissão, apagado ou tipo desconhecido dão a mesma resposta', function () {
    $tudo = falUsuario('financeiro.contas_receber.view', 'financeiro.contas_pagar.view', 'superadmin');

    expect(falAbrir(1, $tudo))->not->toBeNull()
        ->and(falAbrir(2, $tudo))->toBeNull()
        ->and(falAbrir(1, $tudo, 99))->toBeNull()
        ->and(falAbrir(1, $tudo, 0))->toBeNull()
        ->and(falAbrir(4, $tudo))->toBeNull()
        ->and(falAbrir(1, $tudo, 98, 'outro'))->toBeNull()
        ->and(falAbrir(1, falUsuario()))->toBeNull()
        ->and(falAbrir(3, falUsuario('financeiro.contas_receber.view')))->toBeNull()
        ->and(falAbrir(3, falUsuario('financeiro.dashboard.view')))->not->toBeNull();
});
