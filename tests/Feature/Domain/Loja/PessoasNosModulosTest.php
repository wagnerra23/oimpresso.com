<?php

declare(strict_types=1);

// @covers-us US-SEGU-001

use App\Contact;
use App\Services\Acesso\RegrasDaEmpresa;
use App\Services\Loja\CopiaDosModulos;
use App\Services\Loja\PessoasNosModulos;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

/** UC-DPESL-03 e UC-VLOJ-381 — o que os módulos guardam da pessoa entra na cópia, some no pedido de apagar, e tabela nova não passa sem ser classificada. */
uses(DatabaseTransactions::class);

/** Fora do alcance: já tratado na ficha, na venda ou no Financeiro; nota fiscal, que fica por lei; e tabela de outro tipo de cadastro. */
const PNM_TRATADAS = ['contacts', 'transactions', 'fin_titulos', 'contact_addresses', 'loja_pedidos_de_dados', 'conversations', 'whatsapp_conversations'];

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
});

/** @return list<string> tabelas com alguma destas colunas */
function pnmTabelas(string $regra): array
{
    return DB::table('information_schema.columns as c')->join('information_schema.tables as t', fn ($j) => $j->on('t.table_schema', '=', 'c.table_schema')->on('t.table_name', '=', 'c.table_name'))
        ->where('c.table_schema', DB::getDatabaseName())->where('t.table_type', 'BASE TABLE')->where('c.table_name', 'not like', '\_bkp%')->whereRaw($regra)->distinct()->pluck('c.table_name as nome')->map(fn ($n) => (string) $n)->sort()->values()->all();
}

it('UC-DPESL-03 · toda tabela ligada à ficha está na cópia ou é avisada no LEIA-ME', function () {
    $ligadas = pnmTabelas("c.column_name in ('contact_id', 'contato_id', 'cliente_id')");
    $conhecidas = [...PNM_TRATADAS, ...array_keys(CopiaDosModulos::ENTRA), ...array_keys(CopiaDosModulos::fora())];
    expect(array_values(array_diff($ligadas, $conhecidas)))->toBe([], 'classifique em CopiaDosModulos')
        ->and(array_keys(CopiaDosModulos::ENTRA))->toEqualCanonicalizing(array_keys(CopiaDosModulos::QUEM), 'diga em QUEM quem leva cada assunto');
});

it('UC-VLOJ-381 · toda coluna de telefone, e-mail ou documento de pessoa some no fim do contrato', function () {
    $com = pnmTabelas("c.data_type in ('varchar', 'char', 'text', 'longtext') and c.column_name regexp '(^|_)(cpf|celular|telefone|phone|mobile|nome_cliente|nome_paciente|recebido_por|autor_nome|pis)$' and exists (select 1 from information_schema.columns b where b.table_schema = c.table_schema and b.table_name = c.table_name and b.column_name = 'business_id')");
    // A empresa e a loja não são pessoas; manifesto de carga e nota seguem a guarda fiscal; a conta do WhatsApp é da empresa.
    $ficam = ['business_locations', 'nfe_mdfes', 'nfse_emissoes', 'whatsapp_business_configs', 'whatsapp_business_phones', 'products', 'nfe_fiscal_rules', 'nf_natureza_operacao_prodgrupo'];
    $nucleo = ['users', 'transactions', 'loja_separacoes', 'crm_call_logs', 'cobrancas', 'rb_subscriptions', 'conversations', 'whatsapp_conversations', 'customer_memory', 'contacts'];
    expect(array_values(array_diff($com, $ficam, $nucleo, array_keys(PessoasNosModulos::LIMPA), array_keys(PessoasNosModulos::APAGA))))->toBe([], 'classifique em PessoasNosModulos');
});

it('UC-SAASS-25 · cada coluna da lista fica mesmo sem o que havia, em todas as tabelas, e a empresa vizinha não muda', function () {
    [$biz, $vizinha] = [(int) $this->seededTenant()->id, (int) $this->seededSupportClientTenant()->id];
    DB::statement('SET FOREIGN_KEY_CHECKS = 0');
    $feitas = [];
    foreach ([...PessoasNosModulos::LIMPA, ...array_fill_keys(array_keys(PessoasNosModulos::APAGA), [null, []])] as $tabela => [, $limpa]) {
        $colunas = DB::table('information_schema.columns')->where('table_schema', DB::getDatabaseName())->where('table_name', $tabela)
            ->get(['column_name as nome', 'data_type as tipo', 'column_type as inteiro', 'is_nullable as nulo', 'column_default as padrao', 'extra as extra', 'character_maximum_length as max']);
        expect($colunas)->not->toBeEmpty($tabela);
        expect(array_diff(array_keys($limpa), $colunas->pluck('nome')->all()))->toBe([], $tabela);
        foreach ([$biz, $vizinha] as $empresa) {
            $linha = [];
            foreach ($colunas as $c) {
                if ($c->extra === 'auto_increment' || str_contains((string) $c->extra, 'GENERATED') || ($c->padrao !== null && ! isset($limpa[$c->nome])) || ($c->nulo === 'YES' && ! array_key_exists($c->nome, $limpa))) {
                    continue;
                }
                $linha[$c->nome] = match (true) {
                    $c->nome === 'business_id' => $empresa,
                    in_array($c->tipo, ['varchar', 'char', 'text', 'mediumtext', 'longtext'], true) => mb_substr('Zefinha'.$empresa.uniqid(), 0, $c->max > 0 ? (int) min($c->max, 60) : 60),
                    $c->tipo === 'json' => '{"n":"Zefinha"}',
                    $c->tipo === 'enum' => explode("'", (string) $c->inteiro)[1],
                    in_array($c->tipo, ['date', 'datetime', 'timestamp'], true) => '2026-01-02 00:00:00',
                    $c->tipo === 'time' => '10:00:00',
                    default => $empresa,
                };
            }
            try {
                DB::table($tabela)->insert($linha);
            } catch (Illuminate\Database\QueryException $e) { // coluna que só aceita JSON
                foreach (array_keys($limpa) as $k) {
                    is_string($linha[$k] ?? null) && $linha[$k] = '{"n":"Zefinha"}';
                }
                DB::table($tabela)->insert(array_map(fn ($v) => is_string($v) && str_starts_with($v, 'Zefinha') && strlen($v) > 40 ? '{"n":"Zefinha"}' : $v, $linha));
            }
            $feitas[$tabela][$empresa] = (string) json_encode($limpa === [] ? DB::table($tabela)->where('business_id', $empresa)->count() : DB::table($tabela)->where('business_id', $empresa)->get(array_keys($limpa)));
        }
    }
    app(PessoasNosModulos::class)->daEmpresa($biz);
    DB::statement('SET FOREIGN_KEY_CHECKS = 1');
    foreach ($feitas as $tabela => $antes) {
        $limpa = PessoasNosModulos::LIMPA[$tabela][1] ?? [];
        $agora = fn (int $empresa) => (string) json_encode($limpa === [] ? DB::table($tabela)->where('business_id', $empresa)->count() : DB::table($tabela)->where('business_id', $empresa)->get(array_keys($limpa)));
        expect($agora($biz))->not->toContain('Zefinha', $tabela)->and($agora($vizinha))->toBe($antes[$vizinha], $tabela);
        $limpa === [] && expect($agora($biz))->toBe('0', $tabela);
    }
});

it('UC-DPESL-03 · agendamento, OS, veículo, ligação e clínica entram na cópia, o que falta é avisado, e quem não vê o documento não baixa', function () {
    CaixaDaLoja::semRede();
    $empresa = $this->seededTenant();
    $biz = (int) $empresa->id;
    app(RegrasDaLoja::class)->definir($biz, 'dados_do_cliente', true);
    $c = CaixaDaLoja::cliente($biz);
    $outra = CaixaDaLoja::cliente($biz);
    $q = ['business_id' => $biz, 'created_at' => now(), 'updated_at' => now()];
    foreach ([$c => 'MIA1B23', $outra => 'OUT0A00'] as $ficha => $placa) {
        DB::table('vehicles')->insert($q + ['contact_id' => $ficha, 'plate' => $placa, 'vehicle_type' => 'carro', 'current_status' => 'disponivel']);
        DB::table('clinica_marcacoes')->insert($q + ['contact_id' => $ficha, 'nome' => 'Pessoa '.$placa, 'canal' => 'telefone', 'pedido_em' => now(), 'created_by' => 1]);
        DB::table('crm_call_logs')->insert($q + ['contact_id' => $ficha, 'mobile_number' => '4899'.$placa, 'created_by' => 1]);
        DB::table('fin_dados_bancarios')->insert($q + ['contato_id' => $ficha, 'chave_pix' => 'chave-'.$placa, 'situacao' => 'conferida', 'proposta_por' => 1]);
    }
    $caso = ['business_id' => $biz, 'contact_id' => $c, 'titulo' => 'Caso inventado'];
    DB::statement('SET FOREIGN_KEY_CHECKS = 0');
    foreach (DB::table('information_schema.columns')->where('table_schema', DB::getDatabaseName())->where('table_name', 'jr_casos')->where('is_nullable', 'NO')->whereNull('column_default')->where('extra', '')->get(['column_name as n', 'data_type as t']) as $coluna) {
        $caso += [$coluna->n => str_contains((string) $coluna->t, 'int') ? 1 : ($coluna->t === 'timestamp' || $coluna->t === 'date' ? now() : 'x')];
    }
    DB::table('jr_casos')->insert($caso);
    DB::statement('SET FOREIGN_KEY_CHECKS = 1');
    $abrir = function (string $arquivo): array {
        $zip = new ZipArchive();
        $zip->open($arquivo);
        $tudo = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $tudo[(string) $zip->getNameIndex($i)] = (string) $zip->getFromIndex($i);
        }
        $zip->close();
        @unlink($arquivo);

        return $tudo;
    };
    // Quem só cuida do cadastro leva o cadastro; o resto é dito, não mostrado.
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(['customer.view', 'customer.update'], $empresa)->fresh());
    $so = $abrir($this->get("/cliente/{$c}/dados-pessoais/copia?pedido_por=email")->assertOk()->baseResponse->getFile()->getPathname());
    expect(array_diff(array_keys($so), ['Cadastro.csv', 'Endereços.csv', 'Anotações.csv', 'Pedidos e autorizações.csv', 'LEIA-ME.txt']))->toBe([])
        ->and($so['LEIA-ME.txt'])->toContain('veículos', 'pedidos de consulta', 'ligações', 'casos no jurídico, pedidos ao advogado')->not->toContain('Caso inventado', 'MIA1B23');

    $gerente = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'customer.view', 'customer.update', 'customer.delete', 'oficinaauto.vehicle.view', 'clinica.agenda', 'crm.view_all_call_log'], $empresa);
    $funcao = $gerente->roles->sole();
    CaixaDaLoja::entrar($this, $gerente->fresh());

    $tudo = $abrir($this->get("/cliente/{$c}/dados-pessoais/copia?pedido_por=email")->assertOk()->baseResponse->getFile()->getPathname());
    expect($tudo['Veículos.csv'])->toContain('MIA1B23')->and($tudo['Pedidos de consulta.csv'])->toContain('Pessoa MIA1B23')->and($tudo['Ligações.csv'])->toContain('4899MIA1B23')
        ->and($tudo['LEIA-ME.txt'])->toContain('chave Pix para receber')->and(implode('', $tudo))->not->toContain('OUT0A00', 'chave-MIA1B23', 'Caso inventado');

    app(RegrasDaEmpresa::class)->salvar($biz, ['campos_escondidos' => ['documento' => [$funcao->id]]]);
    $this->getJson("/cliente/{$c}/dados-pessoais")->assertJsonPath('pode_copiar', false);
    $this->get("/cliente/{$c}/dados-pessoais/copia?pedido_por=email")->assertForbidden();
    app(RegrasDaEmpresa::class)->salvar($biz, ['campos_escondidos' => []]);

    // Apagar a pedido leva só o que é dela.
    app(PessoasNosModulos::class)->daPessoa($biz, $c);
    $sobrou = fn (int $ficha) => [DB::table('vehicles')->where('contact_id', $ficha)->value('plate'), DB::table('clinica_marcacoes')->where('contact_id', $ficha)->value('nome'), DB::table('fin_dados_bancarios')->where('contato_id', $ficha)->count()];
    expect($sobrou($c))->toBe(['APAGADO', 'Pessoa', 0])->and($sobrou($outra))->toBe(['OUT0A00', 'Pessoa OUT0A00', 1])
        ->and(Contact::find($c)->name)->not->toBeNull();
});
