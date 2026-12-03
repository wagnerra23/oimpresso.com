---
slug: 0481-check-mobile-fora-dos-espacos-sem-nomes-emenda-0479
number: 481
title: "/check-mobile fora dos espaços, só número completo e nomes só para quem vê contatos (emenda 0479 D4)"
type: adr
status: proposto
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-03"
module: null
quarter: 2026-Q4
tags: [clinica, associacoes, busca, contatos, privacidade, multi-tenant, vivafibro]
supersedes: []
supersedes_partially: []
superseded_by: []
related:
  - 0479-usabilidade-tres-publicos-espaco-clinica-busca-plataforma
  - 0475-espaco-por-tipo-de-empresa-associacao
  - 0093-multi-tenant-isolation-tier-0
pii: false
review_triggers:
  - "outra rota do ERP que confira celular ou CPF por trecho e devolva nome — entra no mesmo padrão (FiltroDePessoa + LimiteDeBusca + permissão)"
---

# ADR 0481 — `/check-mobile` fora dos espaços, só número completo, nomes só para quem vê contatos (emenda 0479 D4)

## Contexto

A refutação r3 do U2 (#11863) achou que o `POST /check-mobile` (o "celular já cadastrado?" do cadastro de
contato do ERP) só exigia login, comparava o celular por **sufixo de qualquer tamanho** e devolvia os
**nomes** dos contatos ("… já cadastrado para :contacts"), sem limite. Dava para reconstruir o celular de cada
paciente ou associado por tentativas. A ADR 0479 D4 listava as rotas de contato do ERP que ficam fora dos
espaços (`/contacts`, `/cliente`…), mas não esta.

## Decisão

Emenda à ADR 0479 D4 (a 0479 não é editada — ADR é append-only):

1. `/check-mobile` entra no grupo `contatos` de `config/espacos.php`: **404** nos espaços clínica e associação,
   também por XHR.
2. No ERP todo, `ContactController::checkMobile` só atende quem cadastra ou edita contato (`customer.create`,
   `customer.update`, `supplier.create`, `supplier.update`, e também quem só vê os próprios —
   `customer.view_own`/`supplier.view_own`, que também cadastram; senão 403); só compara o **celular completo**
   (10 a 13 dígitos, pelo número nacional canônico dos dois lados — sem pontuação e sem o DDI 55 —
   `FiltroDePessoa::aplicarCelularCompleto`); conta no
   limite por minuto (`LimiteDeBusca`); e só diz os **nomes** (até 5) a quem tem `customer.view` ou
   `supplier.view` — os demais recebem só o aviso de que o número já existe.
3. As buscas de contato dos cadastros do associado (`AssociadasController::contatos`) e do paciente Fisio
   (`PacientesController::contatos`) comparam como a busca global (`FiltroDePessoa`: os 4 últimos exatos, o
   celular completo ou o CPF completo; nunca trecho do meio), contam no `LimiteDeBusca` e devolvem o celular
   mascarado. O mesmo vale para as buscas de contato da cobrança recorrente (`/recurring-billing/contacts/search`),
   do WhatsApp (`/atendimento/inbox/contacts/search`, também fixo e alternativo) e do Financeiro
   (`/financeiro/unificado/buscar-cliente`): nome por trecho; número só 4 finais ou completo; documento, código e
   e-mail só inteiros (o e-mail inteiro também conta no limite por minuto). Telefone volta com os 4 últimos
   ("final 1234") e documento (CPF/CNPJ, ou código com cara de documento) só com os **2** últimos ("final 12" —
   menos identificável); o e-mail volta nulo. Tudo inteiro só para quem tem `customer.view`. Achado pelo
   documento ou pelo e-mail, quem não tem `customer.view` recebe só a confirmação de que o contato existe, **sem
   o nome** — senão o documento ou o e-mail de alguém viraria "de quem é".
   Vincular ou iniciar conversa no WhatsApp usa o id do contato no backend, não o número da busca.
4. A conferência de celular é **aviso, não portão**: as telas do cadastro (`public/js/app.js`, `pos.js`,
   `purchase.js`) tratam erro (403, 429, rede) reabilitando o botão e seguindo com o envio.

## Consequências

- O aviso "já cadastrado" do cadastro de contato (`public/js/app.js`, `pos.js`, `purchase.js`) segue igual para
  quem cadastra e vê contatos; quem só cadastra (inclusive com `*.view_own`) vê o aviso sem nomes; e nenhum erro
  da conferência trava o formulário.
- Contato gravado com o DDI ("+55 48 …") é achado pelo número nacional, e vice-versa.
- Nenhum número se reconstrói por final curto ou trecho.

## Verificação

`Modules/Clinica/Tests/Feature/UsabilidadeU2ContratoTest.php` (U2-02: 404 nos espaços; "/check-mobile (todo o
ERP)"; "as buscas de contato dos cadastros") · `Modules/Fisio/Tests/Feature/FisioPacienteContatoTest.php` (UC-FPI-06).