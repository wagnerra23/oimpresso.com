---
id: resources-js-pages-atendimento-painel-index-charter
page: /atendimento/painel
component: Modules/Whatsapp/Resources/js/Pages/Atendimento/Painel/Index.tsx
related_prototype: n/a (herda PT-04 Dashboard; segue o Padrão de Tela)
owner: wagner
status: draft
last_validated: "2026-12-30"
parent_module: Whatsapp
related_us: [US-WA-335]
related_adrs: [93, 101, 114, 135]
tier: B
charter_version: 1
permissao: whatsapp.settings.manage
---

# Page Charter — /atendimento/painel (DRAFT)

> Backend: `PainelAtendimentoController@index` (rota `atendimento.painel.index`). Wagner aprova **Non-Goals + Anti-hooks** antes de `status: live`.

## Mission
Mostrar a quem coordena o atendimento quem espera agora, como foi o período e o que está ligado na empresa.

## Goals — Features (faz)
- É uma aba do Atendimento (desde 2026-12-30), ao lado de Conversas, para quem tem `whatsapp.settings.manage`. Antes só se chegava por um link no cabeçalho de Conversas; o botão "Voltar às conversas" saiu, porque a aba faz esse papel.
- Agora: fila a fila (esperando, em atendimento, fora do prazo, mais antigo) e a equipe (presente, ausente, conversas abertas).
- Período com o anterior ao lado: atendimentos, primeira resposta, prazo e satisfação; tabela por fila, assunto, atendente ou cliente; planilha.
- Clientes que pedem atenção, amostra para conferir a qualidade, contratos de suporte e o mês de cada cliente.
- Passar as conversas de quem saiu.
- Ligar e ajustar as funções do atendimento, com aviso nas que mandam mensagem ao cliente.

## Non-Goals — Features (NÃO faz)
- ❌ Não manda mensagem a cliente. O aviso de problema geral só é preparado.
- ❌ Não transforma hora de contrato em cobrança.
- ❌ Não mostra número de outra empresa (Tier 0, ADR 0093).
- ❌ Não liga função em nome da empresa: só quem administra o atendimento, e só ao salvar.

## UX targets
- Cabe em 1280px; "Agora" aparece no primeiro desenho, o resto é adiado.

## Automation hooks (faz)
- `numeros`, `tabela`, `emRisco`, `amostra` e `contratos` por `Inertia::defer`.
- "Agora" se atualiza a cada 15 segundos, só com a aba à vista.

## Anti-hooks (NÃO faz automaticamente)
- ❌ Função nova nunca nasce ligada.
- ❌ Ligar uma função que manda mensagem não abre a trava de envio a cliente.

## Pendências antes de `status: live`
- [ ] Wagner aprova Non-Goals + Anti-hooks
- [ ] Conferência visual 1280/1440
