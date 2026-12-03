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
                'clinica.clinico.escrever', 'clinica.clinico.supervisionar', 'clinica.compartilhado.ver', 'clinica.equipe', 'clinica.plano'],
        ],
        'profissional' => [
            'rotulo' => 'Profissional',
            'permissoes' => ['clinica.acesso', 'clinica.pacientes.ver', 'clinica.agenda', 'clinica.clinico.ver', 'clinica.clinico.escrever',
                'clinica.clinico.supervisionar', 'clinica.compartilhado.ver'],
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