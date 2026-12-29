<?php

declare(strict_types=1);

namespace App\Support\Clinico;

/**
 * O resto do texto livre dos módulos clínicos, fora do catálogo {@see CamposCifrados} (ADR 0473 · RIPD).
 *
 * Toda coluna text/json dos módulos clínicos, do Direitos e do Jurídico precisa estar em UM lugar:
 * no catálogo cifrado (CamposCifrados::MAPA), em CIFRADOS_NO_MODULO (cifrada por regra do próprio
 * módulo), em CIFRADOS_PELO_SERVICO (cifrada por quem grava), em EM_CLARO (vai para o §5 do RIPD, "risco residual") ou em TECNICOS (não é dado de
 * saúde). O teste C1-09 compara com o schema do banco: coluna nova sem lugar reprova, e o RIPD
 * nunca fica incompleto — as listas viram texto pelo {@see \App\Services\VivaFibro\Documentos}.
 */
final class CamposEmClaro
{
    /** Prefixos das tabelas varridas pelo teste (módulos clínicos, Direitos e Jurídico). */
    public const PREFIXOS = ['fisio_', 'med_', 'nut_', 'psi_', 'ss_', 'to_', 'ef_', 'lc_', 'np_', 'clinica_', 'dr_', 'jr_'];

    /** Módulos que declaram o próprio texto em claro na config (chave `ripd`), sem o núcleo citá-los. */
    public const MODULOS_COM_RIPD = ['diagnosticofibro'];

    private const PROGRAMA = 'as orientações do programa de exercícios (quando parar e o que fazer na crise)';

    private const ITENS = 'as anotações dos itens do programa e a justificativa de contraindicação';

    private const PROGRESSAO = 'as anotações de pacote e de progressão';

    private const MEDS = 'os medicamentos anotados na ficha (nome, dose, frequência e motivo da retirada)';

    private const TRANSCRICAO = 'a transcrição de documentos';

    private const SOCIAIS = 'as comorbidades dos dados sociais';

    private const EVENTO = 'a nota de evento de estudo';

    private const PRE = 'o pré-atendimento (pré-anamnese)';

    private const ALERGIA = 'a substância e a reação anotadas numa alergia';

    private const REMEDIO = 'o nome e a forma de uso dos medicamentos';

    private const NP = 'o conteúdo que o paciente compartilha com o profissional (o pacote recebido, o que foi enviado e os registros no padrão de saúde)';

    private const GERADOS = 'os documentos gerados';

    private const CNIS = 'o extrato do CNIS (vínculos e resumo)';

    private const ESTRUT = 'CID, escores e respostas de questionário';


    /**
     * Em claro no banco: grupo => [tabela.coluna => rótulo simples]. Alimenta o §5 do RIPD.
     *
     * @var array<string, array<string, string>>
     */
    public const EM_CLARO = [
        'Fisioterapia' => [
            'fisio_records.body' => 'o prontuário (registros de atendimento)',
            'fisio_issued_documents.conteudo' => 'os documentos clínicos emitidos',
            'fisio_laudos_bps.dados' => 'o laudo biopsicossocial',
            'fisio_patients.goals' => 'os objetivos do paciente',
            'fisio_patients.condition_flags' => 'os sinais de atenção da ficha',
            'fisio_programs.stop_instruction' => self::PROGRAMA,
            'fisio_programs.crisis_items' => self::PROGRAMA,
            'fisio_program_items.notes' => self::ITENS,
            'fisio_program_items.contraindication_ack_flags' => self::ITENS,
            'fisio_program_items.contraindication_justification' => self::ITENS,
            'fisio_package_ledger.note' => self::PROGRESSAO,
            'fisio_progression_decisions.note' => self::PROGRESSAO,
            'fisio_progression_decisions.evidence' => self::PROGRESSAO,
            'fisio_patient_medications.name' => self::MEDS,
            'fisio_patient_medications.dose' => self::MEDS,
            'fisio_patient_medications.frequency' => self::MEDS,
            'fisio_patient_medications.removed_reason' => self::MEDS,
            'fisio_appointments.cancel_reason' => 'o motivo de cancelamento de horário',
            'fisio_schedule_blocks.reason' => 'o motivo de bloqueio de horário',
            'fisio_study_participants.exit_reason' => 'o motivo de saída de estudo',
            'fisio_patient_documents.removed_reason' => 'o motivo de retirada de documento',
            'fisio_patient_documents.note' => 'as notas dos documentos do paciente',
            'fisio_document_transcriptions.suggested' => self::TRANSCRICAO,
            'fisio_document_transcriptions.confirmed' => self::TRANSCRICAO,
            'fisio_document_transcriptions.corrected' => self::TRANSCRICAO,
            'fisio_patient_social.comorbidades' => self::SOCIAIS,
            'fisio_patient_social.comorbidades_outras' => self::SOCIAIS,
            'fisio_patient_social.sintomas_ha' => self::SOCIAIS,
            'fisio_study_adverse_events.detail' => self::EVENTO,
            'fisio_study_adverse_events.review_note' => self::EVENTO,
            'fisio_study_ai_suggestions.text' => 'a sugestão do assistente de pesquisa (sem identificação)',
        ],
        'O que o próprio paciente envia na Fisioterapia' => [
            'fisio_checkins.note' => 'a nota do check-in',
            'fisio_checkins.red_flags' => 'os sinais de alerta marcados no check-in',
            'fisio_checkins.red_flags_avisados' => 'os sinais de alerta marcados no check-in',
            'fisio_pre_anamneses.body' => self::PRE,
            'fisio_pre_anamneses.red_flags' => self::PRE,
            'fisio_appointments.patient_note' => 'o recado ao marcar horário',
        ],
        'Clínica' => [
            'clinica_consulta_eventos.motivo' => 'o motivo de remarcar ou cancelar a consulta e o horário de antes',
            'clinica_consulta_eventos.antes' => 'o motivo de remarcar ou cancelar a consulta e o horário de antes',
            'clinica_guias.glosa_motivo' => 'o motivo da glosa do convênio',
        ],
        'Medicina' => [
            'med_alergias.substancia' => self::ALERGIA,
            'med_alergias.reacao' => self::ALERGIA,
            'med_medicamentos.nome' => self::REMEDIO,
            'med_medicamentos.posologia' => self::REMEDIO,
        ],
        'Nutrição' => [
            'nut_antropometrias.observacao' => 'a observação de uma medida do corpo',
        ],
        'Terapia Ocupacional' => [
            'to_pacing_registros.nota' => 'a nota do registro diário de energia',
            'to_pacing_cotas.orientacao' => 'a orientação da cota de energia',
            'to_aplicacoes.detalhe' => 'o detalhe da aplicação de um instrumento',
            'to_termos.texto' => 'o texto do termo de telessaúde',
        ],
        'Educação Física' => [
            'ef_passagens.restricoes' => 'as restrições anotadas na passagem de cuidado',
        ],
        'Serviço Social' => [
            'ss_transferencias.motivo' => 'o motivo de uma transferência',
            'ss_laudo_secoes.dados_modulo' => 'os dados de outros módulos copiados numa seção do laudo',
        ],
        'Plano de cuidado' => [
            'lc_metas.descricao' => 'a descrição das metas',
            'lc_planos.titulo' => 'o título do plano de cuidado',
        ],
        'Núcleo do paciente' => [
            'np_recebimentos.pacote' => self::NP,
            'np_envios.recursos' => self::NP,
            'np_recursos_fhir.recurso' => self::NP,
            'np_contribuicoes.titulo' => self::NP,
        ],
        'Direitos' => [
            'dr_pedidos.observacao' => 'a observação do pedido',
            'dr_eventos.detalhe' => 'o detalhe dos eventos do pedido',
            'dr_documentos.campos' => self::GERADOS,
            'dr_documentos.texto' => self::GERADOS,
        ],
        'Jurídico' => [
            'jr_documentos.campos' => self::GERADOS,
            'jr_documentos.texto' => self::GERADOS,
            'jr_cnis.vinculos' => self::CNIS,
            'jr_cnis.resumo' => self::CNIS,
            'jr_quesitos.texto' => 'os quesitos',
            'jr_provas.titulo' => 'o título das provas',
            'jr_prazos.descricao' => 'a descrição dos prazos',
            'jr_autorizacoes.motivo_revogacao' => 'o motivo de revogação de uma autorização',
            'jr_casos.titulo' => 'o título do caso, das peças e dos compromissos',
            'jr_pecas.titulo' => 'o título do caso, das peças e dos compromissos',
            'jr_compromissos.titulo' => 'o título do caso, das peças e dos compromissos',
            'jr_andamentos.texto' => 'os andamentos do processo e o resumo escrito para o cliente',
            'jr_andamentos.para_cliente' => 'os andamentos do processo e o resumo escrito para o cliente',
            'jr_publicacoes.texto' => 'as publicações do Diário',
            'jr_prazos.motivo_cancelamento' => 'o motivo de cancelamento de prazo',
            'jr_peca_versoes.fontes' => 'as fontes e a observação de cada versão de peça',
            'jr_peca_versoes.observacao' => 'as fontes e a observação de cada versão de peça',
            'jr_diligencias.pedido' => 'o pedido e o relato da diligência do correspondente',
            'jr_diligencias.relato' => 'o pedido e o relato da diligência do correspondente',
            'jr_cadastros.arquivos' => 'a lista dos arquivos do pré-cadastro (nome e lugar)',
            'jr_barreiras.motivo' => 'o motivo de uma pessoa da equipe não ver um cliente',
            'jr_cobrancas.descricao' => 'a descrição de honorários, despesas e valores do cliente',
            'jr_custodia.descricao' => 'a descrição de honorários, despesas e valores do cliente',
            'jr_despesas.tirada_motivo' => 'por que uma despesa ou hora lançada errado saiu das contas',
            'jr_horas.tirada_motivo' => 'por que uma despesa ou hora lançada errado saiu das contas',
            'jr_despesas.descricao' => 'a descrição de honorários, despesas e valores do cliente',
        ],
        'Dados de saúde estruturados' => [
            'med_registros.cids_secundarios' => self::ESTRUT,
            'med_escores.respostas' => self::ESTRUT,
            'fisio_questionnaires.answers' => self::ESTRUT,
            'to_aplicacoes.respostas' => self::ESTRUT,
            'ss_laudos.conclusao_respostas' => self::ESTRUT,
            'np_diario.respostas' => 'as respostas do diário do dia (opções fechadas: sono, cansaço, humor, o que ajudou)',
            'lc_respostas.respostas' => self::ESTRUT,
            'lc_evolucoes.escores' => self::ESTRUT,
            'ss_encaminhamentos.respostas' => 'as respostas (sim/não) da triagem do encaminhamento à rede',
        ],
    ];
    private const CERT = 'Fisioterapia — o certificado digital do profissional e a senha dele';

    /**
     * Cifradas por regra do próprio módulo (cast `encrypted*` ou cifra por empresa), fora do catálogo.
     * tabela.coluna => [Model, atributo, rótulo]. O teste confere o cast no Model.
     *
     * @var array<string, array{0: class-string, 1: string, 2: string}>
     */
    public const CIFRADOS_NO_MODULO = [
        'psi_registros.conteudo' => [\Modules\Psicologia\Entities\Registro::class, 'conteudo', 'Psicologia — o registro privado do psicólogo (chave por empresa)'],
        'clinica_atendimentos.evolucao' => [\Modules\Clinica\Entities\Atendimento::class, 'evolucao', 'Clínica — a evolução e a nota privada do atendimento'],
        'clinica_atendimentos.nota_privada' => [\Modules\Clinica\Entities\Atendimento::class, 'nota_privada', 'Clínica — a evolução e a nota privada do atendimento'],
        'clinica_rascunhos.evolucao' => [\Modules\Clinica\Entities\Rascunho::class, 'evolucao', 'Clínica — a evolução e a nota privada do atendimento'],
        'clinica_rascunhos.nota_privada' => [\Modules\Clinica\Entities\Rascunho::class, 'nota_privada', 'Clínica — a evolução e a nota privada do atendimento'],
        'ss_sigilosos.texto' => [\Modules\ServicoSocial\Entities\Sigiloso::class, 'texto', 'Serviço Social — o texto sigiloso'],
        'ss_documentos.campos' => [\Modules\ServicoSocial\Entities\Documento::class, 'campos', 'Serviço Social — os campos dos documentos'],
        'jr_provas.texto_lido' => [\Modules\Juridico\Entities\Prova::class, 'texto_lido', 'Jurídico — o texto lido das provas e o trecho ligado a cada quesito'],
        'jr_prova_quesito.trecho' => [\Modules\Juridico\Entities\ProvaQuesito::class, 'trecho', 'Jurídico — o texto lido das provas e o trecho ligado a cada quesito'],
        'jr_eventos_funcionais.descricao' => [\Modules\Juridico\Entities\EventoFuncional::class, 'descricao', 'Jurídico — a descrição dos eventos funcionais'],
        'jr_provas.sugestao' => [\Modules\Juridico\Entities\Prova::class, 'sugestao', 'Jurídico — o rascunho da leitura das provas, a justificativa das sugestões da matriz e o texto dos pedidos das lacunas'],
        'jr_sugestoes_matriz.motivo' => [\Modules\Juridico\Services\Quesitos\SugestaoDaMatriz::class, 'motivo', 'Jurídico — o rascunho da leitura das provas, a justificativa das sugestões da matriz e o texto dos pedidos das lacunas'],
        'jr_pedidos_lacuna.texto' => [\Modules\Juridico\Services\Lacunas\PedidoDaLacuna::class, 'texto', 'Jurídico — o rascunho da leitura das provas, a justificativa das sugestões da matriz e o texto dos pedidos das lacunas'],
        'fisio_professional_certificates.pfx' => [\Modules\Fisio\Entities\CertificadoProfissional::class, 'pfx', self::CERT],
        'fisio_professional_certificates.senha' => [\Modules\Fisio\Entities\CertificadoProfissional::class, 'senha', self::CERT],
        'psi_documentos.conteudo' => [\Modules\Psicologia\Entities\Documento::class, 'conteudo', 'Psicologia — os documentos emitidos e as respostas das escalas (chave por empresa)'],
        'psi_escalas.respostas' => [\Modules\Psicologia\Entities\Escala::class, 'respostas', 'Psicologia — os documentos emitidos e as respostas das escalas (chave por empresa)'],
        'ss_encaminhamentos.retorno' => [\Modules\ServicoSocial\Entities\Encaminhamento::class, 'retorno', 'Serviço Social — o retorno dos encaminhamentos à rede'],
        'ss_fichas_socioeconomicas.codigo_familiar' => [\Modules\ServicoSocial\Entities\FichaSocioeconomica::class, 'codigo_familiar', 'Serviço Social — o código familiar do CadÚnico e a observação da ficha socioeconômica'],
        'ss_fichas_socioeconomicas.observacao' => [\Modules\ServicoSocial\Entities\FichaSocioeconomica::class, 'observacao', 'Serviço Social — o código familiar do CadÚnico e a observação da ficha socioeconômica'],
    ];

    /**
     * Cifradas pelo serviço que grava (`Crypt::encryptString`), em tabela sem Model próprio.
     * tabela.coluna => [classe que grava, rótulo]. O teste confere a cifra no ponto da gravação.
     *
     * @var array<string, array{0: class-string, 1: string}>
     */
    public const CIFRADOS_PELO_SERVICO = [
        'clinica_guias.carteira' => [\Modules\Clinica\Services\ConveniosDaClinica::class, 'Clínica — a carteira do convênio, o recurso de glosa e o lote enviado à operadora'],
        'clinica_guias.recurso' => [\Modules\Clinica\Services\ConveniosDaClinica::class, 'Clínica — a carteira do convênio, o recurso de glosa e o lote enviado à operadora'],
        'clinica_lotes.xml' => [\Modules\Clinica\Services\ConveniosDaClinica::class, 'Clínica — a carteira do convênio, o recurso de glosa e o lote enviado à operadora'],
        'clinica_pedidos_titular.pedido' => [\Modules\Clinica\Services\PedidosDoTitular::class, 'Clínica — o pedido do titular dos dados e a resposta'],
        'clinica_pedidos_titular.resposta' => [\Modules\Clinica\Services\PedidosDoTitular::class, 'Clínica — o pedido do titular dos dados e a resposta'],
        'clinica_satisfacao.comentario' => [\Modules\Clinica\Services\SatisfacaoDaClinica::class, 'Clínica — o comentário da pesquisa de satisfação'],
        'clinica_historicos.texto' => [\Modules\Clinica\Services\ImportacaoDePacientes::class, 'Clínica — o histórico trazido de outro sistema'],
        'clinica_lancamentos.dose' => [\Modules\Clinica\Services\LancamentosPorLote::class, 'Clínica — a dose e o motivo anotados nos controlados e nas vacinas'],
        'clinica_lancamentos.motivo' => [\Modules\Clinica\Services\LancamentosPorLote::class, 'Clínica — a dose e o motivo anotados nos controlados e nas vacinas'],
        'clinica_contagem_respostas.explicacao' => [\Modules\Clinica\Services\LivroDeControlados::class, 'Clínica — a explicação da diferença na contagem do controlado'],
        'jr_cadastros.dados' => [\Modules\Juridico\Services\Escritorio\LinksDoEscritorio::class, 'Jurídico — o que a pessoa escreve no pré-cadastro'],
        'jr_partes.documento' => [\Modules\Juridico\Services\Escritorio\ProcessosDoCaso::class, 'Jurídico — o CPF ou CNPJ das partes do processo'],
        'jr_peca_versoes.texto' => [\Modules\Juridico\Services\Escritorio\PecasDoEscritorio::class, 'Jurídico — o texto das peças'],
    ];

    /**
     * Texto que não é dado de saúde de uma pessoa: configuração, biblioteca, auditoria, assinatura
     * criptográfica e listas de tipos/permissões. tabela.coluna => por quê.
     *
     * @var array<string, string>
     */
    public const TECNICOS = [
        'fisio_exercises.steps' => 'biblioteca de exercícios (sem dado de paciente)',
        'fisio_exercises.safety_notes' => 'biblioteca de exercícios (sem dado de paciente)',
        'fisio_exercises.contraindication_flags' => 'biblioteca de exercícios (sem dado de paciente)',
        'fisio_exercises.synonyms' => 'biblioteca de exercícios (sem dado de paciente)',
        'fisio_exercises.equipment' => 'biblioteca de exercícios (sem dado de paciente)',
        'fisio_protocols.items' => 'biblioteca de protocolos (sem dado de paciente)',
        'fisio_protocols.notes' => 'biblioteca de protocolos (sem dado de paciente)',
        'fisio_checkins.done_item_ids' => 'ids dos exercícios feitos',
        'fisio_waitlist.preferences' => 'preferência de horário',
        'fisio_booking_settings.open_slots' => 'configuração da agenda',
        'fisio_booking_settings.policy_text' => 'configuração da agenda',
        'fisio_settings.value' => 'configuração da clínica',
        'fisio_study_moments.instruments' => 'configuração do estudo',
        'fisio_studies.lock_reason' => 'motivo da trava do estudo (administração da pesquisa)',
        'fisio_studies.title' => 'título do estudo (administração da pesquisa)',
        'fisio_packages.title' => 'nome do pacote de sessões (comercial)',
        'fisio_jornada_eventos.titulo' => 'título fixo por tipo de evento da linha do tempo (sem texto clínico)',
        'ss_rascunhos_ia.fontes' => 'rótulos do que a IA leu para o rascunho, sem o dado',
        'np_importacoes.resumo' => 'contagem de registros por tipo da importação, sem o conteúdo',
        'to_termos.texto_hash' => 'hash do texto do termo',
        'nut_termos_telenutricao.texto_hash' => 'hash do texto do termo',
        'np_consentimentos.texto_versao' => 'versão do texto do consentimento',
        'np_consentimentos.texto_sha256' => 'hash do texto do consentimento',
        'jr_cnis.texto_hash' => 'hash do extrato',
        'jr_documentos.texto_hash' => 'hash do documento',
        'fisio_document_templates.body' => 'modelo de documento da clínica (sem dado de paciente)',
        'med_acessos.detalhes' => 'registro de acesso',
        'psi_acessos.detalhes' => 'registro de acesso',
        'ss_assinaturas.assinatura_cms' => 'assinatura criptográfica',
        'ss_auditoria.detalhes' => 'registro de auditoria',
        'to_termos.modalidades' => 'lista de modalidades do termo',
        'lc_acessos.detalhes' => 'registro de acesso',
        'lc_assinaturas.assinatura' => 'assinatura criptográfica',
        'np_auditoria.detalhes' => 'registro de auditoria',
        'np_consentimentos.tipos' => 'lista de tipos consentidos',
        'np_envios.tipos' => 'lista de tipos enviados',
        'np_recebimentos.tipos' => 'lista de tipos recebidos',
        'np_convites_profissional.permissoes' => 'lista de permissões do convite',
        'clinica_bloqueios.motivo' => 'motivo do bloqueio da agenda da equipe (sem dado de paciente)',
        'clinica_material_movimentos.motivo' => 'motivo do ajuste de estoque de material',
        'clinica_lote_eventos.motivo' => 'motivo do bloqueio ou da liberação do lote (a tela pede para não citar paciente)',
        'clinica_modelos.titulo' => 'modelo de texto da clínica (sem dado de paciente)',
        'clinica_modelos.corpo' => 'modelo de texto da clínica (sem dado de paciente)',
        'jr_passos.titulo' => 'tarefa padrão de cada etapa (sem dado de cliente)',
        'jr_autorizacoes.escopo' => 'escopo da autorização',
        'jr_assinaturas.assinatura_cms' => 'assinatura criptográfica',
        'jr_acessos.detalhes' => 'registro de acesso',
    ];

    /**
     * EM_CLARO mais o que cada módulo de MODULOS_COM_RIPD declara na própria config (grupo antes dos
     * dados estruturados; os estruturados dele entram no grupo comum).
     *
     * @return array<string, array<string, string>>
     */
    public static function emClaro(): array
    {
        $grupos = self::EM_CLARO;
        $estrut = $grupos['Dados de saúde estruturados'];
        unset($grupos['Dados de saúde estruturados']);
        foreach (self::MODULOS_COM_RIPD as $modulo) {
            $r = (array) config($modulo.'.ripd', []);
            if (! empty($r['em_claro'])) {
                $grupos[(string) ($r['grupo'] ?? $modulo)] = (array) $r['em_claro'];
            }
            $estrut += (array) ($r['estruturados'] ?? []);
        }
        $grupos['Dados de saúde estruturados'] = $estrut;

        return $grupos;
    }

    /** @return array<string, string> TECNICOS mais os declarados pelos módulos com RIPD próprio. */
    public static function tecnicos(): array
    {
        $t = self::TECNICOS;
        foreach (self::MODULOS_COM_RIPD as $modulo) {
            $t += (array) config($modulo.'.ripd.tecnicos', []);
        }

        return $t;
    }

    /** Nome de coluna VARCHAR que costuma guardar texto livre: o teste por schema varre estas também. */
    public const NOMES_DE_TEXTO_LIVRE = '/(motivo|descricao|observac|nota|reason|note|dose|titulo|title|texto|orientac|posolog|reac|substanc|queixa|sintoma|conduta|anamnese|historia|resumo)/i';

    /** Prefixos varridos: os fixos mais os das tabelas declaradas pelos módulos com RIPD próprio. */
    public static function prefixos(): array
    {
        $p = self::PREFIXOS;
        foreach (self::emClaro() as $campos) {
            foreach (array_keys($campos) as $tc) {
                $p[] = strtok($tc, '_').'_';
            }
        }

        return array_values(array_unique($p));
    }

    /** @return list<string> uma linha por grupo: "Grupo: rótulo, rótulo e rótulo." */
    public static function linhasEmClaro(): array
    {
        $linhas = [];
        foreach (self::emClaro() as $grupo => $campos) {
            $linhas[] = $grupo.': '.self::juntar(array_values(array_unique(array_values($campos)))).'.';
        }

        return $linhas;
    }

    /** @return list<string> uma linha por rótulo (sem repetir). */
    public static function linhasCifradasNoModulo(): array
    {
        $rotulos = array_merge(array_column(self::CIFRADOS_NO_MODULO, 2), array_column(self::CIFRADOS_PELO_SERVICO, 1));

        return array_values(array_unique(array_map(fn (string $r) => $r.'.', $rotulos)));
    }

    /** @param list<string> $itens */
    private static function juntar(array $itens): string
    {
        $ultimo = array_pop($itens);

        return $itens === [] ? (string) $ultimo : implode(', ', $itens).' e '.$ultimo;
    }
}