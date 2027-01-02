---
id: resources-js-pages-funcoes-index-casos
casos: Funções e permissões · /roles
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: função de outro negócio na lista, ou contagem de usuários alheia, expõe quem acessa o ERP de outra empresa.
owner: wagner
last_run: "2027-01-01"
---

# Casos de Uso & Aceite — Funções e permissões

> Thread `sistema/playbook/02`. Derivados do comportamento do `RoleController` e da Blade `role/*`
> (RUNBOOK-funcoes, `funcoes-parity.md`) — não do `Index.tsx`.
> Teste: [`tests/Feature/Roles/FuncoesContratoTest.php`](../../../../tests/Feature/Roles/FuncoesContratoTest.php),
> lane `acessos-pest.yml` (MySQL). O comportamento da Blade está travado em `FuncoesBaselineTest`.
>
> **Status:** ✅ passa (prova no manifesto G-7) · 🧪 teste cita o UC (veredito do CI) · ⬜ não verificado · ❌ quebrou.

---

## UC-FUNC-01 · Com a flag ligada, a tela abre em React
- **Persona:** quem administra o que cada usuário pode fazer.
- **Aceite:** Dado `roles.view` e a flag `useV2SistemaFuncoes` ligada · Quando faço `GET /roles` como o browser faz
  (`X-Inertia` **e** `X-Requested-With`) · Então renderiza Inertia **`Funcoes/Index`** — não o JSON da DataTable —
  com `pode` refletindo `roles.create|update|delete`.
- **Status: 🧪**

## UC-FUNC-02 · Com a flag desligada, a tela segue React (F5)
- **Aceite:** Dado a flag desligada · Quando faço `GET /roles` · Então a resposta é Inertia `Funcoes/Index`.
  A Blade `role.index` saiu no F5 de 2026-12-17 ([W]: *"não deixe telas duplicadas no sistema"*).
- **Status: 🧪**

## UC-FUNC-03 · A lista é só do meu negócio · `[T0]`
- **Aceite:** Dado uma função minha e uma de outro negócio, cada uma com um usuário · Quando a lista carrega (prop
  deferida `funcoes`) · Então vejo a minha, sem o sufixo `#negócio` e com 1 usuário, e não vejo a alheia.
- **Status: 🧪**

## UC-FUNC-04 · Função padrão não se edita nem se exclui
- **Aceite:** Dado uma função padrão e uma comum · Quando a lista carrega · Então a padrão vem `editavel: false` e a
  comum `editavel: true`.
- **Status: 🧪**

## UC-FUNC-05 · O drawer oferece o mesmo formulário da Blade
- **Persona:** quem administra o que cada usuário pode fazer.
- **Aceite:** Dado uma função minha com permissões · Quando abro "Editar permissões" (partial reload da prop `editor`
  com `?funcao=<id>`) · Então recebo os blocos e controles que a Blade `role/edit` renderiza para o meu negócio, com o
  rótulo da Blade, o nome sem `#negócio`, as caixas e os escopos (rádio) que a função já tem marcados.
- **Status: 🧪**

## UC-FUNC-06 · Função de outro negócio não abre no drawer · `[T0]`
- **Aceite:** Dado uma função de outro negócio · Quando peço o editor dela · Então 404, sem o nome dela na resposta;
  a minha abre.
- **Status: 🧪**

## UC-FUNC-07 · Salvar sem mexer não muda nada
- **Aceite:** Dado uma função com caixas e escopos marcados · Quando salvo pelo drawer sem alterar nada (mesmo corpo
  que o `<form>` da Blade mandaria: `permissions[]`, `spg_permissions[]`, `radio_option[]`, `is_service_staff`) ·
  Então as permissões da função continuam as mesmas; desmarcar uma revoga só aquela.
- **Status: 🧪**

## UC-FUNC-08 · Nova função e função padrão
- **Aceite:** Dado `roles.create` · Quando abro "Nova função" · Então o editor vem sem id e sem nome, com os mesmos
  controles. Sem `roles.create`, 403. Função padrão (fora `Cashier`) não abre no editor: 403.
- **Status: 🧪**

## UC-FUNC-09 · Copiar uma função · `[T0]`
- **Aceite:** Dado `roles.create` · Quando escolho "Copiar função" · Então abre uma função nova com as mesmas caixas
  marcadas e nada é gravado até salvar. Função de outro negócio dá 404; a de administrador e quem não tem
  `roles.create` recebem 403.
- **Status: 🧪**

## UC-FUNC-10 · Começar de um modelo pronto
- **Aceite:** Dado "Nova função" · Quando escolho Vendedor, Operador de caixa, Financeiro, Compras e estoque, Gerente ou
  Contador · Então as caixas do cargo ficam marcadas e eu ajusto antes de salvar. O contador não altera nada, o
  vendedor não vê custo e o gerente não exclui nem mexe em usuários.
- **Status: 🧪**

## UC-FUNC-11 · O modelo abre a tela do próprio trabalho
- **Aceite:** Dado uma função criada a partir de Operador de caixa · Quando a pessoa entra · Então abre o Caixa do dia e a lista
  de vendas mostra as vendas · E a criada a partir de Financeiro abre as telas do módulo Financeiro. Ficam para marcar à mão:
  pagar pelo banco, aprovar, dispensar juros, cancelar cobrança, cadastrar conta bancária e dar acesso ao contador · E a função
  que já existe não muda.
- **Teste:** `tests/Feature/Roles/FuncoesContratoTest.php` — `UC-FUNC-11`.
- **Status: 🧪**

## Trilha do tempo
- 2026-10-08 · [CL] criado com a F3-1 da thread `sistema/playbook/02`.
- 2026-10-13 · [CL] UC-FUNC-05..08 com a F3-2 (drawer de cadastrar/editar).
- 2026-12-24 · [CL] UC-FUNC-09..10 (copiar função e modelos prontos).
- 2027-01-01 · [CL] UC-FUNC-11 (os modelos de caixa e de financeiro não abriam a tela deles).
