---
page_id: forja-motor-tarefas
page: /forja/motor/tarefas
component: Modules/Forja/Resources/js/Pages/Forja/Motor/Tarefas.tsx
owner: wagner
status: draft
last_validated: "2026-12-13"
parent_module: Forja
related_adrs: [93, 253, 496]
related_us: [US-FORJA-014]
tier: B
charter_version: 1
---

# Page Charter: /forja/motor/tarefas (Tarefas do gerente)

> **Status:** `draft`. Promover para `live` é ato de [W].
>
> **Origem:** onda B do gerente de gabinete. O dono gostou da tela de projetos e tarefas do Claude
> Duet e quer esse jeito: uma página só de tarefas, em lista, com o que precisa dele no topo, e um
> detalhe que conta em que pé cada uma está. A seção "Tarefas do gerente" de `/forja/motor`
> (`Index.charter.md`) fica curta e leva para cá.

## Mission

Mostrar ao **dono da empresa** todas as tarefas de vários passos que o gerente toca para ele, em
seções na ordem "Precisa de você" (no topo, com contador), "Trabalhando", "Parado" e "Feito"
(recolhida, só as dos últimos dias). Cada linha diz o título, o próximo passo (ou a pergunta que
espera o dono), o selo do estado e quando mudou. Tocar abre o detalhe: resumo, passos com marca,
o que espera o dono e o que mudou, com os botões de sempre.

Onda C (US-FORJA-017): a tarefa do tipo **trabalho longo** (um levantamento que o gerente faz
sozinho, num job na fila) mostra no detalhe o resultado: uma frase com a resposta, depois a tabela
e "De onde veio cada número" (`_components/ResultadoDoTrabalhoLongo.tsx`), com o botão "Cancelar
este trabalho" enquanto ele anda. Ação sugerida vira cartão de proposta em `/forja/motor`.

## Non-Goals

- Não aprova nem recusa nada: o que sai da empresa é cartão em `/forja/motor`, onde o dono vê a
  mensagem exata. O botão "Decidir no cartão" só leva até lá (`/forja/motor?cartao=ID`).
- Não cria tarefa: criar é só pela conversa ("Pergunte ao motor" ou Jana) ou por cartão de
  reposição aprovado.
- Não guarda histórico próprio: o "O que mudou" é derivado do que a tarefa já guarda (sem tabela
  nem coluna nova).
- Não mostra lembretes, rotinas e vigias (seguem em `/forja/motor`), só as tarefas que eles geram.

## Contrato de dados (`PaginaDasTarefas::montar`)

| prop | origem | o que é |
|---|---|---|
| `secoes` | `forja_motor_trabalhos` (`TrabalhosDoGerente::daTela`: abertas e as feitas nos últimos `gerente_feito_dias`, até 100) | sempre as 4, na ordem: `[{chave (precisa_de_voce, trabalhando, parado, feito), rotulo, total, tarefas}]`; dentro da seção, a que mudou por último primeiro |
| `precisam_de_voce` | idem | quantas esperam o dono (o contador do topo) |
| `total` | idem | quantas tarefas a página tem (0 = estado vazio) |
| `feito_dias` | `projectmgmt.motor.gerente_feito_dias` (7) | quantos dias a feita fica na página |
| `abrir` | `?tarefa=ID` | abre já no detalhe dessa tarefa; id de outra empresa não acha nada |

Cada tarefa: os campos da seção de `/forja/motor` (`TrabalhosDoGerente::paraTela`: `id, tipo,
origem, titulo, pedido, estado, motivo, resultado, proxima_acao, pode_marcar_feito, pode_parar,
pode_retomar, criado_em, atualizado_em`) e mais:

| campo | o que é |
|---|---|
| `rotulo_estado` | o texto do selo |
| `linha` | a segunda linha da lista: a pergunta ao dono ou o próximo passo; o motivo (parado); o resultado (feito) |
| `resumo` | uma ou duas frases: de onde veio (o pedido do dono, o cartão aprovado, o aviso) e em que pé está |
| `projeto` | `{chave, rotulo}` do tipo da tarefa (cobrança de vencidos, reposição de estoque, lembretes/rotinas/vigias) ou `null`; agrupa as linhas dentro da seção quando ela tem mais de um tipo |
| `passos` | `[{texto, quem, estado, detalhe, resultado, motivo, cartoes, marca (✓ feito, ✱ em andamento, ○ por fazer), atual, feito_em}]` |
| `passos_feitos` | quantos passos estão feitos |
| `espera_o_dono` | só quando a tarefa espera o dono: `{pergunta, cartoes (só os que ainda estão para decidir), pode_marcar_feito}`; senão `null` |
| `historico` | `[{quando, texto}]`, do mais novo ao mais velho |
| `mudou_em` | a última mudança (`updated_at`) |

Datas em ISO no fuso do app (o mesmo do resto do gerente).

## Histórico derivado

Sem coluna nova: sai do que a tarefa já guarda.

- Quando nasceu (`created_at`): "Tarefa criada a partir do seu pedido na conversa." / "do cartão
  que você aprovou." / "por um lembrete, rotina ou vigia seu."
- Cada passo feito, na data dele (`passos[].feito_em`): "<passo>: <resultado>".
- Precisa de você: "Passou a esperar você: <pergunta>", na data do último passo feito.
- Parado: "Parou: <motivo>" ou "Você parou a tarefa.", na última mudança (`updated_at`).
- Feito: "Tarefa concluída: <resultado>" em `concluido_em`.

Limite conhecido: retomar uma tarefa parada não deixa linha própria (não há data guardada para
isso); o estado de agora e os passos seguintes mostram que ela voltou.

## Rotas

| método | rota | nome | o que faz |
|---|---|---|---|
| GET | `/forja/motor/tarefas` | `forja.motor.gerente.tarefas` | a página; `?tarefa=ID` abre o detalhe |
| POST | `/forja/motor/gerente/trabalhos/{trabalho}/feito` | `forja.motor.gerente.trabalho.feito` | "Já fiz" no passo do dono (Inertia, redirect back; erro em `errors.trabalho`) |
| POST | `/forja/motor/gerente/trabalhos/{trabalho}/parar` | `forja.motor.gerente.trabalho.parar` | "Parar esta tarefa" |
| POST | `/forja/motor/gerente/trabalhos/{trabalho}/retomar` | `forja.motor.gerente.trabalho.retomar` | "Retomar" |

No grupo `forja/motor` (`web`, `SetSessionData`, `auth`, `language`, `timezone`,
`AdminSidebarMenu`, `CheckUserLogin`). Controller: `GerenteController::tarefas`, com a mesma
checagem das outras rotas do gerente (`DonoDaEmpresa::confere`: papel `Admin#<empresa>`, ativo,
com login). Quem não é dono recebe 403, superadmin inclusive (a seção de `/forja/motor` continua
visível para ele).

## Regras

- Empresa = `session('user.business_id')`; toda consulta filtra `business_id` (Tier 0). Os cartões
  a decidir são lidos numa consulta só, também pela empresa.
- Tela feita de primitivos de layout (`Stack`, `Inline`, `Box`); o detalhe é o `Sheet` do shadcn:
  painel do lado no computador, tela cheia no celular.
- "Só o que precisa de mim" deixa só a seção do topo e diz quantas outras ficaram escondidas.
- Texto da tela em português simples, sem termo técnico e sem travessão.

## Estados

- **Vazio (sem tarefa):** "Nenhuma tarefa ainda." com o exemplo de pedido na conversa.
- **Seção vazia:** "Nenhuma tarefa precisa de você agora.", "O gerente não está tocando nenhuma
  tarefa agora.", "Nenhuma tarefa parada.", "Nenhuma tarefa terminou nos últimos N dias."
- **Detalhe aberto:** resumo, selo, "Espera você" (só quando espera), passos, parar ou retomar,
  "O que mudou".
- **Erro de ação:** `role="alert"` no detalhe (ou no topo, com o detalhe fechado).
