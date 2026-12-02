---
id: requisitos-terapiaocupacional-licencas
module: TerapiaOcupacional
type: reference
status: pendente
updated_at: "2026-12-02"
owner: W
related_us: [US-TO-002, US-TO-003]
---

# Licenças dos instrumentos — TerapiaOcupacional

> **Situação em 2026-12-02:** nenhum instrumento está liberado em produção. `terapiaocupacional.instrumentos_liberados` só liga os quatro em local, staging e testes. Ligar um em produção = PR nessa chave depois que a licença dele estiver registrada nesta página (data, quem concedeu, condições).
> **Quem pede:** o Wagner, em nome da empresa (pedido de licença exige conta e dados da empresa; o agente não cria conta nem envia pedido em nome de ninguém).

## Quadro

| Instrumento | Dono dos direitos | O que a pesquisa encontrou | Situação | Licença registrada |
|---|---|---|---|---|
| WHODAS 2.0 (12 e 36) | OMS | A página do WHODAS manda licenciar para "incluir em prontuário eletrônico"; o pedido é pela página de permissões da OMS | **pedir** | — |
| Índice de Barthel | MedChi; licença pela Mapi Research Trust | Grátis para clínico e acadêmico sem fomento; "fees may apply" para organização de saúde, uso comercial e empresa de TI | **pedir** | — |
| Escala de Lawton (IADL) | The Gerontological Society of America | Formulários circulam com "Copyright (c) The Gerontological Society of America. Used by permission of the Publisher." | **pedir** | — |
| CIF (códigos e títulos) | OMS | Classificações da OMS sob CC BY-ND 3.0 IGO: uso comercial permitido, com citação e sem adaptar os códigos | **liberado com citação** | n/a — falta trocar os títulos curtos pelos oficiais em português e pôr a citação (ver REVISAO-RT) |
| COPM, MIF | COPM Inc.; UDSMR | Licenciados (US-TO-006) | fora do MVP | — |

Fontes: [WHODAS 2.0 (OMS)](https://www.who.int/standards/classifications/international-classification-of-functioning-disability-and-health/who-disability-assessment-schedule) · [Licenciamento das classificações da OMS](https://www.who.int/about/policies/publishing/copyright) · [Barthel — Rehabilitation Measures Database (Shirley Ryan AbilityLab)](https://sralab.org/rehabilitation-measures/barthel-index) · [Barthel — MedChi](https://www.medchi.org/Your-Resource/Barthel-Index) · [Lawton-Brody (British Geriatrics Society)](https://d10upgrade.bgs.org.uk/sites/default/files/content/attachment/2018-07-05/lawton_brody.pdf). Pesquisa de 2026-12-02; não é parecer jurídico.

## Rascunhos dos pedidos (para o Wagner enviar)

### 1. OMS — WHODAS 2.0

Pela página de permissões da OMS (https://www.who.int/about/policies/publishing/permissions), tipo "licença para uso em software/prontuário eletrônico":

> We are a Brazilian health-software company (oimpresso / VivaFibro), serving fibromyalgia patient associations and their multidisciplinary teams. We request a licence to include the WHODAS 2.0 (12- and 36-item versions, Brazilian Portuguese translation) in our electronic health record, used by occupational therapists to record patient answers and compute the simple score by domain. The instrument text will be shown exactly as published, without adaptation; scoring follows the WHODAS 2.0 manual (simple scoring). Scope: Brazil, commercial SaaS, clinics and patient associations. Contact: [nome, e-mail, CNPJ].

### 2. Mapi Research Trust — Índice de Barthel

Para PROinformation@mapi-trust.org (ou pelo ePROVIDE):

> Solicitamos licença comercial para uso do Índice de Barthel (versão em português do Brasil) em software de prontuário eletrônico (SaaS, Brasil), para terapeutas ocupacionais registrarem a pontuação de 0 a 100 de pacientes com fibromialgia. Uso: clínicas e associações de pacientes; o software soma os itens e não interpreta o resultado. Pedimos as condições, a taxa e o texto da versão brasileira autorizada. Contato: [nome, e-mail, CNPJ].

### 3. The Gerontological Society of America — Escala de Lawton

Pelo serviço de permissões da editora da revista *The Gerontologist* (onde a escala foi publicada em 1969) [canal exato a conferir]:

> We request permission to reproduce the Lawton Instrumental Activities of Daily Living Scale (Lawton & Brody, 1969, The Gerontologist 9(3):179-186) in a commercial electronic health record (SaaS, Brazil), in Brazilian Portuguese, for occupational therapists to record patient answers and the 0–8 total. Contact: [name, e-mail, company].

## Ao receber cada licença

1. Registrar aqui: data, quem concedeu, número/arquivo da licença, condições (texto obrigatório, versão, citação).
2. PR ligando só aquele instrumento em `instrumentos_liberados` (produção).
3. Se a licença exigir o texto dos itens na tela, ele entra no catálogo exatamente como o licenciador mandar.