---
page: /medicina/planos/{id}
component: resources/js/Pages/Medicina/Prontuario.tsx
owner: wagner
status: draft
parent_module: Medicina
related_prototype: prototipo-ui/cowork/Wagner/prototipos/saude/Dossie.dc.html
alcance:
  rota: /medicina/planos/{id}
  rota_nome: medicina.prontuario        # name() da rota — é o que o guard procura
  permission: medicina.access      # declarada em DataController::user_permissions
  menu_hook: n/a (abre pelo plano de cuidado do paciente — o id vai na URL)
  pacote: medicina_module              # superadmin_package (exige também linhacuidado_module)
related_us: [US-MED-001, US-MED-003, US-MED-005, US-MED-014, US-MED-004, US-MED-006, US-MED-007, US-MED-002]
tier: A
charter_version: 1
---

# Page Charter — Medicina/Prontuario (DRAFT · herda o PT-03)

> Tela no Padrão de Tela **PT-03 Detalhe**, com os cartões do canvas premium do Fisio
> (rótulo 12px/600 caixa-alta, borda e raio do DS). Sobe de `draft` → `live` com screenshot
> aprovado por Wagner.

## Mission

Ser o prontuário do médico na linha de cuidado da fibromialgia: consulta em SOAP com CID-10,
alergias, medicamentos em uso e escores calculados, com o sigilo do CFM dentro do módulo
(ADR 0461 D4/D8 · US-MED-001/003/005).

## Goals — Features (faz)

- Lê: médico com CRM ativo, ou quem tem `medicina.ler`, dentro do alcance do plano no LinhaCuidado
- Escreve: só o médico com CRM ativo que está na equipe do plano no papel "médico"
- Consulta em SOAP com CID-10 principal (M79.7 abre os favoritos) e até 5 secundários; guarda de 20 anos
- Registro não se altera nem se apaga: correção é adendo, mostrado sob a consulta
- Nota de psiquiatria (e o adendo dela) só para médico; `medicina.ler` não a vê
- Alergias (gravidade, inativar/reativar) e medicamentos em uso (suspender/retomar); nada se apaga
- PHQ-9, GAD-7 e ISI: o servidor calcula a soma; a tela mostra "Escore calculado X de Y" e a evolução
- Item 9 do PHQ-9 pontuado: aviso "revise com o paciente", só para médico
- WPI e SSS: só da avaliação ACR 2016 ASSINADA no módulo de apoio (contrato do núcleo), prop `acr` em `Inertia::defer`
- Histórico de acesso ao prontuário; todo acesso fica no log
- Publicar para a equipe (US-MED-014): o médico escreve o resumo e marca os escores que vão ao plano; sem consentimento do paciente o cartão só avisa; registro do prontuário nunca é copiado
- Documentos médicos (US-MED-004): laudo da Lei 15.176 (CID, critérios, foto dos escores, limitações) emitido pelo médico da equipe, sem alteração depois, assinado com ICP-Brasil só por quem emitiu
- Pedido de exames (só o kit do config) e encaminhamento interno (só a profissional ativo da equipe do plano), US-MED-006, assinados pelo mesmo serviço do laudo
- Atestado (US-MED-007) com CID só autorizado pelo paciente, e QR em todo documento médico apontando para a verificação pública (tipo, data, CRM, assinatura; nada clínico)
- Receita pela Memed (US-MED-002) atrás de `medicina.memed.habilitado` e de um adaptador: sem os dois, 404 e "em breve"; com eles, os itens entram como medicamentos em uso `memed`, sem dose
- PT-BR em todo label/placeholder/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Usar a palavra "diagnóstico" em texto da tela, nem mostrar faixa interpretativa do escore (RDC 657/2022 · ADR 0461 D8)
- ❌ Calcular WPI, SSS ou o critério do ACR 2016 — núcleo regulado do DiagnosticoFibro (ADR 0458 D7)
- ❌ Prescrever ou calcular dose — a receita é da Memed (US-MED-002, planejada · ADR 0461 D6)
- ❌ Publicar automaticamente no plano da equipe — só o resumo que o médico liberar (US-MED-014, planejada)
- ❌ Laudo da Lei 15.176, atestado, pedido de exames e encaminhamento — US-MED-004/006/007, dependem dos documentos do Fisio
- ❌ Editar ou apagar registro, escore, alergia ou medicamento

## UX Targets

- Cabe em 1280px sem scroll horizontal (monitor da Larissa/ROTA LIVRE)

## Refs

- Casos: [Prontuario.casos.md](Prontuario.casos.md) · Lista: [Index.charter.md](Index.charter.md)
- ADR 0461 (D4, D5, D6, D8) · ADR 0458 (D7) · SPEC US-MED-001, US-MED-003, US-MED-005
- Padrão de Tela: PT-03 Detalhe
- Constituição UI v2: UI-0013
