<?php

declare(strict_types=1);
// @covers-us US-ASSOC-039
// @covers-us US-ASSOC-047
// @covers-us US-NP-018

use App\Contracts\Atendimento\AvisaClienteWhatsapp;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\ConsentimentoAssociada;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\LinkDoAppDaAssociada;
use Modules\Associacoes\Services\MensalidadesDaAssociada;
use Modules\Associacoes\Services\PortalAssociadaService;
use Modules\NucleoPaciente\Entities\Compartilhamento;
use Modules\NucleoPaciente\Entities\Paciente;
use Modules\NucleoPaciente\Jobs\EnviarLembretesDoAppJob;
use Modules\NucleoPaciente\Services\Portal\AcessoDoPortal;
use Modules\NucleoPaciente\Support\LeituraCompartilhada;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Onda A do app do associado (ADR 0488: o associado entra pelo app do paciente, a associação é cartão).
 *
 * Contrato (Membro.casos.md UC-AMB-24..32 · MeusProfissionais.casos.md UC-AMPROF-07):
 *  - US-ASSOC-039: o diário do dia registra a dor sozinha, troca no mesmo dia e não duplica no reenvio;
 *    perguntas opcionais uma por vez, só da lista; "Estou em crise" num toque; pendências da associação
 *    vêm à parte do diário; a associação nunca recebe o diário.
 *  - US-ASSOC-047: barra de 5 destinos para quem é associado; Minha conta com mensalidade, assembleia e
 *    direitos; lembretes só para quem ligou e desligar vale na hora; 5ª permissão "Diário e remédios",
 *    desligada por padrão.
 *  - US-NP-018 passos c e d: o link antigo da área não abre mais nada desde 2026-12-05 ([W]); a pessoa entra pelo
 *    link do app; as autorizações da associação aparecem na tela de autorizações do app, cada uma com liga e desliga.
 * Tier 0: token adulterado ou de outra empresa não lê nem grava nada. Tenants 98 × 99 (ADR 0358).
 *
 * ⚠️ SKIP em SQLite (LC-13). A lane é verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite'
        || ! Schema::hasTable('np_diario') || ! Schema::hasTable('np_lembretes') || ! Schema::hasTable('np_pacientes')
        || ! Schema::hasTable('fisio_portal_tokens') || ! Schema::hasTable('fisio_consents') || ! Schema::hasTable('assoc_portal_tokens')
        || ! Schema::hasColumn('np_compartilhamentos', 'ver_diario')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Associacoes, NucleoPaciente e Fisio (ADR 0358).');
    }
    config(['fisio.consent_versions.teleatendimento' => 'tele-v1', 'fisio.consent_versions.whatsapp' => 'wa-v1']);
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;

    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === AssociacoesAcesso::PACOTE && in_array((int) $biz, [$this->b98, $this->b99], true));
    app()->instance(ModuleUtil::class, $fake);

    $this->u98 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->seededTenant());
    $this->a98 = assocHojeAssociada($this->b98, (int) $this->u98->id);
    $g = app(LinkDoAppDaAssociada::class)->emitir($this->a98);
    $this->token = substr($g['link'], strrpos($g['link'], '/paciente/') + strlen('/paciente/'));
    $this->pin = $g['pin'];
    $this->paciente = Paciente::withoutGlobalScopes()->where('business_id', $this->b98)->where('contact_id', $this->a98->contact_id)->firstOrFail();

    $this->entrar = function (string $token, string $pin): void {
        $this->postJson('/paciente/'.$token.'/pin', ['pin' => $pin])->assertOk();
        $this->postJson('/paciente/'.$token.'/consentimentos', ['purpose' => 'teleatendimento', 'aceito' => true])->assertSuccessful();
    };
    $this->props = function (string $url): array {
        $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
        $r = $this->get($url, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao]);
        $r->assertOk();

        return (array) $r->json('props');
    };
    $this->diaDe = fn (Paciente $p) => DB::table('np_diario')->where('business_id', (int) $p->business_id)->where('paciente_id', (int) $p->id);
});

function assocHojeAssociada(int $biz, int $userId, string $nome = 'Associação Hoje Fixture'): Associada
{
    // SUPERADMIN: fixture grava na empresa do teste; o isolamento é provado nos asserts.
    $assoc = Associacao::withoutGlobalScopes()->create(['business_id' => $biz, 'nome' => $nome, 'cidade' => 'Cidade Fixture']);
    $contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Associada Hoje Fixture '.uniqid(),
        'mobile' => '48999990000', 'contact_status' => 'active', 'created_by' => $userId,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    // SUPERADMIN: idem.
    $a = Associada::withoutGlobalScopes()->create([
        'business_id' => $biz, 'associacao_id' => $assoc->id, 'contact_id' => $contato, 'entrou_em' => now()->subYear()->toDateString(),
    ]);
    // SUPERADMIN: idem.
    ConsentimentoAssociada::withoutGlobalScopes()->create(['business_id' => $biz, 'associada_id' => $a->id, 'finalidade' => 'associada',
        'versao' => (string) config('associacoes.consentimento_versoes.associada'), 'concedido_em' => now(), 'canal' => 'cadastro']);

    // SUPERADMIN: recarrega com a situação default do banco.
    return Associada::withoutGlobalScopes()->findOrFail($a->id);
}

/** Paciente do núcleo sem associação e sem clínica, só com o app (a pessoa só do núcleo). */
function assocHojeSoPaciente(int $biz, int $userId): array
{
    $contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Pessoa só do núcleo '.uniqid(),
        'contact_status' => 'active', 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $p = Paciente::garantir($biz, $contato);

    return ['paciente' => $p] + app(AcessoDoPortal::class)->emitir($p);
}

it('UC-AMB-24 · marco a dor do dia num toque; trocar no mesmo dia não cria outro; reenvio não duplica', function () {
    ($this->entrar)($this->token, $this->pin);

    $this->postJson('/paciente/'.$this->token.'/diario', ['dor' => 7, 'chave' => 'k-1'])->assertCreated()->assertJsonPath('dia.dor', 7);
    $this->postJson('/paciente/'.$this->token.'/diario', ['dor' => 7, 'chave' => 'k-1'])->assertOk();
    $this->postJson('/paciente/'.$this->token.'/diario', ['dor' => 4, 'chave' => 'k-2'])->assertOk()->assertJsonPath('dia.dor', 4);
    expect(($this->diaDe)($this->paciente)->count())->toBe(1)
        ->and((int) ($this->diaDe)($this->paciente)->value('dor'))->toBe(4);

    // Só a dor é obrigatória; fora de 0..10 é recusado.
    $this->postJson('/paciente/'.$this->token.'/diario', [])->assertStatus(422);
    $this->postJson('/paciente/'.$this->token.'/diario', ['dor' => 11])->assertStatus(422);

    // Vale para quem não tem clínica nem associação (a pessoa só do núcleo).
    $so = assocHojeSoPaciente($this->b98, (int) $this->u98->id);
    ($this->entrar)($so['token'], $so['pin']);
    $this->postJson('/paciente/'.$so['token'].'/diario', ['dor' => 2])->assertCreated();
    expect(($this->diaDe)($so['paciente'])->count())->toBe(1);
});

it('UC-AMB-24 · Tier 0: sem PIN, sem o tratamento ou com token adulterado nada é gravado; a associação não recebe o diário', function () {
    $this->postJson('/paciente/'.$this->token.'/diario', ['dor' => 5])->assertForbidden();
    $this->postJson('/paciente/'.$this->token.'/pin', ['pin' => $this->pin])->assertOk();
    $this->postJson('/paciente/'.$this->token.'/diario', ['dor' => 5])->assertForbidden()->assertJsonPath('erro', 'sem_consentimento');
    $this->postJson('/paciente/'.$this->token.'/consentimentos', ['purpose' => 'teleatendimento', 'aceito' => true])->assertSuccessful();

    [$payload, $assinatura] = explode('.', $this->token);
    $dados = json_decode(base64_decode(strtr($payload, '-_', '+/')), true);
    $dados['b'] = $this->b99;
    $falso = rtrim(strtr(base64_encode(json_encode($dados)), '+/', '-_'), '=').'.'.$assinatura;
    $this->postJson('/paciente/'.$falso.'/diario', ['dor' => 5])->assertNotFound();
    expect(DB::table('np_diario')->where('business_id', $this->b99)->count())->toBe(0)
        ->and(($this->diaDe)($this->paciente)->count())->toBe(0);

    // A tela da associação (pelo mesmo link) e o cartão dela não trazem nada do diário.
    $this->postJson('/paciente/'.$this->token.'/diario', ['dor' => 9])->assertCreated();
    $membro = json_encode(($this->props)('/associacoes/m/'.$this->token), JSON_UNESCAPED_UNICODE);
    expect($membro)->not->toContain('"diario"')->not->toContain('"dor":9');
    $inicio = ($this->props)('/paciente/'.$this->token);
    $cartao = collect($inicio['cartoes'])->firstWhere('chave', 'associacao');
    expect(json_encode($cartao))->not->toContain('"dor"');
});

it('UC-AMB-25 · perguntas opcionais uma por vez, só da lista; pular não grava nada', function () {
    ($this->entrar)($this->token, $this->pin);
    $p = ($this->props)('/paciente/'.$this->token);
    expect(array_keys($p['diario']['perguntas']))->toBe(['sono', 'cansaco', 'humor', 'ajudou'])
        ->and($p['diario']['hoje'])->toBeNull()
        // Sem sequência, ranking ou cobrança de quem falta.
        ->and($p)->not->toHaveKey('sequencia')->not->toHaveKey('dias_sem_registro');

    // Antes do registro do dia, nenhuma resposta entra.
    $this->postJson('/paciente/'.$this->token.'/diario/respostas', ['pergunta' => 'sono', 'resposta' => 'bem'])->assertStatus(422);
    expect(($this->diaDe)($this->paciente)->count())->toBe(0);

    $this->postJson('/paciente/'.$this->token.'/diario', ['dor' => 6])->assertCreated();
    $this->postJson('/paciente/'.$this->token.'/diario/respostas', ['pergunta' => 'sono', 'resposta' => 'mal'])->assertOk();
    // "cansaço" pulado: nada é chamado. Humor respondido.
    $this->postJson('/paciente/'.$this->token.'/diario/respostas', ['pergunta' => 'humor', 'resposta' => 'bem'])->assertOk();
    // Fora da lista: recusado e nada muda.
    $this->postJson('/paciente/'.$this->token.'/diario/respostas', ['pergunta' => 'humor', 'resposta' => 'otimo'])->assertStatus(422);
    $this->postJson('/paciente/'.$this->token.'/diario/respostas', ['pergunta' => 'senha', 'resposta' => 'bem'])->assertStatus(422);

    $salvo = json_decode((string) ($this->diaDe)($this->paciente)->value('respostas'), true);
    expect($salvo)->toBe(['sono' => 'mal', 'humor' => 'bem']);
    // Fechou e voltou: as duas estão lá, para retomar da que falta.
    expect(($this->props)('/paciente/'.$this->token)['diario']['hoje']['respostas'])->toBe(['sono' => 'mal', 'humor' => 'bem']);
});

it('UC-AMB-26 · "Estou em crise" marca o dia num toque, sem formulário, com o caminho de urgência', function () {
    ($this->entrar)($this->token, $this->pin);

    $r = $this->postJson('/paciente/'.$this->token.'/diario/crise', []);
    $r->assertCreated()->assertJsonPath('dia.crise', true)->assertJsonPath('dia.dor', null);
    expect(collect($r->json('urgencia'))->pluck('numero')->all())->toBe(['192', '188']);
    expect(($this->diaDe)($this->paciente)->count())->toBe(1)
        ->and((bool) ($this->diaDe)($this->paciente)->value('crise'))->toBeTrue();

    // Tocar de novo não cria outro dia; a dor pode vir depois e o dia continua de crise.
    $this->postJson('/paciente/'.$this->token.'/diario/crise', [])->assertOk();
    $this->postJson('/paciente/'.$this->token.'/diario', ['dor' => 8])->assertOk();
    expect(($this->diaDe)($this->paciente)->count())->toBe(1)
        ->and(($this->props)('/paciente/'.$this->token)['diario']['hoje'])->toMatchArray(['crise' => true, 'dor' => 8]);
});

it('UC-AMB-27 · as pendências da associação vêm à parte do diário, como aviso', function () {
    $contato = (int) $this->a98->contact_id;
    app()->instance(MensalidadesDaAssociada::class, new class($contato)
    {
        public function __construct(private int $c) {}

        /** @return array<int, array{situacao: string, meses: int}> */
        public function situacoes(int $biz, array $contatos): array
        {
            return [$this->c => ['situacao' => 'atrasada', 'meses' => 1]];
        }
    });
    ($this->entrar)($this->token, $this->pin);

    $p = ($this->props)('/paciente/'.$this->token);
    expect($p)->toHaveKey('diario')
        ->and($p['pendencias'])->toHaveCount(1)
        ->and($p['pendencias'][0]['texto'])->toBe('Sua mensalidade está em aberto.')
        ->and($p['pendencias'][0]['href'])->toBe('/associacoes/m/'.$this->token.'#secao-mensalidade')
        // A pendência não toma o lugar do diário: o diário segue lá, vazio, esperando a dor.
        ->and($p['diario']['hoje'])->toBeNull();

    // Sem associação, sem pendência.
    $so = assocHojeSoPaciente($this->b98, (int) $this->u98->id);
    ($this->entrar)($so['token'], $so['pin']);
    expect(($this->props)('/paciente/'.$so['token'])['pendencias'])->toBe([]);
});

it('UC-AMB-28 · o associado tem a barra com 5 destinos; quem não é associado não tem', function () {
    ($this->entrar)($this->token, $this->pin);
    $barra = ($this->props)('/paciente/'.$this->token)['barra'];

    expect(collect($barra)->pluck('rotulo')->all())->toBe(['Hoje', 'Exercícios', 'Documentos', 'Relatório', 'Carteira'])
        ->and($barra[0]['href'])->toBe('/paciente/'.rawurlencode($this->token))
        // Exercícios, Documentos e Relatório: telas de saúde do app (US-ASSOC-040 a 043).
        ->and($barra[1]['href'])->toBe('/paciente/'.rawurlencode($this->token).'/saude/exercicios')
        ->and($barra[2]['href'])->toBe('/paciente/'.rawurlencode($this->token).'/saude/documentos')
        ->and($barra[3]['href'])->toBe('/paciente/'.rawurlencode($this->token).'/saude/relatorio')
        ->and($barra[4]['href'])->toBe('/associacoes/m/'.rawurlencode($this->token));

    // Uma barra só: as telas de saúde e a Carteira recebem a mesma barra do Hoje.
    foreach (['/paciente/'.$this->token.'/saude/exercicios', '/associacoes/m/'.$this->token] as $url) {
        expect(($this->props)($url)['barra'] ?? null)->toBe($barra);
    }

    $so = assocHojeSoPaciente($this->b98, (int) $this->u98->id);
    ($this->entrar)($so['token'], $so['pin']);
    expect(($this->props)('/paciente/'.$so['token'])['barra'])->toBeNull();
});

it('UC-AMB-29 · a Minha conta traz a mensalidade, a próxima assembleia e os direitos', function () {
    // SUPERADMIN: fixture direto no banco.
    $a = \Modules\Associacoes\Entities\Assembleia::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'associacao_id' => $this->a98->associacao_id, 'tipo' => 'ordinaria',
        'data' => now()->addDays(8)->setTime(14, 0), 'local' => 'Sede Fixture', 'pauta' => 'Contas', 'situacao' => 'convocada', 'mostrar_no_portal' => true,
    ]);
    $contato = (int) $this->a98->contact_id;
    app()->instance(MensalidadesDaAssociada::class, new class($contato)
    {
        public function __construct(private int $c) {}

        /** @return array<int, array{situacao: string, meses: int}> */
        public function situacoes(int $biz, array $contatos): array
        {
            return [$this->c => ['situacao' => 'em_dia', 'meses' => 0]];
        }
    });
    ($this->entrar)($this->token, $this->pin);

    $conta = collect(($this->props)('/paciente/'.$this->token)['cartoes'])->firstWhere('conta', true);
    $rotulos = collect($conta['itens'])->pluck('rotulo')->all();
    expect($conta['chave'])->toBe('associacao')
        ->and($rotulos)->toContain('Mensalidade')
        ->and($rotulos)->toContain('Assembleia · '.$a->data->format('d/m, H\h'))
        ->and($rotulos)->toContain('Meus direitos');
});

it('UC-AMB-30 · lembretes só para quem ligou cada um; desligar vale na hora; quem já marcou o dia não recebe o do diário', function () {
    config(['nucleopaciente.lembretes.ligado' => true]);
    // Depois do horário padrão (19:30) do mesmo dia: o horário de cada lembrete é o UC-AMB-77.
    \Illuminate\Support\Carbon::setTestNow(now()->setTimezone('America/Sao_Paulo')->setTime(21, 45));
    $enviados = new ArrayObject();
    app()->instance(AvisaClienteWhatsapp::class, new class($enviados) implements AvisaClienteWhatsapp
    {
        public function __construct(private ArrayObject $log) {}

        public function avisar(int $businessId, int $contactId, string $texto): array
        {
            $this->log->append([$businessId, $contactId, $texto]);

            return ['enviado' => true, 'motivo' => null];
        }
    });
    ($this->entrar)($this->token, $this->pin);
    $contato = (int) $this->a98->contact_id;

    // Nunca ligou: nada sai.
    (new EnviarLembretesDoAppJob($this->b98))->handle(app(\Modules\NucleoPaciente\Services\Portal\LembretesDoApp::class));
    expect($enviados->count())->toBe(0);

    $this->putJson('/paciente/'.$this->token.'/lembretes/remedio', ['ligado' => true])->assertOk()
        ->assertJsonPath('lembretes.remedio', true)->assertJsonPath('lembretes.diario', false);
    $this->putJson('/paciente/'.$this->token.'/lembretes/diario', ['ligado' => true])->assertOk();
    (new EnviarLembretesDoAppJob($this->b98))->handle(app(\Modules\NucleoPaciente\Services\Portal\LembretesDoApp::class));
    $textos = collect($enviados->getArrayCopy())->filter(fn ($e) => $e[1] === $contato)->pluck(2)->all();
    expect($textos)->toHaveCount(2)
        ->and(collect($textos)->contains(fn ($t) => str_contains($t, 'Hora do remédio que você marcou')))->toBeTrue();

    // Rodar de novo no mesmo dia não repete.
    (new EnviarLembretesDoAppJob($this->b98))->handle(app(\Modules\NucleoPaciente\Services\Portal\LembretesDoApp::class));
    expect($enviados->count())->toBe(2);

    // No dia seguinte: desligou o do remédio e marcou o dia → nada sai.
    DB::table('np_lembretes')->where('business_id', $this->b98)->update(['enviado_em' => now()->subDay()->toDateString()]);
    $this->putJson('/paciente/'.$this->token.'/lembretes/remedio', ['ligado' => false])->assertOk();
    $this->postJson('/paciente/'.$this->token.'/diario', ['dor' => 3])->assertCreated();
    (new EnviarLembretesDoAppJob($this->b98))->handle(app(\Modules\NucleoPaciente\Services\Portal\LembretesDoApp::class));
    expect($enviados->count())->toBe(2);

    // Tipo fora da lista é recusado; a empresa 99 nunca recebe o lembrete da 98.
    $this->putJson('/paciente/'.$this->token.'/lembretes/senha', ['ligado' => true])->assertStatus(422);
    expect(collect($enviados->getArrayCopy())->pluck(0)->unique()->all())->toBe([$this->b98]);
});

it('UC-AMB-77 · UC-AACONTA-04 · cada lembrete sai no horário que a pessoa escolheu; horário fora da lista é recusado', function () {
    config(['nucleopaciente.lembretes.ligado' => true]);
    $enviados = new ArrayObject();
    app()->instance(AvisaClienteWhatsapp::class, new class($enviados) implements AvisaClienteWhatsapp
    {
        public function __construct(private ArrayObject $log) {}

        public function avisar(int $businessId, int $contactId, string $texto): array
        {
            $this->log->append([$businessId, $contactId, $texto]);

            return ['enviado' => true, 'motivo' => null];
        }
    });
    ($this->entrar)($this->token, $this->pin);
    $roda = fn () => (new EnviarLembretesDoAppJob($this->b98))->handle(app(\Modules\NucleoPaciente\Services\Portal\LembretesDoApp::class));
    $as = fn (int $h, int $m) => \Illuminate\Support\Carbon::setTestNow(now()->setTimezone('America/Sao_Paulo')->setTime($h, $m));

    // Liga o do remédio às 08:00. O app devolve o horário escolhido; o do diário fica no da config.
    $this->putJson('/paciente/'.$this->token.'/lembretes/remedio', ['ligado' => true, 'horario' => '08:00'])->assertOk()
        ->assertJsonPath('lembretes.remedio', true)->assertJsonPath('horarios.remedio', '08:00')
        ->assertJsonPath('horarios.diario', (string) config('nucleopaciente.lembretes.horario', '19:30'));
    expect(DB::table('np_lembretes')->where('business_id', $this->b98)->where('tipo', 'remedio')->value('horario'))->toBe('08:00');

    // 07:30: ainda não é a hora — nada sai.
    $as(7, 30);
    $roda();
    expect($enviados->count())->toBe(0);

    // 08:00: sai uma vez; rodar de novo no mesmo dia não repete.
    $as(8, 0);
    $roda();
    $roda();
    expect($enviados->count())->toBe(1)
        ->and((string) $enviados[0][2])->toContain('Hora do remédio que você marcou');

    // Horário fora da lista (não é de meia em meia hora entre 07:00 e 21:30): 422 e nada muda.
    $this->putJson('/paciente/'.$this->token.'/lembretes/remedio', ['ligado' => true, 'horario' => '03:15'])->assertStatus(422);
    expect(DB::table('np_lembretes')->where('business_id', $this->b98)->where('tipo', 'remedio')->value('horario'))->toBe('08:00');

    // Desligar e ligar de novo sem horário mantém o escolhido; a 99 nunca recebe o da 98.
    $this->putJson('/paciente/'.$this->token.'/lembretes/remedio', ['ligado' => false])->assertOk();
    $this->putJson('/paciente/'.$this->token.'/lembretes/remedio', ['ligado' => true])->assertOk()->assertJsonPath('horarios.remedio', '08:00');
    expect(collect($enviados->getArrayCopy())->pluck(0)->unique()->all())->toBe([$this->b98]);
});

it('UC-AMB-31 · o link antigo da área não abre mais nada: cai em "link inválido", sem PIN próprio', function () {
    // Desde 2026-12-05 ([W]: "pode remover o link antigo") o único link é o do app do paciente.
    $a = assocHojeAssociada($this->b98, (int) $this->u98->id, 'Associação Link Antigo');
    // Token no formato antigo (`associacoes-portal|`), como os que já tinham saído antes da remoção.
    $area = app(PortalAssociadaService::class)->emitir($a);

    $p = ($this->props)('/associacoes/m/'.$area['token']);
    expect($p['erro'])->toBe('link_invalido')->and($p['etapa'])->toBeNull()
        ->and(json_encode($p))->not->toContain('Associação Link Antigo');
    // Não existe mais PIN próprio da área, e o link antigo não cria link do app escondido.
    $this->postJson('/associacoes/m/'.$area['token'].'/pin', ['pin' => $area['pin']])->assertNotFound();
    $this->postJson('/paciente/'.$area['token'].'/pin', ['pin' => $area['pin']])->assertNotFound();
    // SUPERADMIN: leitura de conferência na empresa do teste.
    expect(Paciente::withoutGlobalScopes()->where('business_id', $this->b98)->where('contact_id', (int) $a->contact_id)->exists())->toBeFalse();

    // Link inválido segue "link inválido".
    expect(($this->props)('/associacoes/m/nao-existe.'.str_repeat('a', 64))['erro'])->toBe('link_invalido');

    // A mesma pessoa entra pelo link do app, que a associação gera agora.
    $g = app(LinkDoAppDaAssociada::class)->emitir($a);
    $this->get('/associacoes/m/'.$g['token'])->assertRedirect('/paciente/'.$g['token']);
    $this->postJson('/paciente/'.$g['token'].'/pin', ['pin' => $g['pin']])->assertOk();
    expect(($this->props)('/associacoes/m/'.$g['token'])['etapa'])->toBe('dados');
});

it('UC-AMB-31 · quem já tem link vivo do app (o da clínica) continua entrando pela área, sem perder nada', function () {
    // Um token antigo da mesma pessoa não troca nem derruba o link do app que ela já tem.
    $area = app(PortalAssociadaService::class)->emitir($this->a98);
    expect(($this->props)('/associacoes/m/'.$area['token'])['erro'])->toBe('link_invalido')
        ->and(app(AcessoDoPortal::class)->resolver($this->token))->not->toBeNull();

    // Com o PIN do app, a área abre pelo link do app.
    $this->postJson('/paciente/'.$this->token.'/pin', ['pin' => $this->pin])->assertOk();
    $p = ($this->props)('/associacoes/m/'.$this->token);
    expect($p['etapa'])->toBe('dados')
        ->and($p['inicio_url'])->toBe('/paciente/'.$this->token)
        ->and(app(AcessoDoPortal::class)->resolver($this->token))->not->toBeNull();
});

it('UC-AMB-32 · as autorizações da associação estão na tela de autorizações do app, cada uma com liga e desliga', function () {
    ($this->entrar)($this->token, $this->pin);
    $extras = collect(($this->props)('/paciente/'.$this->token)['autorizacoes_extras']);

    expect($extras->pluck('finalidade')->all())->toBe(['associada', 'whatsapp', 'dossie_saude'])
        ->and($extras->firstWhere('finalidade', 'associada')['mudavel'])->toBeFalse()
        ->and($extras->firstWhere('finalidade', 'whatsapp')['ativo'])->toBeFalse()
        ->and($extras->firstWhere('finalidade', 'whatsapp')['origem'])->toBe('associacao');

    $this->putJson('/paciente/'.$this->token.'/autorizacoes/associacao/whatsapp', ['ligado' => true])->assertOk();
    $vivo = fn () => ConsentimentoAssociada::withoutGlobalScopes()->where('business_id', $this->b98)
        ->where('associada_id', $this->a98->id)->where('finalidade', 'whatsapp')->whereNull('revoked_at')->count();
    expect($vivo())->toBe(1);
    $this->putJson('/paciente/'.$this->token.'/autorizacoes/associacao/whatsapp', ['ligado' => false])->assertOk();
    expect($vivo())->toBe(0)
        // A linha fica, com a data da retirada (é prova).
        ->and(ConsentimentoAssociada::withoutGlobalScopes()->where('associada_id', $this->a98->id)->where('finalidade', 'whatsapp')->count())->toBe(1);

    // A filiação só a associação encerra; origem desconhecida não existe.
    $this->putJson('/paciente/'.$this->token.'/autorizacoes/associacao/associada', ['ligado' => false])->assertStatus(422);
    $this->putJson('/paciente/'.$this->token.'/autorizacoes/clube/whatsapp', ['ligado' => true])->assertNotFound();

    // Quem não é associada não tem autorização da associação nem muda nenhuma.
    $so = assocHojeSoPaciente($this->b98, (int) $this->u98->id);
    ($this->entrar)($so['token'], $so['pin']);
    expect(($this->props)('/paciente/'.$so['token'])['autorizacoes_extras'])->toBe([]);
    $this->putJson('/paciente/'.$so['token'].'/autorizacoes/associacao/whatsapp', ['ligado' => true])->assertStatus(422);
});

it('UC-AMPROF-07 · a 5ª permissão "Diário e remédios" nasce desligada e ligar ou desligar vale na hora', function () {
    expect(Compartilhamento::PERMISSOES)->toHaveKey('ver_diario')
        ->and(Compartilhamento::PERMISSOES['ver_diario'])->toBe('Diário e remédios')
        ->and(Compartilhamento::PADRAO['ver_diario'])->toBeFalse()
        ->and(Compartilhamento::normalizar([])['ver_diario'])->toBeFalse();

    ($this->entrar)($this->token, $this->pin);
    $this->postJson('/paciente/'.$this->token.'/diario', ['dor' => 6])->assertCreated();

    // Profissional de outra empresa (a clínica), com o compartilhamento aceito.
    $u99 = $this->usuarioComPermissoes([], $this->seededSupportClientTenant());
    $destinoContato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $this->b99, 'type' => 'customer', 'name' => 'Paciente na clínica '.uniqid(),
        'contact_status' => 'active', 'created_by' => $u99->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    // SUPERADMIN: fixture; a linha mora na empresa do paciente (98).
    $comp = Compartilhamento::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'contact_id' => (int) $this->a98->contact_id, 'convite_id' => null,
        'destino_business_id' => $this->b99, 'destino_user_id' => (int) $u99->id, 'destino_contact_id' => $destinoContato,
        'aceito_em' => now(),
    ] + Compartilhamento::normalizar([]));
    $leitura = app(LeituraCompartilhada::class);
    expect($leitura->ler($this->b99, (int) $u99->id, $destinoContato, 'diario'))->toBeNull();

    // A tela "Meus profissionais" mostra a 5ª permissão, desligada.
    $estado = ($this->props)('/associacoes/m/'.$this->token.'/profissionais');
    expect($estado['rotulos'])->toHaveKey('ver_diario')
        ->and(collect($estado['profissionais'])->firstWhere('id', $comp->id)['permissoes']['ver_diario'])->toBeFalse();

    $this->patchJson('/associacoes/m/'.$this->token.'/profissionais/'.$comp->id, ['permissoes' => ['ver_diario' => true]])->assertOk();
    $dias = $leitura->ler($this->b99, (int) $u99->id, $destinoContato, 'diario');
    expect($dias)->toHaveCount(1)
        ->and($dias[0]['valueInteger'])->toBe(6);

    $this->patchJson('/associacoes/m/'.$this->token.'/profissionais/'.$comp->id, ['permissoes' => ['ver_diario' => false]])->assertOk();
    expect($leitura->ler($this->b99, (int) $u99->id, $destinoContato, 'diario'))->toBeNull();
});

// Trava do envio automático a cliente (config/envio_cliente.php · [W] 2026-12-23: "Com as exceções").
it('trava ligada · o lembrete que a pessoa ligou no app segue saindo', function () {
    config(['nucleopaciente.lembretes.ligado' => true, 'envio_cliente.trava_ligada' => true, 'envio_cliente.destinos_permitidos' => []]);
    $passaria = new ArrayObject();
    app()->instance(AvisaClienteWhatsapp::class, new class($passaria) implements AvisaClienteWhatsapp
    {
        public function __construct(private ArrayObject $log) {}

        public function avisar(int $businessId, int $contactId, string $texto): array
        {
            $this->log->append(app(\App\Services\Envio\TravaDeEnvioAoCliente::class)->permite('48911112222', 'teste'));

            return ['enviado' => true, 'motivo' => null];
        }
    });
    ($this->entrar)($this->token, $this->pin);
    $this->putJson('/paciente/'.$this->token.'/lembretes/remedio', ['ligado' => true])->assertOk();
    DB::table('np_lembretes')->where('business_id', $this->b98)->update(['horario' => '00:00']);

    (new EnviarLembretesDoAppJob($this->b98))->handle(app(\Modules\NucleoPaciente\Services\Portal\LembretesDoApp::class));

    expect(array_unique($passaria->getArrayCopy()))->toBe([true])
        ->and(app(\App\Services\Envio\TravaDeEnvioAoCliente::class)->permite('48911112222', 'teste'))->toBeFalse();
});
