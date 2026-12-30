<?php

declare(strict_types=1);
// @covers-us US-JURIDICO-030
// Gestão do escritório (UC-JURG-01..38): processo, conflito, prazo, publicação, equipe, honorário, peça e links.
// Cada função nasce desligada. Pessoas, processos e números são inventados.

use App\Services\Funcoes\FuncoesDaEmpresa;
use App\Contracts\Ia\LimiteDeIa;
use App\Support\Plataforma\IaSemResposta;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Exceptions\RateLimitedException;
use Modules\Juridico\Ai\Agents\RascunhoDaPecaAgent;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\Prazo;
use Modules\Juridico\Http\Controllers\DataController;
use Modules\Juridico\Notifications\PrazoDoEscritorio;
use Modules\Juridico\Services\Escritorio\AgendaDoEscritorio;
use Modules\Juridico\Services\Escritorio\EquipeDoEscritorio;
use Modules\Juridico\Services\Escritorio\HonorariosDoCaso;
use Modules\Juridico\Services\Escritorio\NumeroCnj;
use Modules\Juridico\Services\Escritorio\PrazosDoEscritorio;
use Modules\Juridico\Services\Escritorio\PublicacoesDoDiario;
use Modules\Juridico\Services\JuridicoAcesso as JUR;
use Modules\Juridico\Tests\Support\JuridicoFixtures as J;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/** Número de processo inventado, com dígito certo. */
function jurCnj(int $n, string $resto = '20268240001'): string
{
    $s = str_pad((string) $n, 7, '0', STR_PAD_LEFT);

    return $s.NumeroCnj::digito($s, $resto).$resto;
}

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('jr_custodia') || ! Schema::hasTable('empresa_funcoes')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Juridico (ADR 0358).');
    }
    Http::fake();
    Storage::fake((string) config('juridico.disco'));
    $this->withoutVite();
    $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    $this->travelTo(Carbon::parse('2027-03-08 09:00:00'));
    $this->t98 = $this->seededTenant();
    $this->t99 = $this->seededSupportClientTenant();
    $this->b = (int) $this->t98->id;
    J::pacotes([$this->b, (int) $this->t99->id], [JUR::PACOTE_ESCRITORIO]);
    $this->u = $this->usuarioComPermissoes([JUR::PERMISSAO, EquipeDoEscritorio::GESTOR], $this->t98);
    $this->v = $this->usuarioComPermissoes([JUR::PERMISSAO], $this->t98);
    $this->adv = J::advogado($this->u, '40001');
    $this->advV = J::advogado($this->v, '40002');
    J::como($this, $this->u);
    $conta = (int) DB::table('accounts')->insertGetId(['business_id' => $this->b, 'name' => 'Conta Fixture', 'account_number' => '1', 'created_by' => $this->u->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('fin_contas_bancarias')->insert(['business_id' => $this->b, 'account_id' => $conta, 'banco_codigo' => '001', 'agencia' => '1', 'carteira' => '1', 'beneficiario_documento' => '1', 'beneficiario_razao_social' => 'Fixture', 'ativo_para_boleto' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $this->cliente = fn (string $nome = 'Cliente Fixture', array $o = []) => (int) DB::table('contacts')->insertGetId($o + ['business_id' => $this->b, 'type' => 'customer', 'name' => $nome, 'mobile' => '48900000000', 'contact_status' => 'active', 'created_by' => $this->u->id, 'created_at' => now(), 'updated_at' => now()]);
    $this->caso = function (array $o = [], ?string $nome = null) {
        // SUPERADMIN: fixture gravada direto na empresa do teste.
        $c = Caso::withoutGlobalScopes()->create(['business_id' => $this->b, 'origem' => Caso::ORIGEM_ESCRITORIO, 'advogado_id' => $o['advogado_id'] ?? $this->adv->id, 'contact_id' => $o['contact_id'] ?? ($this->cliente)($nome ?? 'Cliente '.uniqid()), 'tipo' => 'outro', 'situacao' => 'novo']);
        $c->forceFill(array_diff_key($o, ['advogado_id' => 1, 'contact_id' => 1]) + ['titulo' => 'Caso Fixture', 'area' => 'civel', 'etapa' => 'analise', 'etapa_em' => now()])->save();

        return $c->refresh();
    };
    $this->ligar = fn (string $f, array $a = [], bool $sim = true) => app(FuncoesDaEmpresa::class)->definir($this->b, 'juridico', $f, $sim, $a, (int) $this->u->id);
    $this->acao = function (string $url, array $d = []) {
        $r = $this->from('/juridico/escritorio/gestao')->post('/juridico/escritorio/'.$url, $d);
        expect($r->status())->toBeLessThan(500, $r->status().' '.$r->exception?->getMessage());

        return $r;
    };
    /** Gravação que precisa dar certo. */
    $this->ok = fn (string $url, array $d = []) => ($this->acao)($url, $d)->assertRedirect()->assertSessionHasNoErrors();
    $this->tela = function (string $url) {
        $v = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
        $r = $this->get('/juridico/escritorio/'.$url, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $v])->assertOk()->json('props.tela');
        $this->flushHeaders();

        return $r;
    };
    $this->linhas = fn (string $url, string $id) => collect(collect(($this->tela)($url)['blocos'])->firstWhere('id', $id)['linhas'] ?? []);
    $this->textos = fn () => (string) session('juridico_textos.0.texto');
    $this->link = fn () => preg_match('#(https?://\S+)#', ($this->textos)(), $m) === 1 ? parse_url($m[1], PHP_URL_PATH) : null;
    $this->titulos = fn () => DB::table('fin_titulos')->where('business_id', $this->b)->where('origem_chave', 'like', HonorariosDoCaso::ORIGEM.':%')->whereNull('deleted_at')->orderBy('vencimento')->orderBy('id')->get();
    $this->prazo = fn (Caso $c, array $o = [], ?User $quem = null) => app(PrazosDoEscritorio::class)->criar($c, $o + ['tipo' => 'processual', 'descricao' => 'Contestação', 'inicio' => '2027-03-08', 'dias' => 15], $quem ?? $this->u);
});

it('UC-JURG-01 · tudo nasce desligado e função desligada responde 404', function () {
    expect(collect(app(FuncoesDaEmpresa::class)->lista($this->b, 'juridico'))->where('ligada', true))->toBeEmpty();
    $c = ($this->caso)();
    foreach (['gestao/dinheiro', 'gestao/pre-cadastros'] as $t) {
        $this->get('/juridico/escritorio/'.$t)->assertNotFound();
    }
    foreach (['gestao/publicacoes/buscar', 'gestao/dinheiro/mes', 'gestao/pre-cadastros/link', 'gestao/equipe/unidades', 'gestao/cadastros/passos', "casos/{$c->id}/gestao/portal", "casos/{$c->id}/gestao/contrato", "casos/{$c->id}/gestao/custodia", "casos/{$c->id}/gestao/diligencia"] as $p) {
        ($this->acao)($p)->assertNotFound();
    }
    foreach (['gestao', 'gestao/quadro', 'gestao/publicacoes', 'prazos', 'gestao/equipe', 'gestao/cadastros', 'gestao/funcoes', "casos/{$c->id}/gestao", "casos/{$c->id}/gestao?parte=prazos", "casos/{$c->id}/gestao?parte=dinheiro", "casos/{$c->id}/gestao?parte=pecas", "casos/{$c->id}/gestao?parte=equipe"] as $t) {
        ($this->tela)($t);
    }
});

it('UC-JURG-02 · com tudo ligado as telas abrem, e quem não é gestor não entra em dinheiro, equipe nem funções', function () {
    foreach (array_keys((array) config('juridico.funcoes')) as $f) {
        ($this->ligar)($f);
    }
    $c = ($this->caso)();
    foreach (['gestao', 'gestao/quadro', 'gestao/publicacoes', 'prazos', 'gestao/dinheiro', 'gestao/equipe', 'gestao/cadastros', 'gestao/pre-cadastros', 'gestao/funcoes', "casos/{$c->id}/gestao", "casos/{$c->id}/gestao?parte=dinheiro", "casos/{$c->id}/gestao?parte=equipe"] as $t) {
        ($this->tela)($t);
    }
    J::como($this, $this->v);
    foreach (['gestao/dinheiro', 'gestao/equipe', 'gestao/cadastros', 'gestao/funcoes'] as $t) {
        $this->get('/juridico/escritorio/'.$t)->assertForbidden();
    }
    ($this->acao)('gestao/funcoes/diario', ['ligada' => 1])->assertForbidden();
    ($this->acao)("casos/{$c->id}/gestao/contrato", ['tipo' => 'fixo', 'valor' => 100, 'parcelas' => 1, 'inicio' => '2027-03-10'])->assertForbidden();
});

it('UC-JURG-03 · número do CNJ: dígito errado não entra, tribunal sai do número e o mesmo processo não entra duas vezes', function () {
    $c = ($this->caso)();
    $n = jurCnj(1);
    expect(NumeroCnj::confere($n))->toBeTrue()->and(NumeroCnj::tribunal($n))->toBe('TJSC')->and(NumeroCnj::tribunal(jurCnj(2, '20264047200')))->toBe('TRF4')->and(NumeroCnj::tribunal(jurCnj(3, '20265120001')))->toBe('TRT12');
    $errado = substr($n, 0, 8).((((int) $n[8]) + 1) % 10).substr($n, 9);
    ($this->acao)("casos/{$c->id}/gestao/processo", ['numero' => $errado, 'tipo' => 'principal'])->assertSessionHasErrors();
    ($this->ok)("casos/{$c->id}/gestao/processo", ['numero' => NumeroCnj::formatar($n), 'tipo' => 'principal', 'vara' => '1ª Vara']);
    ($this->acao)('casos/'.($this->caso)()->id.'/gestao/processo', ['numero' => $n, 'tipo' => 'principal'])->assertSessionHasErrors();
    ($this->ok)("casos/{$c->id}/gestao/processo", ['numero' => jurCnj(4), 'tipo' => 'recurso']);
    $p = DB::table('jr_processos')->where('caso_id', $c->id)->orderBy('id')->get();
    expect($p)->toHaveCount(2)->and($p[1]->principal_id)->toBe($p[0]->id);
    // Recurso sem processo principal não entra.
    ($this->acao)('casos/'.($this->caso)()->id.'/gestao/processo', ['numero' => jurCnj(5), 'tipo' => 'recurso'])->assertSessionHasErrors();
});

it('UC-JURG-04 · conflito de interesse: avisa pelo nome ou pelo documento, só abre depois de conferir, e não mostra o caso', function () {
    $a = ($this->cliente)('Empresa Alfa Ltda', ['cpf_cnpj' => '11.222.333/0001-81']); // número fictício de teste # pii-allowlist
    ($this->ok)('gestao/casos', ['contact_id' => $a, 'titulo' => 'Cobrança', 'area' => 'civel', 'contraria' => 'José Beta', 'documento_contraria' => '111.444.777-35', 'numero' => jurCnj(10)]); // número fictício de teste # pii-allowlist
    $c = Caso::query()->latest('id')->first();
    expect($c->area)->toBe('civel')->and($c->etapa)->toBe('analise')->and(DB::table('jr_partes')->where('caso_id', $c->id)->count())->toBe(2)->and(DB::table('jr_partes')->where('caso_id', $c->id)->pluck('documento')->implode(''))->not->toContain('111444777');
    // O cliente novo é a parte contrária do outro caso, escrito de outro jeito.
    $b = ($this->cliente)('JOSE  BETA');
    ($this->acao)('gestao/casos', ['contact_id' => $b, 'titulo' => 'Defesa', 'area' => 'civel'])->assertSessionHasErrors(['geral']);
    expect(session('errors')->first('geral'))->toContain('conflito')->not->toContain('Cobrança');
    // Nome diferente, mesmo CPF.
    $b2 = ($this->cliente)('J. Beta da Silva', ['cpf_cnpj' => '11144477735']);
    ($this->acao)('gestao/casos', ['contact_id' => $b2, 'titulo' => 'Defesa', 'area' => 'civel'])->assertSessionHasErrors();
    // Processar um cliente do escritório.
    ($this->acao)('gestao/casos', ['contact_id' => ($this->cliente)('Outra Pessoa'), 'titulo' => 'Ação', 'area' => 'civel', 'contraria' => 'Alfa', 'documento_contraria' => '11222333000181'])->assertSessionHasErrors();
    ($this->ok)('gestao/casos', ['contact_id' => $b, 'titulo' => 'Defesa', 'area' => 'civel', 'ciente' => 1]);
    ($this->ok)('gestao/conflito', ['cliente' => 'Ninguém Conhecido']);
    expect(session('status.msg'))->toContain('Nada encontrado');
});

it('UC-JURG-05 · cliente do vizinho não entra e o caso do vizinho responde 404 em toda rota', function () {
    $w = $this->usuarioComPermissoes([JUR::PERMISSAO, EquipeDoEscritorio::GESTOR], $this->t99);
    $c = ($this->caso)();
    $p = ($this->prazo)($c);
    J::como($this, $w);
    J::advogado($w, '40009');
    $this->get("/juridico/escritorio/casos/{$c->id}/gestao")->assertNotFound();
    foreach (['mover' => ['etapa' => 'inicial'], 'andamento' => ['quando' => '2027-03-01', 'texto' => 'Teste'], 'prazo' => ['tipo' => 'processual', 'descricao' => 'x', 'inicio' => '2027-03-08', 'dias' => 5], 'sigilo' => []] as $u => $d) {
        ($this->acao)("casos/{$c->id}/gestao/{$u}", $d)->assertNotFound();
    }
    ($this->acao)("gestao/prazos/{$p->id}/cumprir")->assertNotFound();
    ($this->acao)('gestao/casos', ['contact_id' => $c->contact_id, 'titulo' => 'X', 'area' => 'civel'])->assertSessionHasErrors('contact_id');
    expect(($this->tela)('gestao')['blocos'][0]['itens'][0]['valor'])->toBe(0);
});

it('UC-JURG-06 · andamento à mão fica em ordem, não repete, e a explicação vira mensagem para o advogado enviar', function () {
    $c = ($this->caso)([], 'Maria Fixture');
    ($this->ok)("casos/{$c->id}/gestao/andamento", ['quando' => '2027-03-05T10:00', 'texto' => 'Juntada de petição']);
    ($this->ok)("casos/{$c->id}/gestao/andamento", ['quando' => '2027-03-01T10:00', 'texto' => 'Distribuído']);
    ($this->ok)("casos/{$c->id}/gestao/andamento", ['quando' => '2027-03-05T10:00', 'texto' => 'juntada de  petição']);
    $l = ($this->linhas)("casos/{$c->id}/gestao", 'andamentos');
    expect($l->pluck('texto')->all())->toBe(['Juntada de petição', 'Distribuído']);
    ($this->ok)("casos/{$c->id}/gestao/explicar/".$l[0]['id'], ['simples' => 'Entregamos o seu pedido.']);
    expect(($this->textos)())->toBe('Olá, Maria! Novidade do seu caso: Entregamos o seu pedido.');
    Http::assertNothingSent();
});

it('UC-JURG-07 · feriado do estado e do tribunal entra na conta do prazo', function () {
    $c = ($this->caso)();
    ($this->ok)("casos/{$c->id}/gestao/processo", ['numero' => jurCnj(20), 'tipo' => 'principal']);
    $sem = ($this->prazo)($c, ['dias' => 5])->vence_em->toDateString();
    ($this->ok)('gestao/cadastros/feriados', ['dia' => '2027-03-10', 'nome' => 'Feriado da cidade']);
    ($this->ok)('gestao/cadastros/feriados', ['dia' => '2027-03-11', 'nome' => 'Suspensão no TRF4', 'tribunal' => 'trf4']);
    ($this->ok)("casos/{$c->id}/gestao/prazo", ['tipo' => 'processual', 'descricao' => 'Manifestação', 'inicio' => '2027-03-08', 'dias' => 5]);
    $com = Prazo::query()->where('caso_id', $c->id)->latest('id')->first()->vence_em->toDateString();
    expect($sem)->toBe('2027-03-15')->and($com)->toBe('2027-03-16');
    // Repetir não duplica o dia.
    ($this->ok)('gestao/cadastros/feriados', ['dia' => '2027-03-10', 'nome' => 'De novo']);
    expect(DB::table('jr_feriados')->where('business_id', $this->b)->count())->toBe(2);
    // A tela antiga do caso faz a mesma conta.
    ($this->ok)("casos/{$c->id}/gestao/dados", ['titulo' => 'Caso Fixture']);
    $this->post("/juridico/casos/{$c->id}/prazos", ['tipo' => 'processual', 'descricao' => 'Outra', 'inicio' => '2027-03-08', 'dias' => 5])->assertSessionHasNoErrors();
    expect(Prazo::query()->where('caso_id', $c->id)->latest('id')->first()->vence_em->toDateString())->toBe('2027-03-16');
});

it('UC-JURG-08 · prazo vencido fica no topo; cumprido guarda quem, quando e o comprovante; comprovante só abre para quem vê o caso', function () {
    $c = ($this->caso)();
    ($this->prazo)($c, ['descricao' => 'Novo', 'dias' => 10]);
    $v = ($this->prazo)($c, ['descricao' => 'Velho', 'inicio' => '2027-02-01', 'dias' => 5]);
    $l = ($this->linhas)('prazos', 'prazos');
    expect($l[0]['descricao'])->toBe('Velho')->and($l[0]['aviso']['tom'])->toBe('danger');
    ($this->ligar)('comprovante');
    ($this->acao)("gestao/prazos/{$v->id}/cumprir")->assertSessionHasErrors();
    ($this->ok)("gestao/prazos/{$v->id}/cumprir", ['protocolo' => 'P-1', 'arquivo' => UploadedFile::fake()->create('recibo.pdf', 20, 'application/pdf')]);
    $v->refresh();
    expect((int) $v->cumprido_por)->toBe((int) $this->u->id)->and($v->cumprido_em)->not->toBeNull()->and($v->protocolo)->toBe('P-1')->and($v->comprovante)->not->toBeNull();
    $u = "/juridico/escritorio/casos/{$c->id}/gestao/prazo/{$v->id}/comprovante";
    $this->get($u)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    ($this->ok)("casos/{$c->id}/gestao/sigilo");
    J::como($this, $this->v);
    $this->get($u)->assertNotFound();
});

it('UC-JURG-09 · prazo lançado errado é cancelado com motivo: sai das listas e dos avisos e continua no caso', function () {
    $c = ($this->caso)();
    $p = ($this->prazo)($c, ['inicio' => '2027-02-01', 'dias' => 5]);
    ($this->acao)("gestao/prazos/{$p->id}/cancelar", ['motivo' => ''])->assertSessionHasErrors();
    ($this->ok)("gestao/prazos/{$p->id}/cancelar", ['motivo' => 'Data da intimação errada']);
    ($this->ligar)('aviso_advogado');
    expect(($this->linhas)('prazos', 'prazos'))->toBeEmpty()->and(Prazo::query()->find($p->id))->toBeNull()->and(app(PrazosDoEscritorio::class)->avisar($this->b))->toBe(0);
    expect(($this->linhas)("casos/{$c->id}/gestao?parte=prazos", 'prazos')[0]['detalhe'])->toContain('Data da intimação errada');
    expect(fn () => Prazo::query()->create(['business_id' => $this->b, 'caso_id' => $c->id, 'tipo' => 'processual', 'descricao' => 'x', 'inicio' => '2027-03-08', 'dias' => 5, 'contagem' => 'uteis', 'vence_em' => '2027-03-15'])->update(['vence_em' => '2027-05-01']))->toThrow(RuntimeException::class);
});

it('UC-JURG-10 · com a dupla conferência, quem lançou não confere e o prazo só se cumpre depois', function () {
    ($this->ligar)('dupla_conferencia');
    $c = ($this->caso)();
    $p = ($this->prazo)($c);
    ($this->acao)("gestao/prazos/{$p->id}/cumprir", ['protocolo' => '1'])->assertSessionHasErrors();
    ($this->acao)("gestao/prazos/{$p->id}/conferir")->assertSessionHasErrors();
    // A tela antiga segue a mesma regra.
    $this->post("/juridico/casos/{$c->id}/prazos/{$p->id}/cumprir")->assertSessionHasErrors();
    J::como($this, $this->v);
    ($this->ok)("gestao/prazos/{$p->id}/conferir");
    J::como($this, $this->u);
    ($this->ok)("gestao/prazos/{$p->id}/cumprir", ['protocolo' => '1']);
    expect((int) $p->refresh()->conferido_por)->toBe((int) $this->v->id)->and($p->cumprido_em)->not->toBeNull();
});

it('UC-JURG-11 · aviso ao advogado todo dia até cumprir, sem repetir no dia, para o substituto na ausência e sem nome do cliente', function () {
    ($this->ligar)('aviso_advogado', ['dias' => 5]);
    $c = ($this->caso)([], 'Nome Reservado');
    $p = ($this->prazo)($c, ['dias' => 3]);
    ($this->prazo)($c, ['dias' => 40, 'descricao' => 'Longe']);
    $s = app(PrazosDoEscritorio::class);
    expect($s->avisar($this->b))->toBe(1)->and($s->avisar($this->b))->toBe(0);
    ($this->ok)('gestao/equipe/ausencias', ['user_id' => $this->u->id, 'substituto_id' => $this->v->id, 'de' => '2027-03-09', 'ate' => '2027-03-20']);
    $this->travelTo(Carbon::parse('2027-03-12 08:00:00'));
    expect($s->avisar($this->b))->toBe(1);
    $n = $this->v->notifications()->where('type', PrazoDoEscritorio::class)->get();
    expect($n)->toHaveCount(1)->and(json_encode($n[0]->data))->not->toContain('Reservado')->not->toContain('Contestação');
    $x = (new DataController)->parse_notification($n[0]);
    expect($x['msg'])->toContain('venceu')->and($x['link'])->toBe("/juridico/escritorio/casos/{$c->id}/gestao?parte=prazos");
    app(PrazosDoEscritorio::class)->cumprir($c, $p->refresh(), $this->u, '1');
    $this->travelTo(Carbon::parse('2027-03-13 08:00:00'));
    expect($s->avisar($this->b))->toBe(0);
});

it('UC-JURG-12 · audiência com local e link, sem choque de horário, no calendário sem nome do cliente e com lembrete pronto', function () {
    $c = ($this->caso)([], 'Joana Fixture');
    $d = ['tipo' => 'audiencia', 'titulo' => 'Audiência de instrução', 'inicio' => '2027-03-20T14:00', 'local' => 'Fórum, sala 2', 'levar' => 'documento com foto', 'caso_id' => $c->id];
    ($this->acao)('gestao/compromissos', ['link' => 'http://sala'] + $d)->assertSessionHasErrors();
    ($this->ok)('gestao/compromissos', ['link' => 'https://sala.exemplo/1'] + $d);
    ($this->acao)('gestao/compromissos', ['inicio' => '2027-03-20T14:30', 'titulo' => 'Outra'] + $d)->assertSessionHasErrors();
    $id = DB::table('jr_compromissos')->where('caso_id', $c->id)->value('id');
    ($this->ok)("gestao/compromissos/{$id}/lembrete");
    expect(($this->textos)())->toContain('Olá, Joana')->toContain('20/03/2027 às 14:00')->toContain('Fórum, sala 2')->toContain('https://sala.exemplo/1')->toContain('documento com foto');
    ($this->prazo)($c);
    $ev = (new DataController)->calendarEvents(['business_id' => $this->b, 'start_date' => '2027-03-01', 'end_date' => '2027-03-31', 'events' => [AgendaDoEscritorio::TIPO]]);
    expect(array_column($ev, 'title'))->toBe(['Prazo', 'Audiência'])->and(json_encode($ev))->not->toContain('Joana');
    ($this->ok)("casos/{$c->id}/gestao/sigilo");
    J::como($this, $this->v);
    expect((new DataController)->calendarEvents(['business_id' => $this->b, 'start_date' => '2027-03-01', 'end_date' => '2027-03-31', 'events' => [AgendaDoEscritorio::TIPO]]))->toBeEmpty();
});

it('UC-JURG-13 · caso sigiloso some da lista, da busca, do quadro, do prazo e da auditoria para quem não está nele, até para o gestor', function () {
    $c = ($this->caso)(['advogado_id' => $this->advV->id], 'Sigilo Fixture');
    ($this->prazo)($c, [], $this->v);
    J::como($this, $this->v);
    ($this->ok)("casos/{$c->id}/gestao/sigilo");
    J::como($this, $this->u);
    $this->get("/juridico/escritorio/casos/{$c->id}/gestao")->assertNotFound();
    $this->get("/juridico/escritorio/casos/{$c->id}")->assertNotFound();
    expect(($this->linhas)('prazos', 'prazos'))->toBeEmpty()->and(json_encode(($this->tela)('gestao/quadro')))->not->toContain('Sigilo Fixture');
    $this->get('/juridico/escritorio?q=Sigilo')->assertOk()->assertDontSee('"nome":"Sigilo Fixture"', false);
    // Incluído na equipe, passa a ver.
    J::como($this, $this->v);
    ($this->ok)("casos/{$c->id}/gestao/equipe", ['user_id' => $this->u->id, 'papel' => 'advogado']);
    J::como($this, $this->u);
    ($this->tela)("casos/{$c->id}/gestao");
});

it('UC-JURG-14 · barreira interna: quem está nela não abre nem encontra os casos do cliente, mesmo gestor, e não tira a própria', function () {
    $c = ($this->caso)([], 'Barreira Fixture');
    ($this->ok)('gestao/equipe/barreiras', ['contact_id' => $c->contact_id, 'pessoas' => [$this->v->id, $this->u->id], 'motivo' => 'Atuou para a outra parte']);
    foreach ([$this->u, $this->v] as $x) {
        J::como($this, $x);
        $this->get("/juridico/escritorio/casos/{$c->id}/gestao")->assertNotFound();
    }
    J::como($this, $this->u);
    ($this->acao)('gestao/equipe/barreiras/'.DB::table('jr_barreiras')->where('user_id', $this->u->id)->value('id').'/encerrar')->assertSessionHasErrors();
    ($this->ok)('gestao/equipe/barreiras/'.DB::table('jr_barreiras')->where('user_id', $this->v->id)->value('id').'/encerrar');
    J::como($this, $this->v);
    ($this->tela)("casos/{$c->id}/gestao");
});

it('UC-JURG-15 · unidades: cada pessoa vê os casos da sua, o gestor vê todas', function () {
    ($this->ligar)('unidades');
    ($this->ok)('gestao/equipe/unidades', ['nome' => 'Trabalhista']);
    $un = (int) DB::table('jr_unidades')->where('business_id', $this->b)->value('id');
    $c = ($this->caso)();
    ($this->ok)("casos/{$c->id}/gestao/dados", ['titulo' => 'Com unidade', 'unidade_id' => $un]);
    ($this->tela)("casos/{$c->id}/gestao");
    J::como($this, $this->v);
    $this->get("/juridico/escritorio/casos/{$c->id}/gestao")->assertNotFound();
    J::como($this, $this->u);
    ($this->ok)("gestao/equipe/unidades/{$un}/pessoas", ['pessoas' => [$this->v->id]]);
    J::como($this, $this->v);
    ($this->tela)("casos/{$c->id}/gestao");
});

it('UC-JURG-16 · estagiário prepara, mas não cumpre prazo, não aprova nem protocola peça e não encerra caso', function () {
    $e = $this->usuarioComPermissoes([JUR::PERMISSAO, EquipeDoEscritorio::ESTAGIARIO], $this->t98);
    $c = ($this->caso)();
    $p = ($this->prazo)($c);
    J::como($this, $e);
    ($this->ok)("casos/{$c->id}/gestao/andamento", ['quando' => '2027-03-05', 'texto' => 'Cópia do processo']);
    ($this->ok)("casos/{$c->id}/gestao/peca", ['titulo' => 'Contestação', 'texto' => 'Texto preparado pelo estagiário.']);
    $pc = (int) DB::table('jr_pecas')->where('caso_id', $c->id)->value('id');
    foreach (["gestao/prazos/{$p->id}/cumprir", "gestao/prazos/{$p->id}/cancelar", "gestao/prazos/{$p->id}/conferir", "casos/{$c->id}/gestao/peca-aprovar/{$pc}", "casos/{$c->id}/gestao/peca-protocolar/{$pc}", "casos/{$c->id}/gestao/sigilo"] as $u) {
        ($this->acao)($u, ['protocolo' => '1', 'motivo' => 'motivo qualquer'])->assertForbidden();
    }
    $this->post("/juridico/casos/{$c->id}/prazos/{$p->id}/cumprir")->assertForbidden();
    $this->post("/juridico/escritorio/casos/{$c->id}/encerrar", ['resultado' => array_key_first((array) config('juridico.resultados_caso'))])->assertForbidden();
    $this->get("/juridico/escritorio/casos/{$c->id}/gestao?parte=dinheiro")->assertForbidden();
    expect($p->refresh()->cumprido_em)->toBeNull()->and($c->refresh()->situacao)->not->toBe('encerrado');
});

it('UC-JURG-17 · advogado que sai: casos, prazos e compromissos abertos passam e o acesso é cortado', function () {
    $c = ($this->caso)(['advogado_id' => $this->advV->id]);
    $p = ($this->prazo)($c, [], $this->v);
    DB::table('jr_compromissos')->insert(['business_id' => $this->b, 'caso_id' => $c->id, 'tipo' => 'reuniao', 'titulo' => 'R', 'inicio' => '2027-03-20 10:00:00', 'responsavel_id' => $this->v->id, 'created_at' => now(), 'updated_at' => now()]);
    ($this->acao)('gestao/equipe/saida', ['sai' => $this->u->id, 'entra' => $this->v->id])->assertSessionHasErrors();
    ($this->ok)('gestao/equipe/saida', ['sai' => $this->v->id, 'entra' => $this->u->id]);
    $x = DB::table('users')->where('id', $this->v->id)->first();
    expect((int) $c->refresh()->advogado_id)->toBe((int) $this->adv->id)->and((int) $p->refresh()->responsavel_id)->toBe((int) $this->u->id)->and((int) DB::table('jr_compromissos')->where('caso_id', $c->id)->value('responsavel_id'))->toBe((int) $this->u->id)
        ->and($x->status)->toBe('inactive')->and((int) $x->allow_login)->toBe(0);
});

it('UC-JURG-18 · Diário: publicada no dia útil seguinte, prazo do dia útil depois, nada repete e o que não tem caso fica na lista', function () {
    ($this->ligar)('diario');
    $c = ($this->caso)();
    $n = jurCnj(30);
    ($this->ok)("casos/{$c->id}/gestao/processo", ['numero' => $n, 'tipo' => 'principal']);
    $item = fn (int $id, string $num, string $dia) => ['id' => $id, 'numero_processo' => $num, 'data_disponibilizacao' => $dia, 'siglaTribunal' => 'TJSC', 'nomeOrgao' => '1ª Vara', 'texto' => '<p>Intime-se a parte.</p>'];
    $solto = jurCnj(31);
    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake(['*' => Http::response(['items' => [$item(1, $n, '2027-03-05'), $item(2, $solto, '2027-03-05')]])]);
    ($this->ok)('gestao/publicacoes/buscar');
    ($this->ok)('gestao/publicacoes/buscar');
    $l = DB::table('jr_publicacoes')->where('business_id', $this->b)->orderBy('id')->get();
    // Sexta 05/03: vale na segunda 08/03.
    expect($l)->toHaveCount(2)->and($l[0]->publicada_em)->toBe('2027-03-08')->and((int) $l[0]->caso_id)->toBe((int) $c->id)->and($l[0]->texto)->toBe('Intime-se a parte.')->and($l[1]->caso_id)->toBeNull();
    expect(($this->linhas)('gestao/publicacoes', 'publicacoes'))->toHaveCount(2)->and(($this->linhas)('gestao/publicacoes', 'sem-caso')[0]['numero'])->toBe(NumeroCnj::formatar($solto));
    ($this->ok)("gestao/publicacoes/{$l[0]->id}/prazo", ['tipo' => 'processual', 'dias' => 5, 'descricao' => 'Manifestar']);
    expect(Prazo::query()->where('caso_id', $c->id)->first()->vence_em->toDateString())->toBe('2027-03-15');
    ($this->acao)("gestao/publicacoes/{$l[0]->id}/ciencia")->assertSessionHasErrors();
    ($this->acao)("gestao/publicacoes/{$l[1]->id}/prazo", ['tipo' => 'processual', 'dias' => 5, 'descricao' => 'X'])->assertSessionHasErrors();
    ($this->ok)('gestao/casos', ['contact_id' => ($this->cliente)(), 'titulo' => 'Novo', 'area' => 'civel', 'numero' => $solto]);
    expect(DB::table('jr_publicacoes')->where('id', $l[1]->id)->value('caso_id'))->not->toBeNull();
});

it('UC-JURG-19 · Diário fora do ar não avança a marca: a próxima busca traz o que faltou, e publicação sem número não se perde', function () {
    ($this->ligar)('diario');
    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake(['*' => Http::response('', 503)]);
    ($this->ok)('gestao/publicacoes/buscar');
    expect(session('status.msg'))->toContain('buscado de novo')->and(DB::table('jr_advogados')->where('id', $this->adv->id)->value('diario_ate'))->toBeNull();
    $this->travelTo(Carbon::parse('2027-03-09 09:00:00'));
    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake(['*' => Http::response(['items' => [['texto' => 'Sem número nem data']]])]);
    app(PublicacoesDoDiario::class)->buscar($this->b);
    Http::assertSent(fn ($r) => str_contains($r->url(), 'dataDisponibilizacaoInicio=2027-03-02'));
    expect(DB::table('jr_publicacoes')->where('business_id', $this->b)->where('situacao', 'tratar')->count())->toBe(1)->and(DB::table('jr_advogados')->where('id', $this->adv->id)->value('diario_ate'))->toBe('2027-03-09');
    // O Diário diz que tem três e manda lista vazia: não conta como dia lido.
    $this->travelTo(Carbon::parse('2027-03-12 09:00:00'));
    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake(['*' => Http::response(['count' => 3, 'items' => []])]);
    expect(app(PublicacoesDoDiario::class)->buscar($this->b)['falhas'])->not->toBeEmpty()
        ->and(DB::table('jr_advogados')->where('id', $this->adv->id)->value('diario_ate'))->toBe('2027-03-09');
    Http::assertSent(fn ($r) => str_contains($r->url(), 'itensPorPagina=50'));
});

it('UC-JURG-20 · mil publicações tratadas em lote: as que têm caso ganham prazo e as outras continuam na lista', function () {
    $c = ($this->caso)();
    $n = jurCnj(40);
    ($this->ok)("casos/{$c->id}/gestao/processo", ['numero' => $n, 'tipo' => 'principal']);
    $l = [];
    foreach (range(1, 1000) as $i) {
        $l[] = ['business_id' => $this->b, 'origem_chave' => 'lote'.$i, 'numero' => $i <= 30 ? $n : null, 'caso_id' => $i <= 30 ? $c->id : null, 'tribunal' => 'TJSC', 'disponibilizada_em' => '2027-03-05', 'publicada_em' => '2027-03-08', 'texto' => 'Ciência do laudo '.$i, 'created_at' => now(), 'updated_at' => now()];
    }
    foreach (array_chunk($l, 250) as $x) {
        DB::table('jr_publicacoes')->insert($x);
    }
    ($this->ok)('gestao/publicacoes/lote', ['q' => 'laudo', 'acao' => 'prazo', 'tipo' => 'processual', 'dias' => 15]);
    expect(session('status.msg'))->toStartWith('30 tratadas.')->toContain('970 sem caso cadastrado')->and(Prazo::query()->where('caso_id', $c->id)->count())->toBe(30)
        ->and(DB::table('jr_publicacoes')->where('business_id', $this->b)->where('situacao', 'tratar')->count())->toBe(970);
    expect(($this->tela)('gestao/publicacoes')['blocos'][1]['paginacao']['total'])->toBe(970);
});

it('UC-JURG-21 · andamento do tribunal entra sozinho, sem repetir, e sem a chave configurada não consulta', function () {
    ($this->ligar)('tribunal');
    $c = ($this->caso)();
    $n = jurCnj(50);
    ($this->ok)("casos/{$c->id}/gestao/processo", ['numero' => $n, 'tipo' => 'principal']);
    $p = DB::table('jr_processos')->where('caso_id', $c->id)->value('id');
    config(['services.datajud.chave' => null]);
    ($this->acao)("casos/{$c->id}/gestao/tribunal/{$p}")->assertSessionHasErrors();
    config(['services.datajud.chave' => 'chave-de-teste']);
    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake(['*' => Http::response(['hits' => ['hits' => [
        ['_source' => ['numeroProcesso' => $n, 'movimentos' => [['codigo' => 26, 'nome' => 'Distribuição', 'dataHora' => '2027-03-01T12:00:00.000Z', 'complementosTabelados' => [['codigo' => 2, 'valor' => 1, 'nome' => 'competência exclusiva', 'descricao' => 'tipo_de_distribuicao_redistribuicao']]], ['codigo' => 85, 'nome' => 'Petição', 'dataHora' => '2027-03-02T12:00:00.000Z']]]],
        ['_source' => ['numeroProcesso' => jurCnj(51), 'movimentos' => [['codigo' => 1, 'nome' => 'De outro processo', 'dataHora' => '2027-03-02T12:00:00.000Z']]]],
    ]]])]);
    ($this->ok)("casos/{$c->id}/gestao/tribunal/{$p}");
    ($this->ok)("casos/{$c->id}/gestao/tribunal/{$p}");
    Http::assertSent(fn ($r) => str_contains($r->url(), 'api_publica_tjsc'));
    expect(DB::table('jr_andamentos')->where('caso_id', $c->id)->orderBy('quando')->pluck('texto')->all())->toBe(['Distribuição (competência exclusiva)', 'Petição']);
    // Justiça Eleitoral tem hífen no endereço; Distrito Federal é TJDFT; o STF não está na base.
    foreach (['TRE-SC' => 'api_publica_tre-sc/', 'TRT12' => 'api_publica_trt12/', 'TJDFT' => 'api_publica_tjdft/'] as $trib => $fim) {
        app(\Modules\Juridico\Services\Escritorio\AndamentoDoCaso::class)->buscarNoTribunal($c, (object) ['id' => $p, 'numero' => $n, 'tribunal' => $trib]);
        Http::assertSent(fn ($r) => str_contains($r->url(), $fim));
    }
    expect(fn () => app(\Modules\Juridico\Services\Escritorio\AndamentoDoCaso::class)->buscarNoTribunal($c, (object) ['id' => $p, 'numero' => $n, 'tribunal' => 'STF']))->toThrow(DomainException::class)
        ->and(array_map(fn ($o) => \Modules\Juridico\Services\Escritorio\NumeroCnj::tribunal('0000001002027'.$o.'0001'), ['824', '807', '624', '607', '512', '404', '913', '700']))->toBe(['TJSC', 'TJDFT', 'TRE-SC', 'TRE-DF', 'TRT12', 'TRF4', 'TJMMG', 'STM']);
});

it('UC-JURG-22 · quadro por etapa, com a etapa nova criando o próximo passo uma vez e o tempo parado no painel', function () {
    ($this->ligar)('proximo_passo');
    ($this->ligar)('parado', ['dias' => 30]);
    ($this->ok)('gestao/cadastros/passos', ['etapa' => 'inicial', 'titulo' => 'Revisar documentos', 'dias' => 2]);
    ($this->ok)('gestao/cadastros/passos', ['etapa' => 'inicial', 'area' => 'criminal', 'titulo' => 'Só criminal', 'dias' => 2]);
    $c = ($this->caso)(['etapa_em' => '2027-01-10 10:00:00'], 'Parada Fixture');
    expect(($this->linhas)('gestao', 'parados'))->toHaveCount(1);
    ($this->ok)("casos/{$c->id}/gestao/mover", ['etapa' => 'inicial']);
    ($this->ok)("casos/{$c->id}/gestao/mover", ['etapa' => 'documentos']);
    ($this->ok)("casos/{$c->id}/gestao/mover", ['etapa' => 'inicial']);
    $k = DB::table('jr_compromissos')->where('caso_id', $c->id)->get();
    expect($k)->toHaveCount(1)->and($k[0]->titulo)->toBe('Revisar documentos')->and($k[0]->inicio)->toBe('2027-03-10 09:00:00')->and((int) $k[0]->responsavel_id)->toBe((int) $this->u->id);
    $q = collect(($this->tela)('gestao/quadro')['blocos'])->firstWhere('tipo', 'quadro')['colunas'];
    expect(collect($q)->firstWhere('titulo', 'Preparando a peça')['cartoes'][0]['titulo'])->toBe('Parada Fixture')->and(($this->linhas)('gestao', 'parados'))->toBeEmpty();
});

it('UC-JURG-22 · a tarefa automática não espera o recesso do tribunal, pula o feriado do escritório, e o painel só conta a segunda conferência com ela ligada', function () {
    $this->travelTo(Carbon::parse('2026-12-23 09:00:00'));
    ($this->ligar)('proximo_passo');
    ($this->ok)('gestao/cadastros/passos', ['etapa' => 'inicial', 'titulo' => 'Revisar documentos', 'dias' => 2]);
    ($this->ok)('gestao/cadastros/feriados', ['dia' => '2026-12-24', 'nome' => 'Escritório fechado']);
    $c = ($this->caso)();
    ($this->ok)("casos/{$c->id}/gestao/mover", ['etapa' => 'inicial']);
    // 24 fechado, 25 Natal, 26 e 27 fim de semana: conta 28 e 29.
    expect(DB::table('jr_compromissos')->where('caso_id', $c->id)->value('inicio'))->toBe('2026-12-29 09:00:00');
    // O prazo do processo continua esperando o recesso.
    expect(app(\Modules\Juridico\Services\CalculadoraDePrazo::class)->vencimento(\Carbon\CarbonImmutable::parse('2026-12-23'), 2, 'uteis')->toDateString())->toBe('2027-01-22');
    $rotulos = fn () => json_encode(($this->tela)('gestao'), JSON_UNESCAPED_UNICODE);
    expect($rotulos())->not->toContain('Prazos sem segunda conferência');
    ($this->ligar)('dupla_conferencia');
    expect($rotulos())->toContain('Prazos sem segunda conferência');
});

it('UC-JURG-23 · honorário fixo: as parcelas somam o contrato e entram no Financeiro uma vez', function () {
    ($this->ligar)('honorarios');
    $c = ($this->caso)();
    $d = ['tipo' => 'fixo', 'valor' => 1000, 'parcelas' => 3, 'inicio' => '2027-01-31'];
    ($this->ok)("casos/{$c->id}/gestao/contrato", $d);
    ($this->acao)("casos/{$c->id}/gestao/contrato", $d)->assertSessionHasErrors();
    $t = ($this->titulos)();
    expect($t->pluck('valor_total')->map(fn ($v) => (float) $v)->all())->toBe([333.34, 333.33, 333.33])->and($t->pluck('vencimento')->map(fn ($v) => substr($v, 0, 10))->all())->toBe(['2027-01-31', '2027-02-28', '2027-03-31'])
        ->and((int) $t[0]->cliente_id)->toBe((int) $c->contact_id);
    // Vencida com mensagem pronta e sem oferta de protesto.
    $v = collect(($this->tela)('gestao/dinheiro')['blocos'])->firstWhere('id', 'vencidas');
    expect($v['linhas'])->toHaveCount(2)->and($v['ajuda'])->toContain('protesto')->and(json_encode($v['linhas'], JSON_UNESCAPED_UNICODE))->not->toContain('protest');
});

it('UC-JURG-24 · honorário mensal: um por mês, sem repetir, para no fim do contrato e no caso encerrado', function () {
    ($this->ligar)('honorarios');
    $c = ($this->caso)();
    ($this->ok)("casos/{$c->id}/gestao/contrato", ['tipo' => 'mensal', 'valor' => 500, 'dia' => 10, 'inicio' => '2027-02-15']);
    foreach (['2027-01-05', '2027-03-08', '2027-03-20'] as $m) {
        ($this->ok)('gestao/dinheiro/mes', ['mes' => $m]);
    }
    expect(($this->titulos)())->toHaveCount(1)->and(substr(($this->titulos)()[0]->vencimento, 0, 10))->toBe('2027-03-10');
    $k = DB::table('jr_contratos')->where('caso_id', $c->id)->value('id');
    ($this->ok)("casos/{$c->id}/gestao/contrato-encerrar/{$k}", ['fim' => '2027-03-31']);
    ($this->ok)('gestao/dinheiro/mes', ['mes' => '2027-04-01']);
    expect(($this->titulos)())->toHaveCount(1);
});

it('UC-JURG-25 · êxito sobre o que o cliente recebeu, com o limite do contrato e sem passar da vantagem dele (OAB, art. 50)', function () {
    ($this->ligar)('honorarios');
    $c = ($this->caso)();
    ($this->ok)("casos/{$c->id}/gestao/contrato", ['tipo' => 'exito', 'percentual' => 30, 'teto' => 4000, 'inicio' => '2027-01-01']);
    ($this->acao)("casos/{$c->id}/gestao/exito", ['recebido' => 1000, 'sucumbencia' => 800, 'dia' => '2027-03-01'])->assertSessionHasErrors();
    ($this->ok)("casos/{$c->id}/gestao/exito", ['recebido' => 10000.05, 'dia' => '2027-03-01']);
    ($this->acao)("casos/{$c->id}/gestao/exito", ['recebido' => 10000.05, 'dia' => '2027-03-01'])->assertSessionHasErrors();
    ($this->ok)("casos/{$c->id}/gestao/exito", ['recebido' => 10000, 'dia' => '2027-03-02']);
    expect(($this->titulos)()->pluck('valor_total')->map(fn ($v) => (float) $v)->all())->toBe([3000.02, 999.98]);
    ($this->acao)("casos/{$c->id}/gestao/exito", ['recebido' => 5000, 'dia' => '2027-03-03'])->assertSessionHasErrors();
    expect(HonorariosDoCaso::calcularExito(100.05, 30, null))->toBe(30.02)->and(HonorariosDoCaso::calcularExito(1000, 30, 200, 150))->toBe(50.0);
});

it('UC-JURG-26 · horas viram cobrança uma vez, sem passar de 24 no dia, e a hora que não cobra fica de fora', function () {
    ($this->ligar)('honorarios');
    $c = ($this->caso)();
    ($this->ok)("casos/{$c->id}/gestao/contrato", ['tipo' => 'hora', 'valor' => 200, 'inicio' => '2027-01-01']);
    foreach ([[90, 1], [20, 1], [60, 0]] as [$m, $k]) {
        ($this->ok)("casos/{$c->id}/gestao/hora", ['dia' => '2027-03-05', 'minutos' => $m, 'o_que' => 'Estudo', 'cobravel' => $k]);
    }
    ($this->acao)("casos/{$c->id}/gestao/hora", ['dia' => '2027-03-05', 'minutos' => 1300, 'o_que' => 'Demais', 'cobravel' => 1])->assertSessionHasErrors();
    ($this->ok)("casos/{$c->id}/gestao/fechar-horas", ['ate' => '2027-03-08', 'vence' => '2027-03-20']);
    ($this->acao)("casos/{$c->id}/gestao/fechar-horas", ['ate' => '2027-03-08', 'vence' => '2027-03-20'])->assertSessionHasErrors();
    expect((float) ($this->titulos)()[0]->valor_total)->toBe(366.67)->and(session('errors')->first('geral'))->toContain('Não há horas');
});

it('UC-JURG-27 · despesa a reembolsar junta em uma conta; a do escritório pesa no resultado do caso', function () {
    ($this->ligar)('honorarios');
    $c = ($this->caso)();
    foreach ([['Cópias', 45.9, 1], ['Correio', 20.1, 1], ['Viagem', 100, 0]] as [$x, $v, $k]) {
        ($this->ok)("casos/{$c->id}/gestao/despesa", ['descricao' => $x, 'valor' => $v, 'dia' => '2027-03-05', 'reembolsavel' => $k]);
    }
    ($this->ok)("casos/{$c->id}/gestao/cobrar-despesas", ['vence' => '2027-03-20']);
    ($this->acao)("casos/{$c->id}/gestao/cobrar-despesas", ['vence' => '2027-03-20'])->assertSessionHasErrors();
    expect((float) ($this->titulos)()[0]->valor_total)->toBe(66.0)->and(app(HonorariosDoCaso::class)->resultados($this->b, [(int) $c->id])[(int) $c->id])->toMatchArray(['recebido' => 0.0, 'despesas' => 100.0, 'resultado' => -100.0]);
});

it('UC-JURG-28 · dinheiro do cliente fica separado, não passa do saldo, não se apaga, e o caso só encerra zerado', function () {
    ($this->ligar)('dinheiro_do_cliente');
    ($this->ligar)('honorarios');
    $c = ($this->caso)();
    ($this->ok)("casos/{$c->id}/gestao/contrato", ['tipo' => 'fixo', 'valor' => 300, 'parcelas' => 1, 'inicio' => '2027-03-01']);
    $k = (int) DB::table('jr_cobrancas')->where('caso_id', $c->id)->value('id');
    $antes = DB::table('fin_titulos')->where('business_id', $this->b)->count();
    ($this->ok)("casos/{$c->id}/gestao/custodia", ['tipo' => 'entrada', 'valor' => 1000, 'dia' => '2027-03-05', 'descricao' => 'Alvará']);
    expect(DB::table('fin_titulos')->where('business_id', $this->b)->count())->toBe($antes);
    ($this->acao)("casos/{$c->id}/gestao/custodia", ['tipo' => 'repasse', 'valor' => 1000.01, 'dia' => '2027-03-05', 'descricao' => 'Demais'])->assertSessionHasErrors();
    ($this->ok)("casos/{$c->id}/gestao/custodia", ['tipo' => 'honorario', 'valor' => 300, 'dia' => '2027-03-05', 'descricao' => 'Honorário', 'cobranca_id' => $k]);
    expect(($this->titulos)()[0]->status)->toBe('quitado');
    $enc = ['resultado' => array_key_first((array) config('juridico.resultados_caso'))];
    $this->from('/')->post("/juridico/escritorio/casos/{$c->id}/encerrar", $enc)->assertSessionHasErrors('resultado');
    ($this->ok)("casos/{$c->id}/gestao/custodia", ['tipo' => 'repasse', 'valor' => 700, 'dia' => '2027-03-06', 'descricao' => 'Transferência']);
    ($this->ok)("casos/{$c->id}/gestao/prestacao");
    expect(($this->textos)())->toContain('Alvará · 1.000,00')->toContain('-700,00')->toContain('Saldo: 0,00');
    expect(fn () => DB::table('jr_custodia')->where('caso_id', $c->id)->delete())->toThrow(\Illuminate\Database\QueryException::class);
});

it('UC-JURG-29 · honorário recebido se divide na equipe sem perder centavo e não passa de 100%', function () {
    ($this->ligar)('honorarios');
    ($this->ligar)('dinheiro_do_cliente');
    $c = ($this->caso)();
    ($this->ok)("casos/{$c->id}/gestao/equipe", ['user_id' => $this->u->id, 'papel' => 'responsavel', 'percentual' => 66.67]);
    ($this->acao)("casos/{$c->id}/gestao/equipe", ['user_id' => $this->v->id, 'papel' => 'advogado', 'percentual' => 40])->assertSessionHasErrors();
    ($this->ok)("casos/{$c->id}/gestao/equipe", ['user_id' => $this->v->id, 'papel' => 'advogado', 'percentual' => 33.33]);
    ($this->ok)("casos/{$c->id}/gestao/contrato", ['tipo' => 'fixo', 'valor' => 100.01, 'parcelas' => 1, 'inicio' => '2027-03-01']);
    ($this->ok)("casos/{$c->id}/gestao/custodia", ['tipo' => 'entrada', 'valor' => 100.01, 'dia' => '2027-03-05', 'descricao' => 'Recebido']);
    ($this->ok)("casos/{$c->id}/gestao/custodia", ['tipo' => 'honorario', 'valor' => 100.01, 'dia' => '2027-03-05', 'descricao' => 'Honorário', 'cobranca_id' => DB::table('jr_cobrancas')->where('caso_id', $c->id)->value('id')]);
    $d = app(HonorariosDoCaso::class)->divisao($c);
    expect($d['recebido'])->toBe(100.01)->and(round(array_sum(array_column($d['partes'], 'valor')), 2))->toBe(100.01)->and((float) $d['escritorio'])->toBe(0.0);
    expect(($this->linhas)('gestao/dinheiro', 'casos')[0]['resultado'])->toEqual(100.01)->and(($this->linhas)('gestao/dinheiro', 'clientes')[0]['recebido'])->toEqual(100.01);
});

it('UC-JURG-30 · peça guarda todas as versões, quem escreveu não aprova, e protocolada não muda mais', function () {
    ($this->ligar)('aprovacao_peca');
    $c = ($this->caso)();
    $g = "casos/{$c->id}/gestao/";
    ($this->ok)($g.'peca', ['titulo' => 'Contestação', 'texto' => 'Primeira versão do texto.']);
    $p = (int) DB::table('jr_pecas')->where('caso_id', $c->id)->value('id');
    ($this->ok)($g."peca-versao/{$p}", ['texto' => 'Segunda versão do texto.']);
    ($this->ok)($g."peca-ver/{$p}", ['versao' => 1]);
    expect(($this->textos)())->toBe('Primeira versão do texto.')->and((string) DB::table('jr_peca_versoes')->where('peca_id', $p)->value('texto'))->not->toContain('Primeira');
    ($this->ok)($g."peca-pedir/{$p}");
    ($this->acao)($g."peca-aprovar/{$p}")->assertSessionHasErrors();
    ($this->acao)($g."peca-protocolar/{$p}", ['protocolo' => 'X1'])->assertSessionHasErrors();
    J::como($this, $this->v);
    ($this->ok)($g."peca-aprovar/{$p}");
    J::como($this, $this->u);
    // Mudou depois de aprovada: precisa de outra aprovação.
    ($this->ok)($g."peca-versao/{$p}", ['texto' => 'Terceira versão do texto.']);
    ($this->acao)($g."peca-protocolar/{$p}", ['protocolo' => 'X1'])->assertSessionHasErrors();
    J::como($this, $this->v);
    ($this->ok)($g."peca-aprovar/{$p}");
    ($this->ok)($g."peca-protocolar/{$p}", ['protocolo' => 'X1']);
    ($this->acao)($g."peca-versao/{$p}", ['texto' => 'Quarta versão do texto.'])->assertSessionHasErrors();
    expect((int) DB::table('jr_pecas')->where('id', $p)->value('versao_protocolada'))->toBe(3);
});

it('UC-JURG-31 · rascunho por IA: com fonte, sem o nome da pessoa no pedido, avisa citação de fora e só vale depois de aceito', function () {
    ($this->ligar)('ia_peca');
    config(['juridico.ocr.provider' => 'anthropic']);
    $limite = Mockery::mock(LimiteDeIa::class);
    $limite->shouldReceive('usar')->andReturnUsing(fn ($b, $o, $fn) => $fn());
    app()->instance(LimiteDeIa::class, $limite);
    $c = ($this->caso)([], 'Carla Fixture');
    $g = "casos/{$c->id}/gestao/";
    ($this->ok)($g.'peca', ['titulo' => 'Petição', 'texto' => 'Texto inicial da peça.']);
    $p = (int) DB::table('jr_pecas')->where('caso_id', $c->id)->value('id');
    ($this->acao)($g."peca-ia/{$p}", ['pedido' => 'Pedir a revisão do contrato'])->assertSessionHasErrors();
    RascunhoDaPecaAgent::fake([['texto' => 'O pedido é procedente.', 'fontes' => []], ['texto' => '[cliente] pagou tudo [F1]. Aplica-se a Lei 9.999.', 'fontes' => ['F1']]]);
    $d = ['pedido' => 'Pedir a revisão do contrato', 'colado' => 'Carla Fixture pagou todas as parcelas.'];
    ($this->acao)($g."peca-ia/{$p}", $d)->assertSessionHasErrors();
    ($this->ok)($g."peca-ia/{$p}", $d);
    RascunhoDaPecaAgent::assertPrompted(fn ($x) => ! str_contains((string) $x->prompt, 'Carla'));
    $v = DB::table('jr_peca_versoes')->where('peca_id', $p)->orderByDesc('versao')->first();
    expect($v->origem)->toBe('ia')->and($v->observacao)->toContain('Lei 9.999')->and((string) $v->fontes)->toContain('F1');
    ($this->ok)($g."peca-ver/{$p}");
    expect(($this->textos)())->toStartWith('Carla Fixture pagou tudo [F1]');
    ($this->acao)($g."peca-protocolar/{$p}", ['protocolo' => 'X1'])->assertSessionHasErrors();
    ($this->ok)($g."peca-aprovar/{$p}");
    ($this->ok)($g."peca-protocolar/{$p}", ['protocolo' => 'X1']);
});

it('UC-JURG-31 · nada que identifique gente vai para a IA, e cada nome volta para o lugar certo', function () {
    ($this->ligar)('ia_peca');
    config(['juridico.ocr.provider' => 'anthropic']);
    $limite = Mockery::mock(LimiteDeIa::class);
    $limite->shouldReceive('usar')->andReturnUsing(fn ($b, $o, $fn) => $fn());
    app()->instance(LimiteDeIa::class, $limite);
    $c = ($this->caso)([], 'José Antônio Fixture');
    foreach (['Loja Primeira Fixture', 'Banco Segundo Fixture'] as $nome) {
        DB::table('jr_partes')->insert(['business_id' => $this->b, 'caso_id' => $c->id, 'lado' => 'contraria', 'nome' => $nome, 'nome_chave' => mb_strtolower($nome), 'created_at' => now(), 'updated_at' => now()]);
    }
    $g = "casos/{$c->id}/gestao/";
    ($this->ok)($g.'peca', ['titulo' => 'Petição', 'texto' => 'Texto inicial da peça.']);
    $p = (int) DB::table('jr_pecas')->where('caso_id', $c->id)->value('id');
    RascunhoDaPecaAgent::fake([['texto' => '[cliente] pagou [parte contrária 2], e não [parte contrária], como viu [pessoa] [F1].', 'fontes' => ['F1']]]);
    ($this->ok)($g."peca-ia/{$p}", ['pedido' => 'Pedir a revisão', 'colado' => 'JOSÉ ANTÔNIO FIXTURE e Jose Antonio Fixture pagaram o Banco Segundo Fixture. A esposa Zuleide Brum viu. RG 4.555.666, fone 48 9 9111 2233, mora na Rua das Acácias, 120, conta 12345-6.']); // número fictício de teste # pii-allowlist
    RascunhoDaPecaAgent::assertPrompted(fn ($x) => preg_match('/JOS|Jose|ANT[ÔO]NIO|Segundo|Zuleide|Brum|4\.555|9111|Acácias|12345/u', (string) $x->prompt) === 0 && str_contains((string) $x->prompt, '[parte contrária 2]'));
    ($this->ok)($g."peca-ver/{$p}");
    expect(($this->textos)())->toStartWith('José Antônio Fixture pagou Banco Segundo Fixture, e não Loja Primeira Fixture, como viu [completar: pessoa] [F1]');
    ($this->acao)($g."peca-aprovar/{$p}")->assertSessionHasErrors();
});

it('UC-JURG-31 · quando a IA não responde, a pessoa lê uma frase e a peça fica na versão em que estava', function () {
    ($this->ligar)('ia_peca');
    config(['juridico.ocr.provider' => 'anthropic']);
    $limite = Mockery::mock(LimiteDeIa::class);
    $limite->shouldReceive('usar')->once()->andReturnUsing(fn ($b, $o, $fn) => $fn());
    app()->instance(LimiteDeIa::class, $limite);
    $c = ($this->caso)([], 'Carla Fixture');
    $g = "casos/{$c->id}/gestao/";
    ($this->ok)($g.'peca', ['titulo' => 'Petição', 'texto' => 'Texto inicial da peça.']);
    $p = (int) DB::table('jr_pecas')->where('caso_id', $c->id)->value('id');
    RascunhoDaPecaAgent::fake(fn () => throw RateLimitedException::forProvider('anthropic', 429));
    ($this->acao)($g."peca-ia/{$p}", ['pedido' => 'Pedir a revisão do contrato', 'colado' => 'Pagou todas as parcelas.'])->assertRedirect()->assertSessionHasErrors();
    expect(session('errors')->all())->toContain(IaSemResposta::AVISO)->and(DB::table('jr_peca_versoes')->where('peca_id', $p)->count())->toBe(1);
});

it('UC-JURG-32 · cliente acompanha pelo link em palavras simples: nunca o andamento cru; link novo derruba o velho', function () {
    ($this->ligar)('portal_cliente');
    $c = ($this->caso)([], 'Rita Fixture');
    ($this->ok)("casos/{$c->id}/gestao/andamento", ['quando' => '2027-03-01', 'texto' => 'Conclusos para despacho', 'para_cliente' => 'O juiz vai ler o seu pedido.']);
    ($this->ok)("casos/{$c->id}/gestao/andamento", ['quando' => '2027-03-02', 'texto' => 'Anotação interna do escritório']);
    DB::table('jr_compromissos')->insert(['business_id' => $this->b, 'caso_id' => $c->id, 'tipo' => 'pericia', 'titulo' => 'Título interno', 'inicio' => '2027-03-20 10:00:00', 'local' => 'Rua Fictícia, 1', 'created_at' => now(), 'updated_at' => now()]);
    ($this->ok)("casos/{$c->id}/gestao/portal", ['acao' => 'gerar']);
    $velho = ($this->link)();
    $this->flushSession();
    $this->get($velho)->assertOk()->assertSee('Olá, Rita')->assertSee('O juiz vai ler')->assertSee('Rua Fictícia, 1')->assertDontSee('Conclusos')->assertDontSee('Anotação interna')->assertDontSee('Título interno')->assertHeader('Referrer-Policy', 'no-referrer');
    J::como($this, $this->u);
    ($this->ok)("casos/{$c->id}/gestao/portal", ['acao' => 'gerar']);
    $novo = ($this->link)();
    $this->get($velho)->assertNotFound();
    $this->get($novo)->assertOk();
    ($this->ligar)('portal_cliente', [], false);
    $this->get($novo)->assertNotFound();
    ($this->ligar)('portal_cliente');
    $this->travel(200)->days();
    $this->get($novo)->assertNotFound();
});

it('UC-JURG-33 · pré-cadastro pelo link: uma vez só, guardado cifrado, aceito vira cliente sem duplicar, recusado apaga tudo', function () {
    ($this->ligar)('pre_cadastro');
    $envia = function (string $nome, string $doc) {
        ($this->ok)('gestao/pre-cadastros/link');
        $l = ($this->link)();
        $this->get($l)->assertOk()->assertSee('Conte o seu caso');
        $d = ['nome' => $nome, 'celular' => '48900001111', 'documento' => $doc, 'relato' => 'Fui demitida sem receber.', 'arquivos' => [UploadedFile::fake()->create('contrato.pdf', 20, 'application/pdf')]];
        $this->from($l)->post($l, ['arquivos' => [UploadedFile::fake()->create('virus.exe', 5)]] + $d)->assertSessionHasErrors();
        $this->post($l, $d)->assertOk()->assertSee('Recebemos');
        $this->post($l, $d)->assertNotFound();

        return DB::table('jr_cadastros')->where('business_id', $this->b)->latest('id')->first();
    };
    $ja = ($this->cliente)('Lia Antiga', ['cpf_cnpj' => '529.982.247-25']); // número fictício de teste # pii-allowlist
    $x = $envia('Lia Fixture', '52998224725');
    expect($x->dados)->not->toContain('Lia')->and(($this->linhas)('gestao/pre-cadastros', 'novos')[0]['nome'])->toBe('Lia Fixture');
    $this->get("/juridico/escritorio/gestao/pre-cadastros/{$x->id}/arquivo/0")->assertOk();
    ($this->ok)("gestao/pre-cadastros/{$x->id}/aceitar");
    expect((int) DB::table('jr_cadastros')->where('id', $x->id)->value('contact_id'))->toBe($ja);
    // Aceito sai da fila de decisão, e o que a pessoa anexou continua à mão.
    expect(($this->linhas)('gestao/pre-cadastros', 'novos'))->toBeEmpty()->and(($this->linhas)('gestao/pre-cadastros', 'aceitos')[0])->toMatchArray(['nome' => 'Lia Antiga', 'arquivos' => 1, '_acoes' => ['arquivo0']]);
    $this->get("/juridico/escritorio/gestao/pre-cadastros/{$x->id}/arquivo/0")->assertOk();
    $y = $envia('Nina Fixture', '');
    $arq = json_decode($y->arquivos, true)[0]['caminho'];
    Storage::disk((string) config('juridico.disco'))->assertExists($arq);
    ($this->ok)("gestao/pre-cadastros/{$y->id}/recusar");
    Storage::disk((string) config('juridico.disco'))->assertMissing($arq);
    expect(DB::table('jr_cadastros')->where('id', $y->id)->value('arquivos'))->toBe('[]')->and(DB::table('contacts')->where('business_id', $this->b)->where('name', 'Nina Fixture')->exists())->toBeFalse();
});

it('UC-JURG-34 · correspondente entrega pelo link sem ver o caso, e as contas aceitas entram uma vez no custo', function () {
    ($this->ligar)('correspondente');
    ($this->ligar)('honorarios');
    $c = ($this->caso)([], 'Cliente Oculto');
    ($this->ok)("casos/{$c->id}/gestao/diligencia", ['correspondente' => 'Colega Fixture', 'pedido' => 'Tirar cópia das folhas 10 a 20.', 'ate' => '2027-03-15', 'valor' => 100]);
    $l = ($this->link)();
    $this->get($l)->assertOk()->assertSee('folhas 10 a 20')->assertDontSee('Cliente Oculto')->assertDontSee('Caso Fixture');
    $this->post($l, ['relato' => 'Cópia tirada.', 'despesas' => '45,90', 'arquivo' => UploadedFile::fake()->image('recibo.jpg')])->assertOk()->assertSee('Entregue');
    $this->post($l, ['relato' => 'De novo.'])->assertStatus(422);
    $id = (int) DB::table('jr_diligencias')->where('caso_id', $c->id)->value('id');
    $this->get("/juridico/escritorio/casos/{$c->id}/gestao/diligencia/{$id}/arquivo")->assertOk();
    ($this->ok)("casos/{$c->id}/gestao/diligencia-aceitar/{$id}", ['reembolsavel' => 1]);
    ($this->acao)("casos/{$c->id}/gestao/diligencia-aceitar/{$id}")->assertSessionHasErrors();
    expect(DB::table('jr_despesas')->where('caso_id', $c->id)->pluck('valor')->map(fn ($v) => (float) $v)->all())->toBe([145.9]);
    $this->get($l)->assertNotFound();
});

it('UC-JURG-35 · carteira por planilha: prévia não grava, mil processos entram sem repetir e o risco vira provisão', function () {
    $csv = "cliente;documento;numero;titulo;area;contraria;valor;risco\n";
    foreach (range(1, 1000) as $i) {
        $csv .= 'Cliente Lote '.($i % 50).';;'.jurCnj(1000 + $i).";Ação {$i};civel;Réu {$i};1.000,50;".['provavel', 'possivel', 'remoto'][$i % 3]."\n";
    }
    $csv .= "Cliente X;;123;Errado;civel;;;\n";
    $arq = fn () => UploadedFile::fake()->createWithContent('carteira.csv', $csv);
    ($this->ok)('gestao/cadastros/importar', ['arquivo' => $arq()]);
    expect(session('status.msg'))->toStartWith('Prévia, nada foi gravado: 1000 casos novos, 50 clientes novos')->toContain('1 com erro')->and(DB::table('jr_processos')->where('business_id', $this->b)->count())->toBe(0);
    ($this->ok)('gestao/cadastros/importar', ['arquivo' => $arq(), 'confirmar' => 1]);
    ($this->ok)('gestao/cadastros/importar', ['arquivo' => $arq(), 'confirmar' => 1]);
    expect(session('status.msg'))->toContain('0 casos novos')->toContain('1000 já existiam')->and(DB::table('jr_processos')->where('business_id', $this->b)->count())->toBe(1000);
    // Risco pelo CPC 25: só o provável vira provisão; o possível se divulga.
    $r = collect(($this->tela)('gestao')['blocos'])->firstWhere('id', 'risco');
    expect(collect($r['linhas'])->pluck('casos')->all())->toBe([333, 334, 333])->and($r['ajuda'])->toBe('Provisão: 333.166,50 (só o provável). A divulgar: 334.167,00 (o possível).');
});

it('UC-JURG-36 · relatório por cliente traz etapa e o que foi escrito para ele, sem anotação interna; o encerrado do período aparece', function () {
    $id = ($this->cliente)('Empresa Relatório');
    $c = ($this->caso)(['contact_id' => $id, 'titulo' => 'Ação um']);
    ($this->ok)("casos/{$c->id}/gestao/andamento", ['quando' => '2027-03-02', 'texto' => 'Interno reservado', 'para_cliente' => 'Audiência marcada.']);
    $e = ($this->caso)(['contact_id' => $id, 'titulo' => 'Ação dois']);
    $this->post("/juridico/escritorio/casos/{$e->id}/encerrar", ['resultado' => array_key_first((array) config('juridico.resultados_caso'))])->assertSessionHasNoErrors();
    ($this->ok)('gestao/relatorio', ['contact_id' => $id, 'de' => '2027-03-01', 'ate' => '2027-03-08']);
    expect(($this->textos)())->toContain('1 em andamento, 1 encerrados')->toContain('Ação um · Análise')->toContain('02/03/2027: Audiência marcada.')->toContain('Ação dois · Encerrado')->not->toContain('Interno reservado');
});

it('UC-JURG-37 · lista e busca do escritório por página: cliente depois do 500º é achado ao abrir caso, pelo nome e pelo processo', function () {
    $l = [];
    foreach (range(1, 620) as $i) {
        $l[] = ['business_id' => $this->b, 'type' => 'customer', 'name' => 'AA Cliente '.str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'mobile' => '', 'contact_status' => 'active', 'created_by' => $this->u->id, 'created_at' => now(), 'updated_at' => now()];
    }
    DB::table('contacts')->insert($l);
    $z = ($this->cliente)('Zuleica Fixture');
    $c = ($this->caso)(['contact_id' => $z]);
    ($this->ok)("casos/{$c->id}/gestao/processo", ['numero' => jurCnj(70), 'tipo' => 'principal']);
    foreach (range(1, 55) as $i) {
        ($this->caso)();
    }
    $v = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $h = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $v];
    expect($this->get('/juridico/escritorio?cliente=Zuleica', $h + ['X-Inertia-Partial-Component' => 'Juridico/Escritorio', 'X-Inertia-Partial-Data' => 'clientes'])->json('props.clientes.0.nome'))->toBe('Zuleica Fixture');
    $p = $this->get('/juridico/escritorio', $h)->json('props');
    expect($p['casos'])->toHaveCount(50)->and($p['paginacao']['paginas'])->toBe(2);
    foreach (['Zuleica', substr(jurCnj(70), 0, 12)] as $q) {
        expect(array_column($this->get('/juridico/escritorio?q='.$q, $h)->json('props.casos'), 'id'))->toBe([(int) $c->id]);
    }
});

it('UC-JURG-38 · a rotina do dia só trabalha para quem ligou, repete sem duplicar e o erro de um não para o resto', function () {
    ($this->ligar)('diario');
    ($this->ligar)('aviso_advogado');
    ($this->ligar)('honorarios', ['mensal_sozinho' => true]);
    $c = ($this->caso)();
    ($this->prazo)($c, ['dias' => 2]);
    ($this->ok)("casos/{$c->id}/gestao/contrato", ['tipo' => 'mensal', 'valor' => 500, 'dia' => 10, 'inicio' => '2027-03-01']);
    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake(['*' => Http::response('', 503)]);
    $this->artisan('juridico:escritorio');
    $this->artisan('juridico:escritorio');
    expect(($this->titulos)())->toHaveCount(1)->and($this->u->notifications()->where('type', PrazoDoEscritorio::class)->count())->toBe(1);
    ($this->ligar)('honorarios', ['mensal_sozinho' => false]);
    $this->travelTo(Carbon::parse('2027-04-02 08:00:00'));
    $this->artisan('juridico:escritorio');
    expect(($this->titulos)())->toHaveCount(1);
});

it('UC-JURG-39 · exportar o caso leva processo, partes, andamento, dinheiro e todas as versões da peça', function () {
    ($this->ligar)('honorarios');
    $c = ($this->caso)();
    ($this->ok)("casos/{$c->id}/gestao/processo", ['numero' => jurCnj(80), 'tipo' => 'principal']);
    ($this->ok)("casos/{$c->id}/gestao/parte", ['nome' => 'Réu Fixture', 'lado' => 'contraria']);
    ($this->ok)("casos/{$c->id}/gestao/contrato", ['tipo' => 'fixo', 'valor' => 300, 'parcelas' => 1, 'inicio' => '2027-03-01']);
    ($this->ok)("casos/{$c->id}/gestao/peca", ['titulo' => 'Inicial', 'texto' => 'Texto exportado da peça.']);
    $caminho = tempnam(sys_get_temp_dir(), 'jr');
    file_put_contents($caminho, $this->get("/juridico/escritorio/casos/{$c->id}/exportar")->assertOk()->streamedContent());
    $z = new ZipArchive;
    $z->open($caminho);
    $nomes = array_map(fn ($i) => $z->getNameIndex($i), range(0, $z->numFiles - 1));
    expect($nomes)->toContain('processos.csv', 'partes.csv', 'contratos.csv', 'cobrancas.csv')->and($z->getFromName('partes.csv'))->toContain('Réu Fixture')->and(collect($nomes)->contains(fn ($n) => str_ends_with($n, '-inicial-v1.txt')))->toBeTrue();
    unlink($caminho);
});

it('UC-JURG-40 · "Novo caso" da lista também confere o conflito, quando a função está ligada', function () {
    ($this->ok)('gestao/casos', ['contact_id' => ($this->cliente)('Alfa Fixture'), 'titulo' => 'Cobrança', 'area' => 'civel', 'contraria' => 'Beta Fixture']);
    $b = ($this->cliente)('BETA  Fixture');
    $d = ['contact_id' => $b, 'beneficio_alvo' => array_key_first((array) config('juridico.beneficios_alvo'))];
    $n = fn () => Caso::query()->where('contact_id', $b)->count();
    $this->from('/juridico/escritorio')->post('/juridico/escritorio/casos', $d)->assertSessionHasNoErrors();
    expect($n())->toBe(1);
    ($this->ligar)('conflito');
    $this->from('/juridico/escritorio')->post('/juridico/escritorio/casos', $d)->assertSessionHasErrors('ciente');
    expect($n())->toBe(1)->and(session('errors')->first('ciente'))->toContain('parte contrária')->not->toContain('Cobrança');
    $this->from('/juridico/escritorio')->post('/juridico/escritorio/casos', $d + ['ciente' => true])->assertSessionHasNoErrors();
    expect($n())->toBe(2);
});

it('UC-JURG-41 · quem saiu não recebe prazo nem aviso, mesmo sendo o substituto de alguém', function () {
    $w = $this->usuarioComPermissoes([JUR::PERMISSAO], $this->t98);
    J::advogado($w, '40003');
    $c = ($this->caso)(['advogado_id' => $this->advV->id]);
    ($this->ok)('gestao/equipe/ausencias', ['user_id' => $this->v->id, 'substituto_id' => $w->id, 'de' => '2027-03-01', 'ate' => '2027-03-31']);
    expect((int) ($this->prazo)($c)->responsavel_id)->toBe((int) $w->id);
    ($this->ok)('gestao/equipe/saida', ['sai' => $w->id, 'entra' => $this->u->id]);
    expect((int) ($this->prazo)($c)->responsavel_id)->toBe((int) $this->u->id)->and((int) DB::table('jr_ausencias')->where('user_id', $this->v->id)->value('substituto_id'))->toBe((int) $this->u->id);
    // Acesso cortado em Usuários, sem passar pela saída: o prazo fica com quem estava.
    DB::table('jr_ausencias')->where('user_id', $this->v->id)->update(['substituto_id' => $w->id]);
    expect((int) ($this->prazo)($c)->responsavel_id)->toBe((int) $this->v->id);
});

it('UC-JURG-42 · estagiário na equipe do caso não cumpre prazo nem encerra aquele caso, e nos outros continua como era', function () {
    $c = ($this->caso)();
    $outro = ($this->caso)(['advogado_id' => $this->advV->id]);
    [$p, $q] = [($this->prazo)($c), ($this->prazo)($outro)];
    ($this->ok)("casos/{$c->id}/gestao/equipe", ['user_id' => $this->v->id, 'papel' => 'estagiario']);
    J::como($this, $this->v);
    foreach (['cumprir', 'cancelar', 'conferir', 'passar'] as $a) {
        ($this->acao)("gestao/prazos/{$p->id}/{$a}", ['motivo' => 'motivo qualquer', 'user_id' => $this->u->id])->assertForbidden();
    }
    $this->post("/juridico/casos/{$c->id}/prazos/{$p->id}/cumprir")->assertForbidden();
    $this->post("/juridico/escritorio/casos/{$c->id}/encerrar", ['resultado' => array_key_first((array) config('juridico.resultados_caso'))])->assertForbidden();
    expect(($this->linhas)("casos/{$c->id}/gestao?parte=prazos", 'prazos')[0]['_acoes'])->toBe([])->and($c->refresh()->situacao)->not->toBe('encerrado');
    ($this->ok)("gestao/prazos/{$q->id}/cumprir", ['protocolo' => 'P-1']);
    expect($q->refresh()->protocolo)->toBe('P-1');
});

it('UC-JURG-43 · caso não vai para quem está na barreira do cliente', function () {
    $c = ($this->caso)(['advogado_id' => $this->advV->id]);
    $p = ($this->prazo)($c, [], $this->u);
    ($this->ok)('gestao/equipe/barreiras', ['contact_id' => $c->contact_id, 'pessoas' => [$this->u->id], 'motivo' => 'Parente da parte']);
    // Quem administra é outra pessoa: a de sempre está na barreira.
    $g = $this->usuarioComPermissoes([JUR::PERMISSAO, EquipeDoEscritorio::GESTOR], $this->t98);
    J::como($this, $g);
    ($this->acao)('gestao/equipe/saida', ['sai' => $this->v->id, 'entra' => $this->u->id])->assertSessionHasErrors();
    ($this->acao)("casos/{$c->id}/gestao/equipe", ['user_id' => $this->u->id, 'papel' => 'responsavel'])->assertSessionHasErrors();
    ($this->acao)("gestao/prazos/{$p->id}/passar", ['user_id' => $this->u->id])->assertSessionHasErrors();
    expect((int) $c->refresh()->advogado_id)->toBe((int) $this->advV->id)->and((int) DB::table('users')->where('id', $this->v->id)->value('allow_login'))->toBe(1);
});

it('UC-JURG-44 · clique repetido em hora, despesa e dinheiro do cliente grava uma vez, e o errado se corrige sem apagar', function () {
    ($this->ligar)('honorarios');
    ($this->ligar)('dinheiro_do_cliente');
    $c = ($this->caso)();
    $u = "casos/{$c->id}/gestao/";
    foreach (range(1, 6) as $i) {
        ($this->ok)($u.'hora', ['dia' => '2027-03-05', 'minutos' => 60, 'o_que' => 'Estudo', 'cobravel' => 1, '_chave' => 'a1']);
        ($this->ok)($u.'despesa', ['descricao' => 'Cópias', 'valor' => 40, 'dia' => '2027-03-05', 'reembolsavel' => 0]);
        ($this->ok)($u.'custodia', ['tipo' => 'entrada', 'valor' => 500, 'dia' => '2027-03-05', 'descricao' => 'Alvará', '_chave' => 'c1']);
    }
    // Outra abertura do formulário é outro lançamento.
    ($this->ok)($u.'hora', ['dia' => '2027-03-05', 'minutos' => 60, 'o_que' => 'Estudo', 'cobravel' => 1, '_chave' => 'a2']);
    $h = DB::table('jr_horas')->where('caso_id', $c->id)->pluck('id');
    $e = (int) DB::table('jr_custodia')->where('caso_id', $c->id)->value('id');
    expect($h)->toHaveCount(2)->and(DB::table('jr_despesas')->where('caso_id', $c->id)->count())->toBe(1)->and(DB::table('jr_custodia')->where('caso_id', $c->id)->count())->toBe(1);
    ($this->acao)($u."hora-tirar/{$h[0]}", ['motivo' => ''])->assertSessionHasErrors();
    ($this->ok)($u."hora-tirar/{$h[0]}", ['motivo' => 'Lançada duas vezes']);
    ($this->ok)($u.'despesa-tirar/'.DB::table('jr_despesas')->where('caso_id', $c->id)->value('id'), ['motivo' => 'Era de outro caso']);
    $r = app(HonorariosDoCaso::class)->resultados($this->b, [(int) $c->id])[(int) $c->id];
    expect($r['horas'])->toEqual(1)->and($r['despesas'])->toEqual(0);
    // Dinheiro do cliente: a linha contrária zera, uma vez só, e a entrada já repassada não se estorna.
    ($this->ok)($u.'custodia', ['tipo' => 'repasse', 'valor' => 200, 'dia' => '2027-03-06', 'descricao' => 'Transferência']);
    ($this->acao)($u."custodia-estornar/{$e}", ['motivo' => 'Valor errado'])->assertSessionHasErrors();
    $s = (int) DB::table('jr_custodia')->where('caso_id', $c->id)->where('tipo', 'repasse')->value('id');
    ($this->ok)($u."custodia-estornar/{$s}", ['motivo' => 'Não foi feito']);
    ($this->acao)($u."custodia-estornar/{$s}", ['motivo' => 'Não foi feito mesmo'])->assertSessionHasErrors();
    ($this->ok)($u."custodia-estornar/{$e}", ['motivo' => 'Valor errado']);
    expect(app(HonorariosDoCaso::class)->saldoDoCliente((int) $c->id))->toEqual(0)->and(DB::table('jr_custodia')->where('caso_id', $c->id)->count())->toBe(4);
    ($this->ok)($u.'prestacao');
    expect(($this->textos)())->toContain('Estorno de 05/03/2027')->toContain('Saldo: 0,00');
});

it('UC-JURG-45 · honorário cancelado no Financeiro não gasta o limite do êxito, e hora ou despesa volta a poder ser cobrada', function () {
    ($this->ligar)('honorarios');
    $c = ($this->caso)();
    $u = "casos/{$c->id}/gestao/";
    ($this->ok)($u.'contrato', ['tipo' => 'exito', 'percentual' => 30, 'teto' => 300, 'inicio' => '2027-01-01']);
    ($this->ok)($u.'exito', ['recebido' => 1000, 'dia' => '2027-03-01']);
    ($this->acao)($u.'exito', ['recebido' => 500, 'dia' => '2027-03-02'])->assertSessionHasErrors();
    app(Modules\Financeiro\Contracts\CancelaTituloDaOrigem::class)->cancelarDaOrigem($this->b, HonorariosDoCaso::ORIGEM, (int) DB::table('jr_cobrancas')->where('caso_id', $c->id)->value('id'), 'lançado errado', (int) $this->u->id);
    ($this->ok)($u.'exito', ['recebido' => 1000, 'dia' => '2027-03-01']);
    ($this->acao)($u.'exito', ['recebido' => 1000, 'dia' => '2027-03-01'])->assertSessionHasErrors();
    expect(($this->titulos)()->where('status', 'aberto')->pluck('valor_total')->map(fn ($v) => (float) $v)->all())->toBe([300.0]);
    ($this->ok)($u.'despesa', ['descricao' => 'Custas', 'valor' => 80, 'dia' => '2027-03-05', 'reembolsavel' => 1]);
    ($this->ok)($u.'cobrar-despesas', ['vence' => '2027-03-20']);
    app(Modules\Financeiro\Contracts\CancelaTituloDaOrigem::class)->cancelarDaOrigem($this->b, HonorariosDoCaso::ORIGEM, (int) DB::table('jr_cobrancas')->where('caso_id', $c->id)->where('tipo', 'despesa')->value('id'), 'data errada', (int) $this->u->id);
    ($this->ok)($u.'cobrar-despesas', ['vence' => '2027-03-25']);
    expect(DB::table('jr_cobrancas')->where('caso_id', $c->id)->where('tipo', 'despesa')->count())->toBe(2);
});

it('UC-JURG-46 · prazo criminal corre em dias corridos, com a pausa do fim do ano e as exceções, e prazo em dobro dobra', function () {
    $calc = app(Modules\Juridico\Services\CalculadoraDePrazo::class);
    $v = fn (string $i, int $d, string $t) => $calc->vencimento(\Carbon\CarbonImmutable::parse($i), $d, $t)->toDateString();
    // Intimação na sexta, 5/3/2027: começa na segunda (Súmula 310) e cinco dias corridos vencem na sexta.
    expect($v('2027-03-05', 5, 'penais'))->toBe('2027-03-12')
        // Venceria no domingo, 14/3: passa para a segunda.
        ->and($v('2027-03-09', 5, 'penais'))->toBe('2027-03-15')
        // De 20/12 a 20/01 não corre: 17, 18 e 19/12 contam, segue em 21 e 22/01 e, sendo sábado, vence na segunda.
        ->and($v('2027-12-16', 5, 'penais'))->toBe('2028-01-24')
        ->and($v('2027-12-16', 5, 'penais_ja'))->toBe('2027-12-21');
    $c = ($this->caso)();
    ($this->ok)("casos/{$c->id}/gestao/prazo", ['tipo' => 'processual', 'descricao' => 'Contestação da Fazenda', 'inicio' => '2027-03-08', 'dias' => 15, 'em_dobro' => 1]);
    $p = Modules\Juridico\Entities\Prazo::query()->where('caso_id', $c->id)->latest('id')->first();
    expect((int) $p->dias)->toBe(30)->and($p->descricao)->toContain('em dobro');
});

it('UC-JURG-47 · com unidades, o caso novo nasce na unidade de quem abre, e pedido torto não derruba a tela', function () {
    ($this->ligar)('unidades');
    ($this->ok)('gestao/equipe/unidades', ['nome' => 'Cível']);
    $un = (int) DB::table('jr_unidades')->where('business_id', $this->b)->value('id');
    ($this->ok)("gestao/equipe/unidades/{$un}/pessoas", ['pessoas' => [$this->v->id]]);
    ($this->ok)('gestao/casos', ['contact_id' => $k = ($this->cliente)('Do gestor'), 'titulo' => 'A', 'area' => 'civel', 'unidade_id' => $un]);
    J::como($this, $this->v);
    ($this->ok)('gestao/casos', ['contact_id' => $k2 = ($this->cliente)('Da unidade'), 'titulo' => 'B', 'area' => 'civel']);
    $this->post('/juridico/escritorio/casos', ['contact_id' => $k3 = ($this->cliente)('Pela lista'), 'beneficio_alvo' => array_key_first((array) config('juridico.beneficios_alvo'))])->assertSessionHasNoErrors();
    expect(Caso::query()->whereIn('contact_id', [$k, $k2, $k3])->pluck('unidade_id')->map(fn ($i) => (int) $i)->unique()->all())->toBe([$un]);
    J::como($this, $this->u);
    ($this->acao)('gestao/relatorio', ['contact_id' => $k, 'de' => ['a'], 'ate' => ['b']])->assertSessionHasErrors();
    ($this->acao)('gestao/cadastros/feriados', ['dia' => ['a'], 'ate' => '2027-03-10', 'nome' => ['x']])->assertSessionHasErrors();
});

it('UC-JURG-48 · o mesmo prazo enviado duas vezes seguidas entra uma vez, e no Financeiro o honorário aparece com o nome do cliente', function () {
    ($this->ligar)('honorarios');
    $c = ($this->caso)([], 'Cliente Fixture Prazo');
    $d = ['tipo' => 'processual', 'descricao' => 'Réplica', 'inicio' => '2027-03-08', 'dias' => 15];
    ($this->ok)("casos/{$c->id}/gestao/prazo", $d);
    ($this->ok)("casos/{$c->id}/gestao/prazo", $d);
    $n = fn () => Modules\Juridico\Entities\Prazo::query()->where('caso_id', $c->id)->count();
    expect($n())->toBe(1);
    ($this->ok)("casos/{$c->id}/gestao/prazo", ['dias' => 5] + $d);
    expect($n())->toBe(2);
    ($this->ok)("casos/{$c->id}/gestao/contrato", ['tipo' => 'fixo', 'valor' => 100, 'parcelas' => 1, 'inicio' => '2027-03-10']);
    $t = ($this->titulos)()->last();
    expect($t->cliente_descricao)->toBe('Cliente Fixture Prazo')->and((string) json_decode($t->metadata, true)['descricao'])->not->toBe('')->not->toBe('Cliente Fixture Prazo');
});

it('UC-JURG-49 · no caso do escritório, contrato e petição falam de cliente e da ação certa; o da associação não muda', function () {
    $c = ($this->caso)(['area' => 'civel'], 'Cliente Fixture Peça');
    $m = Modules\Juridico\Services\ModelosJuridicos::class;
    expect(array_keys($m::para($c)))->toBe(['procuracao', 'contrato_honorarios', 'peticao_geral'])
        ->and(json_encode($m::para($c), JSON_UNESCAPED_UNICODE))->not->toContain('associado')->not->toContain('INSS')
        ->and($m::poderesPadrao($c))->not->toContain('INSS');
    $texto = fn (string $modelo) => (string) Modules\Juridico\Entities\Documento::query()->where('caso_id', $c->id)->where('modelo', $modelo)->latest('id')->value('texto');
    $this->post("/juridico/casos/{$c->id}/documentos", ['modelo' => 'contrato_honorarios', 'campos' => ['outorgante_nome' => 'Cliente Fixture Peça', 'outorgante_qualificacao' => 'brasileira', 'objeto' => 'ação de cobrança', 'honorarios' => 'como combinado', 'cidade' => 'Tubarão']])->assertSessionHasNoErrors();
    expect($texto('contrato_honorarios'))->not->toContain('ASSOCIAÇÃO')->toContain('CLÁUSULA 4 — FORO')->not->toContain('CLÁUSULA 5')->not->toContain("\n\n\n");
    $p = ['juizo' => 'Vara Cível', 'autor_nome' => 'Cliente Fixture Peça', 'autor_qualificacao' => 'brasileira', 'acao' => 'Ação de cobrança', 'reu' => 'Construtora Fixture, com endereço na Rua Fictícia', 'fatos' => 'f', 'direito' => 'd', 'provas' => 'p', 'pedidos' => 'x', 'valor_causa' => 'mil reais', 'cidade' => 'Tubarão'];
    $this->post("/juridico/casos/{$c->id}/documentos", ['modelo' => 'peticao_geral', 'campos' => $p])->assertSessionHasNoErrors();
    expect($texto('peticao_geral'))->toContain('vem propor AÇÃO DE COBRANÇA em face de Construtora Fixture')->not->toContain('SEGURO SOCIAL');
    $this->post("/juridico/casos/{$c->id}/documentos", ['modelo' => 'recurso_crps', 'campos' => ['cidade' => 'x']])->assertSessionHasErrors('modelo');
    // Previdenciário no escritório segue com as peças do INSS, agora com "cliente".
    $prev = ($this->caso)(['area' => 'previdenciario']);
    expect($m::para($prev))->toHaveKeys(['requerimento_inss', 'recurso_crps', 'peticao_inicial'])->and($m::para($prev)['peticao_inicial']['autor_nome'])->toBe('Nome completo do cliente (autor)');
    $assoc = (new Caso)->forceFill(['origem' => Caso::ORIGEM_ASSOCIACAO]);
    expect($m::para($assoc))->toBe(array_diff_key($m::CAMPOS, ['peticao_geral' => 1]))->and($m::poderesPadrao($assoc))->toBe($m::PODERES_PADRAO);
});

it('UC-JURG-50 · o conflito vê cliente sem caso e quem espera resposta, e o aviso não sai como se estivesse tudo certo', function () {
    ($this->ligar)('pre_cadastro');
    $confere = function (string $contraria, ?string $doc = null) {
        ($this->ok)('gestao/conflito', ['cliente' => 'Quem Chegou Agora', 'contraria' => $contraria, 'documento_contraria' => $doc]);

        return session('status');
    };
    $livre = $confere('Dora Fixture Sá');
    expect($livre['msg'])->toContain('Nada encontrado')->and($livre['aviso'])->toBeFalse()->and(session('juridico_textos'))->toBeNull();
    // Mandou o pré-cadastro: o sigilo já vale, antes de alguém aceitar.
    ($this->ok)('gestao/pre-cadastros/link');
    $this->post(($this->link)(), ['nome' => 'Dora Fixture  Sá', 'celular' => '48900001111', 'documento' => '52998224725', 'relato' => 'Quero saber dos meus direitos.'])->assertOk(); // número fictício de teste # pii-allowlist
    expect($confere('dora fixture sa')['msg'])->toContain('espera resposta em Pré-cadastros');
    // Um pré-cadastro que não abre não derruba a conferência.
    $link = parse_url(app(\Modules\Juridico\Services\Escritorio\LinksDoEscritorio::class)->gerar($this->b, 'cadastro', null, 15, (int) $this->u->id), PHP_URL_PATH);
    $this->post($link, ['nome' => 'Caio Fixture', 'celular' => '48900002222', 'documento' => '', 'relato' => 'Quero marcar uma conversa.'])->assertOk(); // número fictício de teste # pii-allowlist
    $ruim = DB::table('jr_cadastros')->where('business_id', $this->b)->max('id');
    DB::table('jr_cadastros')->where('id', $ruim)->update(['dados' => 'não abre']);
    expect($confere('Dora  Fixture Sá')['msg'])->toContain('espera resposta em Pré-cadastros');
    DB::table('jr_cadastros')->where('id', $ruim)->delete();
    // Aceita, vira cliente e ainda não tem caso.
    ($this->ok)('gestao/pre-cadastros/'.DB::table('jr_cadastros')->where('business_id', $this->b)->value('id').'/aceitar');
    foreach ([['DORA FIXTURE SA', null], ['D. F. Sá', '529.982.247-25']] as [$nome, $doc]) { // número fictício de teste # pii-allowlist
        $s = $confere($nome, $doc);
        expect($s['msg'])->toContain('ainda sem caso')->and($s['aviso'])->toBeTrue()->and(session('juridico_textos.0.tom'))->toBe('warning');
    }
    // A tela recebe o aviso como aviso, e o texto fica nela.
    $v = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $confere('Dora Fixture Sá');
    $p = $this->get('/juridico/escritorio/gestao', ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $v])->assertOk()->json('props');
    $this->flushHeaders();
    expect($p['flash']['success'])->toBeNull()->and($p['flash']['warning'])->toContain('ainda sem caso')->and($p['flash']['id'])->not->toBeEmpty()
        ->and(collect($p['tela']['blocos'])->firstWhere('tom', 'warning')['titulo'])->toBe('Possível conflito de interesse');
    // Abrir caso contra ela pede a conferência; a empresa vizinha não entra na conta.
    ($this->acao)('gestao/casos', ['contact_id' => ($this->cliente)('Outra Fixture'), 'titulo' => 'Ação', 'area' => 'civel', 'contraria' => 'Dora Fixture Sá'])->assertSessionHasErrors();
    DB::table('contacts')->insert(['business_id' => (int) $this->t99->id, 'type' => 'customer', 'name' => 'Vizinha Fixture', 'mobile' => '', 'contact_status' => 'active', 'created_by' => $this->u->id, 'created_at' => now(), 'updated_at' => now()]);
    expect($confere('Vizinha Fixture')['msg'])->toContain('Nada encontrado');
});

it('UC-JURG-50 · aceitar quem é parte contrária em outro caso cadastra e avisa', function () {
    ($this->ligar)('pre_cadastro');
    ($this->ok)('gestao/casos', ['contact_id' => ($this->cliente)('Alfa Fixture'), 'titulo' => 'Cobrança', 'area' => 'civel', 'contraria' => 'Beta Fixture']);
    ($this->ok)('gestao/pre-cadastros/link');
    $this->post(($this->link)(), ['nome' => 'Beta Fixture', 'celular' => '48900001111', 'relato' => 'Recebi uma cobrança e quero me defender.'])->assertOk();
    ($this->ok)('gestao/pre-cadastros/'.DB::table('jr_cadastros')->where('business_id', $this->b)->value('id').'/aceitar');
    expect(session('status'))->toMatchArray(['aviso' => true])->and(session('status.msg'))->toContain('parte contrária em outro caso')->not->toContain('Cobrança');
});

it('UC-JURG-51 · nova versão parte do texto anterior, e o do vizinho não abre', function () {
    $c = ($this->caso)();
    ($this->ok)("casos/{$c->id}/gestao/peca", ['titulo' => 'Inicial', 'texto' => 'Primeiro texto Fixture']);
    $p = (int) DB::table('jr_pecas')->where('caso_id', $c->id)->value('id');
    ($this->ok)("casos/{$c->id}/gestao/peca-versao/{$p}", ['texto' => 'Segundo texto Fixture']);
    $url = "/juridico/escritorio/casos/{$c->id}/gestao/peca-texto/{$p}";
    $this->getJson($url)->assertOk()->assertExactJson(['valor' => 'Segundo texto Fixture']);
    $acao = collect(collect(($this->tela)("casos/{$c->id}/gestao?parte=pecas")['blocos'])->firstWhere('id', 'pecas')['acoes'])->firstWhere('chave', 'versao');
    expect(str_replace('{id}', (string) $p, $acao['campos'][0]['carrega']))->toBe($url);
    $this->getJson('/juridico/escritorio/casos/'.($this->caso)()->id."/gestao/peca-texto/{$p}")->assertNotFound();
    $w = $this->usuarioComPermissoes([JUR::PERMISSAO, EquipeDoEscritorio::GESTOR], $this->t99);
    J::como($this, $w);
    J::advogado($w, '40009');
    $this->getJson($url)->assertNotFound();
});

it('UC-JURG-51 · procuração e contrato vêm com o nome do cliente, e o CNIS só aparece no caso previdenciário', function () {
    $v = (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $props = function (Caso $c) use ($v) {
        $r = $this->get("/juridico/escritorio/casos/{$c->id}", ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => $v])->assertOk()->json('props');
        $this->flushHeaders();

        return $r;
    };
    $p = $props(($this->caso)([], 'Dora Fixture'));
    $m = collect($p['modelos'])->keyBy('valor');
    expect($p['caso']['previdenciario'])->toBeFalse()->and($m['procuracao']['sugestao']['outorgante_nome'])->toBe('Dora Fixture')->and($m['contrato_honorarios']['sugestao']['outorgante_nome'])->toBe('Dora Fixture');
    expect($props(($this->caso)(['area' => 'previdenciario']))['caso']['previdenciario'])->toBeTrue();
});

it('US-FIN-102 · conserto do filtro por loja', function (string $tipo) {
    ($this->ligar)('honorarios');
    $c = ($this->caso)([], 'Cliente Fixture');
    $h = app(HonorariosDoCaso::class);
    $h->contratar($c, ['tipo' => 'fixo', 'valor' => 900, 'parcelas' => 3, 'inicio' => Carbon::parse('2027-01-10')], $this->u);
    $u = "casos/{$c->id}/gestao";
    $numeros = fn (string $url) => collect(($this->tela)($url)['blocos'])->where('tipo', 'numeros')->flatMap(fn ($b) => array_column($b['itens'], 'valor', 'rotulo'))->all();
    $abas = fn () => json_encode(($this->tela)('gestao')['abas'] ?? ($this->tela)('gestao'), JSON_UNESCAPED_UNICODE);
    $antes = [($this->linhas)('gestao/dinheiro', 'vencidas')->pluck('valor')->all(), $numeros($u.'?parte=dinheiro')['A receber'], ($this->linhas)($u.'?parte=dinheiro', 'cobrancas')->count()];
    expect($antes)->toEqual([[300, 300], 900, 3])->and($abas())->toContain('Dinheiro');

    $p = Tests\Support\PessoaLimitada::limitar($this->usuarioComPermissoes([JUR::PERMISSAO, EquipeDoEscritorio::GESTOR], $this->t98), $tipo);
    J::como($this, $p);
    $this->get('/juridico/escritorio/gestao/dinheiro')->assertForbidden();
    ($this->acao)('gestao/dinheiro/mes', ['mes' => '2027-03-01'])->assertForbidden();
    // O caso é a tela de trabalho: as cobranças dele aparecem e são recebidas ali. Os totais e a tela Dinheiro, não.
    $acoes = fn () => ($this->linhas)($u.'?parte=dinheiro', 'cobrancas')->pluck('_acoes')->all();
    expect($numeros($u.'?parte=dinheiro'))->not->toHaveKey('A receber')->and($acoes())->toBe([[], [], []])->and($abas())->not->toContain('Dinheiro');
    $id = (int) DB::table('jr_cobrancas')->where('caso_id', $c->id)->orderBy('vence_em')->value('id');
    $receber = fn (int $qual, float $v = 100) => ($this->acao)($u.'/cobranca-receber/'.$qual, ['valor' => $v, 'meio' => 'pix']);
    $receber($id)->assertForbidden(); // sem a permissão de receber do Financeiro
    $p->givePermissionTo(Spatie\Permission\Models\Permission::findOrCreate('financeiro.contas_receber.baixar', 'web'));
    J::como($this, App\User::findOrFail($p->id));
    expect($acoes())->toBe(array_fill(0, 3, ['cobranca-receber']));
    $receber($id)->assertSessionHasNoErrors();
    $receber(DB::table('jr_cobrancas')->max('id') + 1)->assertSessionHasErrors();
    expect(($this->titulos)()->pluck('valor_aberto')->map(fn ($v) => (float) $v)->sort()->values()->all())->toBe([200.0, 300.0, 300.0]);
    $receber($id, 200)->assertSessionHasNoErrors();
    expect($acoes())->toBe([[], ['cobranca-receber'], ['cobranca-receber']]);
})->with(Tests\Support\PessoaLimitada::TIPOS);
