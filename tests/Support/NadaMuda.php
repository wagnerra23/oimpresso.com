<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

/**
 * Prova de que uma função desligada não faz nada: roda os comandos da agenda e compara a soma de verificação
 * de cada tabela antes e depois, sem nenhuma mensagem, tarefa de fila ou chamada externa.
 */
trait NadaMuda
{
    /** Tira os ajustes das empresas fictícias: é assim que toda empresa começa. */
    protected function semAjustes(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite' || ! EstoqueFixture::schemaReady()) {
            $this->markTestSkipped('Precisa do MySQL.');
        }
        $this->seededSupportClientTenant();
        DB::table('business')->update(['common_settings' => null]);
    }

    /** @param  list<string>  $comandos */
    protected function rodarSemMudarNada(array $comandos): void
    {
        [Http::fake(), Mail::fake(), Notification::fake(), Queue::fake(), Bus::fake()];
        $antes = $this->somaDasTabelas();
        foreach ($comandos as $comando) {
            $this->artisan($comando)->assertSuccessful();
        }

        expect(array_keys(array_diff_assoc($this->somaDasTabelas(), $antes)))->toBe([]);
        Http::assertNothingSent();
        Mail::assertNothingOutgoing();
        Notification::assertNothingSent();
        Queue::assertNothingPushed();
        Bus::assertNothingDispatched();
    }

    /** @return array<string, string> tabela => soma */
    private function somaDasTabelas(): array
    {
        $nomes = array_map(fn ($t) => '`'.$t->n.'`', DB::select("select table_name as n from information_schema.tables where table_schema = database() and table_type = 'BASE TABLE' and engine = 'InnoDB'"));

        return array_column(DB::select('checksum table '.implode(',', $nomes)), 'Checksum', 'Table');
    }
}
