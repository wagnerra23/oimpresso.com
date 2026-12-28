<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Tests\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;
use Tests\Support\WithSeededTenant;

/**
 * Gráfica de teste no tenant 98, com a 99 de vizinha (ADR 0358): usuário, cliente, material, OS e chamadas pela rota de
 * verdade. Nunca biz=1 nem biz=4.
 */
trait CenarioDaGrafica
{
    use WithSeededTenant;

    protected $biz;

    protected $outra;

    protected $user;

    protected function montarGrafica(string $tabela, array $recursos, string $agora = '2026-10-20 08:00:00'): void
    {
        if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable($tabela)) {
            $this->markTestSkipped("Requer MySQL com a tabela {$tabela}.");
        }
        try {
            $this->biz = $this->seededTenant();
            $this->outra = $this->seededSupportClientTenant();
        } catch (\Throwable $e) {
            $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
        }
        Storage::fake(config('arquivos.disk_default', 'local'));
        Storage::fake('arquivos');
        Carbon::setTestNow($agora);
        $this->user = $this->usuarioComPermissoes(['comvis.os.update_status', 'comvis.os.view', 'comvis.orcamento.create', 'comvis.orcamento.view', 'comvis.material.manage'], $this->biz);
        $this->ligar(...$recursos);
    }

    protected function ligar(string ...$recursos): void
    {
        array_map(fn ($r) => app(RecursosDaGrafica::class)->definir($this->biz->id, $r, true, null), $recursos);
    }

    protected function desligar(string $recurso): void
    {
        app(RecursosDaGrafica::class)->definir($this->biz->id, $recurso, false, null);
    }

    /** @param array<string, mixed> $d */
    protected function como($quem, string $m, string $rota, array $d = []): TestResponse
    {
        return $this->actingAs($quem)->withSession(['user.business_id' => $this->biz->id, 'business.id' => $this->biz->id, 'user.id' => $quem->id])->json($m, "/comunicacao-visual/{$rota}", $d);
    }

    /** @param array<string, mixed> $d */
    protected function api(string $m, string $rota, array $d = []): TestResponse
    {
        return $this->como($this->user, $m, "api/{$rota}", $d);
    }

    /** Sai da sessão: as páginas públicas são abertas por quem não tem conta. */
    protected function semLogin(): void
    {
        auth()->logout();
        $this->flushSession();
    }

    /** @param array<string, mixed> $x */
    protected function por(string $tabela, array $x): int
    {
        return (int) DB::table($tabela)->insertGetId($x + ['business_id' => $this->biz->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function cliente(?int $biz = null, string $nome = 'Cliente T'): int
    {
        return $this->por('contacts', ['business_id' => $biz ?? $this->biz->id, 'type' => 'customer', 'name' => $nome.' '.uniqid(), 'mobile' => '48 90000-0000', 'address_line_1' => 'Rua T', 'numero' => '1', 'city' => 'Cidade A', 'created_by' => $this->user->id]);
    }

    protected function material(string $nome, float $preco, ?int $biz = null): int
    {
        return $this->por('comvis_materiais', ['business_id' => $biz ?? $this->biz->id, 'nome' => $nome, 'categoria' => 'lona', 'unidade' => 'm2', 'preco_venda_m2' => $preco, 'ativo' => 1]);
    }

    /** @param array<string, mixed> $x */
    // Número só com dígitos, como o de verdade: o de `uniqid` tem letras, e dois pedidos que só mudam na letra ficavam iguais para o robô.
    protected function novaOs(string $etapa = 'instalacao', ?int $cliente = null, array $x = [], ?int $biz = null): int
    {
        $biz ??= $this->biz->id;
        $orc = $this->por('comvis_orcamentos', ['business_id' => $biz, 'numero' => 'T'.random_int(100000000, 999999999), 'contato_id' => $cliente ?? $this->cliente($biz), 'data_emissao' => '2026-10-10', 'status' => 'aprovado', 'subtotal' => 700, 'custo_instalacao' => 300, 'total' => 1000]);

        return $this->por('comvis_os', $x + ['business_id' => $biz, 'numero' => 'T-'.random_int(100000000, 999999999), 'orcamento_id' => $orc, 'status_etapa' => $etapa, 'valor_total' => 1000, 'data_prazo' => '2026-10-30']);
    }

    /** @param list<int> $equipe @param array<string, mixed> $x */
    protected function novaInstalacao(int $os, array $equipe, array $x = []): int
    {
        return $this->por('cv_instalacoes', $x + ['os_id' => $os, 'equipe_user_ids_json' => json_encode($equipe), 'data_agendada' => '2026-10-20 09:00:00', 'data_fim' => '2026-10-20 12:00:00', 'status' => 'agendada']);
    }

    protected function imagem(string $nome = 'foto.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($nome, 60, 40);
    }

    /** Fotos, assinatura e concluir, como o instalador faz. */
    protected function concluirInstalacao(int $id): void
    {
        foreach (['foto_antes', 'foto_depois'] as $tipo) {
            $this->api('POST', "instalacoes/{$id}/fotos", ['tipo' => $tipo, 'arquivo' => $this->imagem()])->assertSuccessful();
        }
        $this->api('POST', "instalacoes/{$id}/assinatura", ['png' => self::png(), 'assinado_por' => 'Cliente T', 'consentimento' => true])->assertSuccessful();
        $this->api('POST', "instalacoes/{$id}/concluir")->assertSuccessful();
    }

    protected static function png(): string
    {
        return 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
    }
}
