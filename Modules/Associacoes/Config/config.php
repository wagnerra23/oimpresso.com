<?php

/*
 * Parâmetros do Modules/Associacoes (ADR 0451).
 *
 * Nada aqui liga o módulo para empresa alguma: habilitação é SÓ pelo pacote
 * `associacoes_module` do superadmin + permissão `associacoes.access` do papel.
 */
return [
    'name' => 'Associacoes',

    // D7 da ADR 0451: a associação avisa mudança de diretoria em até 30 dias (estatuto da rede).
    'prazo_ata_diretoria_dias' => 30,

    // D5 da ADR 0451: consentimento por finalidade, versionado. A versão vigente vem daqui,
    // nunca do corpo do request. Mudou o texto de uma finalidade? Suba a versão dela: quem
    // aceitou a versão anterior deixa de ter consentimento vigente e precisa aceitar de novo.
    'consentimento_versoes' => [
        'associada' => '1',
        'whatsapp' => '1',
        'dossie_saude' => '1',
        // `visivel_rede` saiu na ADR 0469 (sem papel de rede). Os aceites gravados continuam na
        // tabela como prova; a finalidade só deixou de ser pedida e de ter efeito.
    ],

    // Texto que a associada lê antes de aceitar (onda 4, US-ASSOC-003). Linguagem simples, uma
    // finalidade por item. `associada` é obrigatória para o cadastro; as outras são opcionais.
    'consentimento_textos' => [
        'associada' => [
            'titulo' => 'Fazer parte da associação',
            'texto' => 'Guardamos seu nome, celular e cidade para registrar que você é associada, avisar sobre encontros e prestar contas à rede. Não pedimos CPF nem informação de saúde. Você pode pedir para sair quando quiser.',
            'obrigatorio' => true,
        ],
        'whatsapp' => [
            'titulo' => 'Receber mensagens no WhatsApp',
            'texto' => 'A associação pode mandar avisos e convites pelo WhatsApp no seu celular. Você pode pedir para parar a qualquer momento.',
            'obrigatorio' => false,
        ],
        // US-ASSOC-020: acesso em duas camadas do dossiê do paciente (decisão [W] 2026-12-02).
        'dossie_saude' => [
            'titulo' => 'Mostrar minha saúde à associação',
            'texto' => 'A sua associação pode ver no seu dossiê o CID, a sua dor de 0 a 10 e o laudo, para ajudar com a carteirinha e os seus direitos. Sem esta autorização ela vê só presença, etapas, direitos e documentos. Você pode retirar quando quiser.',
            'obrigatorio' => false,
        ],
    ],

    // D6 da ADR 0451 (onda 6): área da associada no app, por link + PIN. Mesmos números do
    // portal do paciente do Fisio (config('fisio.portal')).
    'portal' => [
        'validade_dias' => 30,
        'max_tentativas' => 5,
        'lockout_minutos' => 30,
        // "Lembrar este aparelho" (UC-AMB-20): o mesmo prazo do app do paciente
        // (nucleopaciente/fisio.portal.lembrar_aparelho_dias). O aparelho nunca vale mais que o link.
        'lembrar_aparelho_dias' => 30,
        // Endereço em que o link abre (D6, emenda de 2026-11-14): o site da rede. A rota existe
        // também no endereço do app; aqui só se escolhe qual vai no link que a diretoria envia.
        // Literal, sem env(): o Larastan recusa env() fora de config/ da raiz
        // (noEnvCallsOutsideOfConfig), e o endereço é decisão fixa da D6, não de ambiente.
        'url_base' => 'https://vivafibro.com.br',
        // Um link só (ADR 0488 D1 · US-NP-018 passo a): ligado, "Gerar link" entrega o link do app do
        // paciente (`/paciente/{token}`), emitido pelo núcleo. Fica desligado até o cartão da associação
        // entrar no app (passo b); sem ele a associada abriria um app sem as telas da associação.
        // Lê APP_ENV direto (nem env(), que o Larastan barra fora de config/, nem config(), que quebra
        // quando um teste carrega este arquivo sem o Laravel montado).
        // LIGADO em produção 2026-12-05 por [W] ("pode ligar"), depois do cartão da associação no app
        // (#11962/#11994). Só em `live`: testes, CI e staging seguem no comportamento antigo, que os casos
        // UC-AMB-01..21 e os E2E do portal provam; os testes do caminho novo ligam a chave por config().
        'link_do_nucleo' => ($_SERVER['APP_ENV'] ?? $_ENV['APP_ENV'] ?? getenv('APP_ENV')) === 'live',
        // O link antigo leva ao novo (ADR 0488 D3 · US-NP-018 passo c): ligado, `/associacoes/m/{token}` válido
        // leva ao app do paciente da mesma pessoa (`/paciente/{token}`), com o MESMO PIN. Desligado por padrão:
        // ligar muda a entrada de todo associado com link antigo; é decisão de [W] depois de conferir em produção.
        // LIGADO em produção 2026-12-05 por [W]; só em `live`, pelo mesmo motivo do link_do_nucleo.
        'link_antigo_leva_ao_app' => ($_SERVER['APP_ENV'] ?? $_ENV['APP_ENV'] ?? getenv('APP_ENV')) === 'live',
    ],

    // C2 (US-ASSOC-027): avisos ao associado pelo WhatsApp (prazos do Direitos, consultas e etapas
    // do laudo), só com o aceite `whatsapp` dele. DESLIGADO por padrão: ligar manda mensagem a
    // pessoas reais pelo Modules/Whatsapp. Literal, sem env() (Larastan noEnvCallsOutsideOfConfig):
    // liga-se por decisão [W], trocando aqui.
    'avisos' => [
        'ligado' => false,
        // Prazo de recurso que acaba em até N dias entra no aviso do dia.
        'dias_prazo' => 5,
    ],
];
