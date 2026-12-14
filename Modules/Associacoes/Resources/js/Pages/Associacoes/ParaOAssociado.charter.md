---
id: modules-associacoes-pages-associacoes-paraoassociado-charter
page: /associacoes/para-o-associado
component: Modules/Associacoes/Resources/js/Pages/Associacoes/ParaOAssociado.tsx
owner: wagner
related_us: [US-ASSOC-044, US-ASSOC-046]
status: draft
last_validated: "2026-12-04"
parent_module: Associacoes
related_prototype: "prototipo-ui/cowork/Wagner/prototipos/saude/AssocPlano.dc.html (agenda das aulas) e AppAssociado.dc.html (telas descontos e grupos)"
related_adrs: [93, 358, 483, 486]
alcance:
  rota: /associacoes/para-o-associado
  rota_nome: associacoes.para-o-associado
  permission: associacoes.access
  pacote: associacoes_module
tier: B
charter_version: 1
---

# Page Charter — Para o associado (DRAFT)

> Nasce com a onda D (US-ASSOC-044 e US-ASSOC-046). Casos: [`ParaOAssociado.casos.md`](ParaOAssociado.casos.md).

## Mission

A associação cadastra o que oferece no app do associado: exames com desconto dos parceiros e, no Premium, as aulas em grupo.

## Goals — Features (faz)

- Cadastra e edita parceiros: exame ou consulta por especialidade, preço particular e com desconto, como usar, coleta em grupo e o caminho pelo SUS
- Marca o parceiro que exige aprovação (gratuidade ou vagas) e aprova ou recusa, com motivo, os pedidos de voucher; mostra quantos vouchers cada parceiro liberou (US-ASSOC-048)
- No Premium, marca aulas em grupo de até 6 vagas e mostra quantos se inscreveram
- Registra a data da avaliação que libera a primeira aula do associado

## Non-Goals — Features (NÃO faz)

- Não chama o desconto de plano de saúde (cartilha ANS 2025 · US-ASSOC-044)
- Não mostra quem se inscreveu na aula, só o número (ADR 0483 D3.3)
- Não guarda o conteúdo da avaliação: só a data; o registro clínico é do prontuário de quem avaliou (ADR 0486 D1.3)
- Não cobra aula avulsa (ADR 0483 D4.1)

## UX Targets

- Padrão de tela PT-02 (cadastro simples em cartões); alvos de 44 px nos botões do celular
