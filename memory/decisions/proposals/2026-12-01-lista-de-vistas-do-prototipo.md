---
status: proposal
title: Lista oficial de vistas do protótipo, conferida por máquina
proposed_by: Maiara + Claude
proposed_at: 2026-12-01
relates_to:
  - 0438-artefato-substitui-cowork-como-superficie-do-prototipo
  - 0336-gates-design-promocao-por-mordida-provada-emenda-0314
---

# PROPOSAL — Lista oficial de vistas do protótipo, conferida por máquina

> Decisão pedida ao [W]: aprovar a ideia e, mais tarde, decidir se a verificação passa a bloquear.
> Nada aqui bloqueia merge até essa decisão.

## O problema

Quando alguém iguala uma tela da produção ao protótipo, sempre fica algo de fora: uma aba,
a tela de Editar, uma gaveta, uma aba dentro da gaveta. Não existe uma lista oficial do que o
protótipo tem; cada um monta a sua de cabeça.

A ferramenta que deveria pegar isso, `scripts/design/detectar-telas.mjs`, só enxerga telas
inteiras. Medido em 2026-12-01 contra o protótipo do `main`:

| Nível | Enxerga? | Evidência |
|---|---|---|
| Arquivo de protótipo sem tela na produção | Sim | 23 órfãos (ex.: `financeiro-centro-custo-orcado-page.jsx`, `financeiro-extrato-ofx-page.jsx`) |
| Telas inteiras (Index, Novo, Editar…) | Só metade | Assistência técnica: 7 de 14 telas. Fora: Nova/Editar/Ver folha, Adicionar peças, Novo/Editar modelo, Ver reparo |
| Abas da lista, gaveta, abas da gaveta, modais | Não | a unidade dele é a tela inteira |

No CI roda só o `--selftest` dele (`design-memory-gate.yml`), não a verificação real — os 23
órfãos de hoje não aparecem para ninguém.

A lista completa já existe em parte, dentro do próprio protótipo, sem padrão: 8 módulos têm
uma tabela de rotas (vista → tela da produção). A mais completa é a da Assistência técnica
(`ROTAS` em `repair-page.jsx`, com gavetas e modais). A do Clientes (`CLI_ROTAS`) lista as telas
mas não as abas da lista nem a gaveta e suas abas. Financeiro e Fiscal não têm.

## A proposta

1. **Formato único de tabela de vistas** em cada protótipo de módulo, com quatro níveis — tela,
   aba da lista, gaveta/modal, aba dentro da gaveta — e, por linha, a tela da produção
   correspondente ou `não existe na produção`. As 8 tabelas atuais migram para esse formato.
2. **Verificador dentro do `detectar-telas`** (o dono do tema; nada de ferramenta paralela).
   Lê as tabelas e confere nos dois sentidos: toda tela da produção do módulo tem linha na
   tabela; toda linha aponta para algo que existe ou está marcada `não existe na produção`.
3. **Comparação percorre a lista.** Ao igualar, cada linha fecha como igual, diferente ou
   não medida (com motivo). Já está na skill `triagem-tickets-dev` e no aviso
   `design-compare-protocol`.

## O que o CI vai bloquear

**Na primeira etapa, nada.** O verificador entra só avisando no PR, para medir quantos avisos
dá e quantos são falsos.

Depois de medido, e só por decisão do [W] (ADR 0336: promoção por mordida provada), passa a
bloquear um caso: **PR que cria ou altera tela da produção num módulo que tem a tabela, sem
essa tela estar na tabela.**

Não bloqueia, de propósito:
- diferença visual (cor, fonte, raio) — é medida com navegador, não no CI;
- módulo que ainda não tem tabela — senão quase todo PR seria barrado no primeiro dia;
- "igualei tudo" sem medir — o CI prova que a lista está completa, não que cada linha foi
  medida; uma verificação que só conferisse o preenchimento seria fácil de enganar.

## Etapas

1. Verificador no `detectar-telas`, só avisando, e a tabela do Clientes no formato novo.
2. Tabelas dos outros módulos, começando pelo Financeiro e pelo Fiscal.
3. Medição de falsos alarmes e decisão do [W] sobre bloquear.

## Limite

Garante que nenhuma tela, aba ou gaveta fica fora da lista sem alguém perceber. Não garante
sozinha que cada item foi medido — isso segue com a skill e o aviso automático.
