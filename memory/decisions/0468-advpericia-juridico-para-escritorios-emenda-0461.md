---
slug: 0468-advpericia-juridico-para-escritorios-emenda-0461
number: 468
title: "AdvPerícia: o módulo Jurídico atende escritórios como empresa própria, recebendo o histórico só pelo NucleoPaciente (emenda à ADR 0461)"
type: adr
status: proposto
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-02"
module: juridico
quarter: 2026-Q4
tags: [juridico, advpericia, escritorio, previdenciario, pericia, nucleopaciente, oab, lgpd, sidebar]
supersedes: []
supersedes_partially: []
superseded_by: []
amends:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
related:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0459-transferencia-historico-por-consentimento-modelo-fhir
  - 0462-sidebar-grupos-saude-e-rede-emenda-0180
  - 0466-paciente-comum-no-nucleopaciente-emenda-0461
  - 0093-multi-tenant-isolation-tier-0
pii: false
review_triggers:
  - "o Tribunal de Ética da OAB/SC responder à consulta sobre o modelo (mudar o que ela apontar)"
  - "o piloto com 5 escritórios não fechar 3 pagantes (portão 2 do plano de negócio)"
  - "a fonte oficial da quesitação padronizada mudar de versão"
---

# ADR 0468 — AdvPerícia: Jurídico para escritórios (emenda à ADR 0461)

> **Status `proposto`.** Pedido por [W] em 2026-12-02 ("vai criar os agentes e lotes para tornar realidade?").
> Plano de negócio, protótipo e marca no doc "AdvPerícia — software para advogados previdenciaristas".
> Numeração: se 0468 já existir no main na hora do merge, renumerar para a próxima livre.

## Contexto

A ADR 0461 criou o `Juridico` para o advogado **da associação**: o caso nasce da autorização do associado dentro da empresa da
associação (lote J1, US-JURIDICO-001 a 006 entregues). O produto AdvPerícia vende o mesmo trabalho a **escritórios de advocacia
previdenciária**, que são empresas próprias e recebem clientes de qualquer origem. A ADR 0093 proíbe uma empresa ler dado de
outra, e a ADR 0459 já resolveu como o histórico do paciente atravessa empresas: envio por ordem do titular, pacote FHIR,
pendente até o destino aceitar (NucleoPaciente, US-NP-004 a 010 entregues).

Alternativa descartada: módulo novo `AdvPericia` com pacote JSON próprio. Duplicaria caixa de casos, CNIS, procuração, prazos e
simulador do J1 e criaria um segundo caminho de transferência ao lado do NucleoPaciente.

## Decisão

1. **D1 — Mesmo módulo, dois modos.** `Juridico` ganha o modo escritório pelo pacote `juridico_escritorio`. O modo associação do
   J1 não muda. `jr_casos.origem` distingue os dois. AdvPerícia é só nome comercial (site, login, materiais).
2. **D2 — Histórico só pelo NucleoPaciente.** O escritório gera o convite; o cliente consente e envia no portal; o escritório
   aceita e um materializador do Juridico grava provas e eventos funcionais no caso. Nenhum formato de pacote próprio.
3. **D3 — Grupo JURÍDICO no menu para escritório.** Com o pacote de escritório, o `DataController` declara `'group' => 'juridico'`
   (cabeçalho logo após COMERCIAL, hue 115, o mesmo de REDE, porque os dois nunca aparecem na mesma empresa). No modo associação
   segue em REDE (ADR 0462). O DS ganhou `AppSidebar.extraGroups` para os protótipos.
4. **D4 — Matriz prova × quesito.** Quesitos da perícia em tabela global versionada; mudança vira versão nova. A matriz e o
   dossiê em PDF são o núcleo do valor do J2.
5. **D5 — IA na zona Amarela.** OCR, classificação e sugestão de ligação com quesito são rascunho até o advogado aceitar; rascunho
   nunca sai no PDF. Cálculo de valor de benefício continua fora (ferramenta do advogado), como no J1.
6. **D6 — OAB.** A WR vende só software, por mensalidade fixa. Sem vitrine, lista, ranking ou indicação de escritório; sem valor
   ligado a caso, êxito ou honorário; quem escolhe para onde o histórico vai é o paciente.

## Justificativa

Reaproveita o J1 inteiro e o transporte já pronto do NucleoPaciente; o J2 constrói só o que é novo (caso do escritório,
recebimento, provas, matriz, lacunas, PDF, plano). Mantém uma única regra de consentimento e um único registro de acesso.

## Consequências

**Positivas:** J2 estimado em 70h IA-pair em 4 lotes; nenhuma tabela duplicada; o mesmo código serve associação e escritório.

**Negativas / Trade-offs:** o escritório depende de o cliente ter conta no portal do paciente para receber o diário; sem isso, só
as provas que o próprio escritório subir. O `Juridico` passa a ter dois modos para testar.

**Riscos mitigados:** captação de clientela (D6), leitura entre empresas (D2), IA dando parecer (D5).

## Referências

- ADR 0461, 0459, 0462, 0466, 0093
- `memory/requisitos/Juridico/SPEC.md` seção 1A · `memory/requisitos/Juridico/LOTE-J2.md`
