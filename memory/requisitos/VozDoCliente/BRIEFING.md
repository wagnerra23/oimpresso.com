---
module: VozDoCliente
status: em-construcao
status_nota: "Botão para todos e módulo Chamados entregues. Pouco uso até aqui: 1 chamado pendente em produção em 2026-12-22."
updated_at: "2026-12-22"
owner: W
---

# BRIEFING — Voz do Cliente

## O que é

O lugar onde a dor relatada por quem usa o ERP **vira dado**. Quem está logado descreve o
que aconteceu, na tela em que aconteceu; o sinal é gravado com contexto e fica numa caixa
até ser triado.

Implementa a [ADR 0105](../../decisions/0105-cliente-como-sinal-guiar-sem-mandar.md), que
diz que o backlog só recebe item com sinal de cliente — regra que existia escrita e sem
máquina desde maio de 2026.

## Por que existe

Larissa (ROTA LIVRE, biz=4, 99% do volume) relata problema por WhatsApp. O relato vira
backlog mental de uma pessoa. Não é contável, não é rastreável, não vira US, e quando vira,
ninguém sabe dizer de onde veio. O módulo fecha esse buraco na origem.

## Estado hoje

| Capacidade | Estado |
|---|---|
| Relatar (autenticado, com URL da tela) | entregue |
| Dedup de relato idêntico | entregue |
| Caixa de triagem (Blade) | removida no F5 de 2026-10-27 (substituída pela Page) |
| Caixa em React (`VozDoCliente/Caixa`, só leitura + filtro por situação) | entregue (2026-10-13, modulos-faltantes/03); flag ligada para todas em 2026-10-13, única tela desde o F5 de 2026-10-27 |
| Isolamento cross-tenant Tier 0 | entregue + teste |
| Caixa de todas as empresas para o superadmin (coluna Empresa) | entregue (2026-12-11, decisão [W] "juntar empresas", UC-VOZ-15); quem só tem `vozdocliente.triar` segue vendo só o próprio negócio |
| A caixa se chama "Chamados" (ADR 0495) e tem item próprio com o número de pendentes: PLATAFORMA para o superadmin, SISTEMA para quem só tria | entregue (2026-12-22, pedido [W], UC-VOZ-18) |
| Tela "Chamados": fila + chamado aberto, no lugar da tabela e dos KPIs | entregue (2026-12-22, pedido [W], UC-VOZ-19 e UC-VOZ-20) |
| Aceitar, fechar com motivo e reabrir; o chamado acompanha o trabalho de mesmo número | entregue (2026-12-22, ADR 0507, UC-VOZ-21 a 25) |
| Chamados em três abas (Entrada, Em andamento, Concluídos); Equipe e Manutenção separadas | entregue (2026-12-22, ADR 0509, UC-VOZ-03, UC-VOZ-40, UC-FORJA-03) |
| Quem relatou recebe resposta, responde pergunta e diz "Ainda não resolveu", em "Meus chamados" | entregue (2026-12-22, UC-VOZ-26 a 29) |
| Aprovado com PR, quem relatou só é avisado quando a correção entra no ar (`chamados:concluir-publicados`, a cada 10 min) | entregue (2026-12-31, UC-VOZ-42) |
| Do chamado às Novidades: a linha escrita na entrega entra no rascunho de segunda-feira, o dono publica no canal Chamados da Jana e quem pediu acha "Ver nas Novidades" | entregue (2026-12-31, UC-VOZ-45); o cliente só vê com Novidades ligada para a empresa dele |
| O cartão da decisão traz o que era, o que muda, testes, risco e link do PR, informados pelo `tasks-update` | entregue (2026-12-31, UC-VOZ-36) |
| Fotos e número do pedido no relato; repetidos recebem a mesma resposta | entregue (2026-12-22, UC-VOZ-30 a 32) |
| O dono decide no canal Chamados da Jana | entregue (2026-12-22, UC-VOZ-36 e 39) |
| Claude pegar chamados sozinho | liberado pelo [W] em 2026-12-31: agendamento na máquina dele pega só o que foi marcado para o Claude, abre PR e para na decisão. Ao aceitar, o padrão é a equipe, e a tela diz "Na fila" até alguém começar (UC-VOZ-21) |
| Botão "Reclamar ou sugerir" para todo usuário logado, sem pacote nem permissão | entregue (2026-12-11, ADR 0495 onda 1, US-VOZDOCLIENTE-005) |
| Contrato `AbrirChamado`: única porta de escrita do chamado, empresa explícita | entregue (2026-12-11, US-VOZDOCLIENTE-004); WhatsApp e formulário passam a usar na onda 2 |
| Pergunta e resposta pela conversa do WhatsApp em que o chamado foi aberto | entregue (2026-12-31, UC-VOZ-43); vale na empresa que ligou o aviso do chamado |
| Entrada em ordem de espera, e o aceite já escolhe a pessoa da equipe | entregue (2026-12-31, UC-VOZ-04 e UC-VOZ-44) |
| Roteamento ao módulo dono | não construído |
| Contagem no brief diário | não construído |
| Tools MCP | não construído |
| Captura de erro do browser → sinal | depende de US-INFRA-003 |

## Como se vende

Abrir chamado não se vende: é de todo usuário, de toda empresa ([ADR 0495](../../decisions/0495-chamado-de-suporte-com-ia.md)).
O pacote `vozdocliente_module` vale só para a empresa que quer o item Chamados no próprio menu e triar os dela.

## Decisões que valem lembrar

- **Canal dentro do login** ([W], 2026-07-28) — a US previa portal público com token;
  autenticado é mais simples e mais seguro (`business_id` vem da sessão).
- **`voz_sinais`, não `mcp_client_signals`** — `mcp_` é do MCP server; isto é dado de tenant.
- **Texto nunca reescrito** — é a prova do que a pessoa disse. Correção vira sinal novo.
- **Sem expurgo por tempo** ([W], 2026-07-27) — num ERP não se apaga PII; controle é por
  permissão de acesso.

## Riscos conhecidos

- **Caixa que ninguém abre.** Enquanto não houver contagem no brief, a triagem depende de
  alguém lembrar de entrar. É o mesmo modo de falha que o mercado chama de dashboard morto.

## Referências

- [ADR 0105 — cliente como sinal](../../decisions/0105-cliente-como-sinal-guiar-sem-mandar.md)
- [ADR 0507 — a Forja vira Chamados](../../decisions/0507-forja-vira-chamados-um-caminho-so-emenda-0495.md)
- [SPEC Infra — US-INFRA-002](../Infra/SPEC.md)
- [SCOPE do módulo](SCOPE.md)
- [SUPERFICIE.md](SUPERFICIE.md) (derivado — `module-surface`)
