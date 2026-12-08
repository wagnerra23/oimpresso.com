<?php

/*
 * Site da Uniafibro (https://uniafibro.com.br). Ver memory/requisitos/Site/RUNBOOK-uniafibro.md §6.
 *
 * contatos: dois slots, com WhatsApp (DDI + DDD + número, ex.: 5548999999999) e e-mail.
 * Decisão [W] 2026-11-15: "preenche depois" — ficam vazios no .env até ele preencher.
 * Slot vazio não aparece no site; com os dois vazios, nem o botão flutuante nem o bloco
 * de contato do rodapé são renderizados.
 *
 * A chave do slot é só interna: o site nunca mostra nome de pessoa (regra da home: só
 * entidades, sem nome de dirigente — tests/Feature/Site/UniafibroSiteTest.php).
 */
return [
    // Dois sites no mesmo app (decisão [W] 2026-12-01): uniafibro.com.br é o institucional (a rede)
    // e vivafibro.com.br o comercial (plataforma da WR Sistemas). Domínio => marca; a marca decide
    // nome, logo, cores e folha de estilo (App\Support\Uniafibro\Marca).
    'sites' => [
        'vivafibro.com.br' => 'vivafibro',
        'uniafibro.com.br' => 'uniafibro',
    ],
    // Endereço do sistema com a marca (decisão [W] 2026-12-08): a associação entra e trabalha em
    // app.vivafibro.com.br em vez de cair em oimpresso.com depois do login. É o mesmo app e os mesmos
    // módulos (vêm do pacote da empresa, não do domínio); o domínio decide só a marca da pele.
    // Domínio => marca. Fica fora de 'sites' de propósito: aqui não servem as páginas do site.
    'apps' => [
        'app.vivafibro.com.br' => 'vivafibro',
    ],
    // Fora de uma requisição (fila, console), vale este domínio.
    'dominio' => env('SITE_DOMINIO', 'vivafibro.com.br'),
    // www => domínio sem www, com 301 para o mesmo caminho.
    'redirecionar' => [
        'www.vivafibro.com.br' => 'vivafibro.com.br',
        'www.uniafibro.com.br' => 'uniafibro.com.br',
    ],
    // Empresa dona da biblioteca de leis central, que alimenta /direitos/leis e o dossiê das
    // associações. 0 = a única empresa com leis cadastradas (BibliotecaDeLeis::empresaCentral).
    'business_leis' => (int) env('ASSOC_BUSINESS_SITE', 0),
    'contatos' => [
        'wagner' => [
            'whatsapp' => env('UNIAFIBRO_WAGNER_WHATSAPP', ''),
            'email' => env('UNIAFIBRO_WAGNER_EMAIL', ''),
        ],
        'giselli' => [
            'whatsapp' => env('UNIAFIBRO_GISELLI_WHATSAPP', ''),
            'email' => env('UNIAFIBRO_GISELLI_EMAIL', ''),
        ],
    ],
];
