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
        // Um link só (ADR 0488 · US-NP-018): "Gerar link" e o cadastro pelo QR entregam sempre o link do app
        // do paciente. O link antigo da área (e as chaves link_do_nucleo / link_antigo_leva_ao_app) saiu em
        // 2026-12-05 por decisão [W] ("pode remover o link antigo, ninguém vai usar mais").
    ],

    /*
     * Funções que cada associação liga em Gestão › Funções ({@see \App\Services\Funcoes\FuncoesDaEmpresa}). Nascem
     * desligadas. Prazo, quórum e recurso vêm do estatuto de cada uma, por isso são ajustes.
     */
    'funcoes' => [
        'aprovar_cadastro' => ['grupo' => 'Associados', 'rotulo' => 'Diretoria aprova quem se cadastra pelo link', 'ajuda' => 'A pessoa confirma o número e fica aguardando. Só vira associada, com carteirinha e cobrança, depois da aprovação.'],
        'categorias' => ['grupo' => 'Associados', 'rotulo' => 'Categorias, isenção e desconto social', 'ajuda' => 'Cada categoria tem o seu valor e diz se vota. O isento não recebe cobrança.'],
        'exclusao' => ['grupo' => 'Associados', 'rotulo' => 'Exclusão com defesa e recurso', 'ajuda' => 'Guarda motivo, defesa, decisão e recurso, e só desliga depois do prazo.',
            'ajustes' => ['dias_defesa' => ['rotulo' => 'Dias para a defesa', 'tipo' => 'inteiro', 'padrao' => 15, 'min' => 1, 'max' => 90], 'dias_recurso' => ['rotulo' => 'Dias para o recurso', 'tipo' => 'inteiro', 'padrao' => 15, 'min' => 1, 'max' => 90]]],
        'carteirinha_em_dia' => ['grupo' => 'Associados', 'rotulo' => 'Carteirinha só vale em dia', 'ajuda' => 'Com mensalidades atrasadas, a conferência da carteirinha diz que ela não vale. Pagou, volta a valer.',
            'ajustes' => ['meses' => ['rotulo' => 'A partir de quantas mensalidades atrasadas', 'tipo' => 'inteiro', 'padrao' => 3, 'min' => 1, 'max' => 24]]],
        'sair_sem_cobranca' => ['grupo' => 'Dinheiro', 'rotulo' => 'Parar a mensalidade de quem sai', 'ajuda' => 'Ao desligar alguém, a mensalidade dos meses seguintes para sozinha. O que ficou em aberto continua no Financeiro.'],
        'acordos' => ['grupo' => 'Dinheiro', 'rotulo' => 'Acordo de atrasados', 'ajuda' => 'Troca as mensalidades vencidas por parcelas que somam o mesmo valor.'],
        'doacoes' => ['grupo' => 'Dinheiro', 'rotulo' => 'Doações e recibos', 'ajuda' => 'Doador avulso ou de todo mês, recibo numerado, recibo do ano e lista de quem falhou. Não cobra ninguém.'],
        'contribuicao' => ['grupo' => 'Dinheiro', 'rotulo' => 'Contribuição das filiadas', 'ajuda' => 'A rede lança a contribuição de cada associação filiada, uma por mês, quando você pedir.',
            'ajustes' => ['valor' => ['rotulo' => 'Valor', 'tipo' => 'decimal', 'padrao' => 0, 'min' => 0, 'max' => 100000], 'base' => ['rotulo' => 'Conta', 'tipo' => 'opcao', 'padrao' => 'fixo', 'opcoes' => ['fixo' => 'valor fixo por associação', 'associado' => 'por associado ativo']],
                'dia' => ['rotulo' => 'Dia do vencimento', 'tipo' => 'inteiro', 'padrao' => 10, 'min' => 1, 'max' => 28]]],
        'conselho' => ['grupo' => 'Diretoria', 'rotulo' => 'Parecer do conselho fiscal', 'ajuda' => 'As contas do período ficam congeladas e cada conselheiro concorda com a própria conta.',
            'ajustes' => ['minimo' => ['rotulo' => 'Quantos conselheiros precisam concordar', 'tipo' => 'inteiro', 'padrao' => 3, 'min' => 1, 'max' => 10]]],
        'mandato' => ['grupo' => 'Diretoria', 'rotulo' => 'Aviso de fim de mandato', 'ajuda' => 'Avisa na gestão antes de o mandato da diretoria acabar.', 'ajustes' => ['dias' => ['rotulo' => 'Dias antes', 'tipo' => 'inteiro', 'padrao' => 90, 'min' => 7, 'max' => 365]]],
        'corta_acesso' => ['grupo' => 'Diretoria', 'rotulo' => 'Tirar o acesso de quem deixou a diretoria', 'ajuda' => 'Ao gravar a diretoria nova, quem saiu perde a entrada no sistema desta associação. Vale para quem foi ligado ao cargo em Gestão, Números, ou tem o nome igual ao da ata; nome só parecido vira aviso. Desligado, o sistema só mostra a lista.'],
        'perfis' => ['grupo' => 'Diretoria', 'rotulo' => 'Perfis: secretaria, tesouraria, projetos e saúde', 'ajuda' => 'Quem tem um perfil abre só a parte dele. Quem não tem perfil continua como está.'],
        'convocacao' => ['grupo' => 'Assembleia', 'rotulo' => 'Regras de convocação do estatuto', 'ajuda' => 'Recusa data antes do prazo, marca a segunda convocação e confere o quórum para abrir.',
            'ajustes' => ['dias' => ['rotulo' => 'Dias de antecedência', 'tipo' => 'inteiro', 'padrao' => 15, 'min' => 0, 'max' => 60], 'segunda_minutos' => ['rotulo' => 'Minutos até a segunda convocação', 'tipo' => 'inteiro', 'padrao' => 30, 'min' => 0, 'max' => 1440],
                'quorum' => ['rotulo' => 'Quórum da primeira, em % dos associados', 'tipo' => 'inteiro', 'padrao' => 50, 'min' => 1, 'max' => 100], 'segunda_quorum' => ['rotulo' => 'Mínimo de presentes na segunda', 'tipo' => 'inteiro', 'padrao' => 1, 'min' => 1, 'max' => 1000]]],
        'votacao' => ['grupo' => 'Assembleia', 'rotulo' => 'Votação e eleição pela internet', 'ajuda' => 'Cada associado apto vota uma vez, pelo link dele. Na eleição o voto é secreto e cada um confere o recibo na apuração.'],
        'eventos' => ['grupo' => 'Atividades', 'rotulo' => 'Eventos com inscrição', 'ajuda' => 'Link de inscrição com limite de vagas e fila de espera.'],
        'voluntarios' => ['grupo' => 'Atividades', 'rotulo' => 'Voluntários', 'ajuda' => 'Termo aceito pelo link, horas e certificado que se confere pelo código.'],
        'alimentos' => ['grupo' => 'Atividades', 'rotulo' => 'Alimentos doados e cestas', 'ajuda' => 'Recebe o alimento com a validade, entrega cestas tirando primeiro o que vence antes e monta a prestação de contas do doador. A segunda cesta no mês para a mesma família pede autorização.',
            'ajustes' => ['dias_aviso' => ['rotulo' => 'Avisar quantos dias antes de vencer', 'tipo' => 'inteiro', 'padrao' => 30, 'min' => 1, 'max' => 365]]],
        'emprestimos' => ['grupo' => 'Atividades', 'rotulo' => 'Empréstimo de bens a associados', 'ajuda' => 'Cadeira de rodas e outros bens do Patrimônio, com prazo, devolução e aviso na tela na véspera e no atraso. Não manda mensagem a ninguém.',
            'ajustes' => ['dias' => ['rotulo' => 'Prazo padrão, em dias', 'tipo' => 'inteiro', 'padrao' => 30, 'min' => 1, 'max' => 365]]],
        'transparencia' => ['grupo' => 'Atividades', 'rotulo' => 'Página de transparência', 'ajuda' => 'Página pública com diretoria, parcerias e contas aprovadas. Só abre depois que você publicar.'],
    ],

    'termo_voluntario' => [
        'versao' => '2026-12',
        // Lei 9.608/1998: atividade não remunerada, sem vínculo de emprego, com termo que diz o objeto e as condições.
        'texto' => 'Aceito fazer trabalho voluntário nesta associação, na atividade descrita acima. Sei que o trabalho não é pago, não gera vínculo de emprego nem obrigação trabalhista ou previdenciária (Lei 9.608/1998), que posso parar quando quiser avisando a associação, e que despesas só são devolvidas quando autorizadas antes, por escrito.',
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
