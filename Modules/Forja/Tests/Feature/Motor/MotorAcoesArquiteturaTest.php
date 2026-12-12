<?php

declare(strict_types=1);

/**
 * Arquitetura das ações executáveis do motor (ADR 0496 item 4 + ADR 0497 proposta).
 *
 * Só `Services/Motor/Acoes/` pode tocar num canal de envio, e:
 * - todo arquivo de lá que chama um canal confere `envio_cliente` ANTES da chamada;
 * - quem não chama o canal direto só envia pela trava única `enviarPeloWhatsapp()`;
 * - o ExecutorDeAcoes recusa controle e tarefa não aprovada, e exige o recibo do dono;
 * - o LeitorDeRespostas não envia nada e só escreve em `forja_motor_*`.
 * Teste estático (lê o código como texto): roda em qualquer banco.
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
    return '/->avisar\\(|->avisarCobranca\\(|->notificar\\(|->notificarSigiloso\\(|->enviar\\(|Mail::to|Notification::send|LinkDePagamentoDoTitulo::class\\)->gerar\\(/';
}

it('toda ação que toca num canal confere envio_cliente antes da primeira chamada', function () {
    $comEnvio = 0;
    foreach (acoesMotorArquivos() as $arq) {
        $src = (string) file_get_contents($arq);
        if (preg_match(acoesMotorPadraoDeEnvio(), $src, $m, PREG_OFFSET_CAPTURE) !== 1) {
            continue;
        }
        $comEnvio++;
        $posEnvio = $m[0][1];
        $guarda = preg_match('/->chave->(estado|ligado)\\(\\$businessId\\)[^\\n]*envio_cliente/', $src, $g, PREG_OFFSET_CAPTURE);
        expect($guarda)->toBe(1, 'ação envia sem conferir envio_cliente: '.basename($arq));
        expect($g[0][1])->toBeLessThan($posEnvio, 'a trava de envio_cliente vem depois do envio em '.basename($arq));
    }
    expect($comEnvio)->toBeGreaterThanOrEqual(1); // AcaoAoCliente (e o link do CobrarClienteAcao)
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
    expect($src)->toContain("DB::table('jana_acao_aprovacoes')");
    expect($src)->toContain("'forja_motor.'.\$tarefa->acao_tipo");
    expect($src)->toContain("->whereNull('executada_em')"); // idempotência no banco
    expect($src)->toContain('preparado_hash'); // a aprovação vale só para o texto mostrado
    // O executor não fala com canal nenhum: quem fala é a ação.
    expect(preg_match(acoesMotorPadraoDeEnvio(), $src))->toBe(0);
});

it('o envio ao cliente nasce desligado: config e política com padrão false', function () {
    $chave = (string) file_get_contents(base_path('Modules/Forja/Services/Motor/Acoes/ChaveDeEnvio.php'));
    expect($chave)->toContain("config('projectmgmt.motor.envio_cliente', false) !== true");
    expect($chave)->toContain("getAttribute('envio_cliente')");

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
