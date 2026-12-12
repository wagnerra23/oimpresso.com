---
page_id: forja-motor-celular
page: /forja/motor/celular
component: Modules/Forja/Resources/js/Pages/Forja/Motor/Celular.tsx
owner: wagner
status: draft
last_validated: "2026-12-12"
parent_module: Forja
related_adrs: [93, 453, 496, 497]
related_us: [US-FORJA-013, US-FORJA-012]
tier: B
charter_version: 1
---

# Page Charter: /forja/motor/celular (Decisões do dia no celular)

> **Status:** `draft`. Promover para `live` é ato de [W].
>
> **Origem:** motor fase 4. Pedido do dono: "Quero receber as cobranças do dia no WhatsApp e
> aprovar dali, em menos de 2 minutos." A tela do computador (`Index.charter.md`) continua sendo
> a completa; esta é o atalho do celular. [ADR 0496](../../../../../../../memory/decisions/0496-motor-de-decisao-regra-medida-ia-so-escreve.md)
> item 4 (a decisão é do dono) e [ADR 0497](../../../../../../../memory/decisions/0497-jana-envio-ao-cliente-com-aprovacao-extensao-0440.md)
> (aprovação vale para o texto exato que o dono viu).

## Mission

Mostrar ao **dono da empresa**, no celular, as propostas do motor que esperam por ele, com a
mensagem exata de cada cobrança, e deixar aprovar, editar o texto, recusar com motivo ou aprovar
todas as mensagens de uma vez, com botões grandes, sem login longo e sem o menu do sistema.

## Non-Goals

- Não mostra caixa, relatório, conversa, regras do dono, conferência nem decididas: isso fica na
  tela do computador.
- Não liga nem desliga envio, não cria regra e não muda configuração.
- Não dá acesso a nenhuma outra tela do sistema: o link não é login.
- Não manda nada ao cliente por conta própria: o envio segue pelo `AcaoAoCliente`, com as chaves.

## Acesso (o link do celular)

- O aviso diário traz um link assinado (`URL::temporarySignedRoute`, rota `forja.motor.celular.entrar`)
  com a empresa e o usuário do dono no caminho e validade de `projectmgmt.motor.celular_link_horas`
  (padrão 12 h, de 1 a 24). Trocar empresa, usuário ou validade quebra a assinatura: 403. Vencido: 403.
- Abrir o link **não faz login**. A sessão ganha a permissão `forja_motor_celular`
  (`{business_id, user_id, expira_em}`), lida só pelas rotas desta tela (`LinkDoCelular`). Se o
  navegador estava logado com outro usuário ou outra empresa, a sessão antiga é encerrada antes.
- Toda rota desta tela confere de novo, em todo pedido, que a permissão está no prazo e que o
  usuário ainda é dono (`DonoDaEmpresa`: mesma empresa, ativo, login liberado, papel `Admin#<empresa>`).
  O dono já logado no sistema também abre a tela, com a mesma conferência.
- Sem acesso: 403 com a frase "Abra pelo link do aviso, ou entre no sistema como dono da empresa".

## Contrato de dados

| prop | origem | o que é |
|---|---|---|
| `cartoes` | `forja_motor_tarefas` status `proposta`, grupo `tratado`, da empresa da permissão | até 30, por nota; mesmo formato de `propostas` da tela do computador (`MotorController::cartao`), com `mensagem` montada agora (hash incluído) |
| `total` | idem | quantas propostas esperam o dono (pode ser maior que `cartoes`) |
| `envioLigado` | `ChaveDeEnvio::ligado` | chave do sistema E chave da empresa |
| `motivosRecusa` | `DecisaoDoDono::MOTIVOS` | `[{chave, rotulo}]` |

## Rotas

| método | rota | nome | o que faz |
|---|---|---|---|
| GET | `/forja/motor/celular/entrar/{business}/{user}` | `forja.motor.celular.entrar` | rota assinada do aviso: grava a permissão e redireciona (303) para a tela |
| GET | `/forja/motor/celular` | `forja.motor.celular` | a tela |
| POST | `/forja/motor/celular/{tarefa}/decidir` | `forja.motor.celular.decidir` | aprovar (`preparado_hash`, `mensagem` editada opcional) ou recusar (`motivo_tipo` + `motivo`); erro em `errors.decisao` + `errors.tarefa`; tarefa de outra empresa: 404 |
| POST | `/forja/motor/celular/lote` | `forja.motor.celular.lote` | "Aprovar as N mensagens": `itens[{tarefa, preparado_hash, mensagem?}]`, até 50, cada item conferido sozinho; falhas em `errors.lote` |

Grupo `forja/motor/celular` com `web` e `throttle:60,1`, **sem** `auth` (de propósito); a rota de
entrada tem `signed`. Controller: `CelularController` (estende o `MotorController` só para montar o
cartão do mesmo jeito).

## Regras

- Empresa = a da permissão da sessão (ou `session('user.business_id')` do dono logado), nunca do
  pedido. Toda consulta repete `business_id` e roda com a empresa no contexto (ADR 0453).
- Aprovar passa pela `DecisaoDoDono` de sempre: o hash do texto visto tem de bater com a mensagem
  montada agora, senão "A mensagem mudou desde que você viu. Confira de novo." O recibo em
  `jana_acao_aprovacoes` grava `contexto.origem = celular`; a recusa grava `explicacao.recusa.origem`.
- "Aprovar as N mensagens" só leva cartões com mensagem pronta, cada um com o texto que está na tela;
  pede uma segunda confirmação com a soma em jogo. Ação sem mensagem se aprova uma a uma.
- Uma coluna, cabe em 375 px, botões de 48 a 56 px de altura, texto de 16 px, sem tabela.
- Texto da tela em português simples, sem termo técnico e sem travessão.

## Aviso ao dono (`AvisoAoDonoNoCelular`, comando `forja:motor:aviso-celular`)

- Mensagem: "Você tem N cobranças para aprovar hoje, total R$ X: <link>" ("e mais N decisões"
  quando há outras propostas; sem cobrança, "Você tem N decisões para tomar hoje: <link>").
- Destinatário: o dono cadastrado (`business.owner_id`), conferido como dono. Usuário interno, nunca cliente.
- Desligado por padrão: chave do sistema `projectmgmt.motor.aviso_dono_celular`
  (env `FORJA_MOTOR_AVISO_DONO_CELULAR`, false) E chave da empresa `forja_motor_politicas.resumo_whatsapp`
  (false; o dono liga em "Aviso no celular" na tela do computador). Motor desligado na empresa: não avisa.
- Só em `projectmgmt.motor.aviso_dono_horario` (seg a sex, 08:00 às 18:00, Brasília), no máximo um por
  dia por dono (`forja_motor_avisos_dono`, linha gravada antes do envio) e só com proposta pendente.
- Canal: contrato `App\Contracts\Atendimento\AvisaUsuarioWhatsapp`. **Hoje nenhum módulo implementa**
  WhatsApp para usuário interno; o padrão (`Nulo\SoRegistraAvisoAoUsuario`) só registra no log.
- O link é credencial: vai só no texto entregue ao canal. Log e banco guardam o texto com o marcador
  `[link da tela do celular]` e os números (quantas, total, resultado).
- Agendamento: `forja-motor-aviso-celular`, de hora em hora em dia útil, 08h às 18h BRT, só em live.

## Estados

- **Vazio:** "Tudo decidido por hoje. Quando o motor tiver algo novo, você recebe outro aviso."
- **Com cartões:** um cartão por proposta, e a barra fixa "Aprovar as N mensagens" quando há 2 ou mais prontas.
- **Depois de decidir:** a tela volta sem o cartão decidido e com a frase do resultado no topo.
- **Erro:** no próprio cartão (`role="alert"`) ou no topo, para o lote.
