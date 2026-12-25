<?php

declare(strict_types=1);

use App\Services\Fila\FilaEmRodizio;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** As empresas se revezam na fila (UC-SITU-04). Empresas de teste 98 e 99 (ADR 0358); nenhum trabalho roda de verdade. */
uses(DatabaseTransactions::class);

class TrabalhoDeTeste implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function __construct(public int $numero, private readonly ?int $businessId = null) {}

    public function handle(): void {}
}

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasTable('jobs') || ! Schema::hasColumn('jobs', 'business_id')) {
        $this->markTestSkipped('Tabela jobs com business_id ausente — rode com DB_CONNECTION=mysql.');
    }
    Cache::flush();
    $this->fila = 'rodizio-'.uniqid();
    $this->por = function (int $numero, ?int $empresa): void {
        app('queue')->connection('database')->pushOn($this->fila, new TrabalhoDeTeste($numero, $empresa));
    };
    // Tira da fila e diz o número do trabalho, na ordem em que o servidor os atenderia.
    $this->atender = function (int $quantos): array {
        $ordem = [];
        for ($i = 0; $i < $quantos; $i++) {
            $job = app('queue')->connection('database')->pop($this->fila);
            if ($job === null) {
                break;
            }
            $ordem[] = unserialize($job->payload()['data']['command'])->numero;
            $job->delete();
        }

        return $ordem;
    };
});

it('UC-SITU-04 quem pediu um não espera os muitos da outra, e cada empresa segue a própria ordem', function () {
    config(['acesso.fila_em_rodizio' => true]);
    foreach ([1, 2, 3, 4] as $n) {
        ($this->por)($n, 98);
    }
    ($this->por)(10, 99);
    ($this->por)(20, null);
    ($this->por)(11, 99);

    expect(app('queue')->connection('database'))->toBeInstanceOf(FilaEmRodizio::class);
    // Sem empresa (0), 98, 99, e recomeça.
    expect(($this->atender)(10))->toBe([20, 1, 10, 2, 11, 3, 4]);
});

it('UC-SITU-04 desligada, é a ordem de chegada, e nada a mais vai no pacote', function () {
    config(['acesso.fila_em_rodizio' => false]);
    foreach ([[1, 98], [2, 98], [10, 99], [3, 98]] as [$n, $empresa]) {
        ($this->por)($n, $empresa);
    }
    expect(DB::table('jobs')->where('queue', $this->fila)->where('payload', 'like', '%'.FilaEmRodizio::MARCA.'%')->exists())->toBeFalse()
        ->and(($this->atender)(10))->toBe([1, 2, 10, 3]);
});

it('UC-SITU-04 trabalho que volta para a fila continua da mesma empresa; adiado não passa na frente', function () {
    config(['acesso.fila_em_rodizio' => true]);
    ($this->por)(1, 99);
    app('queue')->connection('database')->pop($this->fila)->release(0);
    expect((int) DB::table('jobs')->where('queue', $this->fila)->value('business_id'))->toBe(99);

    app('queue')->connection('database')->laterOn($this->fila, 600, new TrabalhoDeTeste(5, 98));
    expect(($this->atender)(5))->toBe([1]);
});

it('UC-SITU-04 ligar com a fila cheia não perde o que já estava nela', function () {
    config(['acesso.fila_em_rodizio' => false]);
    ($this->por)(1, 98);
    ($this->por)(2, 98);
    config(['acesso.fila_em_rodizio' => true]);
    ($this->por)(3, 98);
    expect(collect(($this->atender)(5))->sort()->values()->all())->toBe([1, 2, 3]);
});
