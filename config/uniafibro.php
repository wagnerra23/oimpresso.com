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
    // app.vivafibro.com.br em vez de cair em oimpresso.com depois do login. É o mesmo app; o domínio decide
    // a marca da pele e, desde 2026-12-08, o recorte de módulos abaixo (`recortes`).
    // Domínio => marca. Fica fora de 'sites' de propósito: aqui não servem as páginas do site.
    'apps' => [
        'app.vivafibro.com.br' => 'vivafibro',
    ],
    // Recorte do sistema pela marca do endereço (pedido [W] 2026-12-08: "pelo vivafibro só os módulos deles
    // fiquem disponíveis"). Quem entra por app.vivafibro.com.br vê só estes módulos, mesmo com mais no
    // pacote; o pacote e as permissões continuam decidindo dentro deles (App\Support\Uniafibro\RecorteDaMarca).
    // `modulos`: nomes das pastas em Modules/. `fora_como`: as áreas do ERP que não são módulo (Vendas,
    // Fiscal, Estoque, Produção, Contatos) ficam de fora como no espaço da associação (config/espacos.php).
    // `inicio`: para onde vai quem abre /home ou uma área fora do recorte.
    'recortes' => [
        'vivafibro' => [
            'modulos' => [
                // Saúde: linha de cuidado, núcleo do paciente e as profissões.
                'LinhaCuidado', 'NucleoPaciente', 'Clinica', 'Fisio', 'DiagnosticoFibro', 'Medicina', 'Psicologia',
                'Nutricao', 'EducacaoFisica', 'ServicoSocial', 'TerapiaOcupacional',
                // Associação: associados, direitos, jurídico e captação.
                'Associacoes', 'Direitos', 'Juridico', 'Captacao',
                // Assinatura da própria VivaFibro (pacote, pagamento) e o painel da plataforma.
                'Superadmin',
            ],
            'fora_como' => 'associacao',
            // Telas do sistema base (sem módulo dono) que ficam: pessoas, papéis, empresa, perfil,
            // plataforma e suporte. As outras (Remessas, Atualizar preço, Reservas, Cozinha, Pedidos,
            // Mesas, Impressoras, Backup, Fluxos…) somem do menu e, abertas pelo endereço, voltam ao
            // início. Medido em produção 2026-12-08: sem esta lista elas vazavam no menu da WR2.
            'sistema' => [
                'users', 'roles', 'user', 'business', 'notification-templates', 'plataforma', 'suporte',
                'sign-in-as-user',
                // Acesso da própria pessoa: confirmar o código, trocar a senha vencida, perfil e segurança.
                'acesso', 'confirmar-senha', 'perfil', 'seguranca', 'minhas-empresas',
            ],
            'inicio' => '/linha-cuidado',
        ],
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
