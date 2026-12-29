<?php

/*
 * Parâmetros do Modules/Clinica (PR C4 · ADR 0474). Nada aqui liga o módulo: habilitar é o pacote
 * `clinica_module` do superadmin (o plano Grátis é um pacote de preço zero com ele).
 *
 * PREÇO: nenhum. Os planos pagos de gestão aparecem como "em breve", com lista de interesse, até o
 * preço sair do piloto (decisão [W] 2026-12-02). Nenhum valor em reais mora neste arquivo.
 */
return [
    'name' => 'Clinica',

    // Versão do texto de aceite do cadastro (termos de uso e política de privacidade da plataforma).
    'aceite_versao' => 'clinica-cadastro-v1',

    // Profissão → conselho. Espelha `ConferenciaDoConselho::PROFISSOES` do C3 (um teste confere).
    'profissoes' => [
        'medicina' => ['rotulo' => 'Medicina', 'conselho' => 'CRM'],
        'psicologia' => ['rotulo' => 'Psicologia', 'conselho' => 'CRP'],
        'nutricao' => ['rotulo' => 'Nutrição', 'conselho' => 'CRN'],
        'servicosocial' => ['rotulo' => 'Serviço social', 'conselho' => 'CRESS'],
        'educacaofisica' => ['rotulo' => 'Educação física', 'conselho' => 'CREF'],
        'terapiaocupacional' => ['rotulo' => 'Terapia ocupacional', 'conselho' => 'CREFITO'],
        'fisio' => ['rotulo' => 'Fisioterapia', 'conselho' => 'CREFITO'],
    ],

    // Profissões em que o atendimento tem nota privada (psicologia; psiquiatria é medicina). Só o autor lê.
    'nota_privada' => ['psicologia', 'medicina'],

    /*
     * Níveis da clínica, por pessoa (Spatie: um papel `clinica.<nivel>#<empresa>` por clínica).
     * A matriz nível × ação é testada como dado (C4-09). Recepção nunca tem permissão clínica.
     */
    'niveis' => [
        'responsavel_tecnico' => [
            'rotulo' => 'Responsável técnico',
            'permissoes' => ['clinica.acesso', 'clinica.pacientes.ver', 'clinica.agenda', 'clinica.financeiro', 'clinica.clinico.ver',
                'clinica.clinico.escrever', 'clinica.clinico.supervisionar', 'clinica.compartilhado.ver', 'clinica.equipe', 'clinica.plano', 'clinica.gestao',
                'clinica.lote.bloquear', 'clinica.lote.pacientes', 'clinica.controlados', 'clinica.controlados.conferir', 'clinica.vacinas', 'clinica.vacinas.cuidar'],
        ],
        // Gestor: números, agenda e dinheiro. Nunca abre prontuário.
        'gestor' => [
            'rotulo' => 'Gestor (sem prontuário)',
            'permissoes' => ['clinica.acesso', 'clinica.pacientes.ver', 'clinica.agenda', 'clinica.financeiro', 'clinica.gestao'],
        ],
        'profissional' => [
            'rotulo' => 'Profissional',
            'permissoes' => ['clinica.acesso', 'clinica.pacientes.ver', 'clinica.agenda', 'clinica.clinico.ver', 'clinica.clinico.escrever',
                'clinica.clinico.supervisionar', 'clinica.compartilhado.ver', 'clinica.controlados', 'clinica.vacinas'],
        ],
        'supervisionado' => [
            'rotulo' => 'Supervisionado',
            'permissoes' => ['clinica.acesso', 'clinica.pacientes.ver', 'clinica.clinico.ver', 'clinica.clinico.escrever', 'clinica.compartilhado.ver'],
        ],
        'recepcao' => [
            'rotulo' => 'Recepção',
            'permissoes' => ['clinica.acesso', 'clinica.pacientes.ver', 'clinica.agenda', 'clinica.financeiro'],
        ],
        'leitura' => [
            'rotulo' => 'Leitura',
            'permissoes' => ['clinica.acesso', 'clinica.pacientes.ver', 'clinica.clinico.ver'],
        ],
    ],

    /*
     * Funções que cada clínica liga em Gestão › Funções ({@see \App\Services\Funcoes\FuncoesDaEmpresa}).
     * Todas nascem desligadas. Nenhuma cobra, avisa paciente ou bloqueia a agenda sem alguém ligar.
     */
    'funcoes' => [
        'horarios' => ['grupo' => 'Agenda', 'rotulo' => 'Horário de trabalho, feriado e férias', 'ajuda' => 'A agenda só aceita consulta dentro do horário de cada profissional e fora de feriado, férias e intervalo.',
            'ajustes' => ['feriados_nacionais' => ['rotulo' => 'Fechar nos feriados nacionais', 'tipo' => 'sim_nao', 'padrao' => true]]],
        'series' => ['grupo' => 'Agenda', 'rotulo' => 'Marcar várias sessões de uma vez', 'ajuda' => 'Marca toda semana no mesmo dia e hora, pulando feriado e horário ocupado, e mostra o que ficou de fora.'],
        'salas' => ['grupo' => 'Agenda', 'rotulo' => 'Salas e equipamentos', 'ajuda' => 'Cada consulta pode ocupar uma sala, e a mesma sala não recebe duas consultas juntas.'],
        'unidades' => ['grupo' => 'Agenda', 'rotulo' => 'Várias unidades', 'ajuda' => 'Agenda e números separados por unidade, com o cadastro do paciente único.'],
        'responsavel' => ['grupo' => 'Agenda', 'rotulo' => 'Responsável de menor ou dependente', 'ajuda' => 'Paciente com menos de 18 anos só é marcado com um responsável identificado.'],
        'faltas' => ['grupo' => 'Agenda', 'rotulo' => 'Regra de falta', 'ajuda' => 'Conta as faltas e, se você quiser, cobra a falta sem aviso.',
            'ajustes' => [
                'cobrar' => ['rotulo' => 'Falta sem aviso', 'tipo' => 'opcao', 'padrao' => 'nao', 'opcoes' => ['nao' => 'não cobra', 'metade' => 'cobra metade da consulta', 'inteira' => 'cobra a consulta inteira']],
                'horas_aviso' => ['rotulo' => 'Horas de antecedência para valer como aviso', 'tipo' => 'inteiro', 'padrao' => 24, 'min' => 0, 'max' => 168],
                'alerta' => ['rotulo' => 'Mostrar na agenda a partir de quantas faltas em 90 dias', 'tipo' => 'inteiro', 'padrao' => 2, 'min' => 1, 'max' => 20],
            ]],
        'espera' => ['grupo' => 'Agenda', 'rotulo' => 'Lista de espera', 'ajuda' => 'Quando abre uma vaga, prepara o convite para o próximo da lista. A vaga fica com o primeiro que aceitar.',
            'ajustes' => ['minutos' => ['rotulo' => 'Minutos para responder', 'tipo' => 'inteiro', 'padrao' => 120, 'min' => 10, 'max' => 2880]]],
        'marcacoes' => ['grupo' => 'Agenda', 'rotulo' => 'Central de marcação', 'ajuda' => 'Fila de quem pediu consulta, com quem está atendendo e o tempo de resposta.'],
        'financeiro' => ['grupo' => 'Dinheiro', 'rotulo' => 'Consulta atendida vira conta a receber', 'ajuda' => 'Ao marcar como atendida, o valor do serviço entra no Financeiro uma vez só. Receber baixa a consulta.',
            'ajustes' => ['vencimento_dias' => ['rotulo' => 'Dias para vencer', 'tipo' => 'inteiro', 'padrao' => 0, 'min' => 0, 'max' => 90]]],
        'repasse' => ['grupo' => 'Dinheiro', 'rotulo' => 'Repasse ao profissional', 'ajuda' => 'Calcula a parte de cada profissional sobre o que foi recebido, consulta por consulta, para você conferir e pagar.'],
        'convenios' => ['grupo' => 'Dinheiro', 'rotulo' => 'Convênios', 'ajuda' => 'Tabela, autorização, guia e lote no padrão TISS, com glosa e recurso. O envio à operadora continua sendo seu.'],
        'materiais' => ['grupo' => 'Dinheiro', 'rotulo' => 'Material usado no atendimento', 'ajuda' => 'Baixa o material do serviço pelo lote que vence primeiro e avisa validade e estoque baixo.',
            'ajustes' => ['dias_validade' => ['rotulo' => 'Avisar quantos dias antes de vencer', 'tipo' => 'inteiro', 'padrao' => 60, 'min' => 1, 'max' => 365]]],
        'lote_recolhido' => ['grupo' => 'Lotes, controlados e vacinas', 'rotulo' => 'Lote recolhido', 'ajuda' => 'Bloqueia o lote para novos usos e lista os pacientes que usaram, para a clínica avisar. O lote bloqueado continua bloqueado se a função for desligada.',
            'ajustes' => ['recepcao_avisa' => ['rotulo' => 'Recepção vê a lista para avisar', 'tipo' => 'sim_nao', 'padrao' => false]]],
        'controlados' => ['grupo' => 'Lotes, controlados e vacinas', 'rotulo' => 'Medicamento controlado', 'ajuda' => 'Anota entrada, uso, perda e contagem, com saldo. Nada se apaga: erro se corrige com estorno. É controle interno. Não envia ao SNGPC e não substitui o livro oficial nem o responsável técnico.',
            'ajustes' => ['segunda_pessoa' => ['rotulo' => 'Segunda pessoa', 'tipo' => 'opcao', 'padrao' => 'nao', 'opcoes' => ['nao' => 'não pede', 'perda' => 'pede na perda, no estorno e no acerto', 'tudo' => 'pede também em cada uso']]]],
        'vacinas' => ['grupo' => 'Lotes, controlados e vacinas', 'rotulo' => 'Vacinas e temperatura', 'ajuda' => 'A dose sai do lote e fica no nome do paciente. Temperatura fora da faixa isola as doses da geladeira. É controle interno. Não envia ao sistema oficial de vacinação e não emite o cartão.'],
        'satisfacao' => ['grupo' => 'Relacionamento', 'rotulo' => 'Pesquisa de satisfação', 'ajuda' => 'Prepara o link da pesquisa depois do atendimento. Você envia; a resposta chega sem mostrar dado clínico.'],
        'sumidos' => ['grupo' => 'Relacionamento', 'rotulo' => 'Pacientes que sumiram', 'ajuda' => 'Lista quem parou de vir, com a mensagem pronta para você enviar a quem aceitou receber.',
            'ajustes' => ['dias' => ['rotulo' => 'Dias sem vir', 'tipo' => 'inteiro', 'padrao' => 45, 'min' => 7, 'max' => 365]]],
        'teleconsulta' => ['grupo' => 'Atendimento', 'rotulo' => 'Consulta por vídeo', 'ajuda' => 'O paciente aceita o termo antes de abrir a sala de vídeo, e o aceite fica guardado com a consulta.'],
        'modelos' => ['grupo' => 'Atendimento', 'rotulo' => 'Modelos de anamnese e evolução', 'ajuda' => 'Textos da própria clínica para começar o registro. Mudar o modelo não muda o que já foi escrito.'],
        'ia_evolucao' => ['grupo' => 'Atendimento', 'rotulo' => 'Rascunho da evolução por IA', 'ajuda' => 'Transforma o ditado ou as anotações em rascunho. Só vale depois que o profissional revisa. Nome, CPF e telefone não saem do sistema.'],
    ],

    /*
     * Endereços do prontuário que entram no registro de acesso ({@see \Modules\Clinica\Http\Middleware\RegistraAcessoAoProntuario}):
     * prefixo → [tabela que leva ao paciente, área, o que foi aberto]. O mais específico vem primeiro.
     */
    'acessos' => ['rotas' => [
        'fisio/agenda/atendimentos/{id}/preparo' => ['fisio_appointments', 'fisio', 'o preparo da consulta'],
        'fisio/documentos-clinica/{documento}' => ['fisio_issued_documents', 'fisio', 'documento da clínica'],
        'fisio/recepcao/documentos/{documento}' => ['fisio_issued_documents', 'recepcao', 'documento da clínica'],
        'fisio/documentos/{documento}' => ['fisio_patient_documents', 'fisio', 'documento do paciente'],
        'fisio/laudos-bps/{laudo}' => ['fisio_laudos_bps', 'fisio', 'o laudo biopsicossocial'],
        'fisio/programas/{id}' => ['fisio_programs', 'fisio', 'o programa de exercícios'],
        'fisio/prontuario/{id}' => ['fisio_patients', 'fisio', 'o prontuário portátil'],
        'fisio/pacientes/{id}' => ['fisio_patients', 'fisio', 'a ficha'],
        'nutricao/planos/{id}' => ['lc_planos', 'nutricao', 'o prontuário'],
        'terapia-ocupacional/planos/{id}' => ['lc_planos', 'terapia_ocupacional', 'o prontuário'],
        'educacao-fisica/planos/{id}' => ['lc_planos', 'educacao_fisica', 'o prontuário'],
        'servico-social/casos/{plano}' => ['lc_planos', 'servico_social', 'o caso'],
    ]],

    // IA do rascunho. Sem provedor aqui, vale o padrão da plataforma, e ele precisa estar na lista.
    'ia' => ['provider' => null, 'model' => null, 'provedores_sem_treino' => ['anthropic', 'openai']],

    'teleconsulta_termo' => [
        'versao' => '2026-12',
        'texto' => 'Aceito ser atendido por vídeo. Sei que posso pedir o atendimento presencial a qualquer momento, que a consulta não será gravada sem o meu acordo e que o registro do atendimento fica no meu prontuário.',
    ],

    'planos' => [
        'gratis' => [
            'nome' => 'Grátis',
            'resumo' => 'Prontuário e tudo o que é clínico, sem prazo.',
            'inclui' => ['Prontuário dos seus pacientes', 'Pacientes indicados pela associação', 'Equipe com níveis de acesso', 'Nota privada só para quem escreveu'],
        ],
        // Pagos: SEM preço. Aparecem como "em breve", com lista de interesse.
        'gestao' => [
            'nome' => 'Gestão',
            'resumo' => 'Para organizar a rotina da clínica.',
            'recursos' => [
                // PR U2: a recepção já marca no Grátis (/clinica/consultas). O pago é o paciente marcar sozinho.
                'agenda' => ['titulo' => 'Agenda online', 'ganho' => 'O paciente marca e remarca pelo celular, sem ligar para a clínica.'],
                'lembretes' => ['titulo' => 'Lembretes por WhatsApp', 'ganho' => 'O paciente recebe o lembrete e confirma com um toque.'],
                'financeiro' => ['titulo' => 'Financeiro', 'ganho' => 'Recebimentos e repasses da clínica num lugar só.'],
                'nfse' => ['titulo' => 'Nota fiscal de serviço', 'ganho' => 'A nota sai sozinha a cada atendimento pago.'],
            ],
        ],
    ],
];