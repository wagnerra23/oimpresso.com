---
module: Fisio
purpose: "Vertical de fisioterapia: programa de exercícios domiciliares, portal do paciente por link + PIN, constância (check-in, jogo, lembrete WhatsApp), prontuário conforme COFFITO e painel de risco de abandono. Decidido pela ADR 0437 em 2026-10-18."
migracao_ui: "n/a — módulo novo, nasce Inertia (sem Blade)"
contains:
  - "Services/Portal/CartaoDaFisioterapia e AgendaDaFisioterapia — a Fisioterapia como cartão e como agenda no app do paciente do núcleo; consentimentos do app delegados ao NucleoPaciente (ADR 0485 D4 · US-NP-015)"
  - "EscalasPreConsultaController — \"Como você está?\" antes da consulta, link assinado (E1-03 · ADR 0478)"
  - "PortalAgendaRapidaController — próximos horários com qualquer profissional, agendar em 3 toques (E1-06)"
  - "PreparoDaConsultaController — preparo da consulta: escalas, o que mudou e linha do tempo (E1-03/E1-07)"
  - "ProntuarioPortatilController — prontuário FHIR/PDF que vai e volta com autoria e assinatura (E1-09)"
  - "Cadastro de pacientes (perfil clínico 1:1 sobre contacts) e prontuário append-only (Res. COFFITO 414/2012)"
  - "Busca de contato para o cadastro e criação do contato na hora pelo ContactUtil do core (UC-FPI-06/07)"
  - "Biblioteca de exercícios, protocolos-modelo e programa por paciente"
  - "Portal público do paciente (token HMAC + PIN, consentimentos, check-in, telemonitoramento Res. 619/2025)"
  - "Cartões de outros módulos da linha de cuidado no portal — Contracts/CartaoDoPortal + Services/ExtensoesDoPortal (o Fisio mostra o link; o dado é do outro módulo · US-TO-004)"
  - "Jogo de constância (ledger de XP append-only, nível e sequência derivados)"
  - "Painel e fila de atenção do profissional"
  - "BibliotecaController"
  - "BibliotecaMidiaController"
  - "Foto ou vídeo curto do exercício próprio da clínica (UC-FBI-05..07) — servida por rota com checagem de empresa"
  - "BibliotecaFavoritosController — favoritos do profissional na empresa (fisio_exercise_favorites)"
  - "DataController"
  - "PainelController"
  - "InstallController"
  - "PacientesController"
  - "RegistrosController"
  - "ResponsavelController"
  - "Fisioterapeuta responsável pelo paciente e transferência registrada no activity_log"
  - "QuestionariosController"
  - "ProgramasController"
  - "ProtocolosController"
  - "Editor de programa por paciente, protocolos-modelo (aplicar e copiar para a clínica) e aviso de contraindicação que não bloqueia (US-FISIO-006)"
  - "ProntuarioPdfController"
  - "Exportação do prontuário em PDF (dompdf, registrada no activity_log) — UC-FPS-19..20"
  - "FolhaProgramaController — folha A4 do programa para imprimir, sem QR do portal (B-12)"
  - "Questionários de uso livre (EVA, RMDQ, PSFS, LEFS, SPADI) com pontuação calculada no servidor (US-FISIO-011)"
  - "PortalController — portal público do paciente: PIN com trava, consentimentos separados, lista do dia (US-FISIO-007a)"
  - "PortalLinkController — link do portal gerado e revogado na ficha (US-FISIO-007a)"
  - "EnvioWhatsappController — envio do link do portal pelo módulo Whatsapp (fila) ou wa.me manual sem canal ativo (US-FISIO-009)"
  - "Pacote de sessões: saldo derivado do ledger append-only fisio_package_ledger, sem valor em dinheiro (SaldoDoPacote, US-FISIO-020)"
  - "PacotesController — aba Pacote e cobrança: abre pacote e registra sessão; títulos e NFS-e só lidos do Financeiro e do NFSe (US-FISIO-021)"
  - "PacoteComprovanteController — comprovante (voucher) do pacote de sessões em PDF, só sessões e sem valor (US-FISIO-021, UC-FPK-10)"
  - "VendaDoPacoteObserver — liga a venda do núcleo ao pacote pelo id; venda cancelada tira a sobra do saldo, sem tocar no Financeiro (US-FISIO-022)"
  - "VendaDoPacote + LigarVendaAoPacote — Vender/Renovar pacote abre a venda do núcleo com paciente, serviço e origem fisio_pacote:<id>; a venda finalizada liga ao pacote ou soma as sessões, idempotente pela ref venda:<id> (US-FISIO-022)"
  - "FiscalController — documentos fiscais do dia: NFS-e lida do NFSe e fila do Receita Saúde sobre transaction_payments; grava só a marca de envio em fisio_health_receipts (US-FISIO-023)"
  - "ConfiguracoesController — Configurações › WhatsApp: a clínica escolhe o canal (manual, oficial, QR com aceite de risco), teto e silêncio, em fisio_settings (Lote 5)"
  - "OnboardingController — primeira configuração da clínica em 5 passos (perfil, PF/PJ, canal, protocolos, conclusão) em fisio_settings (US-FISIO-050)"
  - "Agenda: tipos de atendimento, atendimentos, bloqueios, lista de espera e regras do agendamento pelo app (fisio_appointment_types, fisio_appointments, fisio_schedule_blocks, fisio_waitlist, fisio_booking_settings — US-FISIO-013)"
  - "AgendaController — agenda da clínica: semana, marcar, status, desmarcar, bloqueio de horário, lista de espera e liberar o app (US-FISIO-014/015)"
  - "ConfigAgendamentoController — Configurações › Agendamento pelo app: ligar, quem marca, tipos liberados, horários e regras (US-FISIO-015)"
  - "PortalAgendaController — agenda do paciente no portal: horários livres, marcar, remarcar, cancelar, confirmar, Cheguei, nota e lista de espera (US-FISIO-016)"
  - "ConfirmacaoConsultaController — página pública de um toque da mensagem de confirmação (link assinado, sem PIN): Confirmo e Não vou poder ir dentro do prazo (US-FISIO-017)"
  - "Laudo de avaliação biopsicossocial no modelo SES-SC (Deliberação 500/CIB/2026): formulário, matriz IFBr-M (MatrizIfbrm) e equipe; finalizado não muda (fisio_laudos_bps, fisio_laudos_bps_equipe — US-FISIO-060)"
  - "LaudoBiopsicossocialController — cria, preenche, monta a equipe, finaliza com as regras do modelo SES-SC e abre nova versão; apoio de dor e adesão (ApoioFisioterapia) e PDF no layout oficial (LaudoBiopsicossocialDocumento) (US-FISIO-060)"
  - "Estudo de pesquisa (fisio_studies) e consentimento `pesquisa` por estudo, com a versão do TCLE aprovada pelo CEP; `treino_ia` separado (etapa 07 P-02)"
  - "PesquisaController — estudo, participantes (código sem nome nem CPF), momentos de avaliação e pendências, com a permissão fisio.pesquisa (etapa 07 P-04)"
  - "Exames e receitas do paciente (fisio_patient_documents): foto ou PDF guardado pelo Modules/Arquivos, servido por rota que confere a empresa; não se apaga, sai da lista com motivo (US-FISIO-063)"
  - "DocumentosPacienteController — anexar, abrir e tirar da lista os exames e receitas na ficha (US-FISIO-063)"
  - "MedicamentosPacienteController — medicamentos em uso estruturados (fisio_patient_medications): incluir, alterar com antes/depois no activity_log e tirar da lista com motivo (US-FISIO-063)"
  - "TranscricaoDocumentoController — transcrição da foto pela IA (TranscricaoDocumentoAgent, laravel/ai), desligada por empresa, só provedor sem treino; a IA só copia e o profissional confere antes de gravar (fisio_document_transcriptions, US-FISIO-063)"
  - "PortalDocumentosController — paciente envia foto de exame ou receita pelo portal com o consentimento `documentos`; chega pendente e a clínica aceita ou recusa na ficha (US-FISIO-063)"
  - "PortalLaudoController — paciente baixa pelo portal o próprio laudo biopsicossocial finalizado e vigente, com o mesmo PDF da ficha (US-FISIO-060, UC-FBP-16)"
  - "PortalQuestionarioController — paciente responde pelo portal o questionário que a clínica pediu (só com o texto da versão brasileira conferido); a pontuação é do servidor e não volta para ele (US-FISIO-011, UC-FPP-65..67)"
  - "PortalHistoricoController + Services/Fhir (PacienteFhir, AtendimentoFhir, DorFhir, QuestionarioFhir, DiagnosticoFhir, DocumentoFhir) — Baixar meu histórico em Bundle FHIR R4 (Patient, Encounter, Observation da dor, QuestionnaireResponse, Condition do laudo, DocumentReference) e em PDF legível, pelo contrato AdaptadorFhir do NucleoPaciente (ADR 0459 D4/D7, US-NP-002/003/010)"
  - "PortalEnvioController — Enviar meu histórico para outra clínica: o paciente informa o código do convite e autoriza no portal (grava np_consentimentos pelo NucleoPaciente e põe na fila o TransferenciaPorConsentimento com os adaptadores do Fisio) — US-NP-005/007"
  - "DadosSociaisController — dados sociais do paciente, todos opcionais, em fisio_patient_social; nascimento, município e bairro no contato (US-FISIO-061)"
  - "Kit de avaliação de fibromialgia: TSK (atrás da chave `fisio.instrumentos_liberados`; licença obtida em 2026-12-08, ligar em produção é PR na chave), TC6 e TUG pontuados no servidor e gráfico T0/T4/T12 na aba Avaliação (KitAvaliacao — US-FISIO-080, ADR 0461); o FIQR é o comum da linha e passa a ser lido do LinhaCuidado pelo Model do dono quando a US-LC-003 publicar"
  - "Avaliação da Res. COFFITO 414/2012 com prognóstico cinesiológico-funcional e qualificadores CIF do Brief ICF Core Set de dor generalizada (CifDorGeneralizada); seção do fisio no laudo conjunto exposta pelo Model do dono (Record::secaoDoLaudo) para o ServicoSocial — US-FISIO-081"
  - "ProgressaoController — progressão pela regra de dor (RegraProgressao): sugere reduzir carga ou +10% de duração e o fisio aprova ou recusa, com a decisão em fisio_progression_decisions, sem UPDATE nem DELETE (US-FISIO-082)"
  - "RelatorioAssociacaoController — relatório agregado da associação por período, tela e PDF, só contagem e média com grupo < 5 como \"<5\" (RelatorioAssociacao, permissão fisio.relatorio — US-FISIO-062)"
  - "Documentos que a clínica emite (fisio_issued_documents, append-only; fisio_document_templates): declaração de comparecimento, receituário (com medicamento), atestado com afastamento, solicitação de exames e encaminhamento, com reimpressão, folha de acompanhamento do programa, campos do modelo, QR com conferência pública e assinatura PAdES AD-RB com o e-CPF do fisioterapeuta (fisio_professional_certificates, cifrado) ou o A1 da empresa (US-FISIO-085..090)"
  - "DocumentosClinicaController — emitir, reimprimir, avisar pelo WhatsApp (EnviarDocumentoWhatsappJob) e editar os modelos de documento (principal e com nome) na aba Documentos (US-FISIO-085..090)"
  - "MeuCertificadoController — o fisioterapeuta guarda ou remove o próprio e-CPF A1 para assinar o que emite (US-FISIO-090)"
  - "ConferenciaDocumentoController — página pública do QR: confere tipo, número, data e quem emitiu, sem o paciente (US-FISIO-090)"
  - "RecepcaoController — tela /fisio/recepcao: a recepção (permissão fisio.recepcao, sem fisio.access) emite e reimprime só a declaração de comparecimento, vendo só nome, data e horário (US-FISIO-085)"
  - "PortalDocumentoEmitidoController — paciente baixa pelo portal o documento que a clínica emitiu para ele, com PIN e teleatendimento (US-FISIO-090)"
  - "GestaoFisioController — funções do Fisio por empresa, avisos e encerramento de pacote e troca de profissional das consultas — US-FISIO-120"
not_contains:
  - "Certificado digital A1 da empresa → Modules/NfeBrasil (CertificadoService::certificadoAtivo + carregarCertificado, pelo contrato Contracts\\CertificadoDaEmpresa); o Fisio só assina o PDF em memória e nunca lê nfe_certificados nem o disco do certificado (US-FISIO-090)"
  - "Envio de WhatsApp → Modules/Whatsapp (canal da clínica — meta_cloud ou whatsmeow — via ChannelDriverFactory)"
  - "Preço do pacote, cobrança e títulos → Modules/Financeiro (via venda do núcleo); o Fisio só lê fin_titulos pelo model Titulo (F3, US-FISIO-021/022)"
  - "Venda do pacote (cliente, serviço, preço, parcelas) → núcleo Sells; o Fisio só monta o link /sells/create da US-SELL-080, ouve App\\Events\\SellCreatedOrModified e lê transactions e transaction_sell_lines pelos models App\\Transaction e App\\Product (US-FISIO-022)"
  - "Título a receber da venda do pacote → Modules/Financeiro: nasce da própria venda (TituloAutoService); o Fisio não chama CriaTituloAReceber para não criar um segundo título da mesma venda (US-FISIO-022)"
  - "Mensalidade de paciente → Modules/RecurringBilling (F3)"
  - "Pacotes, planos e permissões de pacote → Modules/Superadmin; o Fisio só lê a flag do pacote (FisioAcesso) e semeia os planos pelo model Package (FisioPlanosSeeder, US-FISIO-025)"
  - "Emissão de nota → Modules/NFSe (F3); o Fisio só lê nfse_emissoes pelo model NfseEmissao"
  - "Armazenamento de arquivo (foto/vídeo do exercício próprio) → Modules/Arquivos (backbone HasArquivos, ADR 0123/0214)"
  - "Conta do FIQR (escala comum da linha de cuidado) → Modules/LinhaCuidado (Services\\Escalas\\Fiqr, ADR 0485 D3); o Fisio valida as respostas no formato da tela e chama esse serviço puro"
  - "Critério ACR 2016, escores e assinatura do médico → Modules/DiagnosticoFibro; o laudo biopsicossocial só lê a avaliação assinada pelo contrato App\\Contracts\\Prontuario\\ForneceAvaliacaoAssinada, sem importar aquele módulo (US-DFIB-017)"
  - "Contrato FHIR, montagem do pacote e auditoria da transferência → Modules/NucleoPaciente (ADR 0459 D4); o Fisio só implementa os adaptadores AdaptadorFhir dos próprios dados"
  - "Acesso à linha de cuidado e conferência do conselho do profissional → Modules/LinhaCuidado (LinhaCuidadoAcesso e ConferenciaDoConselho do dono)"
excludes:
  - "Prescrição sugerida por IA e câmera com ângulo/correção de forma (SaMD classe II, ADR 0437 §5) até decisão de notificação"
  - "Questionários com licença paga (ODI, NDI, KOOS, QuickDASH, WOMAC) até licença"
depends_on: [Whatsapp]
owner: wagner
status: em construção
url_prefixes:
  - /fisio (painel do profissional — KPIs, fila de atenção e tabela; US-FISIO-010)
  - /fisio/pacientes/* (área do profissional — pacientes, prontuário e questionários; demais telas a criar)
  - /fisio/programas/* (editor de programa — itens, dose, ordem, protocolo)
  - /fisio/protocolos/* (protocolos-modelo — copiar e editar a cópia da clínica)
  - /fisio/recepcao/* (recepção — declaração de comparecimento sem acesso clínico; US-FISIO-085)
  - /fisio/documentos-clinica/* (documentos que a clínica emite — PDF, envio e modelos; US-FISIO-085..090)
  - /fisio/meu-certificado (e-CPF do fisioterapeuta; US-FISIO-090)
  - /fisio/conferir/* (conferência pública do documento pelo QR; US-FISIO-090)
  - /fisio/p/{token}/* (portal público do paciente — link + PIN e consentimentos; US-FISIO-007a)
  - /fisio/consulta/{consulta}/* (confirmação da consulta pela mensagem do WhatsApp — link assinado, sem PIN; US-FISIO-017)
---

# Modules/Fisio

## Por que existe

[W] decidiu em 2026-10-17 que o produto de fisioterapia nasce como módulo do oimpresso, não como produto separado; a ADR 0437 foi aceita em 2026-10-18.

## Fronteira

O Fisio é dono do domínio clínico (paciente, prontuário, programa, check-in, jogo). Mensagem, cobrança e nota pertencem aos módulos do núcleo e são chamados, nunca duplicados.

## Referências

- [SPEC](SPEC.md) · [HANDOFF da F1](HANDOFF-F1.md) · [etapas](etapas/)
- [ADR 0437](../../decisions/0437-modulo-fisio-vertical-fisioterapia.md) · [ADR 0093 — multi-tenant Tier 0](../../decisions/0093-multi-tenant-isolation-tier-0.md)

## E1 · Encantar e vender (ADR 0478 · PR E1)

- Dentro: o que a US do PR E1 deste módulo descreve no SPEC — dado entra uma vez, tudo anda sozinho, a IA só no rascunho com revisão.
- Fora: preço digitado, IA que conclua ou assine, qualquer dado real nos testes e telas.
