---
id: modules-associacoes-pages-associacoes-processos-charter
page: /associacoes/processos
component: Modules/Associacoes/Resources/js/Pages/Associacoes/Processos.tsx
related_prototype: "n/a (herda PT-01 Lista; segue o Padrão de Tela)"
owner: wagner
status: draft
last_validated: "2026-12-04"
parent_module: Associacoes
related_adrs: [463]
tier: A
charter_version: 1
---

# Page Charter — Processos da associação (DRAFT)

> Nasce com as US-ASSOC-008, 009 e 012 (onda C). Casos: [`Processos.casos.md`](Processos.casos.md). Os casos da US-ASSOC-008 moram em [`Inicio.casos.md`](Inicio.casos.md) (UC-INICIO-10/11); os cadastros oficiais em [`Documentos.casos.md`](Documentos.casos.md) (UC-ASSOCD-12); o pedido de direito na ficha, em [`Paciente.casos.md`](Paciente.casos.md) (UC-PACPR-01).

## Mission

A diretoria acompanha cada pedido da associação — cadastro oficial, alvará, pedido de direito de uma associada — sabendo a etapa, o prazo e o que falta, sem planilha.

## Goals — Features (faz)

- Cadastrar processo pela tela: nome, tipo, etapas com prazo em dias, documentos exigidos (do catálogo) e documento de apoio do site
- Instalar os modelos prontos (cadastros oficiais e pedidos de direito) uma vez só
- Abrir um pedido com responsável e prazo, concluir etapa, anotar e ver a linha do tempo
- Mostrar o atraso da etapa como aviso

## Non-Goals — Features (NÃO faz)

- Não trava nada por atraso (ADR 0463 D4)
- Não guarda laudo, exame ou receita: no checklist eles aparecem como "no app de saúde da pessoa"
- Não integra com SIGEF, Transferegov ou órgãos (ADR 0463 onda 6)

## UX Targets

- Lista + painel de detalhe; vazio diz por onde começar; atraso em selo de aviso, nunca em vermelho de erro
