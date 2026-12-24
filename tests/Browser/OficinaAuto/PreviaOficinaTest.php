<?php

declare(strict_types=1);

// TEMPORÁRIO: fotos das telas para a prévia. Este ramo não entra no projeto.

use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Services\AprovacaoOsService;
use Tests\Support\OficinaFixture;
use Tests\Support\WithSeededTenant;

uses(WithSeededTenant::class);

beforeEach(function () {
    config(['database.default' => 'mysql', 'database.connections.mysql.database' => 'oimpresso_test']);
    DB::purge('mysql');
    \Illuminate\Support\Facades\Bus::fake([\Modules\OficinaAuto\Jobs\EnviarLinkAprovacaoWhatsappJob::class]);
});

function foto(string $nome, callable $abrir): void
{
    try {
        $abrir()->screenshot(false, $nome);
    } catch (\Throwable $e) {
        fwrite(STDERR, "\n[foto {$nome}] ".substr($e->getMessage(), 0, 700)."\n");
    }
}

it('fotografa as telas', function () {
    $f = new OficinaFixture($this);
    $biz = $f->biz;
    $f->ligar(...array_keys(\Modules\OficinaAuto\Services\Recursos\RecursosDaOficina::RECURSOS));
    $f->ajustar(['boxes' => ['Box 1', 'Box 2', 'Elevador'], 'comissao_pct' => 8, 'custo_hora' => 35, 'consumo_pct' => 3, 'consumo_teto' => 40]);
    DB::table('business')->where('id', $biz)->update(['name' => 'Oficina Exemplo']);
    DB::table('contacts')->where('id', $f->cliente)->update(['name' => 'Transportes Exemplo']);
    $pessoa = function (string $n, string $s) use ($f) { $u = $f->usuario(['oficinaauto.service_order.view', 'oficinaauto.service_order.update']); DB::table('users')->where('id', $u->id)->update(['first_name' => $n, 'last_name' => $s]); return $u->fresh(); };
    $ana = $pessoa('Ana', 'Reis'); $rui = $pessoa('Rui', 'Lopes');
    DB::table('users')->where('id', $f->gerente->id)->update(['first_name' => 'Carla', 'last_name' => 'Souza']);
    $forn = (int) DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'supplier', 'name' => 'Auto Peças Exemplo', 'supplier_business_name' => 'Auto Peças Exemplo', 'mobile' => '', 'contact_id' => 'FPX', 'created_by' => $f->gerente->id, 'created_at' => now(), 'updated_at' => now()]);
    $v = fn (string $placa, string $tipo = 'automovel') => $f->veiculo(null, ['plate' => $placa, 'vehicle_type' => $tipo]);
    foreach ([$ana, $rui] as $u) {
        $this->putJson("/oficina-auto/escala/{$u->id}", ['dias' => array_map(fn ($d) => ['dia_semana' => $d, 'inicio' => '08:00', 'fim' => '18:00'], range(0, 6))]);
    }
    $this->putJson("/oficina-auto/frotas/{$f->cliente}", ['limite_aprovacao' => 1000, 'prazo_dias' => 30, 'desconto_peca_pct' => 5]);
    foreach ([['Troca de óleo e filtro', 40, 90], ['Revisão de freios', 120, 180], ['Alinhamento e balanceamento', 60, 30]] as [$n, $m, $g]) {
        $this->postJson('/oficina-auto/servicos', ['nome' => $n, 'minutos' => $m, 'garantia_dias' => $g, 'itens' => [['tipo' => 'mao_obra', 'descricao' => 'Mão de obra', 'quantidade' => 1, 'valor_unitario' => 80], ['tipo' => 'peca', 'descricao' => 'Kit de peças', 'quantidade' => 1, 'valor_unitario' => 145.9]]]);
    }

    // OS em execução, com vários estados de item
    $carro = $v('TST1A23');
    $this->postJson("/oficina-auto/veiculos/{$carro}/planos", ['descricao' => 'Troca de óleo do motor', 'a_cada_km' => 10000, 'ultimo_km' => 70000]);
    [$os, $i] = $f->osOrcada('em_diagnostico', $carro, ['mileage_at_service' => 84200]);
    $extra = (int) $this->postJson("/oficina-auto/ordens-servico/{$os}/items", ['tipo' => 'peca', 'descricao' => 'Sensor de freio', 'quantidade' => 1, 'valor_unitario' => 210])->json('id');
    $torno = (int) $this->postJson("/oficina-auto/ordens-servico/{$os}/items", ['tipo' => 'servico_terceiro', 'descricao' => 'Retífica do disco', 'quantidade' => 1, 'valor_unitario' => 160])->json('id');
    $f->fazer('patch', $os, "items/{$i['peca']}/ficha", ['condicao' => 'original', 'seguranca' => true, 'garantia_dias' => 180, 'casco_valor' => 30]);
    $f->fazer('patch', $os, "items/{$i['mao_obra']}/ficha", ['mecanico_id' => $ana->id, 'minutos_previstos' => 90]);
    $f->fazer('patch', $os, "items/{$extra}/ficha", ['origem' => 'encomenda', 'fornecedor_id' => $forn, 'previsto_para' => now()->subDay()->format('Y-m-d'), 'custo_previsto' => 120]);
    $f->fazer('patch', $os, "items/{$torno}/ficha", ['fornecedor_id' => $forn, 'previsto_para' => now()->addDays(2)->format('Y-m-d'), 'custo_previsto' => 90]);
    $f->fazer('patch', $os, 'ficha', ['deixado_por' => 'João (motorista)', 'objetos_deixados' => 'Estepe e macaco', 'consultor_id' => $f->gerente->id]);
    DB::table('oficina_servicos_recusados')->insert(['business_id' => $biz, 'vehicle_id' => $carro, 'service_order_id' => $os, 'tipo' => 'peca', 'descricao' => 'Amortecedor traseiro', 'quantidade' => 2, 'valor_unitario' => 320, 'valor_total' => 640, 'seguranca' => 1, 'ciencia_de' => 'João', 'created_at' => now()->subMonths(3), 'updated_at' => now()]);
    $f->acao($os, 'enviar_orcamento');
    $f->fazer('post', $os, 'aprovacao', ['nome' => 'João', 'meio' => 'telefone', 'contact_id' => $f->cliente]);
    $f->acao($os, 'aprovar_pedir_pecas'); $f->acao($os, 'pecas_chegaram');
    DB::table('oficina_os_tempos')->insert(['business_id' => $biz, 'service_order_id' => $os, 'item_id' => $i['mao_obra'], 'user_id' => $ana->id, 'inicio' => now()->subMinutes(125), 'created_at' => now(), 'updated_at' => now()]);
    $f->fazer('post', $os, 'teste-de-rua', ['km_saida' => 84200, 'km_volta' => 84212, 'obs' => 'Freio firme, sem ruído']);

    // OS concluída
    [$pronta] = $f->osOrcada('em_execucao', $v('TST4B56'), ['mileage_at_service' => 51000]);
    $f->fazer('post', $pronta, 'qualidade', ['aprovada' => true]);
    $f->acao($pronta, 'concluir_servico');
    DB::table('service_orders')->where('id', $pronta)->update(['entered_at' => now()->subDays(12), 'completed_at' => now()->subDays(8)]);
    // Orçamento para o cliente aprovar
    [$orc, $io] = $f->osOrcada('em_diagnostico', $v('TST7C89'));
    $f->fazer('patch', $orc, "items/{$io['peca']}/ficha", ['seguranca' => true, 'condicao' => 'original']);
    DB::table('service_orders')->where('id', $orc)->update(['status' => 'orcamento']);
    $espera = $f->os($v('TST2D34'));
    $this->postJson('/oficina-auto/residuos', ['residuo' => 'oleo', 'quantidade' => 18, 'unidade' => 'litro', 'coletor' => 'Coleta Exemplo', 'comprovante' => '4471']);
    foreach ([['TST5E67', 9, 'Box 1', $ana], ['TST8F90', 11, 'Box 2', $rui], ['TST3G12', 14, null, null]] as [$p, $h, $box, $m]) {
        $id = DB::table('oficina_agendamentos')->insertGetId(['business_id' => $biz, 'vehicle_id' => $v($p), 'contact_id' => $f->cliente, 'inicio' => now()->setTime($h, 0), 'observacao' => 'Revisão de freios', 'status' => 'agendado', 'created_at' => now(), 'updated_at' => now(),
            'box_label' => $box, 'mecanico_id' => $m?->id, 'duracao_min' => $box ? 120 : null]);
    }
    app(\Modules\OficinaAuto\Services\Recursos\FrotaDaOficina::class)->relatar($biz, $carro, 'Luz do freio acesa no painel', 'João');
    $linkOs = parse_url((string) $this->getJson("/oficina-auto/ordens-servico/{$os}/link")->json('url'), PHP_URL_PATH);
    $linkFrota = parse_url((string) $this->getJson("/oficina-auto/frotas/{$f->cliente}/link")->json('url'), PHP_URL_PATH);
    $g = app(AprovacaoOsService::class)->gerarTokenAprovacao(\Modules\OficinaAuto\Entities\ServiceOrder::withoutGlobalScopes()->find($orc)); // SUPERADMIN: teste

    // Automação e IA, com resposta simulada
    DB::table('service_orders')->where('id', $orc)->update(['approval_requested_at' => now()->subDays(3)]);
    app(\Modules\OficinaAuto\Services\Automacao\HorariosDaOficina::class)->pedir($biz, ['nome' => 'Cliente Exemplo', 'celular' => '48900000000', 'placa' => 'TST5E67', 'dia' => now()->addDays(2)->toDateString(), 'periodo' => 'manha', 'motivo' => 'Revisão antes de viajar']);
    app(\Modules\OficinaAuto\Services\Automacao\HorariosDaOficina::class)->pedir($biz, ['nome' => 'Outro Exemplo', 'celular' => '48900000001', 'placa' => 'TST9Z99', 'dia' => now()->addDays(3)->toDateString(), 'periodo' => 'tarde', 'motivo' => 'Barulho no freio']);
    $linkHora = parse_url((string) $this->getJson('/oficina-auto/automacao/pedidos')->json('link'), PHP_URL_PATH);
    config(['copiloto.limite_ia.respostas_sem_pro' => 1000, 'copiloto.pro_franquia.respostas' => 1000]);
    $servico = (int) DB::table('oficina_servicos')->where('business_id', $biz)->where('nome', 'Revisão de freios')->value('id');
    \Modules\OficinaAuto\Ai\Agents\LeitorDaOficinaAgent::fake([['servicos' => [['id' => $servico, 'motivo' => 'A queixa é de barulho no freio e a pastilha está no fim.']], 'faltando' => ['Retífica do disco'],
        'causas' => [], 'entendi' => true, 'situacao' => 'prontas', 'dias' => 3, 'termo' => null]]);
    \Modules\OficinaAuto\Ai\Agents\RedatorDaOficinaAgent::fake(['A pastilha do freio dianteiro está no fim. Ela é a peça que segura a roda, e com ela gasta o carro demora mais para parar. O conserto leva 3 horas.']);

    $abrir = fn (string $rota, int $w = 1280, int $h = 900) => visit('/_visreg-login/'.$f->gerente->id.'?to='.urlencode($rota))->resize($w, $h);
    $tela = "/oficina-auto/ordens-servico/{$os}";
    foto('01-os-servico', fn () => $abrir($tela, 1280, 1650)->assertSee('Quem deixa e retira'));
    foto('02-os-menu-item', fn () => $abrir($tela, 1280, 900)->assertSee('Quem deixa e retira')->click('[aria-label="Mais ações de Sensor de freio"]')->assertSee('Peça chegou'));
    foto('03-os-detalhes-item', fn () => $abrir($tela, 1280, 900)->assertSee('Quem deixa e retira')->click('[aria-label="Mais ações de Sensor de freio"]')->click('Detalhes')->assertSee('De onde vem'));
    foto('04-os-cobranca', fn () => $abrir($tela, 1280, 1500)->assertSee('Quem deixa e retira')->click('[data-testid="os-aba-aprovacao"]')->assertSee('Lucro desta OS'));
    foto('05-os-historico', fn () => $abrir($tela, 1280, 1000)->assertSee('Quem deixa e retira')->click('[data-testid="os-aba-historico"]')->assertSee('Teste de rua'));
    foto('06-os-aprovar', fn () => $abrir("/oficina-auto/ordens-servico/{$orc}", 1280, 900)->assertSee('Quem deixa e retira')->click('[data-testid="os-aba-aprovacao"]')->click('Registrar o sim do cliente')->assertSee('O que foi aprovado'));
    foto('07-os-pronta', fn () => $abrir("/oficina-auto/ordens-servico/{$pronta}", 1280, 1400)->assertSee('O carro voltou'));
    foto('08-os-retorno', fn () => $abrir("/oficina-auto/ordens-servico/{$pronta}", 1280, 900)->assertSee('O carro voltou')->click('O carro voltou')->assertSee('Como atender'));
    foreach (['hoje' => 'Esperando na recepção', 'pecas' => 'Cascos por devolver', 'equipe' => 'Turnos', 'frota' => 'Contratos', 'servicos' => 'Troca de óleo e filtro', 'numeros' => 'Produtividade', 'ajustes' => 'Funções ligadas'] as $aba => $ver) {
        foto("1-gestao-{$aba}", fn () => $abrir("/oficina-auto/gestao#{$aba}", 1280, 1400)->assertSee($ver)->wait(1));
    }
    foto('19-gestao-servico-novo', fn () => $abrir('/oficina-auto/gestao#servicos')->assertSee('Novo serviço')->click('Novo serviço')->assertSee('O que entra na OS'));
    foto('20-gestao-celular', fn () => $abrir('/oficina-auto/gestao', 390, 844)->assertSee('Esperando na recepção')->wait(1));
    foto('21-agenda', fn () => $abrir('/oficina-auto/agenda')->assertSee('TST5E67'));
    foto('22-agenda-box', fn () => $abrir('/oficina-auto/agenda')->assertSee('TST5E67')->click('Box')->assertSee('Reservar'));
    foto('23-agenda-celular', fn () => $abrir('/oficina-auto/agenda', 390, 1100)->assertSee('TST5E67'));
    foto('24-nova-os', fn () => $abrir("/oficina-auto/ordens-servico/create?vehicle={$carro}")->assertSee('Manutenção vencida'));
    foto('25-patio-gaveta', fn () => $abrir('/oficina-auto/ordens-servico?situacao=todas', 1280, 1100)->click("[aria-label=\"Abrir OS {$os}\"]")->assertSee('Quem deixa e retira'));
    foto('26-os-celular', fn () => $abrir($tela, 390, 1500)->assertSee('Quem deixa e retira'));
    foto('30-cliente-aprovar', fn () => visit('/aprovar-os/'.$g['token'])->resize(390, 900)->fill('#pin', $g['pin'])->press('Ver orçamento')->assertSee('Pastilha')->click('[aria-label="Fazer: Pastilha de freio"]')->assertSee('Seu nome'));
    foto('31-cliente-acompanhar', fn () => visit($linkOs)->resize(390, 780)->assertSee('Situação agora'));
    foto('32-frota-celular', fn () => visit($linkFrota)->resize(390, 1100)->assertSee('Sua frota'));
    foto('33-frota', fn () => visit($linkFrota)->resize(1280, 1000)->assertSee('Sua frota'));
    foto('40-automacao', fn () => $abrir('/oficina-auto/gestao#automacao', 1280, 2000)->assertSee('Mensagens prontas')->wait(2));
    foto('41-automacao-celular', fn () => $abrir('/oficina-auto/gestao#automacao', 390, 1600)->assertSee('Mensagens prontas')->wait(2));
    foto('42-marcar-pedido', fn () => $abrir('/oficina-auto/gestao#automacao')->assertSee('Pedidos de horário')->press('Marcar')->assertSee('Horários livres'));
    foto('43-assistente-servicos', fn () => $abrir($tela, 1280, 1200)->assertSee('Assistente')->press('Sugerir serviços')->wait(2));
    foto('44-assistente-texto', fn () => $abrir($tela, 1280, 1200)->assertSee('Assistente')->press('Explicar ao cliente')->press('Escrever para o cliente')->wait(2));
    \Illuminate\Support\Facades\Cache::flush(); // o limite de acessos por minuto já foi gasto pelas fotos acima
    foto('46-assistente-mais', fn () => $abrir($tela, 1280, 1200)->assertSee('Assistente')->press('Mais')->wait(1));
    foto('45-cliente-horario', fn () => visit($linkHora)->resize(390, 860)->assertSee('Pedir um horário'));
    \Illuminate\Support\Facades\Cache::flush();
    config(['constants.administrator_usernames' => $f->gerente->username]);
    $f->ligar('controle', 'venda');
    $url = '/oficina-auto/funcoes?busca='.$biz;
    foto('50-funcoes', fn () => $abrir($url)->assertSee('Ficam desligadas')->wait(1));
    foto('51-funcoes-uma-a-uma', fn () => $abrir($url, 1280, 1500)->press('Escolher uma a uma')->assertSee('Assistente de IA')->wait(1));
    foto('52-funcoes-celular', fn () => $abrir($url, 390, 1000)->assertSee('Ficam desligadas')->wait(1));
    $f->ligar();
    foto('53-funcoes-desligadas', fn () => $abrir($url)->assertSee('Tudo desligado')->wait(1));
    expect(true)->toBeTrue();
});
