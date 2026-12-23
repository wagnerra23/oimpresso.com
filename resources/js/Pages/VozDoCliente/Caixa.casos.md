---
id: resources-js-pages-vozdocliente-caixa-casos
casos: Chamados · /voz-do-cliente
irmaos: Caixa.charter.md (lei) · Caixa.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: o relato carrega texto livre, autor e tela de origem — vazar de tenant ou abrir a quem não tria expõe pessoa identificada.
owner: wagner
last_run: "2026-12-22"
revalidacao_2026_12_22: "2026-12-22 (Chamados): vitest do sidebar e da caixa 87/87; Pest no CI"
---

# Casos de Uso & Aceite — Chamados (Voz do Cliente · Caixa)

> Thread `modulos-faltantes/playbook/03`. Derivados do contrato do SPEC (US-INFRA-002, R-VOZ-001/005), do comportamento
> da Blade `caixa.blade.php` + `SinalController::index`, do caso proposto pelo [CC]
> (`cowork-inbox/modulos-faltantes/voz-do-cliente.casos.md`, UC-VOZ-01…12) e da decisão `PERM-VOZ` — não do `.tsx`.
> Teste: [`tests/Feature/VozDoCliente/CaixaContratoTest.php`](../../../../tests/Feature/VozDoCliente/CaixaContratoTest.php),
> lane `acessos-pest.yml` (MySQL).
>
> **Status:** ✅ passa (prova no manifesto G-7) · 🧪 teste cita o UC (veredito do CI) · ⬜ não verificado · ❌ quebrou.

---

## UC-VOZ-01 · Abrir a caixa em React
- **Persona:** quem prioriza o produto.
- **Aceite:** Dado `vozdocliente.triar` · Quando faço
  `GET /voz-do-cliente` como o browser faz (`X-Inertia` **e** `X-Requested-With`) · Então renderiza Inertia
  **`VozDoCliente/Caixa`** com `contagem` (3 pendentes / 2 triados / 1 fechado para esse cenário) e `sinais` adiado.
- **Status: 🧪**

## UC-VOZ-02 · A Blade saiu (F5 2026-10-27)
- **Aceite:** Dado o cutover · Quando abro a caixa, inclusive com `?legacy=1` · Então a resposta é a Page
  `VozDoCliente/Caixa`, e a view `vozdocliente::caixa` não existe mais.
- **Histórico:** até 2026-10-27 este caso dizia "flag desligada ou `?legacy=1` mantém a Blade".
- **Status: 🧪**

## UC-VOZ-03 · Filtro por situação
- **Aceite:** Dado sinais nas três situações · Quando peço `?situacao=pending` · Então `sinais` traz só pendentes, e
  `filtro` volta `pending` · E situação desconhecida é ignorada (volta todos).
- **Status: 🧪**

## UC-VOZ-04 · Ordem da caixa
- **Aceite:** Quando a lista abre em "Todos" · Então pendentes vêm antes de triados, e triados antes de fechados; dentro
  da situação, o mais novo primeiro — a mesma ordem da Blade.
- **Status: 🧪**

## UC-VOZ-07 · Relato anônimo
- **Aceite:** Dado um sinal sem `autor_nome` · Quando a lista carrega · Então o item vem com `autor` nulo (a tela mostra
  "—", nunca célula vazia).
- **Status: 🧪**

## UC-VOZ-12 · Papel sem acesso · `[T0]`
- **Aceite:** Dado um usuário do negócio sem `vozdocliente.triar` · Quando abre a caixa · Então 403; nenhum texto de relato na resposta.
- **Status: 🧪**

## UC-VOZ-13 · Só os relatos do meu negócio · `[T0]`
- **Aceite:** Dado um usuário com `vozdocliente.triar` que **não** é superadmin, um relato do meu negócio e um de outro
  negócio · Quando a caixa abre · Então `contagem` e `sinais` só contam e trazem o meu; o texto alheio não aparece na
  resposta, e `todas_empresas` é falso.
- **Histórico:** até 2026-12-11 valia também para o superadmin; a UC-VOZ-15 abriu a exceção.
- **Status: 🧪**

## UC-VOZ-14 · A caixa mostra a tela e o tipo do relato
- **Aceite:** Dado um relato enviado pelo botão "Reclamar ou sugerir" do shell (UC-SHELL-06 em
  `resources/js/Layouts/AppShellV2.casos.md`) · Quando a lista carrega · Então o item traz `tela` (o
  `data-screen-label`) e `tipo` além de `onde` · O chamado aberto mostra a tela acima da URL, e sugestão/elogio
  ganham selo na fila. Relatos antigos chegam com os dois nulos.
- **Teste:** `tests/Feature/VozDoCliente/ReclamarContratoTest.php` — `UC-VOZ-14`.
- **Status: 🧪**

## UC-VOZ-15 · Superadmin vê a caixa de todas as empresas
- **Persona:** Wagner (superadmin), priorizando o produto.
- **Aceite:** Dado um superadmin logado no meu negócio, um relato do meu negócio e um de outro negócio · Quando a caixa
  abre · Então `todas_empresas` é verdadeiro, `contagem` conta os dois, e `sinais` traz os dois, cada um com `empresa`
  (o nome do negócio do relato) · A fila e o chamado aberto mostram a empresa.
- **Fonte:** decisão [W] 2026-12-11, "juntar empresas".
- **Status: 🧪**

## UC-VOZ-18 · Chamados tem item próprio no menu, com o número dos que esperam triagem
- **Persona:** Wagner (superadmin), lendo o que chegou pelo botão "Reclamar ou sugerir".
- **Aceite:** Dado um superadmin · Quando abre o grupo PLATAFORMA · Então vê "Chamados" abaixo de Clientes, que leva a
  `/voz-do-cliente`, com o total pendente de todas as empresas ao lado · O item não se repete em SISTEMA. Quem só tem
  `vozdocliente.triar` vê "Chamados" em SISTEMA, e o número conta só a empresa dele. Com zero, não há número. A tela se
  chama "Chamados" nos dois casos.
- **Teste:** `tests/js/voz-chamados-titulo.test.tsx` (tela), `tests/js/sidebar-superadmin-plataforma.test.tsx` (número)
  e `UC-VOZ-18` em `CaixaContratoTest.php` (menu e contagem por empresa).
- **Fonte:** pedido [W] 2026-12-22, "Voz do cliente é Chamados" · "Pode trocar". Nome: ADR 0495.
- **Status: 🧪**

## UC-VOZ-19 · O topo diz o que está esperando
- **Aceite:** Dado pendentes de idades diferentes e um chamado grave já fechado · Quando a caixa abre · Então
  `mais_antigo` é a data do pendente mais antigo e `contagem.alta` conta só pendentes · O subtítulo junta os três
  números · Sem pendente, `mais_antigo` é nulo.
- **Teste:** `UC-VOZ-19` em `CaixaContratoTest.php` e em `tests/js/voz-caixa-fila.test.tsx`.
- **Status: 🧪**

## UC-VOZ-20 · Ler o chamado inteiro sem perder a fila
- **Aceite:** Dada a fila · Quando a tela abre · Então o primeiro chamado já está aberto ao lado · Quando clico em outro ·
  Então ele abre no lugar, e a fila continua · "Abrir esta tela" só é link para caminho deste site.
- **Teste:** `tests/js/voz-caixa-fila.test.tsx`.
- **Fonte:** pedido [W] 2026-12-22, redesenho da tela de Chamados.
- **Status: 🧪**

## UC-VOZ-17 · Outro módulo abre chamado pelo contrato, na empresa certa
- **Persona:** o WhatsApp ou o formulário por link abrindo chamado de um cliente (ADR 0495).
- **Aceite:** Dado o contrato `AbrirChamado` chamado com a empresa do cliente, mesmo numa sessão de outra empresa ·
  Então o chamado é gravado na empresa recebida, com o canal, o texto literal e situação pendente · O mesmo texto na
  mesma empresa devolve o mesmo chamado; em outra empresa é outro · A caixa da empresa da sessão não o mostra ·
  Canal, tipo ou empresa inválidos são recusados.
- **Teste:** `tests/Feature/VozDoCliente/ReclamarContratoTest.php` — `UC-VOZ-17`.
- **Fonte:** ADR 0495 (decisão [W] 2026-12-11, "não misture os módulos"), US-VOZDOCLIENTE-004.
- **Status: 🧪**

## UC-VOZ-21 · Aceitar põe o chamado para andar com o mesmo número
- **Persona:** Wagner (superadmin) ou quem tria os chamados da empresa.
- **Aceite:** Dado um chamado pendente · Quando aceito com um título · Então nasce o trabalho `CHAM-<número do chamado>`:
  em Em andamento quando aceita o superadmin, em Aprovar quando aceita outra pessoa · O trabalho leva número, tela e
  título, nunca o relato, o nome ou a empresa · A Entrada mostra onde ele está, com link para quem abre a aba · Dois
  cliques não criam dois trabalhos.
- **Teste:** `UC-VOZ-21` em `CaixaContratoTest.php` e em `tests/js/voz-caixa-fila.test.tsx`.
- **Fonte:** ADR 0507 ([W] 2026-12-22, "o Modulo Forja vai se tornar Chamados" · "Pode seguir").
- **Status: 🧪**

## UC-VOZ-22 · Recusado volta com o motivo
- **Aceite:** Dado um chamado aceito · Quando o trabalho é recusado ou cancelado · Então o chamado volta a pendente, com
  o motivo no histórico · Aceito de novo, ganha `CHAM-<número>-2`, e o trabalho antigo não mexe mais nele.
- **Status: 🧪**

## UC-VOZ-23 · Concluído fecha, retomado volta a andar
- **Aceite:** Quando o trabalho é concluído · Então o chamado fecha · Quando é retomado · Então volta a andar · Tarefa
  `CHAM` criada por fora não mexe em chamado que nunca foi aceito.
- **Status: 🧪**

## UC-VOZ-24 · Fechar com motivo e reabrir
- **Aceite:** Dado um pendente · Quando fecho sem motivo da lista · Então é recusado · Com motivo, fecha e o motivo fica
  no histórico · Fechado reabre como pendente · Chamado já aceito não se fecha à mão.
- **Teste:** `UC-VOZ-24` em `CaixaContratoTest.php` e em `tests/js/voz-caixa-fila.test.tsx`.
- **Status: 🧪**

## UC-VOZ-25 · Ninguém age onde não pode · `[T0]`
- **Aceite:** Aceitar, fechar ou reabrir chamado de outra empresa dá 404; sem `vozdocliente.triar`, 403 · Nada muda e
  nenhum trabalho é criado.
- **Status: 🧪**

## Sem teste ainda

- [BACKLOG] Lista vazia mostra "Nenhum chamado ainda." sem filtro; filtro sem resultado mostra "Nada nesta situação." (E2E).

## Anti-regressão

- Nenhum caminho de escrita sobre o texto do relato.
- A caixa não dispara e-mail, SMS, WhatsApp nem webhook.
- Sem `localStorage` de filtro (a caixa abre sempre em "Todos").
