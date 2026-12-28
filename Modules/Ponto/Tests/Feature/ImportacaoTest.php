<?php

namespace Modules\Ponto\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Ponto\Entities\Importacao;

/**
 * Detalhe da importação (`/ponto/importacoes/{id}`): abre a do próprio tenant, devolve 404
 * para a de outra empresa e para id inexistente.
 *
 * O arquivo tinha só o caso do id inexistente (1 assertion). O `show` não filtra por
 * business_id à mão: o isolamento vem do global scope do model (HasBusinessScope), e é isso
 * que o caso da outra empresa prova (Tier 0, ADR 0093).
 *
 * Adversário: tenant fictício 99 (ADR 0358). Limpeza por id coletado.
 *
 * @covers-us US-PONT-011
 */
class ImportacaoTest extends PontoTestCase
{
    /** @var list<int> */
    private array $criadas = [];

    protected function tearDown(): void
    {
        if ($this->criadas) {
            DB::table('ponto_importacoes')->whereIn('id', $this->criadas)->delete();
        }
        parent::tearDown();
    }

    private function importacao(int $bizId): int
    {
        $i = new Importacao();
        $i->forceFill([
            'business_id'        => $bizId,
            'usuario_id'         => $this->admin->id,
            'tipo'               => 'AFD',
            'nome_arquivo'       => 'IMPTEST-' . uniqid() . '.txt',
            'arquivo_path'       => "ponto/importacoes/{$bizId}/fixture.txt",
            'hash_arquivo'       => hash('sha256', uniqid('', true)),
            'tamanho_bytes'      => 1024,
            'estado'             => Importacao::ESTADO_CONCLUIDA,
            'linhas_total'       => 0,
            'linhas_processadas' => 0,
            'linhas_sucesso'     => 0,
            'linhas_erro'        => 0,
        ])->save();
        $this->criadas[] = (int) $i->id;

        return (int) $i->id;
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function show_retorna_404_para_importacao_inexistente(): void
    {
        $this->actAsAdmin();
        $this->inertiaGet('/ponto/importacoes/999999999')->assertStatus(404);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function show_abre_a_importacao_do_proprio_tenant(): void
    {
        $this->actAsAdmin();
        if (! Schema::hasTable('ponto_importacoes')) {
            $this->markTestSkipped('Schema do Ponto ausente nesta lane.');
        }
        $id = $this->importacao($this->business->id);

        $res = $this->inertiaGet("/ponto/importacoes/{$id}");

        $this->assertInertiaComponent($res, 'Ponto/Importacoes/Show');
        $res->assertJsonPath('props.importacao.id', $id);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function show_devolve_404_para_importacao_de_outra_empresa(): void
    {
        $this->actAsAdmin();
        if (! Schema::hasTable('ponto_importacoes')) {
            $this->markTestSkipped('Schema do Ponto ausente nesta lane.');
        }
        $alheia = $this->importacao($this->garantirBizAlheio());

        // Pré-condição: a linha existe de verdade (senão o 404 seria só "inexistente").
        $this->assertTrue(DB::table('ponto_importacoes')->where('id', $alheia)->exists());

        $this->inertiaGet("/ponto/importacoes/{$alheia}")->assertStatus(404);
    }
}
