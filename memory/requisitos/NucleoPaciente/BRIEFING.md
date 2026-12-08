---
id: requisitos-nucleopaciente-briefing
module: NucleoPaciente
status: em-construcao
status_nota: "ADR 0459 aceita por [W] em 2026-11-28; PRs 1 e 2 da D10: np_auditoria, contrato de adaptador e Baixar meu histórico (Bundle FHIR com Patient + Observation) pela rota do portal do Fisio, com os botões Baixar meu histórico e Baixar em PDF no portal (Progresso.tsx)."
updated_at: "2026-12-04"
---

# BRIEFING — Núcleo do paciente

## O que é

Módulo que leva o histórico do paciente (consultas, diário da dor, questionários, exames, laudos) de
uma empresa para outra **por ordem dele**, em pacote HL7 FHIR R4 — nunca por consulta entre empresas.

## Estado

- **Decisão:** [ADR 0459](../../decisions/0459-transferencia-historico-por-consentimento-modelo-fhir.md), D1–D11.
- **Especificação:** [SPEC](SPEC.md), US-NP-001 a 009 (os 9 PRs da D10); 001 e 002 feitas.
- **Código:** `Modules/NucleoPaciente` com pacote `nucleopaciente_module` e permissão `np.access`, ambos
  desligados por padrão; `np_auditoria` (trigger recusa UPDATE/DELETE) e o contrato `AdaptadorFhir`.
- **Baixar meu histórico (US-NP-002):** `GET /fisio/p/{token}/historico.json` devolve um `Bundle` FHIR
  R4 só do paciente do link (`Patient` mínimo + `Observation` da dor 0–10, LOINC 72514-3), com os portões
  do portal e o pacote do núcleo ligado; cada download grava `download` em `np_auditoria`. Adaptadores
  moram no Fisio (`Modules/Fisio/Services/Fhir/`).
- **Próximo passo:** US-NP-003 — `Encounter`, questionários, `Condition`, documentos, PDF legível e o
  botão na tela do portal.

- **Compartilhamento por profissional (PR C4 · ADR 0474 · US-NP-011):** o paciente convida o profissional (link único), autoriza com 4 permissões e revoga na hora; a clínica lê na hora pelo `LeituraCompartilhada` (emenda à 0459 D3: leitura autorizada, sem cópia) e escreve no plano só o fato do atendimento.

## Pendências anotadas [a conferir]

- Cifragem do JSON em repouso (D2): decisão adiada para o PR que cria `np_recebimentos`/`np_recursos_fhir`;
  `np_auditoria` guarda só metadado, nunca conteúdo clínico, por isso nasce sem cifragem.
- Nome final do módulo (D1) é de [W].

## Atualização 2026-12-03 · PR E1 (ADR 0478)

Entrou a parte "Encantar e vender": cadastro em 30 s pelo QR da associação, escalas no app antes da consulta, rascunho da Jana sempre marcado até revisão e assinatura, laudo conjunto com estado por seção e aviso "seu laudo ficou pronto", agenda em 3 toques com remarcar de um toque, rubrica de tecnologia do edital pela tabela aprovada e prontuário FHIR/PDF que vai e volta. Depende de C1–C4/U1 só por contratos (`EtapaDoLaudo`, `AvisaClienteWhatsapp`, `TabelaDePrecosAprovada`).

## Atualização 2026-12-04 · lote N2 (ADR 0466 · ADR 0485 D6 · US-NP-013)

O paciente comum passou a ser do núcleo: `np_pacientes` (empresa, contato, situação, responsável, bloqueio), um paciente por contato na empresa. Os pacientes do Fisio foram copiados com o mesmo id, sem apagar nada, e a ficha de fisioterapia passa a nascer com o id do paciente do núcleo. LinhaCuidado, Medicina, ServicoSocial e Associações leem o paciente pelo Model do núcleo, então uma clínica sem o Fisio já tem paciente. Falta a casca do app do paciente no núcleo (ADR 0485 D4) e a tela de Pacientes (ADR 0466 item 5).
