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
module: Captacao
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
na origem, com chave única em origem + id para não duplicar. `captacao_fontes` ganha link oficial e
id do catálogo (nulo para a fonte cadastrada à mão).

**D4. Entrada, nesta ordem:**
1. **Cadastro pela equipe da plataforma**, com a Jana lendo o PDF do edital e propondo os campos;
   uma pessoa confere antes de publicar.
2. **Importação automática do Mapa da Cultura** (federal e mapas estaduais que usam o mesmo software),
   só com oportunidades oficiais.
3. **PNCP com filtro por palavra-chave**, só se o uso de 1 e 2 justificar.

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
- O custo passa a ser **curadoria**: alguém da plataforma precisa manter o catálogo vivo. Sem isso,
  o catálogo envelhece e confunde.
- Cultura ganha cobertura automática; assistência social, saúde e fundos de SC seguem dependendo do
  cadastro pela equipe.

## Fora desta decisão

- Inscrever o projeto no sistema do órgão (já fora pela ADR 0452).
- Copiar ou raspar agregador privado (D5).
- Importação do Transferegov para a tela Fontes: a API achada serve à tela Emendas, não a editais.
- Recomendar edital por IA além do filtro por área e região.

## Ondas

1. Esta ADR.
2. Tabela do catálogo, campos novos em `captacao_fontes`, allowlist, teste 98 × 99 e cadastro pela
   equipe (superadmin) com a Jana lendo o PDF.
3. Aba **Catálogo** na tela Fontes com busca, filtros por área, região e prazo, e o botão
   "Trazer para minhas fontes".
4. Importação do Mapa da Cultura, com agendamento e registro de cada execução.
5. Alerta de edital novo por área e região.

## Alternativas consideradas

- **Copiar ou raspar o Alt Editais.** Produto pago, sem API, com a curadoria protegida nos termos.
  Recusado (D5).
- **Catálogo por empresa (com `business_id`).** Mantém a regra sem exceção, mas cada entidade refaz o
  mesmo trabalho e o edital achado por uma não ajuda as outras: é o que a tela Fontes já faz hoje.
- **Só integração automática, sem cadastro pela equipe.** As fontes com API cobrem só cultura e
  compras públicas; os fundos que a Uniafibro mais usa ficariam de fora.
- **Indicar o agregador e não construir nada.** Possível e barato, mas o edital não entra no ciclo do
  projeto (fonte → projeto → aporte → prestação de contas) que o Captação já tem.
