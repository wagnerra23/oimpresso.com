---
id: modules-producao-pages-producao-apontamento-index-charter
page: /producao/apontamento
component: Modules/Producao/Resources/js/Pages/Producao/Apontamento/Index.tsx
related_prototype: prototipo-ui/cowork/Wagner/producao-cv-campo.jsx
owner: wagner
status: draft
last_validated: "2026-11-09"
parent_module: Producao
related_us: [US-PCP-007]
related_adrs: [93, 358, 431]
tier: B
charter_version: 1
---

# Page Charter — /producao/apontamento (DRAFT · celular do operador)

> **Status:** draft. Nasce na thread 04 + emenda E04 do playbook de Produção (PCP).
> Casos: [`Index.casos.md`](Index.casos.md) · regra: `Modules/Producao/Services/ApontamentoOperadorService.php` ·
> alvo medido: `governance/design/targets/producao--apontamento--index-390.alvo.json`.
> Forma: classes `pcv-*` do bundle `resources/css/cowork-producao-bundle.css` (cópia inteira do `producao-cv.css`, #9463).
> Non-Goals e Anti-hooks além dos abaixo são de [W] — não se inferem aqui.

## Mission

O operador aponta o próprio trabalho pelo celular: vê as etapas dele de hoje, lê o QR da OS,
inicia, pausa e conclui; o tempo vira custo real e a OS anda para o próximo responsável.

## Goals — Features (faz, nesta fase)

- "Rodando agora": o apontamento de pessoa e as máquinas que ele iniciou, com cronômetro e a linha do ponto.
- "Minhas etapas de hoje", na ordem programada.
- Ler QR pela câmera (BarcodeDetector) ou digitar o código; QR de etapa alheia só informa onde está e com quem.
- Pausar exige motivo do cadastro do posto; concluir passa a OS adiante.
- Concluir etapa de máquina leva junto, opcional, o m² impresso e a tinta C/M/Y/K em ml (US-COMVIS-004 · UC-PCIMP-01..03).
- Registrar refugo na etapa rodando: motivo de refugo do posto, peças e se vai para retrabalho (US-PCP-027 · UC-FLX-16, thread 08, 2026-10-21).
- Na etapa rodando, a arte que vale (a última aprovada pelo cliente, abre o arquivo) e o material já baixado na OS (UC-PCAPA-01/02).
- Sem internet: guarda o toque com a hora do aparelho e envia depois, sem duplicar.
- "Material" na etapa rodando: material da receita da OS, quantidade e rolo (lote com saldo no local da venda); sem rolo, o método da empresa (US-PCP-021 · UC-FLX-18). Sem custo na tela.
- Material pedido à Jana na conversa (UC-JUNICA-36): o formulário de material da etapa abre preenchido com o rascunho e avisa que não volta; a baixa leva o rascunho, que fecha (UC-PCAPA-08).
- Com um material só na OS, ele já vem escolhido; a quantidade é sempre digitada (UC-PCAPA-09).
- Toque ≥ 44px em todo controle.

## Non-Goals (nesta fase)

- ❌ Moldura de celular e o texto explicativo do protótipo: são andaime da demonstração.
- ❌ Estornar material apontado errado: a regra do material numa venda sem OS é decisão de [W]. A baixa de material e o "Registrar refugo" da thread 08 entraram em 2026-10-21 (Goals).
- ❌ Modo terminal fixo na máquina (thread 12): a forma já está no espelho (`Terminal` em `producao-cv-campo.jsx`), mas a rota e a tela não existem.
- ❌ Sobra de material, o retalho (thread 16): sem rota e sem tela; no espelho só há os dados (`RETALHOS` em `producao-cv-data.jsx`).
- ❌ Escrever no Ponto: ele só é lido (D-PONTO).
