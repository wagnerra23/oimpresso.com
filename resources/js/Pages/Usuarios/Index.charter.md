---
id: resources-js-pages-usuarios-index-charter
page: /users
component: resources/js/Pages/Usuarios/Index.tsx
related_prototype: prototipo-ui/cowork/Wagner/usuarios-page.jsx
owner: wagner
status: draft
last_validated: "2026-12-01"
parent_module: User
related_us: [US-USER-001]
related_adrs: [93, 104, 358]
tier: A
charter_version: 2
mwart_pattern_reuse:
  blueprint_cowork: "prototipo-ui/cowork/Wagner/usuarios-page.jsx"
  blueprint_screenshot_approval: "pendente [W]"
  derived_screens: [Usuarios]
  divergence_from_blueprint: "sem convite por e-mail, link de redefinição, último acesso e 2 etapas (sem fonte no legado); cadastro com senha em vez de convite; atividade é a do log do cadastro; cores por função e avatar neutros"
related_runbook: memory/requisitos/User/RUNBOOK-usuarios.md
---

# Page Charter — /users (DRAFT)

> **Status:** draft. Threads `sistema/playbook/01` → `11`. `/users` é só React desde 2026-12-01: a chave
> `mwart.sistema_usuarios_index` e as Blades `manage_user/*` saíram ([W] "pode remover o blade e fazer
> tudo novo"). Cadastro, edição e ficha vivem no drawer; `/users/create`, `/users/{id}/edit` e
> `/users/{id}` redirecionam para `/users?novo=1`, `?editar=ID` e `?usuario=ID`.
> Casos: [`Index.casos.md`](./Index.casos.md).

## Mission

Ver quem acessa o ERP do negócio, com que função e se pode entrar, e cadastrar, editar, ativar ou desativar cada um sem sair da tela.

## Goals

- Lista dos usuários do negócio (sem os comissionados) com função, e-mail, situação e se tem login.
- Buscar por nome, usuário, e-mail ou função; filtrar por função e por situação.
- Detalhe em drawer com a ficha (desde, lojas, vendas/OS no nome, atividade); ativar/desativar; excluir com confirmação.
- Cadastrar e editar no drawer, com todos os campos do cadastro antigo: dados, acesso, lojas, vendas, pessoais, banco e RH (Essentials).
- Incluir ou desligar muitas pessoas por planilha, conferindo antes de gravar; gerar o link para a pessoa criar a própria senha.

## Non-Goals

- ❌ Mostrar dado que o legado não tem (último acesso, 2 etapas).
- ❌ Mandar o convite por e-mail pelo sistema: a tela gera o link e quem administra envia.

## Regras

| # | Regra | Onde |
|---|---|---|
| R1 | Só usuários do negócio da sessão, `user_type = user`, sem comissionados | `ManageUserController::usuariosDoNegocio` |
| R2 | Ver exige `user.view` ou `user.create`; cada ação exige a sua permissão (`pode`) | `index()` / `telaInertia()` |
| R3 | Excluir usa o `destroy()` de sempre, por AJAX; a própria conta não oferece excluir | `destroy()` / Page |
| R4 | O `update()` grava só o que veio no corpo; campo ausente fica como está (para tirar o login, `allow_login=0`) | `update()` |
| R5 | Campos de RH ausentes são completados com o valor atual antes do `afterModelSaved` do Essentials | `preservarCamposDeModulo()` |
| R6 | Ninguém desativa a própria conta pelo drawer | `erroDeValidacao()` |

## UX Targets

- `/` foca a busca; `n` abre o cadastro.
- Clicar na linha abre o detalhe; o menu da linha não abre o drawer junto.
- Excluir quem tem login pede para digitar o usuário.

## Automation Anti-hooks

- Não excluir sem confirmação digitada quando o usuário tem login.

## Refs

RUNBOOK: [`RUNBOOK-usuarios.md`](../../../../memory/requisitos/User/RUNBOOK-usuarios.md) · ADR 0093 · ADR 0104 · ADR 0358.
