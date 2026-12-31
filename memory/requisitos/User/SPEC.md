---
id: requisitos-user-spec
slug: user-spec
title: "Usuários e acesso — SPEC"
type: spec
module: User
version: "1.0"
last_updated: "2026-12-30"
anchor_format: "v1"
owner: wagner
status: ativo
authority: canonical
related_adrs: [0093-multi-tenant-isolation-tier-0, 0104-processo-mwart-canonico-unico-caminho, 0358-doutrina-de-teste-tenant-98-supersede-0101]
pii: false
---

# Usuários e acesso — SPEC

Histórias das telas de pessoas, funções, perfil e segurança da empresa. O comportamento de cada tela está no `*.casos.md` ao lado dela; aqui fica só a história e onde ela mora no código.

## User stories

### US-USER-001 · Cadastrar as pessoas da empresa, uma a uma ou por planilha — **P1**

> owner: — · priority: p1 · status: done · type: story · origin: casos de acesso por porte (2026-12-24)
> blocked_by: —

Quem administra cria e edita pessoas, importa uma planilha com prévia antes de gravar e manda um link para cada uma criar a própria senha. O limite de usuários do plano vale nos dois caminhos.

**Implementado em:** `app/Http/Controllers/ManageUserController.php` · `app/Http/Controllers/PessoasPorPlanilhaController.php` · `resources/js/Pages/Usuarios/Index.tsx`

**Testado em:** `tests/Feature/Users/UsuariosContratoTest.php` · `tests/Feature/Users/PessoasEDadosTest.php`

**Aceite:** A planilha mostra a prévia sem gravar nada, recusa a linha com erro e respeita o limite do plano; o convite serve uma vez só e vence.

### US-USER-002 · Montar as funções a partir de um modelo ou de outra função — **P1**

> owner: — · priority: p1 · status: done · type: story · origin: casos de acesso por porte (2026-12-24)
> blocked_by: —

Quem administra parte de um modelo (vendedor, caixa, financeiro, estoque, gerente, contador) ou copia uma função da empresa, e confere o que cada uma pode.

**Implementado em:** `app/Http/Controllers/RoleController.php` · `app/Services/Acesso/ModelosDeFuncao.php` · `resources/js/Pages/Funcoes/Index.tsx`

**Testado em:** `tests/Feature/Roles/FuncoesContratoTest.php`

**Aceite:** O modelo e a cópia preenchem o formulário e só gravam ao salvar; função de outra empresa não abre.

### US-USER-003 · Cuidar da própria conta — **P2**

> owner: — · priority: p2 · status: done · type: story · origin: casos de acesso por porte (2026-12-24)
> blocked_by: —

A pessoa muda os próprios dados, troca a senha, liga o segundo fator e vê onde está conectada.

**Implementado em:** `app/Http/Controllers/MeuSegundoFatorController.php` · `resources/js/Pages/User/Perfil.tsx`

**Testado em:** `tests/Feature/Users/PerfilContratoTest.php` · `tests/Feature/Users/AcessoSenhaERegistroTest.php`

**Aceite:** Senha nova pede 8 caracteres; quem já tem senha menor continua entrando com ela.

### US-USER-004 · Definir as regras de segurança da empresa — **P1**

> owner: — · priority: p1 · status: done · type: story · origin: casos de acesso por porte (2026-12-24)
> blocked_by: —

Quem administra define senha, segundo fator, horário, rede e conta sem uso; vê entradas, aparelhos conectados e quem pode o quê. Toda regra nasce desligada e a empresa sem regra segue como antes.

**Implementado em:** `app/Http/Controllers/SegurancaController.php` · `app/Services/Acesso/RegrasDaEmpresa.php` · `resources/js/Pages/Seguranca/Index.tsx`

**Testado em:** `tests/Feature/Users/SegurancaDaEmpresaTest.php`

**Aceite:** Empresa sem regra segue como antes; uma empresa não vê nem muda a regra da outra; horário, rede e conta sem uso não param administrador.

### US-USER-005 · Passar pelo que falta antes de entrar — **P1**

> owner: — · priority: p1 · status: done · type: story · origin: casos de acesso por porte (2026-12-24)
> blocked_by: —

Depois da senha certa, a pessoa digita o código do segundo fator, configura-o pela primeira vez, troca a senha vencida ou cria a senha pelo convite.

**Implementado em:** `app/Services/Acesso/PassoPendente.php` · `app/Http/Controllers/Auth/ConviteController.php` · `resources/js/Pages/Site/PassoDeAcesso.tsx`

**Testado em:** `tests/Feature/Users/CaminhoDoAcessoTest.php` · `tests/Feature/Users/SegurancaDaEmpresaTest.php`

**Aceite:** Nenhuma tela protegida abre antes de o passo ser concluído; sem regra ligada, a senha certa basta.

### US-USER-006 · Atender uma empresa pelo suporte com motivo e autorização — **P1**

> owner: — · priority: p1 · status: done · type: story · origin: casos de acesso por porte (2026-12-24)
> blocked_by: —

O agente informa o motivo para acessar. A empresa que ligar a regra só recebe o suporte depois de autorizar, pelo prazo que ela escolher. O desenho do Modo Suporte está em [Suporte/SPEC](../Suporte/SPEC.md).

**Implementado em:** `app/Services/Acesso/LiberacaoDoSuporte.php` · `resources/js/Pages/Suporte/Visao.tsx`

**Testado em:** `tests/Feature/Support/SupportAcessarComoTest.php`

**Aceite:** Sem motivo o acesso é recusado; com a regra ligada, só entra dentro do prazo autorizado, e cada acesso fica registrado.

### US-USER-007 · Consertar função e permissão gravadas com o tipo de usuário errado — **P2**

> owner: — · priority: p2 · status: done · type: story · origin: contagem em produção (2026-12-30)
> blocked_by: —

Linhas gravadas como `AppUser`, sem a barra de `App\User`, não valem para o sistema. O comando trabalha uma empresa por vez, simula por padrão, tira as repetidas e devolve só a permissão pedida por pessoa.

**Implementado em:** `app/Console/Commands/AcessoVinculoQuebradoCommand.php`

**Testado em:** `tests/Feature/Roles/AcessoVinculoQuebradoCommandTest.php`

**Aceite:** Sem `--aplicar` nada é gravado; o que não foi pedido fica como está e aparece na lista; permissão da plataforma não volta por aqui; a outra empresa não muda; rodar de novo não faz nada.

## Referências

- [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md) · [ADR 0104](../../decisions/0104-processo-mwart-canonico-unico-caminho.md) · [ADR 0358](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)
- [Funções](RUNBOOK-funcoes.md) · [Perfil](RUNBOOK-perfil.md) · [Usuários](RUNBOOK-usuarios.md)

## Histórico

- 2026-12-24: criada com as seis histórias das telas de usuários, funções, perfil e segurança.
- 2026-12-30: US-USER-007, conserto de vínculo de acesso gravado com o tipo errado.
