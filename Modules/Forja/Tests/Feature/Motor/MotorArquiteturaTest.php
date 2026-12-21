<?php

declare(strict_types=1);

/**
 * Arquitetura do motor dentro da Forja (ADR 0496 item 1 + ADR 0070 + ADR 0093).
 *
 * A Forja tem dois mundos que não se misturam:
 *  - as tabelas do TIME (`mcp_*`), sem empresa, de governança da plataforma;
 *  - as tabelas do MOTOR (`forja_motor_*`), com `business_id` e escopo global.
 * Dado de cliente nunca vai para `mcp_*`, e o código do time nunca lê `forja_motor_*`.
 * Teste estático (lê o código como texto): roda em qualquer banco.
 */
function motorArquivos(string $raiz): array
{
    $base = base_path('Modules/Forja');
    $saida = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base.'/'.$raiz, FilesystemIterator::SKIP_DOTS)) as $f) {
        if ($f->isFile() && in_array($f->getExtension(), ['php', 'tsx', 'ts'], true)) {
            $saida[] = $f->getPathname();
        }
    }
    sort($saida);

    return $saida;
}

function motorCodigoDoMotor(): array
{
    $dirs = ['Services/Motor', 'Entities/Motor', 'Console/Commands/Motor', 'Http/Controllers/Motor', 'Resources/js/Pages/Forja/Motor'];
    $arquivos = [];
    foreach ($dirs as $d) {
        expect(is_dir(base_path('Modules/Forja/'.$d)))->toBeTrue("pasta do motor sumiu: {$d}");
        $arquivos = array_merge($arquivos, motorArquivos($d));
    }

    return $arquivos;
}

it('o código do motor não toca nas tabelas nem nos models do time', function () {
    $arquivos = motorCodigoDoMotor();
    expect(count($arquivos))->toBeGreaterThan(8);

    foreach ($arquivos as $arq) {
        $src = (string) file_get_contents($arq);
        expect(preg_match('/[\'"`]mcp_[a-z_]+/', $src))->toBe(0, "motor referencia tabela mcp_* em {$arq}");
        expect(preg_match('/Entities\\\\Mcp\\\\|\\bMcp[A-Z][A-Za-z]+::/', $src))->toBe(0, "motor usa model do time em {$arq}");
    }
});

it('o código do time na Forja não lê as tabelas do motor', function () {
    $motor = array_flip(motorCodigoDoMotor());
    $permitidos = [
        base_path('Modules/Forja/Database/Migrations/2026_12_12_100000_create_forja_motor_tables.php'),
    ];

    foreach (['Services', 'Entities', 'Console', 'Http', 'Resources/js'] as $d) {
        foreach (motorArquivos($d) as $arq) {
            if (isset($motor[$arq]) || in_array($arq, $permitidos, true)) {
                continue;
            }
            $src = (string) file_get_contents($arq);
            expect(str_contains($src, 'forja_motor_'))->toBeFalse("código do time lê tabela do motor em {$arq}");
        }
    }
});

it('todo model do motor usa o escopo por empresa', function () {
    $models = motorArquivos('Entities/Motor');
    expect($models)->toHaveCount(15); // ContaDeEmail (onda C), Degrau, DegrauMudanca, Peso, Politica, RegraCliente, RegraEnvio, Relatorio, Responsavel (ADR 0506), Resultado, Resumo, Rotina, Sinal, Tarefa, Trabalho

    foreach ($models as $arq) {
        $src = (string) file_get_contents($arq);
        expect($src)->toContain('use HasBusinessScope;');
        expect($src)->toContain("'business_id'");
        expect($src)->toMatch("/protected \\\$table = 'forja_motor_[a-z_]+';/");
    }
});

it('as tabelas do motor nascem com business_id indexado', function () {
    $src = (string) file_get_contents(base_path('Modules/Forja/Database/Migrations/2026_12_12_100000_create_forja_motor_tables.php'));
    preg_match_all("/Schema::create\\('(forja_motor_[a-z]+)'/", $src, $m);
    expect($m[1])->toHaveCount(5);

    $blocos = preg_split("/Schema::create\\(/", $src);
    array_shift($blocos);
    foreach ($blocos as $bloco) {
        expect($bloco)->toContain("'business_id'");
    }
});

it('toda migration do motor cria tabela só com business_id', function () {
    $arquivos = array_merge(
        glob(base_path('Modules/Forja/Database/Migrations/*forja_motor*.php')) ?: [],
        glob(base_path('Modules/Forja/Database/Migrations/*motor_fase*.php')) ?: [],
    );
    $arquivos = array_values(array_unique($arquivos));
    sort($arquivos);
    expect(count($arquivos))->toBeGreaterThanOrEqual(2);

    $tabelas = 0;
    foreach ($arquivos as $arq) {
        $src = (string) file_get_contents($arq);
        $blocos = preg_split('/Schema::create\\(/', $src);
        array_shift($blocos);
        foreach ($blocos as $bloco) {
            // o bloco vai até o próximo Schema:: (create, table, drop...), para não emprestar o business_id do vizinho
            $corpo = preg_split('/Schema::/', $bloco)[0];
            preg_match("/^\\s*'([a-z_]+)'/", $corpo, $nome);
            if (($nome[1] ?? '') === 'forja_motor_pesos_globais') {
                // dado de plataforma de propósito: só somas por acao_chave com ≥ 5 empresas, sem empresa (ADR 0496 item 5)
                $tabelas++;

                continue;
            }
            expect(str_contains($corpo, "'business_id'"))->toBeTrue('tabela sem business_id: '.($nome[1] ?? '?').' em '.basename($arq));
            $tabelas++;
        }
    }
    expect($tabelas)->toBeGreaterThanOrEqual(10); // 5 da fase 1 + resumos + regras_cliente + regras_envio (fase 4) + degraus e mudanças (onda B)
});

it('o motor não sai do escopo sem justificar e sem filtrar a empresa', function () {
    foreach (motorCodigoDoMotor() as $arq) {
        if (! str_ends_with($arq, '.php')) {
            continue;
        }
        $linhas = file($arq);
        foreach ($linhas as $i => $linha) {
            if (! str_contains($linha, 'withoutGlobalScope')) {
                continue;
            }
            $antes = implode('', array_slice($linhas, max(0, $i - 3), 4));
            expect(str_contains($antes, 'SUPERADMIN:'))->toBeTrue("withoutGlobalScope sem // SUPERADMIN: em {$arq}:".($i + 1));
            $depois = implode('', array_slice($linhas, $i, 6));
            expect(str_contains($depois, 'business_id'))->toBeTrue("withoutGlobalScope sem filtro de business_id em {$arq}:".($i + 1));
        }
    }
});

it('UC-MOTOR-08 · nenhum código do motor envia mensagem a cliente nesta fase', function () {
    foreach (motorCodigoDoMotor() as $arq) {
        if (str_contains($arq, '/Services/Motor/Acoes/')) {
            continue; // o único ponto de envio, travado por config + chave da empresa + recibo (MotorAcoesArquiteturaTest)
        }
        $src = (string) file_get_contents($arq);
        // Única exceção, por nome exato: o turno de chat da Jana com o próprio dono no WhatsApp (UC-MOTOR-474).
        // Não é envio a cliente: a resposta volta só ao dono por responderTextoAoDono, e o UC-MOTOR-474 prova isso.
        if (str_ends_with($arq, '/Services/Motor/Celular/RespostaDoDonoNoWhatsapp.php')) {
            $src = str_replace('app(ChatAssistente::class)->enviar(', '', $src);
        }
        expect(preg_match('/EnvioDeCobrancaAoCliente|->enviar\\(|Whatsapp\\\\|Mail::to|Notification::send/', $src))
            ->toBe(0, "motor envia algo ao cliente em {$arq} — o envio espera a ADR 0497");
    }
});
