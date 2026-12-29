---
slug: 0504-captacao-catalogo-comum-de-editais
number: 504
title: "Captação: catálogo comum de editais, mantido pela plataforma, que a entidade traz para as próprias fontes"
type: adr
status: proposto
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-18"
module: captacao
quarter: 2026-Q4
tags: [captacao, edital, catalogo, osc, multi-tenant, mapa-da-cultura, pncp, transferegov]
supersedes: []
superseded_by: []
related:
  - "0452-captacao-projetos-de-captacao-de-recursos"
  - "0457-plataforma-dor-cronica-associacao-associado-integracoes"
  - "0093-multi-tenant-isolation-tier-0"
  - "0218-multi-tenant-scope-checker-tier-0"
pii: false
review_triggers:
  - "Alguém propor copiar ou raspar o conteúdo de agregador privado (Alt Editais, Prosas) sem contrato"
  - "Transferegov publicar API dos programas abertos para proposta de OSC (chamamento MROSC)"
  - "O catálogo passar meses sem uso registrado pelas empresas com o módulo"
---

# ADR 0504 — Catálogo comum de editais no Captação

## Contexto

A [ADR 0452](0452-captacao-projetos-de-captacao-de-recursos.md) criou o `Modules/Captacao` com a tela
`/captacao/fontes`: cada empresa cadastra **à mão** os editais, leis de incentivo, emendas e fundos de
onde o recurso pode vir. A tabela `captacao_fontes` guarda tipo, nome, órgão, número do edital,
`inscricao_ate`, observação e ativa.

Em 2026-12-18 o [W] perguntou se dava para colocar no sistema as páginas de editais para ONGs e OSCs,
como as do Alt Editais. A pesquisa está em
[`sessions/2026-12-18-arte-catalogo-editais-captacao.md`](../sessions/2026-12-18-arte-catalogo-editais-captacao.md).
O que ela mediu:

- **Agregadores privados não servem de fonte.** O Alt Editais é produto pago, sem API, exportação nem
  RSS, e os termos protegem a "curadoria editorial própria". O Prosas é grátis para a OSC, mas sem API
  pública encontrada.
- **As fontes oficiais cobrem pedaços.** A API do Mapa da Cultura responde sem login (editais de
  cultura). O PNCP responde sem login, mas é portal de compras e gera ruído para ONG. A API do
  Transferegov cobre emenda especial, TED e fundo a fundo, não os chamamentos para OSC. Fundos de SC
  (FEAS, FIA, conselhos) só publicam PDF.
- **Quase tudo que um agregador lista é público.** O valor está em escolher e resumir, não no acesso.

Hoje cada entidade refaz essa busca sozinha, e um edital achado por uma não ajuda as outras.

## Decisão

**D1. Catálogo comum, mantido pela plataforma.** Nova tabela `captacao_editais_catalogo`, **sem
`business_id`**: é dado público de referência (edital publicado por órgão ou financiador), igual para
todas as empresas, como o catálogo de país, estado e cidade. Só a plataforma escreve nela. As empresas
com o pacote `captacao_module` e a permissão `captacao.access` leem.

**D2. A escolha da empresa continua isolada.** O botão **"Trazer para minhas fontes"** copia o edital
para `captacao_fontes` da empresa da sessão, guardando o id do catálogo de origem. Daí em diante a
fonte é da empresa (projetos, aportes, exigências) e muda só nela. Nada que a empresa faz volta ao
catálogo.

**D3. Campos do catálogo:** título, órgão ou financiador, tipo (os mesmos de `Fonte::TIPOS`), número
do edital, início e fim das inscrições, link oficial, áreas temáticas, abrangência (nacional, UF ou
município), valor máximo quando publicado, resumo, origem (`manual`, `mapa_cultura`, `pncp`, …) e id
na origem, situação (`pendente`, `publicado`, `recusado`) e a página monitorada de onde veio, com
chave única em origem + id para não duplicar. `captacao_fontes` ganha link oficial e
id do catálogo (nulo para a fonte cadastrada à mão).

**D4. Entrada pelo robô com a Jana** (escolha do [W] em 2026-12-18, textual: *"Robô com a Jana"*):
1. A plataforma mantém uma **lista de páginas oficiais monitoradas** (órgãos federais, governo de
   SC, fundos e conselhos que as entidades usam), em `captacao_editais_paginas`.
2. Todo dia um comando agendado baixa cada página ativa. Se o texto não mudou desde a última leitura,
   nada é enviado à IA.
3. Se mudou, a **Jana lê o texto e extrai os editais** que a página anuncia (título, órgão, número,
   prazo, valor, área, abrangência, link). Ela só copia o que está escrito; o que não está fica vazio.
4. Cada edital extraído entra no catálogo como **pendente**. Só uma pessoa da plataforma **publica**
   ou **recusa**; a empresa só vê o que foi publicado.
5. Também é possível cadastrar à mão, já publicado.

**Fontes medidas e descartadas para importação direta** (2026-12-18): a API do Mapa da Cultura tinha
79 oportunidades abertas, só 19 do tipo edital ou concurso e a maioria teste ou chamada pessoal; a
API do PNCP tinha 11.594 contratações abertas, quase todas credenciamento de compra, e na amostra de
260 nenhuma era edital de fomento para OSC. Uma página do Mapa da Cultura pode entrar na lista do
item 1 como qualquer outra.

**D5. Nunca copiar conteúdo de agregador privado** (Alt Editais, Prosas e semelhantes) sem contrato
por escrito. Link de indicação ou parceria formal são permitidos.

**D6. Aviso fixo** em todo edital do catálogo: as condições valem como publicadas no edital oficial,
que prevalece em caso de divergência.

**D7. Alerta:** a entidade recebe edital novo da área e da região dela. O destaque de prazo em até
15 dias já existe na tela Fontes e passa a valer para o catálogo.

## Exceção multi-tenant (ADR 0093)

`captacao_editais_catalogo` é exceção declarada à regra de `business_id`, no mesmo molde do catálogo
read-only de país, estado e cidade (allowlist da [ADR 0218](0218-multi-tenant-scope-checker-tier-0.md)):

- o Model entra em `config/governance.php > multi_tenant_scope_allowlist` com a razão;
- a tabela não guarda dado de nenhuma empresa nem dado pessoal;
- a tela da empresa só **lê** o catálogo; a escrita fica em rota de superadmin;
- teste 98 × 99: o edital trazido pela empresa 98 não aparece nas fontes da 99, e a 99 não consegue
  escrever no catálogo.

## Consequências

- Um edital achado uma vez serve a todas as entidades do módulo.
- O custo passa a ser **manter a lista de páginas** e **aprovar a fila de pendentes**. Sem isso, o
  catálogo envelhece e confunde.
- Há custo de IA por página que mudou no dia; página que não mudou não gasta nada.
- Página oficial muda de endereço com frequência (três endereços de ministério davam 404 na medição):
  a leitura registra o erro de cada página para a equipe corrigir a lista.

## Fora desta decisão

- Inscrever o projeto no sistema do órgão (já fora pela ADR 0452).
- Copiar ou raspar agregador privado (D5).
- Importação do Transferegov para a tela Fontes: a API achada serve à tela Emendas, não a editais.
- Recomendar edital por IA além do filtro por área e região.

## Ondas

1. Esta ADR.
2. O robô: tabelas do catálogo e das páginas monitoradas, contrato da exceção global, leitura diária
   agendada, extração pela Jana e testes (incluindo 98 × 99).
3. Tela da plataforma (superadmin): lista de páginas monitoradas e fila de pendentes para publicar
   ou recusar.
4. Aba **Catálogo** na tela Fontes com busca, filtros por área, região e prazo, e o botão
   "Trazer para minhas fontes" (campos novos em `captacao_fontes`).
5. Alerta de edital novo por área e região.

## Alternativas consideradas

- **Copiar ou raspar o Alt Editais.** Produto pago, sem API, com a curadoria protegida nos termos.
  Recusado (D5).
- **Catálogo por empresa (com `business_id`).** Mantém a regra sem exceção, mas cada entidade refaz o
  mesmo trabalho e o edital achado por uma não ajuda as outras: é o que a tela Fontes já faz hoje.
- **Importar direto das APIs do Mapa da Cultura e do PNCP.** Medido em 2026-12-18: quase tudo que
  elas devolvem é teste, chamada pessoal ou compra pública (ver D4).
- **Parceria com Prosas ou Alt Editais.** Qualidade pronta, mas depende de negociação e talvez de
  pagamento. Apresentada ao [W], que escolheu o robô.
- **Indicar o agregador e não construir nada.** Possível e barato, mas o edital não entra no ciclo do
  projeto (fonte → projeto → aporte → prestação de contas) que o Captação já tem.
