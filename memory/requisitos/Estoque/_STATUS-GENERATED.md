---
authority: generated
---

<!-- GERADO por scripts/governance/requisitos-status.mjs — NÃO editar à mão.
     Status é DERIVADO da cadeia US→CU→UC→teste. Editar aqui não muda nada:
     mude o SPEC/SDD/casos/teste e re-rode. (ADR 0256: derivado sobrevive.) -->

# Requisitos — Estoque · status derivado

> **Cadeia medida:** `US (SPEC) → CU (SDD §6) → UC (casos.md) → teste → veredito`.
> O veredito final (✅/❌) vem da **lane de CI**, nunca deste gerador — status aqui
> nunca afirma verde sem execução (G-7 · [ADR 0264](../../decisions/0264-governanca-executavel-trio-dominio-e2e.md)).

## Placar da cadeia

| Elo | Quantidade |
|---|---:|
| US no SPEC | 39 |
| CU no SDD | 0 |
| Telas (.tsx) | 3 |
| Telas com `casos.md` | 4 |
| UC declarados | 112 |
| UC com teste que os cita | 111 |

## Onde a cadeia QUEBRA — esta é a fila de crescimento

| Lacuna | O que falta escrever |
|---|---|
| `US-ESTOQUE-002` **entregue sem contrato** (`status: doing`) | UC que prove o que foi entregue — Contagem de inventário: abrir, contar com coletor, ver diver |
| `US-ESTOQUE-006` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — O servidor confere filial, produto, quantidade e total antes |
| `US-ESTOQUE-007` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Pedido, transferência e ordem de fabricação fecham a conta,  |
| `US-ESTOQUE-008` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Contagem de estoque pela tela, por grupo, com segunda contag |
| `US-ESTOQUE-009` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Lote que vence antes sai antes, período fechado e pedido enc |
| `US-ESTOQUE-010` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Ordem de fabricação em andamento: versão da receita, termina |
| `US-ESTOQUE-011` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Consultas de estoque: situação de hoje, saldo numa data, ras |
| `US-ESTOQUE-012` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Controles de compra, depósito, planejamento, custo e fabrica |
| `US-ESTOQUE-013` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Duas pessoas no mesmo documento não mexem no estoque duas ve |
| `US-ESTOQUE-014` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — O custo, o lote e o mês fechado valem em todas as portas |
| `US-ESTOQUE-015` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Quem cuida da plataforma liga as regras por empresa, sabendo |
| `US-ESTOQUE-016` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — A data do documento é a do lançamento |
| `US-ESTOQUE-017` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — A devolução ao fornecedor desconta do que se deve na compra |
| `US-ESTOQUE-018` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — O número de série digitado na venda fica guardado e acompanh |
| `US-ESTOQUE-020` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Um local pode ser marcado como "não vende e não repõe" (depó |
| `US-ESTOQUE-030` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — A ordem de fabricação guarda o insumo dela |
| `US-ESTOQUE-031` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — O retalho guarda medida e corrida do aço |
| `US-ESTOQUE-032` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — A peça perdida no terceiro sai da ordem e pode ser cobrada |
| `US-ESTOQUE-040` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Papel comprado em kg entra no estoque em folhas |
| `US-ESTOQUE-041` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Perda do acerto separada da perda da tiragem na ordem |
| `US-ESTOQUE-042` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Insumo equivalente quando falta o reservado |
| `US-ESTOQUE-050` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Validade e etiqueta do que a cozinha preparou |
| `US-ESTOQUE-051` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Para onde foi o insumo: consumo real contra o da receita |
| `US-ESTOQUE-060` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — A peça com número de série fica guardada na OS que a usa |
| `US-ESTOQUE-061` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Aparelho da empresa desmontado para tirar peças |
| `US-ESTOQUE-062` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — As peças entregues ao técnico externo e o que falta ele expl |
| `US-ESTOQUE-080` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — A própria empresa fecha o mês do estoque |
| `US-ESTOQUE-090` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — A loja vê quem avisar quando chega o tamanho que faltava |
| `US-ESTOQUE-091` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — A venda usa só lote com a validade que o cliente aceita |
| `US-ESTOQUE-092` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — O pedido de venda faturado em partes fecha a conta |
| `US-ESTOQUE-093` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Produto que só sai em caixa fechada |
| `US-ESTOQUE-094` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Pedidos a entregar, com a Nova venda já preenchida |
| `US-ESTOQUE-095` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Ligar em todas as empresas as funções que só acrescentam tel |
| `US-ESTOQUE-096` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Avisar quando o estoque inicial muda um mês já entregue no S |
| `US-ESTOQUE-097` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — As conferências de estoque rodam todo dia e avisam a equipe  |

### Backlog — NÃO é lacuna

> US ainda não entregue (`todo`/`backlog`) **não deve** ganhar UC agora: caso sem código vira
> **UC órfão**, que o `casos-gate` G-2 pune e que bloqueia o merge de quem for implementar
> ([proibicoes §5](../../proibicoes.md) 2026-07-16 — UC não é canal de pedido). O contrato
> nasce **junto** com a implementação, não antes.

| US | status | Título |
|---|---|---|
| US-ESTOQUE-001 | `todo` | Toda transferência cai pendente na requisição e só move o estoque quando aprovad |
| US-ESTOQUE-003 | `desconhecido` | Sugestão de reposição e curva ABC por produto |
| US-ESTOQUE-004 | `desconhecido` | Reserva da venda sem mexer na tela de Venda, encerrada quando a saída é efetivad |
| US-ESTOQUE-005 | `todo` | Tela de Movimentação de estoque: pendências, empenhos e reservas, movimentos — o |

## UC por status

| UC | Tela | Status |
|---|---|---|
| UC-CEST-01 | Consultas/Index | 🧪 aguarda veredito da lane |
| UC-CEST-02 | Consultas/Index | 🧪 aguarda veredito da lane |
| UC-CEST-03 | Consultas/Index | 🧪 aguarda veredito da lane |
| UC-CEST-04 | Consultas/Index | 🧪 aguarda veredito da lane |
| UC-CEST-05 | Consultas/Index | 🧪 aguarda veredito da lane |
| UC-CEST-06 | Consultas/Index | 🧪 aguarda veredito da lane |
| UC-CEST-07 | Consultas/Index | 🧪 aguarda veredito da lane |
| UC-CEST-08 | Consultas/Index | 🧪 aguarda veredito da lane |
| UC-CEST-09 | Consultas/Index | 🧪 aguarda veredito da lane |
| UC-EST-01 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-02 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-02B | Movimentacao | 📝 sem_teste |
| UC-EST-03 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-04 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-05 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-06 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-07 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-08 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-08B | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-09 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-20 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-21 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-22 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-23 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-24 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-25 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-26 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-27 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-28 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-29 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-30 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-31 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-32 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-33 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-34 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-35 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-36 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-37 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-38 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-39 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-40 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-41 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-42 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-43 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-44 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-45 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-46 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-47 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-48 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-49 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-50 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-51 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-52 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-53 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-54 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-55 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-56 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-57 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-58 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-59 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-60 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-61 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-62 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-63 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-64 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-65 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-66 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-67 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-68 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-69 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-70 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-71 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-72 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-73 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-74 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-75 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-76 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-77 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-78 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-79 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-80 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-81 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-82 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-83 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-84 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-85 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-86 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-EST-87 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-INV-02 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-INV-03 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-INV-05 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-INV-06 | Movimentacao | 🧪 aguarda veredito da lane |
| UC-SUPRI-51 | Contagem/Show | 🧪 aguarda veredito da lane |
| UC-SUPRI-52 | Contagem/Show | 🧪 aguarda veredito da lane |
| UC-SUPRI-53 | Contagem/Show | 🧪 aguarda veredito da lane |
| UC-SUPRI-54 | Contagem/Show | 🧪 aguarda veredito da lane |
| UC-VLOJ-116 | Contagem/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-117 | Contagem/Show | 🧪 aguarda veredito da lane |
| UC-VLOJ-118 | Contagem/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-119 | Contagem/Show | 🧪 aguarda veredito da lane |
| UC-VLOJ-120 | Contagem/Show | 🧪 aguarda veredito da lane |
| UC-VLOJ-121 | Contagem/Show | 🧪 aguarda veredito da lane |
| UC-VLOJ-122 | Contagem/Show | 🧪 aguarda veredito da lane |
| UC-VLOJ-123 | Contagem/Show | 🧪 aguarda veredito da lane |
| UC-VLOJ-124 | Contagem/Show | 🧪 aguarda veredito da lane |
| UC-VLOJ-125 | Contagem/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-126 | Contagem/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-127 | Contagem/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-128 | Contagem/Show | 🧪 aguarda veredito da lane |
| UC-VLOJ-129 | Contagem/Show | 🧪 aguarda veredito da lane |
| UC-VLOJ-468 | Contagem/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-566 | Contagem/Show | 🧪 aguarda veredito da lane |

---

**Como este arquivo cresce:** cada linha da tabela "onde a cadeia quebra" é o **próximo
requisito a escrever**. Fechou? Re-rode e ela some. Descobriu que NÃO se deve fazer?
Então não é lacuna — é **Non-Goal no charter** (só [W] preenche) ou entrada no **§5 de
`proibicoes.md`** se for padrão a nunca repetir. As duas saídas são legítimas; deixar
a lacuna aberta sem decisão é a única que não é.
