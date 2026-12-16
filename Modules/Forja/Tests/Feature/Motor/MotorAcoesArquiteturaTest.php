<?php

declare(strict_types=1);

/**
 * Arquitetura das ações executáveis do motor (ADR 0496 item 4 + ADR 0497 + ADR 0498).
 *
 * Só `Services/Motor/Acoes/` pode tocar num canal de envio, e:
 * - todo arquivo de lá que chama um canal confere `envio_cliente` (chave da empresa) E a lista
 *   `envio_cliente_acoes` ANTES da chamada; a mensagem a fornecedor, funcionário ou parceiro
 *   (`MensagemAPessoaAcao`, onda B) confere a chave do TIPO da pessoa (`estadoParaPessoa`), separada
 *   da do cliente, e nunca a ação ao cliente;
 * - quem não chama o canal direto só envia pela trava única `enviarPeloWhatsapp()`;
 * - o ExecutorDeAcoes recusa controle e tarefa não aprovada, e exige o recibo do dono;
 * - o LeitorDeRespostas não envia nada e só escreve em `forja_motor_*`.
 * Teste estático (lê o código como texto): roda em qualquer banco.
 *
 * @covers-us US-FORJA-014
 */
function acoesMotorArquivos(): array
{
    $dir = base_path('Modules/Forja/Services/Motor/Acoes');
    expect(is_dir($dir))->toBeTrue('pasta das ações do motor sumiu');
    $arquivos = glob($dir.'/*.php') ?: [];
    sort($arquivos);

    return $arquivos;
}

/** Chamadas que fazem algo sair para fora (canal, e-mail, notificação, link de pagamento). */
function acoesMotorPadraoDeEnvio(): string
{
    return '/->avisar\\(|->avisarFuncionario\\(|->avisarCobranca\\(|->notificar\\(|->notificarSigiloso\\(|->enviar\\(|Mail::to|Notification::send|LinkDePagamentoDoTitulo::class\\)->gerar\\(/';
}

it('toda ação que toca num canal confere envio_cliente antes da primeira chamada', function () {
    $comEnvio = 0;
    foreach (acoesMotorArquivos() as $arq) {
        $src = (string) file_get_contents($arq);
        if (preg_match(acoesMotorPadraoDeEnvio(), $src, $m, PREG_OFFSET_CAPTURE) !== 1) {
            continue;
        }
        if (str_ends_with($arq, 'MensagemAPessoaAcao.php')) {
            continue; // não fala com cliente: tem a própria trava (teste abaixo)
        }
        $comEnvio++;
        $posEnvio = $m[0][1];
        $guarda = preg_match('/->chave->(estado|ligado)\\(\\$businessId\\)[^\\n]*envio_cliente/', $src, $g, PREG_OFFSET_CAPTURE);
        expect($guarda)->toBe(1, 'ação envia sem conferir envio_cliente: '.basename($arq));
        expect($g[0][1])->toBeLessThan($posEnvio, 'a trava de envio_cliente vem depois do envio em '.basename($arq));
        // A lista de ações que podem mandar (envio_cliente_acoes, mais a chave por empresa da etapa 5
        // da tela única): fora dela, nunca envia.
        $lista = preg_match('/->chave->acaoNaLista(DaEmpresa)?\\(\\$this->acaoTipo\\(\\)(, \\$businessId)?\\)[^\\n]*envio_cliente_acoes/', $src, $l, PREG_OFFSET_CAPTURE);
        expect($lista)->toBe(1, 'ação envia sem conferir a lista envio_cliente_acoes: '.basename($arq));
        expect($l[0][1])->toBeLessThan($posEnvio, 'a trava da lista vem depois do envio em '.basename($arq));
    }
    expect($comEnvio)->toBeGreaterThanOrEqual(1); // AcaoAoCliente (e o link do CobrarClienteAcao)
});

it('UC-MOTOR-207 · a mensagem a fornecedor, funcionário ou parceiro confere a chave do tipo antes do canal', function () {
    $src = (string) file_get_contents(base_path('Modules/Forja/Services/Motor/Acoes/MensagemAPessoaAcao.php'));
    expect(preg_match(acoesMotorPadraoDeEnvio(), $src, $m, PREG_OFFSET_CAPTURE))->toBe(1);
    $guarda = preg_match('/->chave->estadoParaPessoa\\(\\$businessId, \\$tipo\\)[^\\n]*envio_pessoas[^\\n]*envio_fornecedor/', $src, $g, PREG_OFFSET_CAPTURE);
    expect($guarda)->toBe(1, 'MensagemAPessoaAcao envia sem conferir a chave do tipo');
    expect($g[0][1])->toBeLessThan($m[0][1], 'a chave do tipo vem depois do envio');
    // Não é ação ao cliente: não herda AcaoAoCliente, não usa a trava do cliente e não chega ao cliente.
    expect($src)->not->toMatch('/extends AcaoAoCliente\\b/')
        ->and($src)->not->toContain('enviarPeloWhatsapp(')
        ->and($src)->toMatch('/function chegaAoCliente\\(\\): bool\\s*\\{\\s*return false;/');
    // Recado sem aprovação nunca sai: só o ExecutorDeAcoes chama executar(), com recibo e hash.
    $exec = (string) file_get_contents(base_path('Modules/Forja/Services/Motor/Acoes/ExecutorDeAcoes.php'));
    expect($exec)->toContain('MensagemAPessoaAcao::ACAO  => MensagemAPessoaAcao::class')
        ->and($exec)->toContain('$this->chave->estadoParaPessoa($businessId');
});

it('as ações ao cliente só enviam pela trava única da classe base', function () {
    foreach (acoesMotorArquivos() as $arq) {
        $src = (string) file_get_contents($arq);
        if (! str_contains($src, 'enviarPeloWhatsapp(') || str_ends_with($arq, 'AcaoAoCliente.php')) {
            continue;
        }
        expect($src)->toMatch('/extends AcaoAoCliente\\b/', 'quem chama enviarPeloWhatsapp tem de herdar AcaoAoCliente: '.basename($arq));
    }
    $base = (string) file_get_contents(base_path('Modules/Forja/Services/Motor/Acoes/AcaoAoCliente.php'));
    expect($base)->toContain('final protected function enviarPeloWhatsapp(');
});

it('o ExecutorDeAcoes recusa controle e não aprovada e exige o recibo do dono', function () {
    $src = (string) file_get_contents(base_path('Modules/Forja/Services/Motor/Acoes/ExecutorDeAcoes.php'));

    expect($src)->toContain("->where('business_id', \$businessId)");
    expect($src)->toMatch('/GRUPO_CONTROLE.*\\n\\s*throw new \\\\DomainException/');
    expect($src)->toMatch('/!== Tarefa::APROVADA.*\\n\\s*throw new \\\\DomainException/');
    // O recibo é lido pelo Model da Jana, sempre filtrado pela empresa recebida por parâmetro.
    expect($src)->toMatch('/AcaoAprovacao::withoutGlobalScope\\(ScopeByBusiness::class\\)\\s*->where\\(\'business_id\', \\$businessId\\)/');
    expect($src)->toContain("'forja_motor.'.\$tarefa->acao_tipo");
    expect($src)->toContain("->whereNull('executada_em')"); // idempotência no banco
    expect($src)->toContain('preparado_hash'); // a aprovação vale só para o texto mostrado
    // O executor não fala com canal nenhum: quem fala é a ação.
    expect(preg_match(acoesMotorPadraoDeEnvio(), $src))->toBe(0);
});

it('o envio ao cliente depende da chave da empresa (padrão false) e da lista de ações', function () {
    $chave = (string) file_get_contents(base_path('Modules/Forja/Services/Motor/Acoes/ChaveDeEnvio.php'));
    expect($chave)->toContain("config('projectmgmt.motor.envio_cliente', false) !== true");
    expect($chave)->toContain("getAttribute('envio_cliente')");
    expect($chave)->toContain("config('projectmgmt.motor.envio_cliente_acoes'");

    // A lista do sistema só tem as ações de cobrança aceitas na ADR 0497.
    $cfg = (string) file_get_contents(base_path('Modules/Forja/Config/config.php'));
    expect($cfg)->toMatch("/'envio_cliente_acoes'\\s*=> \\['cobrar_cliente', 'lembrar_antes_vencimento'\\],/");

    $fase1 = (string) file_get_contents(base_path('Modules/Forja/Database/Migrations/2026_12_12_100000_create_forja_motor_tables.php'));
    $fase3 = (string) file_get_contents(base_path('Modules/Forja/Database/Migrations/2026_12_12_300000_motor_fase3_execucao.php'));
    expect($fase1."\n".$fase3)->toMatch("/boolean\\('envio_cliente'\\)->default\\(false\\)/");
});

it('o leitor de respostas não envia nada e só escreve nas tabelas do motor', function () {
    $src = (string) file_get_contents(base_path('Modules/Forja/Services/Motor/LeitorDeRespostas.php'));

    expect(preg_match(acoesMotorPadraoDeEnvio(), $src))->toBe(0);
    expect(preg_match('/EnvioDeCobrancaAoCliente|Whatsapp\\\\|AvisaCliente/', $src))->toBe(0);
    // Escreve só via model do motor; DB::table só lê (messages/conversations).
    expect(preg_match('/DB::table\\([^)]*\\)[^;]*->(insert|update|delete|upsert|increment|decrement)/s', $src))->toBe(0);
    expect(preg_match_all('/DB::table\\(\'([a-z_]+)/', $src, $m))->toBeGreaterThan(0);
    expect(array_values(array_unique($m[1])))->toBe(['messages']);
});
