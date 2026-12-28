<?php

declare(strict_types=1);
// Cobre UC-VLOJ-798 e UC-VLOJ-799 (salvar as Configurações da empresa não mexe nas regras da loja, e número gravado em texto é lido).

use App\Services\Loja\Condicional;
use App\Services\Loja\PedidosDaLoja;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;

uses(DatabaseTransactions::class);

beforeEach(function () {
    CaixaDaLoja::semRede();
    config(['feature-flags.forced_on' => 'useV2ConfiguracoesEmpresa']);
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    $this->viz = (int) $this->seededSupportClientTenant()->id;
    $this->regras = app(RegrasDaLoja::class);
    $this->gravado = fn (int $biz): array => (array) json_decode((string) DB::table('business')->where('id', $biz)->value('common_settings'), true);
    $this->linha = fn (string $chave): array => collect($this->get('/loja/regras')->assertOk()->viewData('page')['props']['grupos'])
        ->flatMap(fn ($g) => $g['regras'])->firstWhere('chave', $chave);
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(['business_settings.access'], $this->empresa));
});

/** O que o navegador faz com o corpo que a tela devolve: tudo vira texto, e lista vazia some. */
function crEmTexto(array $corpo): array
{
    $saida = [];
    foreach ($corpo as $k => $v) {
        $v = match (true) {
            is_array($v) => crEmTexto($v), is_bool($v) => $v ? '1' : '0', default => (string) $v,
        };
        if ($v !== []) {
            $saida[$k] = $v;
        }
    }

    return $saida;
}

it('UC-VLOJ-798 · salvar as Configurações da empresa não muda regra nenhuma da loja, nem com a tela aberta desde antes', function () {
    DB::table('business')->where('id', $this->biz)->update(['common_settings' => json_encode(['default_datatable_page_entries' => '25', 'devolucao_troca_dias' => 30, 'gestao' => ['painel' => true]])]);
    foreach (['condicional' => 7, 'reserva_com_sinal' => 5, 'fidelidade_por_nivel' => 12, 'crediario_juros_mes_pct' => 2.5, 'cupom' => true] as $regra => $valor) {
        $this->regras->definir($this->biz, $regra, $valor);
        $this->regras->definir($this->viz, $regra, $valor);
    }
    $vizinha = ($this->gravado)($this->viz);
    $corpo = $this->get('/business/settings')->assertOk()->viewData('page')['props']['corpo'];

    // Com a tela aberta, alguém liga uma, desliga outra e muda um número em Regras da loja.
    $this->regras->definir($this->biz, 'leve_pague', true);
    $this->regras->definir($this->biz, 'cupom', null);
    $this->regras->definir($this->biz, 'condicional', 10);
    $antes = ($this->gravado)($this->biz);

    $corpo['common_settings']['default_datatable_page_entries'] = '50';
    $this->post('/business/update', crEmTexto($corpo))->assertSessionHas('status.success', 1);

    // Igual em valor e em tipo, chave a chave; só mudou o que a tela edita.
    $depois = ($this->gravado)($this->biz);
    expect($depois['regras_da_loja'])->toBe($antes['regras_da_loja'])
        ->and($depois['regras_da_loja']['condicional'])->toBe(10)
        ->and($depois['devolucao_troca_dias'])->toBe(30)->and($depois['gestao'])->toBe(['painel' => true])
        ->and($depois['default_datatable_page_entries'])->toBe('50')
        ->and(($this->gravado)($this->viz))->toBe($vizinha)
        ->and(($this->linha)('condicional')['valor'])->toBe(10);
});

it('UC-VLOJ-799 · a empresa que já ficou com as regras em texto volta a ler o número certo, sem regravar nada', function () {
    $texto = ['condicional' => '7', 'reserva_com_sinal' => '5', 'fidelidade_por_nivel' => '12', 'reposicao_do_salao' => '3', 'qualidade_no_recebimento' => '20',
        'crediario_juros_mes_pct' => '2.5', 'crediario_multa_pct' => '1', 'cupom' => '1', 'leve_pague' => '0'];
    DB::table('business')->where('id', $this->biz)->update(['common_settings' => json_encode(['regras_da_loja' => $texto])]);
    DB::table('business')->where('id', $this->viz)->update(['common_settings' => null]);

    expect($this->regras->todas($this->biz))->toBe(['condicional' => 7, 'reserva_com_sinal' => 5, 'fidelidade_por_nivel' => 12, 'reposicao_do_salao' => 3,
        'qualidade_no_recebimento' => 20, 'crediario_juros_mes_pct' => 2.5, 'crediario_multa_pct' => 1, 'cupom' => true, 'leve_pague' => 0])
        ->and($this->regras->ligada($this->biz, 'leve_pague'))->toBeFalse()
        ->and($this->regras->todas($this->viz))->toBe([]);
    foreach (['condicional' => 7, 'reserva_com_sinal' => 5, 'fidelidade_por_nivel' => 12, 'reposicao_do_salao' => 3, 'qualidade_no_recebimento' => 20, 'crediario_juros_mes_pct' => 2.5, 'crediario_multa_pct' => 1] as $chave => $numero) {
        expect(($this->linha)($chave)['valor'])->toBe($numero);
    }
    // Hoje + 7 e hoje + 5 (antes: 3 dias nas duas, o padrão de quem não escolheu).
    expect(app(Condicional::class)->prazoPadrao($this->biz))->toBe(7)
        ->and(app(PedidosDaLoja::class)->prazoPadrao($this->biz))->toBe(today()->addDays(5)->toDateString())
        ->and(($this->gravado)($this->biz)['regras_da_loja'])->toBe($texto);

    // O Desfazer volta: o "depois" do histórico é 7, e o gravado em texto agora é lido como 7.
    $this->regras->definir($this->biz, 'cupom', null);
    $this->regras->definir($this->biz, 'cupom', true);
    $g = ($this->gravado)($this->biz);
    DB::table('business')->where('id', $this->biz)->update(['common_settings' => json_encode(['regras_da_loja' => ['cupom' => '1'] + $g['regras_da_loja']])]);
    $h = $this->get('/loja/regras')->viewData('page')['props']['historico'];
    expect($h[0]['desfaz'])->toBeTrue();
    $this->postJson('/loja/regras/desfazer', ['id' => $h[0]['id']])->assertOk();
    expect($this->regras->ligada($this->biz, 'cupom'))->toBeFalse();
});
