<?php

declare(strict_types=1);
// @covers-us US-JURIDICO-008
// Cobre UC-JURREL-00..05 (resources/js/Pages/Juridico/Relatorio.casos.md).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\Juridico\Entities\Acesso;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\EventoFuncional;
use Modules\Juridico\Entities\Prazo;
use Modules\Juridico\Services\Autorizacoes;
use Modules\Juridico\Services\JuridicoAcesso as JUR;
use Modules\Juridico\Tests\Support\JuridicoFixtures as J;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;
use Modules\LinhaCuidado\Services\PacientesDaLinha;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Relatório dos casos para a associação (US-JURIDICO-008): só contagens por tipo de caso × situação, com supressão
 * de célula pequena (1–4 vira "menos de 5") e supressão complementar na linha. Nenhum nome, id, data exata ou texto
 * do advogado sai na tela nem no CSV. Tenants fictícios 98 e 99 (ADR 0358). ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('jr_casos') || ! Schema::hasColumn('jr_casos', 'resultado')
        || ! Schema::hasTable('lc_planos') || ! Schema::hasTable('fisio_patients')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Juridico, do LinhaCuidado e do Fisio (ADR 0358).');
    }
    $this->travelTo(now()->setDate(2026, 11, 30)->setTime(10, 0));
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    J::pacotes([$this->b98, $this->b99], [JUR::PACOTE, LC::PACOTE]);

    $this->leitor = $this->usuarioComPermissoes([JUR::PERMISSAO_RELATORIO], $this->seededTenant());
    $this->leitor99 = $this->usuarioComPermissoes([JUR::PERMISSAO_RELATORIO], $this->seededSupportClientTenant());
    $this->adv = $this->usuarioComPermissoes([JUR::PERMISSAO], $this->seededTenant());
    $this->adv99 = $this->usuarioComPermissoes([JUR::PERMISSAO], $this->seededSupportClientTenant());
    $this->equipe = $this->usuarioComPermissoes([JUR::PERMISSAO_AUTORIZAR, LC::PERMISSAO], $this->seededTenant());
    $this->equipe99 = $this->usuarioComPermissoes([JUR::PERMISSAO_AUTORIZAR, LC::PERMISSAO], $this->seededSupportClientTenant());
    $this->perfil = J::advogado($this->adv, '80001');
    $this->perfil99 = J::advogado($this->adv99, '80002');
});

/** Abre um caso da associação (plano próprio, autorização do associado) e o leva à situação/resultado dados. */
function jrRelCaso($t, bool $na99, string $tipo, string $situacao = 'novo', ?string $resultado = null): Caso
{
    $biz = $na99 ? $t->b99 : $t->b98;
    $equipe = $na99 ? $t->equipe99 : $t->equipe;
    $pac = F::paciente($biz, (int) $equipe->id);
    $plano = J::plano($biz, (int) $pac->id);
    J::membro($plano, $equipe);
    J::como($t, $equipe);
    $a = app(Autorizacoes::class)->conceder(Plano::query()->findOrFail($plano->id), $na99 ? $t->perfil99 : $t->perfil, ['dossie'], 'termo_assinado', $tipo, $equipe);
    $caso = Caso::query()->where('autorizacao_id', $a->id)->firstOrFail();
    $caso->situacao = $situacao;
    $caso->resultado = $resultado;
    $caso->save();

    return $caso;
}

/** Monta a carteira do cenário: pcd 7 abertos · 5 deferidos · 2 negados; bpc 1 encerrado sem resultado. */
function jrRelCarteira($t): void
{
    foreach (range(1, 7) as $_) {
        jrRelCaso($t, false, 'aposentadoria_pcd', $_ % 2 ? 'novo' : 'em_andamento');
    }
    foreach (range(1, 5) as $_) {
        jrRelCaso($t, false, 'aposentadoria_pcd', 'encerrado', 'deferido');
    }
    foreach (range(1, 2) as $_) {
        jrRelCaso($t, false, 'aposentadoria_pcd', 'encerrado', 'negado');
    }
    jrRelCaso($t, false, 'bpc', 'encerrado', 'sem_resultado');
}

/** Payload deferido do relatório pela requisição que o cliente Inertia de fato manda. */
function jrRelPayload($t, $user, string $query = ''): array
{
    J::como($t, $user);
    $primeira = $t->get('/juridico/relatorio'.$query)->assertOk();
    $versao = (string) ($primeira->viewData('page')['version'] ?? '');
    $parcial = $t->get('/juridico/relatorio'.$query, [
        'X-Inertia' => 'true',
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => $versao,
        'X-Inertia-Partial-Component' => 'Juridico/Relatorio',
        'X-Inertia-Partial-Data' => 'relatorio',
    ])->assertOk();

    return (array) $parcial->json('props.relatorio');
}

/** @return array<string, array<string, mixed>> linhas por tipo */
function jrRelLinhas(array $relatorio): array
{
    return collect($relatorio['linhas'] ?? [])->keyBy('tipo')->all();
}

it('UC-JURREL-00 · relatório só com o pacote e a permissão juridico.relatorio; o item de menu segue o mesmo portão', function () {
    J::como($this, $this->leitor);
    $this->get('/juridico/relatorio')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('Juridico/Relatorio')->where('filtros.ano', 2026));

    $sem = $this->usuarioComPermissoes([JUR::PERMISSAO], $this->seededTenant());
    J::como($this, $sem);
    $this->get('/juridico/relatorio')->assertForbidden();
    $this->get('/juridico/relatorio/csv')->assertForbidden();

    J::pacotes([$this->b98], [LC::PACOTE]);
    J::como($this, $this->leitor);
    $this->get('/juridico/relatorio')->assertForbidden();

    J::pacotes([$this->b98], [JUR::PACOTE, LC::PACOTE]);
    // Menu: quem só tem juridico.relatorio cai no relatório; a aba "Relatório" segue o mesmo portão da rota.
    J::como($this, $this->leitor);
    \Menu::create('admin-sidebar-menu', fn ($menu) => $menu);
    (new \Modules\Juridico\Http\Controllers\DataController())->modifyAdminMenu();
    $item = collect((new \App\Services\LegacyMenuAdapter())->build())->firstWhere('label', 'Jurídico');
    $this->assertNotNull($item, 'Com juridico.relatorio o item Jurídico precisa aparecer no menu.');
    $this->assertSame('/juridico/relatorio', parse_url((string) $item['href'], PHP_URL_PATH), 'Sem caixa nem autorizações, o item leva ao relatório.');
    $this->assertSame(['/juridico/relatorio'], collect($item['ghosts'] ?? [])->pluck('href')->all(), 'Só a aba do relatório aparece para quem só tem juridico.relatorio.');
    $acesso = app(JUR::class);
    $this->assertTrue($acesso->podeVerRelatorio($this->leitor, $this->b98), 'Com pacote e permissão, o portão do menu deveria liberar o relatório.');
    $this->assertFalse($acesso->podeVerRelatorio($sem, $this->b98), 'Sem juridico.relatorio o portão do menu não pode liberar o relatório.');

    $permissoes = collect(app(\Modules\Juridico\Http\Controllers\DataController::class)->user_permissions())->pluck('value')->all();
    $this->assertContains(JUR::PERMISSAO_RELATORIO, $permissoes, 'A permissão juridico.relatorio precisa estar em user_permissions.');
});

it('UC-JURREL-01 · contagens por tipo de caso × situação, só da empresa e do ano pedidos', function () {
    jrRelCarteira($this);
    $antigo = jrRelCaso($this, false, 'revisao', 'em_andamento');
    // Fixture: caso aberto no ano anterior não entra na contagem de 2026.
    DB::table('jr_casos')->where('id', $antigo->id)->update(['created_at' => '2025-06-01 10:00:00']);

    $rel = jrRelPayload($this, $this->leitor);
    $linhas = jrRelLinhas($rel);
    $this->assertSame(['abertos', 'deferidos', 'negados', 'sem_resultado'], array_column($rel['colunas'], 'chave'), 'Colunas na ordem do contrato.');
    $this->assertSame(array_keys((array) config('juridico.tipos_caso')), array_keys($linhas), 'Uma linha por tipo de caso do config.');
    $this->assertSame(7, $linhas['aposentadoria_pcd']['celulas']['abertos'], 'novo + em_andamento contam como abertos.');
    $this->assertSame(14, $linhas['aposentadoria_pcd']['total'], 'Total da linha publicado (14 ≥ 5).');
    $this->assertSame(0, $linhas['revisao']['celulas']['abertos'], 'Caso aberto em 2025 não entra no relatório de 2026.');
    $this->assertSame(0, $linhas['outro']['total'], 'Tipo sem caso sai zerado.');
    $this->assertContains(2025, $rel['anos'], 'O ano do caso mais antigo aparece no filtro.');

    $rel2025 = jrRelLinhas(jrRelPayload($this, $this->leitor, '?ano=2025'));
    $this->assertSame('menos de 5', $rel2025['revisao']['celulas']['abertos'], 'Em 2025, o caso único aparece suprimido.');
    $this->assertSame(0, $rel2025['aposentadoria_pcd']['total'], 'Os casos de 2026 não entram em 2025.');
});

it('UC-JURREL-02 · célula de 1 a 4 vira "menos de 5" e a segunda menor célula da linha é ocultada', function () {
    jrRelCarteira($this);
    $linhas = jrRelLinhas(jrRelPayload($this, $this->leitor));

    $pcd = $linhas['aposentadoria_pcd'];
    $this->assertSame('menos de 5', $pcd['celulas']['negados'], '2 negados é célula pequena: sai "menos de 5".');
    $this->assertSame('oculto', $pcd['celulas']['deferidos'], 'Supressão complementar: a menor célula não-zero restante (5) é ocultada.');
    $this->assertSame(7, $pcd['celulas']['abertos'], 'A célula maior segue publicada.');
    $this->assertSame(0, $pcd['celulas']['sem_resultado'], 'Zero é publicado.');

    $bpc = $linhas['bpc'];
    $this->assertSame('menos de 5', $bpc['celulas']['sem_resultado'], 'Um caso só: "menos de 5".');
    $this->assertSame('menos de 5', $bpc['total'], 'Total da linha entre 1 e 4 também é suprimido.');
    $this->assertSame(0, $bpc['celulas']['abertos'], 'Sem total publicado não há complementar: os zeros ficam.');
    $this->assertArrayNotHasKey('total_geral', jrRelPayload($this, $this->leitor), 'Não há total geral (permitiria deduzir a linha suprimida).');
});

it('UC-JURREL-03 · nenhum dado identificável nem texto do advogado no payload nem no CSV', function () {
    jrRelCarteira($this);
    $caso = jrRelCaso($this, false, 'aposentadoria_pcd', 'em_andamento');
    $nome = app(PacientesDaLinha::class)->nome((int) $caso->paciente_id);
    $this->assertNotEmpty($nome, 'Pré-condição: o paciente do fixture tem nome, senão o assert de ausência não prova nada.');
    // SUPERADMIN: fixture grava o prazo e a anotação do advogado na empresa 98.
    Prazo::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'caso_id' => $caso->id, 'tipo' => 'processual', 'descricao' => 'PRAZO-SIGILOSO-RECURSO-JR008',
        'inicio' => '2026-11-30', 'dias' => 15, 'contagem' => 'uteis', 'vence_em' => '2026-12-21', 'created_by' => $this->adv->id,
    ]);
    // SUPERADMIN: idem.
    EventoFuncional::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'caso_id' => $caso->id, 'data' => '2026-11-29', 'tipo' => 'clinico', 'descricao' => 'ANOTACAO-SIGILOSA-CID-M797', 'marco' => false,
    ]);

    J::como($this, $this->leitor);
    $pagina = json_encode($this->get('/juridico/relatorio')->viewData('page'), JSON_UNESCAPED_UNICODE);
    $payload = json_encode(jrRelPayload($this, $this->leitor), JSON_UNESCAPED_UNICODE);
    $csv = $this->get('/juridico/relatorio/csv')->assertOk()->streamedContent();

    foreach (['página' => $pagina, 'payload' => $payload, 'CSV' => $csv] as $onde => $texto) {
        $this->assertStringNotContainsString((string) $nome, $texto, "O nome do associado vazou no {$onde}.");
        $this->assertStringNotContainsString('PRAZO-SIGILOSO-RECURSO-JR008', $texto, "A descrição do prazo vazou no {$onde}.");
        $this->assertStringNotContainsString('ANOTACAO-SIGILOSA-CID-M797', $texto, "A anotação do advogado vazou no {$onde}.");
        $this->assertStringNotContainsString('80001', $texto, "A OAB do advogado vazou no {$onde}.");
    }
    // A página carrega props compartilhadas do app (com a data do servidor); a data do caso se confere no payload e no CSV.
    foreach (['payload' => $payload, 'CSV' => $csv] as $onde => $texto) {
        $this->assertStringNotContainsString('2026-11-30', $texto, "Data exata de caso vazou no {$onde}.");
    }
    $this->assertSame(['tipo', 'rotulo', 'celulas', 'total'], array_keys(jrRelPayload($this, $this->leitor)['linhas'][0]), 'Cada linha só tem rótulo fixo e contagens.');
});

it('UC-JURREL-04 · exportar o CSV sai do mesmo array e fica registrado em jr_acessos', function () {
    jrRelCarteira($this);
    J::como($this, $this->leitor);
    $antes = Acesso::query()->where('acao', 'relatorio_exportado')->count();
    $resp = $this->get('/juridico/relatorio/csv?ano=2026')->assertOk();
    $csv = $resp->streamedContent();

    $this->assertStringContainsString('"Tipo de caso";Abertos;Deferidos;Negados;"Encerrados sem resultado";Total', $csv, 'Cabeçalho do CSV com as colunas do relatório.');
    $this->assertStringContainsString('"Aposentadoria da pessoa com deficiência (LC 142)";7;oculto;"menos de 5";0;14', $csv, 'A linha do CSV é a mesma da tela.');
    $registro = Acesso::query()->where('acao', 'relatorio_exportado')->latest('id')->first();
    $this->assertSame($antes + 1, Acesso::query()->where('acao', 'relatorio_exportado')->count(), 'Cada exportação grava um registro.');
    $this->assertSame((int) $this->leitor->id, (int) $registro->user_id, 'O registro guarda quem exportou.');
    $this->assertNull($registro->caso_id, 'O registro do relatório não aponta caso nenhum.');
    $this->assertSame(['ano' => 2026], $registro->detalhes, 'O registro guarda só o ano.');

    $this->get('/juridico/relatorio')->assertOk();
    $this->assertSame($antes + 1, Acesso::query()->where('acao', 'relatorio_exportado')->count(), 'Ver a tela não é exportar.');
});

it('UC-JURREL-05 · a 98 não conta os casos da 99 e vice-versa', function () {
    jrRelCarteira($this);
    foreach (range(1, 6) as $_) {
        jrRelCaso($this, true, 'bpc', 'encerrado', 'deferido');
    }

    $l98 = jrRelLinhas(jrRelPayload($this, $this->leitor));
    $this->assertSame(0, $l98['bpc']['celulas']['deferidos'], 'Os 6 deferidos da 99 não aparecem na 98.');
    $this->assertSame(14, $l98['aposentadoria_pcd']['total'], 'A 98 segue com os próprios 14.');

    $l99 = jrRelLinhas(jrRelPayload($this, $this->leitor99));
    $this->assertSame(6, $l99['bpc']['celulas']['deferidos'], 'A 99 vê os próprios 6 deferidos.');
    $this->assertSame(0, $l99['aposentadoria_pcd']['total'], 'A 99 não conta os casos da 98.');

    J::como($this, $this->leitor99);
    $csv = $this->get('/juridico/relatorio/csv')->assertOk()->streamedContent();
    $this->assertStringContainsString('BPC/LOAS;0;6;0;0;6', $csv, 'O CSV da 99 é o da 99.');
    $this->assertSame(0, Acesso::query()->withoutGlobalScopes()->where('business_id', $this->b98)->where('acao', 'relatorio_exportado')->where('user_id', $this->leitor99->id)->count(), 'O registro da exportação da 99 não cai na 98.'); // SUPERADMIN: conferência cruzada de empresa.
});

it('UC-JURREL-01 · encerrar o caso exige o resultado, e reabrir apaga o resultado', function () {
    $caso = jrRelCaso($this, false, 'bpc');
    J::como($this, $this->adv);
    $this->from("/juridico/casos/{$caso->id}")->post("/juridico/casos/{$caso->id}/situacao", ['tipo' => 'bpc', 'situacao' => 'encerrado'])->assertSessionHasErrors('resultado');
    $this->post("/juridico/casos/{$caso->id}/situacao", ['tipo' => 'bpc', 'situacao' => 'encerrado', 'resultado' => 'ganhou'])->assertSessionHasErrors('resultado');
    $this->post("/juridico/casos/{$caso->id}/situacao", ['tipo' => 'bpc', 'situacao' => 'encerrado', 'resultado' => 'deferido'])->assertSessionHasNoErrors();
    $this->assertSame('deferido', Caso::query()->findOrFail($caso->id)->resultado, 'Encerrado com resultado grava o resultado.');
    $this->post("/juridico/casos/{$caso->id}/situacao", ['tipo' => 'bpc', 'situacao' => 'em_andamento', 'resultado' => 'negado'])->assertSessionHasNoErrors();
    $this->assertNull(Caso::query()->findOrFail($caso->id)->resultado, 'Caso reaberto não guarda resultado.');
});
