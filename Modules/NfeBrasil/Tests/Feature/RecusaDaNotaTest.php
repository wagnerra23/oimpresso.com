<?php

declare(strict_types=1);

// Contrato: resources/js/Pages/Sells/Show.casos.md (UC-VSHOW-45) e resources/js/Pages/Fiscal/Nfe.casos.md (UC-FNFE-148).

use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\NfeBrasil\Exceptions\AliquotaInternaNaoCadastradaException;
use Modules\NfeBrasil\Exceptions\NcmObrigatorioException;
use Modules\NfeBrasil\Exceptions\TributacaoNaoConfiguradaException;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Support\OndeResolver;
use Modules\NfeBrasil\Support\RecusaDaNota;
use Tests\Support\EstoqueFixture;

/** Tenant fictício 98 (ADR 0358). Nada é transmitido. */
uses(Tests\TestCase::class, DatabaseTransactions::class);

function rdnVenda(int $cliente = 5): Transaction
{
    return (new Transaction())->forceFill(['id' => 71, 'business_id' => 98, 'contact_id' => $cliente, 'invoice_no' => 'V-71']);
}

it('UC-VSHOW-45 · cada recusa do sistema diz o que falta, sem número de empresa nem palavra de programa, e leva à tela que resolve', function (Throwable $e, string $erro, string $texto, ?string $url) {
    // A recusa da loja lê o nome dela; o banco em memória nasce sem a tabela.
    if (! Schema::hasTable('business_locations')) {
        Schema::create('business_locations', function ($t) {
            $t->id();
            $t->integer('business_id');
            $t->string('name')->nullable();
        });
    }
    $r = RecusaDaNota::doSistema($e, rdnVenda());
    expect($r['error'])->toBe($erro)->and($r['message'])->toContain($texto)->and($r['acao']['url'])->toBe($url)->and($r['acao']['label'])->not->toBe('')
        ->and($r['message'])->not->toMatch('/Business|Transaction|fiscal_rule|contador|suporte|\bbiz\b|\/nfe-brasil|Exception/i');
})->with([
    'sem certificado' => [fn () => new RuntimeException('Business 98 não tem certificado A1 ativo. Envie o certificado em /nfe-brasil/configuracao/certificado.'), 'certificado_indisponivel', 'Envie o certificado A1', '/fiscal/config?tab=cert'],
    'certificado vencido' => [fn () => new InvalidArgumentException('Certificado expirado em 2026-12-01.'), 'certificado_indisponivel', 'venceu', '/fiscal/config?tab=cert'],
    'loja sem certificado' => [fn () => new RuntimeException('A loja Centro não tem certificado A1, e o da empresa é de outro CNPJ. Envie o certificado dela antes de emitir.'), 'loja_sem_certificado', 'A loja Centro', '/fiscal/config?tab=ambiente#lojas'],
    'loja não cadastrada' => [fn () => new RuntimeException('Local 999999 tem CNPJ próprio e não está cadastrado como emissor. Cadastre antes de emitir por ele.'), 'loja_incompleta', 'ainda não foi cadastrada para emitir', '/fiscal/config?tab=ambiente#lojas'],
    'loja incompleta' => [fn () => new RuntimeException('Local 999999 está cadastrado como emissor mas falta: inscrição estadual.'), 'loja_incompleta', 'mas falta: inscrição estadual', '/fiscal/config?tab=ambiente#lojas'],
    'empresa incompleta' => [fn () => new RuntimeException('Faltam os dados da empresa para emitir a nota: CNPJ, inscrição e endereço. Preencha em Fiscal › Configuração, no quadro "Dados da empresa na nota", ou peça ao suporte.'), 'empresa_incompleta', 'Faltam dados da empresa', '/fiscal/config?tab=ambiente#dados-da-empresa'],
    'sem tributação' => [fn () => new TributacaoNaoConfiguradaException('Business 98 sem default tributário. Cadastre em /nfe-brasil/configuracao/tributacao-default antes de emitir.'), 'tributacao_ausente', 'Falta a regra de imposto', '/nfe-brasil/tributacao'],
    'alíquota do estado' => [fn () => AliquotaInternaNaoCadastradaException::para('RJ'), 'tributacao_ausente', 'Alíquota interna de RJ', '/nfe-brasil/tributacao'],
    'cliente sem documento' => [fn () => new RuntimeException('Destinatário informado sem CPF/CNPJ válido — a NF-e não sai sem documento do destinatário.'), 'cliente_sem_documento', 'sem CPF ou CNPJ', '/contacts/5'],
    'cidade do cliente' => [fn () => new RuntimeException('Falta a cidade do cliente, que é de SP. Preencha no cadastro dele antes de emitir.'), 'cidade_do_cliente', 'Falta a cidade do cliente', '/contacts/5?tab=endereco&campo=cidade'],
    'cidade da empresa' => [fn () => new RuntimeException('A cidade da empresa, X, não foi encontrada no estado ES. Confira a cidade e o estado da empresa antes de emitir.'), 'cidade_da_empresa', 'A cidade da empresa', '/fiscal/config?tab=ambiente#dados-da-empresa'],
    'só serviço' => [fn () => new RuntimeException('Produto(s) 1, 2 decidido(s) pelo contador como serviço (ISS): emita NFS-e para eles. A NF-e/NFC-e não sai com item de serviço.'), 'tem_servico', 'Emitir NF-e + NFS-e', '/sells?open=71&aba=fiscal'],
    'total zerado' => [fn () => new RuntimeException('Transaction 71 sem valor positivo (final_total=0) — não emite NFC-e.'), 'venda_sem_valor', 'total zerado', '/sells?open=71&aba=fiscal'],
    'em andamento' => [fn () => new RuntimeException('Emissão da venda 71 já está em andamento. Aguarde o resultado antes de tentar de novo.'), 'em_andamento', 'já está sendo emitida', '/fiscal/nfe'],
    'rede' => [fn () => new RuntimeException('cURL error 28: Operation timed out'), 'sefaz_sem_resposta', 'A SEFAZ não respondeu', '/fiscal/nfe'],
    'nota cancelada' => [fn () => new RuntimeException('NFe 512 foi cancelada via SEFAZ — número permanece usado oficialmente. Pra emitir outra nesta venda use o botão de emitir nota da venda ou execute action FSM `emitir_nova_apos_cancelamento`.'), 'nota_cancelada', 'A nota 512 desta venda foi cancelada', '/sells?open=71&aba=fiscal'],
    'número a inutilizar' => [fn () => new RuntimeException('Não dá para confirmar se a NF-e 513 (série 1) foi autorizada: o arquivo dela foi substituído. Inutilize esse número na tela Fiscal; se a SEFAZ aceitar, ele não foi usado e a nota pode ser emitida de novo.'), 'inutilizar_numero', 'Inutilize esse número', '/fiscal/nfe'],
    'SEFAZ não confirmou agora' => [fn () => new RuntimeException('Não foi possível confirmar na SEFAZ se a nota 514 foi autorizada. Tente de novo em instantes.'), 'confirmar_de_novo', 'se a nota 514 foi autorizada, e nada novo foi enviado. Emita de novo em instantes', '/fiscal/nfe'],
    'cliente sem rua' => [fn () => new RuntimeException('Erro ao montar NF-e: Preenchimento Obrigatório! [xLgr] E05 enderDest -Logradouro do Endereço do Destinatário'), 'cliente_incompleto', 'Falta a rua no cadastro do cliente.', '/contacts/5?tab=endereco&campo=endereco'],
    'cliente sem rua, bairro e cidade' => [fn () => new RuntimeException('Erro ao montar NF-e: Preenchimento Obrigatório! [xLgr] E05 enderDest -x; Preenchimento Obrigatório! [xBairro] E05 enderDest -x; Preenchimento Obrigatório! [cMun] E05 enderDest -x; Preenchimento Obrigatório! [xMun] E05 enderDest -x'), 'cliente_incompleto', 'Falta a rua, o bairro e a cidade no cadastro do cliente.', '/contacts/5?tab=endereco&campo=endereco'],
    'campo vazio que não é do cliente' => [fn () => new RuntimeException('Erro ao montar NF-e: Preenchimento Obrigatório! [uCom] I01 prod - Item: 1 Unidade Comercial do produto'), 'emissao_falhou', 'O erro é nosso', null],
    'erro nosso' => [fn () => new RuntimeException('Erro ao montar NF-e: tag <x> obrigatória'), 'emissao_falhou', 'O erro é nosso', null],
]);

it('UC-VSHOW-45 · o texto da biblioteca da NF-e para endereço vazio é o que a recusa sabe ler', function () {
    $nota = new NFePHP\NFe\Make('PL_009_V4');
    $nota->tagdest((object) ['xNome' => 'Cliente', 'CNPJ' => '11222333000181', 'indIEDest' => '9']); // pii-allowlist (CNPJ sintético)
    $nota->tagenderDest((object) ['xLgr' => '', 'nro' => 'SN', 'xBairro' => '', 'cMun' => '3205309', 'xMun' => 'VITORIA', 'UF' => 'ES', 'CEP' => '29000000']);
    $r = RecusaDaNota::doSistema(new RuntimeException('Erro ao montar NF-e: ' . implode('; ', $nota->getErrors())), rdnVenda());
    expect($r['message'])->toBe('Falta a rua e o bairro no cadastro do cliente. Preencha e emita de novo.')->and($r['acao']['url'])->toBe('/contacts/5?tab=endereco&campo=endereco');
});

it('UC-VSHOW-45 · o erro que ninguém previu vira chamado com o texto técnico, que não aparece para a pessoa', function () {
    $r = RecusaDaNota::doSistema(new RuntimeException('Undefined array key "vbc"'), rdnVenda());
    expect($r['message'])->not->toContain('array key')->and($r['acao'])->toBe(['label' => 'Avisar a equipe', 'url' => null, 'avisar' => 'A nota da venda V-71 não saiu. O sistema disse: Undefined array key "vbc"']);
});

it('UC-VSHOW-45 · sem NCM, a recusa diz qual produto e abre o cadastro dele, só da própria empresa', function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: venda e produto vêm do schema real.');
    }
    $biz = (int) $this->seededTenant()->id;
    $venda = Transaction::create(['business_id' => $biz, 'location_id' => EstoqueFixture::locationId($biz), 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due', 'invoice_no' => 'RDN-1',
        'transaction_date' => now()->format('Y-m-d H:i:s'), 'total_before_tax' => 10, 'final_total' => 10, 'created_by' => EstoqueFixture::userId($biz), 'essentials_duration' => 0]);
    $unidade = (int) DB::table('units')->insertGetId(['business_id' => $biz, 'actual_name' => 'Unidade', 'short_name' => 'UN', 'allow_decimal' => 0, 'created_by' => EstoqueFixture::userId($biz), 'created_at' => now(), 'updated_at' => now()]);
    $ids = [];
    foreach (['Placa sem NCM' => '0', 'Banner certo' => '49119900'] as $nome => $ncm) {
        $p = (int) DB::table('products')->insertGetId(['name' => $nome, 'business_id' => $biz, 'type' => 'single', 'unit_id' => $unidade, 'tax_type' => 'exclusive', 'enable_stock' => 0, 'ncm' => $ncm,
            'sku' => uniqid('RDN'), 'barcode_type' => 'C128', 'created_by' => EstoqueFixture::userId($biz), 'created_at' => now(), 'updated_at' => now()]);
        $pv = (int) DB::table('product_variations')->insertGetId(['name' => 'DUMMY', 'product_id' => $p, 'is_dummy' => 1]);
        $v = (int) DB::table('variations')->insertGetId(['name' => 'DUMMY', 'product_id' => $p, 'sub_sku' => uniqid(), 'product_variation_id' => $pv, 'default_sell_price' => 5, 'sell_price_inc_tax' => 5]);
        DB::table('transaction_sell_lines')->insert(['transaction_id' => $venda->id, 'product_id' => $p, 'variation_id' => $v, 'quantity' => 1, 'unit_price' => 5, 'unit_price_before_discount' => 5, 'unit_price_inc_tax' => 5, 'item_tax' => 0]);
        $ids[$nome] = $p;
    }
    $r = RecusaDaNota::doSistema(new NcmObrigatorioException('Produto sem NCM cadastrado.'), $venda);
    expect($r['message'])->toContain('Placa sem NCM')->not->toContain('Banner certo')->and($r['acao']['url'])->toBe("/products/{$ids['Placa sem NCM']}/edit");
});

it('UC-FNFE-148 · a recusa da SEFAZ vem com o que aconteceu, o primeiro passo e o botão', function (string $cstat, string $motivo, string $titulo, ?string $url) {
    $nota = (new NfeEmissao())->forceFill(['id' => 42, 'business_id' => 98, 'modelo' => '55', 'serie' => '1', 'numero' => 7, 'status' => 'rejeitada', 'cstat' => $cstat, 'motivo' => $motivo]);
    $r = RecusaDaNota::daSefaz($nota);
    expect($r['titulo'])->toContain($titulo)->and($r['passo'])->not->toBe('')->and($r['acao']['url'])->toBe($url);
    $nota->status = 'autorizada';
    expect(RecusaDaNota::daSefaz($nota))->toBeNull();
})->with([
    ['213', 'x', 'certificado digital é de outro CNPJ', '/fiscal/config?tab=cert'],
    ['230', 'x', 'inscrição estadual da sua empresa', '/fiscal/config?tab=ambiente#dados-da-empresa'],
    ['590', 'x', 'regra de imposto', '/nfe-brasil/tributacao'],
    ['778', 'x', 'NCM', '/fiscal/nfe?tab=todos&status=rejeitadas&nota=42'],
    ['225', 'x', 'campo errado', null],
    ['977', 'Rejeição: motivo novo', 'motivo novo', null],
    ['110', 'Uso Denegado: Irregularidade fiscal do destinatário', 'cadastro fiscal do cliente', '/fiscal/nfe?tab=todos&status=rejeitadas&nota=42'],
]);

it('UC-FNFE-148 · o endereço de cada botão existe', function () {
    foreach (OndeResolver::dados()['destinos'] as $nome => $d) {
        $caminho = (string) parse_url($d['url'], PHP_URL_PATH);
        $rota = app('router')->getRoutes()->match(Illuminate\Http\Request::create($caminho));
        expect($rota->uri(), $nome)->toBe(ltrim($caminho, '/'));
    }
});

it('UC-FNFE-148 · todo código da lista de recusas existe na tabela oficial da SEFAZ', function () {
    $ler = fn (string $arquivo): array => json_decode((string) file_get_contents(base_path($arquivo)), true, 512, JSON_THROW_ON_ERROR);
    $oficiais = array_map(strval(...), array_column($ler(\Modules\Fiscal\Services\SefazCstatService::CAMINHO_TABELA), 'cod'));
    $codigos = array_filter(array_map(strval(...), array_keys($ler('resources/dados/recusas-da-nota.json')['sefaz'])), ctype_digit(...));

    expect(count($oficiais))->toBeGreaterThan(500)->and(count($codigos))->toBeGreaterThan(60)
        ->and(array_values(array_diff($codigos, $oficiais)))->toBe([]);
});

it('UC-VSHOW-47 · "Abrir a venda" abre a gaveta na aba Fiscal, e não a ficha sem botão de emitir', function () {
    expect(OndeResolver::venda(71))->toBe(['label' => 'Abrir a venda', 'url' => '/sells?open=71&aba=fiscal']);
});
