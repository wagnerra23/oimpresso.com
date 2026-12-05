---
module: NucleoPaciente
purpose: "Núcleo do paciente (ADR 0457 D2): transferência do histórico por ordem do titular, entre empresas, em pacote HL7 FHIR R4, com aceite no destino, revogação e auditoria só de inclusão (ADR 0459). Nome provisório; o final é de [W] (D1)."
migracao_ui: "n/a — módulo novo, nasce Inertia (sem Blade)"
contains:
  - "Lista Pacientes da SAÚDE — PacientesController (/pacientes) + contrato AlcanceDosPacientes (quem vê quem; o LinhaCuidado implementa) — US-NP-017 · ADR 0466 item 5"
  - "PacientesController"
  - "Hoje do app (US-ASSOC-039/047 · US-NP-018 d) — HojeDoAppController (/paciente/{token}/diario, /lembretes, /autorizacoes), DiarioDoDia (np_diario, o diário da pessoa, sem clínica), LembreteDoApp (np_lembretes) + LembretesDoApp + EnviarLembretesDoAppJob + nucleopaciente:lembretes, contrato AutorizacoesDoPortal + AutorizacoesDasOrigens"
  - "HojeDoAppController"
  - "SaudeDoAppController"
  - "Telas de saúde do app — SaudeDoAppController (/paciente/{token}/saude/*: Meus exercícios, Documentos e Meus remédios, exame digitado, Relatório e Linha do tempo) + contrato FonteDeSaudeDoApp (o Fisio implementa: programa, diário, histórico) + LeitorDeReceita (sem implementação; leitura desligada) — US-ASSOC-040 a 043 · ADR 0488 D2 · ADR 0487"
  - "DocumentoDeSaude (np_saude_documentos) + DocumentosDeSaude — documento da própria pessoa, foto nova aponta a anterior, nada se apaga; exame digitado sem faixa — US-ASSOC-041/042"
  - "Remedio (np_remedios) + RemediosDoApp — Meus remédios só da pessoa; receita pela foto conferida item a item, desligada por padrão — US-ASSOC-041 · ADR 0487"
  - "RelatorioDoApp + FontesDeSaude — contagens de 30/90 dias em PDF e linha do tempo da pessoa — US-ASSOC-043"
  - "App do paciente, etapa 2 — AppDoPacienteController (/paciente/{token}: PIN, consentimentos, início), ConsentimentosDoApp (tabela fisio_consents mantida), AgendaDoApp + contrato FonteDeAgendaDoPortal — US-NP-015 · ADR 0485 D4"
  - "App do paciente, etapa 1 (Services/Portal/*: link + PIN, aparelhos, sessão, cartões; Contracts/CartaoDoPortal) — US-NP-014 · ADR 0485 D4. Tabelas fisio_portal_tokens/devices mantidas para os links já enviados"
  - "Paciente (np_pacientes) — o paciente comum da empresa, um por contato; a ficha de cada profissão fica no módulo dela com o mesmo id (US-NP-013 · ADR 0466 lote N2)"
  - "ProntuarioPortatil — exportar FHIR/PDF com autoria e assinatura e importar como chegou (US-NP-012 · ADR 0478)"
  - "FonteDeAutoria — contrato de autoria por recurso exportado (US-NP-012)"
  - "Importacao — np_importacoes, arquivo de outro sistema guardado como chegou (US-NP-012)"
  - "DataController"
  - "InstallController"
  - "ConviteController"
  - "RecebimentoController"
  - "AppDoPacienteController"
  - "Auditoria (np_auditoria) — eventos do núcleo por empresa, só inclusão (trigger + model) — US-NP-001"
  - "AdaptadorFhir + ConferenciaRecurso — contrato que o módulo dono do dado implementa para entregar recurso FHIR — US-NP-001"
  - "MontadorBundle — monta o Bundle FHIR (collection) de um paciente de uma empresa pelos adaptadores, conferindo cada recurso — US-NP-002"
  - "HistoricoLegivel — linhas legíveis do mesmo Bundle, uma por recurso, para a cópia em PDF (D7) — US-NP-010"
  - "Convite (np_convites) + Convites + ConviteController — código curto gerado pelo destino, só hash no banco, 7 dias, uso único, revogável — US-NP-004"
  - "Consentimento (np_consentimentos) + ConsentimentosEnvio — a ordem do paciente para enviar (destino só do convite), só revogação, exportada como Consent FHIR — US-NP-005"
  - "TransferenciaPorConsentimento + Envio (np_envios) + Recebimento (np_recebimentos) — único ponto que escreve em duas empresas: relê consentimento e convite, envia o Bundle, recebimento pendente no destino, auditoria nas duas — US-NP-007"
  - "RevogacaoConsentimento — quem recebeu os dados do paciente e revogação (D6): preenche revoked_at e cancela no destino só os pacotes pendentes daquele consentimento; lê do destino só a situação dos próprios pacotes — US-NP-009"
  - "CaixaEntrada + RecebimentoController + RecursoFhir (np_recursos_fhir) — caixa de entrada do destino: aceitar vinculando a paciente local (confere o sha256) e materializar com Provenance, ou recusar — US-NP-008"
  - "ConviteProfissional (np_convites_profissional) + ConvitesProfissionais — o PACIENTE convida o profissional: link de 48 caracteres, só o hash no banco, uso único, 7 dias, por WhatsApp (contrato EnviaConviteWhatsapp) ou e-mail — US-NP-011 · ADR 0474 D2"
  - "Compartilhamento (np_compartilhamentos) + Compartilhamentos — autorização por profissional com 4 permissões, muda e revoga na hora, auditoria nas duas pontas; Contribuicao (np_contribuicoes) — o fato do atendimento escrito no plano — US-NP-011 · ADR 0474 D3/D5"
  - "LeituraCompartilhada + FonteDoPaciente — único ponto em que a clínica lê dado da empresa do paciente, na hora, em FHIR, só a seção liberada — US-NP-011 · ADR 0474 D4"
not_contains:
  - "Adaptadores reais (Fisio → Patient, Observation; Encounter na US-NP-003) e a rota do portal → no módulo dono do dado, Modules/Fisio (ADR 0459 D4)"
  - "Leitura de tabela de outro módulo ou de outra empresa → proibida (ADR 0093; ADR 0459 D1/D3), exceto a leitura autorizada pelo paciente por LeituraCompartilhada + FonteDoPaciente (ADR 0474 D4)"
  - "Interpretação de dado (escore, alerta, sugestão) → dispositivo, ADR 0450/0458"
  - "Arquivo do documento e do exame da pessoa (foto/PDF, cofre cifrado) → Modules/Arquivos (chamado, não duplicado)"
owner: wagner
status: em construção
url_prefixes:
  - /pacientes (lista do cadastro único, US-NP-017)
  - /paciente/{token} (app do paciente, público — US-NP-015)
  - /paciente/{token}/saude/* (telas de saúde do app, públicas com o PIN do app — US-ASSOC-040 a 043)
  - /nucleo-paciente (instalação 1-clique; /nucleo-paciente/convites — gerar e revogar convite, US-NP-004; /nucleo-paciente/recebimentos — caixa de entrada, US-NP-008)
---

# Modules/NucleoPaciente

## Por que existe

A [ADR 0459](../../decisions/0459-transferencia-historico-por-consentimento-modelo-fhir.md) decidiu que o
histórico do paciente nunca é consultado por outra empresa: sai uma cópia em FHIR por ordem dele, com
aceite no destino e auditoria nas duas pontas.

## Fronteira

O núcleo é dono do consentimento, do convite, do envio, do recebimento, dos recursos FHIR materializados
e da auditoria. Fisio, Associações e DiagnosticoFibro **usam** o núcleo pelo contrato `AdaptadorFhir`; o
núcleo não depende deles.

## Referências

- [SPEC](SPEC.md) · [BRIEFING](BRIEFING.md)
- [ADR 0459](../../decisions/0459-transferencia-historico-por-consentimento-modelo-fhir.md) · [ADR 0457](../../decisions/0457-plataforma-dor-cronica-associacao-associado-integracoes.md) · [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)

## E1 · Encantar e vender (ADR 0478 · PR E1)

- Dentro: o que a US do PR E1 deste módulo descreve no SPEC — prontuário que vai e volta (FHIR/PDF) com a autoria e a assinatura de quem escreveu.
- Fora: preço digitado, IA que conclua ou assine, qualquer dado real nos testes e telas.
