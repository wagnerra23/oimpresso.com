<?php

namespace Modules\Ponto\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Detalhe do espelho (`/ponto/espelho/{colaborador}`): abre o do próprio tenant, devolve 404
 * para o de outra empresa e para id inexistente.
 *
 * O arquivo tinha só o caso do id inexistente (1 assertion). Not-found sozinho não prova
 * isolamento: um id de outra empresa também tem de dar 404 (Tier 0, ADR 0093), e o caso
 * positivo garante que o 404 não é a tela quebrada para todo mundo.
 *
 * Adversário: tenant fictício 99 (ADR 0358). Limpeza por id coletado.
 *
 * @covers-us US-PONT-008
 */
class EspelhoTest extends PontoTestCase
{
    /** @var list<int> */
    private array $colabsCriados = [];

    /** @var list<int> */
    private array $usersCriados = [];

    protected function tearDown(): void
    {
        if ($this->colabsCriados) {
            DB::table('ponto_colaborador_config')->whereIn('id', $this->colabsCriados)->delete();
        }
        if ($this->usersCriados) {
            DB::table('users')->whereIn('id', $this->usersCriados)->delete();
        }
        parent::tearDown();
    }

    private function colaborador(int $bizId): int
    {
        $userId = DB::table('users')->insertGetId([
            'first_name' => 'Espelho teste', 'username' => 'esp_' . uniqid(), 'password' => 'x',
            'business_id' => $bizId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->usersCriados[] = $userId;
        $id = (int) DB::table('ponto_colaborador_config')->insertGetId([
            'business_id' => $bizId, 'user_id' => $userId, 'matricula' => 'ESP-' . uniqid(),
            'controla_ponto' => true, 'admissao' => '2020-01-01', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->colabsCriados[] = $id;

        return $id;
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function show_retorna_404_para_colaborador_inexistente(): void
    {
        // EspelhoController@show faz Colaborador::where('business_id', ...)->findOrFail()
        $this->actAsAdmin();
        $this->inertiaGet('/ponto/espelho/999999999')->assertStatus(404);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function show_abre_o_espelho_do_colaborador_do_proprio_tenant(): void
    {
        $this->actAsAdmin();
        if (! Schema::hasTable('ponto_colaborador_config')) {
            $this->markTestSkipped('Schema do Ponto ausente nesta lane.');
        }
        $id = $this->colaborador($this->business->id);

        $res = $this->inertiaGet("/ponto/espelho/{$id}");

        $this->assertInertiaComponent($res, 'Ponto/Espelho/Show');
        $res->assertJsonPath('props.colaborador.id', $id);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function show_devolve_404_para_colaborador_de_outra_empresa(): void
    {
        $this->actAsAdmin();
        if (! Schema::hasTable('ponto_colaborador_config')) {
            $this->markTestSkipped('Schema do Ponto ausente nesta lane.');
        }
        $alheio = $this->colaborador($this->garantirBizAlheio());

        // Pré-condição: o id existe de verdade (senão o 404 seria só "inexistente").
        $this->assertTrue(DB::table('ponto_colaborador_config')->where('id', $alheio)->exists());

        $this->inertiaGet("/ponto/espelho/{$alheio}")->assertStatus(404);
    }
}
