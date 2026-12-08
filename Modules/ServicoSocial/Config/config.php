<?php

/*
 * Parâmetros do Modules/ServicoSocial (ADR 0461 · US-SS-001/002/003).
 *
 * Nada aqui liga o módulo para empresa alguma: habilitação é SÓ pelo pacote
 * `servicosocial_module` do superadmin + permissão `servicosocial.access` do papel.
 */
return [
    'name' => 'ServicoSocial',

    // O laudo sai como subsídio técnico da equipe; nunca certifica a deficiência (BRIEFING · riscos).
    'aviso_subsidio' => 'Subsídio técnico da equipe multiprofissional para a avaliação biopsicossocial (Lei 13.146/2015, art. 2º; Lei 15.176/2025). Não é certificação da deficiência: quem certifica é o órgão competente.',

    /*
     * Seções do laudo conjunto (US-SS-003 · Res. CFESS 557/2009): uma por profissão, cada uma escrita
     * e assinada só por quem tem aquele papel na equipe do plano (LinhaCuidado). `papel` é o papel
     * do LinhaCuidado; `fonte` é a classe do módulo dono que entrega os dados da seção, lida pelo
     * Model dele. Sem fonte (módulo ainda não existe), a seção é texto livre do profissional.
     */
    'secoes' => [
        'medico' => [
            'rotulo' => 'Avaliação médica',
            'papel' => 'medico',
            'conselho' => 'CRM',
            'obrigatoria' => true,
            // Modules/Medicina (lote 2) entra aqui quando existir.
            'fonte' => null,
        ],
        'assistente_social' => [
            'rotulo' => 'Avaliação social',
            'papel' => 'assistente_social',
            'conselho' => 'CRESS',
            'obrigatoria' => true,
            'fonte' => null,
        ],
        'psicologo' => [
            'rotulo' => 'Avaliação psicológica',
            'papel' => 'psicologo',
            'conselho' => 'CRP',
            'obrigatoria' => false,
            // Modules/Psicologia (lote 3) entra aqui quando existir.
            'fonte' => null,
        ],
        'fisioterapeuta' => [
            'rotulo' => 'Avaliação fisioterapêutica',
            'papel' => 'fisioterapeuta',
            'conselho' => 'CREFITO',
            'obrigatoria' => false,
            'fonte' => \Modules\ServicoSocial\Services\Fontes\FonteFisio::class,
        ],
        'terapeuta_ocupacional' => [
            'rotulo' => 'Avaliação funcional (terapia ocupacional)',
            'papel' => 'terapeuta_ocupacional',
            'conselho' => 'CREFITO',
            'obrigatoria' => false,
            // Lida pelo serviço do Modules/TerapiaOcupacional (US-TO-011); sem o pacote da TO, texto livre.
            'fonte' => \Modules\ServicoSocial\Services\Fontes\FonteTerapiaOcupacional::class,
        ],
    ],

    // Conclusão conjunta: respostas Sim/Não marcadas pela equipe, nunca pelo software.
    'conclusao_perguntas' => [
        'impedimento_longo_prazo' => 'Há impedimento de longo prazo de natureza física, mental, intelectual ou sensorial?',
        'barreiras_participacao' => 'Em interação com barreiras, o impedimento pode obstruir a participação plena e efetiva em igualdade de condições?',
        'recomenda_encaminhamento' => 'A equipe recomenda o encaminhamento aos direitos da pessoa com deficiência?',
    ],

    /*
     * Encaminhamentos à rede (US-SS-004). As regras são do Modules/Direitos (ChecklistDireitos); aqui fica só o
     * destino padrão de cada direito na rede, que o assistente social pode trocar ao encaminhar.
     */
    'encaminhamentos' => [
        'destinos' => [
            'pedir_avaliacao' => 'UBS',
            'cipf' => 'FCEE',
            'prioridade' => 'Rede de atendimento',
            'beneficio_incapacidade' => 'INSS',
            'aposentadoria_pcd' => 'INSS',
            'bpc' => 'CRAS / INSS',
            'isencao_veiculo' => 'Receita Federal / Sefaz',
            'horario_especial' => 'Órgão empregador',
            'passe_livre' => 'Ministério dos Transportes / órgão estadual',
        ],
    ],

    /*
     * Ficha socioeconômica compatível com o CadÚnico (US-SS-005), digitada da folha resumo. Listas FECHADAS:
     * valor fora delas é recusado. `validade_meses`: depois disso a tela avisa que o CadÚnico precisa ser
     * atualizado no CRAS.
     */
    'cadunico' => [
        'validade_meses' => 24,
        'faixas' => [
            'extrema_pobreza' => 'Extrema pobreza',
            'pobreza' => 'Pobreza',
            'baixa_renda' => 'Baixa renda',
            'acima' => 'Acima da baixa renda',
        ],
        'beneficios' => [
            'bolsa_familia' => 'Bolsa Família',
            'bpc' => 'BPC',
            'tarifa_social' => 'Tarifa social de energia',
            'outro' => 'Outro benefício',
        ],
        'moradias' => [
            'propria' => 'Própria',
            'alugada' => 'Alugada',
            'cedida' => 'Cedida',
            'outra' => 'Outra',
        ],
    ],

    // Modelos do estudo social e do parecer social (US-SS-002): campo => rótulo.
    'documentos' => [
        'estudo_social' => [
            'rotulo' => 'Estudo social',
            'campos' => [
                'demanda' => 'Identificação e demanda',
                'procedimentos' => 'Procedimentos e instrumentos utilizados',
                'situacao' => 'Situação socioeconômica e familiar',
                'analise' => 'Análise da situação social',
                'consideracoes' => 'Considerações finais',
            ],
        ],
        'parecer_social' => [
            'rotulo' => 'Parecer social',
            'campos' => [
                'demanda' => 'Demanda',
                'analise' => 'Análise',
                'parecer' => 'Parecer técnico',
            ],
        ],
    ],

    /*
     * Rascunho da Jana (E1-04 · ADR 0478). provider/model nulos = padrão do laravel/ai (ADR 0035).
     * Só os provedores cuja API, por contrato, não usa o conteúdo para treinar recebem o pedido
     * (mesma lista da transcrição do Fisio). Sem `env()` aqui (Larastan).
     */
    'jana' => [
        'provider' => null,
        'model' => null,
        'provedores_sem_treino' => ['anthropic', 'openai'],
    ],

    // Assinatura ICP-Brasil: CMS destacado (CAdES) feito pelo assinador do profissional.
    'icp' => [
        // Organização que o emissor do certificado precisa ter.
        'emissor' => 'ICP-Brasil',
        // Arquivo PEM com a cadeia da AC Raiz. Sem ele a assinatura é conferida e a cadeia fica pendente.
        'cadeia' => getenv('SERVICOSOCIAL_ICP_CADEIA') ?: null,
    ],
];
