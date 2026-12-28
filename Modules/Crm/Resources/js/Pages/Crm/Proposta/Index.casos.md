---
id: modules-crm-pages-crm-proposta-index-casos
casos: Crm · Montar proposta · /crm/negocios/{id}/proposta/{oferta?}
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa de quem usa + critério de aceite verificável
por_que: o número que sai daqui é o que o cliente aceita e o que vira contrato. Conta errada ou desconto escondido vira prejuízo todo mês.
owner: wagner
last_run: "2026-12-25"
last_run_nota: "2026-12-24: o trio nasce com a tela. Casos de servidor verdes em MySQL local; a tela desenhada com o que o servidor manda passa em tests/js/crm-vendas-telas.test.tsx."
related_us: [US-CRM-104, US-CRM-106]
---

# Casos de Uso & Aceite — Crm · Montar proposta (`/crm/negocios/{id}/proposta/{oferta?}`)

> **Âncora:** SPEC Crm US-CRM-104, US-CRM-106 e o [charter](Index.charter.md). Os UCs não derivam do `.tsx`.
> A tela em si (abre com dado real e vazia, sem erro grave de acessibilidade, botões mandam o pedido certo) é
> provada por `tests/js/crm-vendas-telas.test.tsx`, com o retrato conferido por UC-VDAJU-05.

---

## UC-VDPRO-01 · Proposta com mensalidade · `must`

Proposta com mensalidade, implantação e desconto: a conta é do servidor, em centavos.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/PropostaTest.php` — `UC-VDPRO-01 · proposta com mensalidade, implantação e desconto: a conta é do servidor, em centavos`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDPRO-04 · Mudar depois de enviada cria versão nova · `must`

Mudar depois de enviada cria versão nova, e o link antigo deixa de valer.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/PropostaTest.php` — `UC-VDPRO-04 · mudar depois de enviada cria versão nova, e o link antigo deixa de valer`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDPRO-08 · Desconto acima do limite espera o gerente · `must`

Desconto acima do limite espera o gerente; quem fez não aprova; mudar pede aprovação de novo.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/PropostaTest.php` — `UC-VDPRO-08 · desconto acima do limite espera o gerente; quem fez não aprova; mudar pede aprovação de novo`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDPRO-09 · Desconto muito alto pede dois níveis · `must`

Desconto muito alto pede dois níveis, de pessoas diferentes.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/PropostaTest.php` — `UC-VDPRO-09 · desconto muito alto pede dois níveis, de pessoas diferentes`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDPRO-10 · Com a tabela ligada o vendedor não inventa valor · `must`

Com a tabela ligada o vendedor não inventa valor; o preço vem dela e só o desconto muda.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/PropostaTest.php` — `UC-VDPRO-10 · com a tabela ligada o vendedor não inventa valor; o preço vem dela e só o desconto muda`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDPRO-11 · Duas opções na mesma proposta e preço por loja da rede · `must`

Duas opções na mesma proposta e preço por loja da rede: vale a que o cliente escolhe.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/PropostaTest.php` — `UC-VDPRO-11 · duas opções na mesma proposta e preço por loja da rede: vale a que o cliente escolhe`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDPRO-13 · Proposta de migração mostra ao cliente o que muda no preço e no uso · `must`

Proposta de migração mostra ao cliente o que muda no preço e no uso.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/PropostaTest.php` — `UC-VDPRO-13 · proposta de migração mostra ao cliente o que muda no preço e no uso`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDPRO-15 · Proposta de outra empresa · `must` [T0]

Proposta de outra empresa: abrir, mudar, mandar, aprovar e PDF dão 404.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/PropostaTest.php` — `UC-VDPRO-15 · proposta de outra empresa: abrir, mudar, mandar, aprovar e PDF dão 404 [T0]`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDPRO-16 · Repetir uma proposta já feita · `must` [T0]

Repete uma proposta já feita noutro negócio; a de colega que não vejo e a da vizinha não aparecem nem abrem [T0].

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/PropostaTest.php` — `UC-VDPRO-16 · repete uma proposta já feita noutro negócio; a de colega que não vejo e a da vizinha não aparecem nem abrem [T0]`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDPRO-18 · Tabela ligada não deixa esconder desconto · `must`

Com a tabela ligada, pedaço de unidade e nome trocado não escondem desconto.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php` — `UC-VDPRO-18 · com a tabela ligada, pedaço de unidade e nome trocado não escondem desconto`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDPRO-19 · Mudança no rascunho fica na história · `must`

Mudar o rascunho fica na história com antes e depois, e a tela antiga não grava por cima.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php` — `UC-VDPRO-19 · mudar o rascunho fica na história com antes e depois, e a tela antiga não grava por cima`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDPRO-20 · Quem mudou o valor não aprova · `must`

Quem mudou os valores não aprova o desconto, mesmo sem ter criado a proposta.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php` — `UC-VDPRO-20 · quem mudou os valores não aprova o desconto, mesmo sem ter criado a proposta`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDPRO-22 · A resposta sempre vira tarefa · `must`

A resposta do cliente sempre vira tarefa do responsável, sem depender de regra automática.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php` — `UC-VDPRO-22 · a resposta do cliente sempre vira tarefa do responsável, sem depender de regra automática`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDPRO-23 · Duas propostas ao mesmo tempo · `must`

Propostas ao mesmo tempo: a empresa é travada antes de escolher o número.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php` — `UC-VDPRO-23 · propostas ao mesmo tempo: a empresa é travada antes de escolher o número`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDPRO-24 · Por qual nome começar a mensagem · `must`

A mensagem pronta usa o primeiro nome de quem decide ou da pessoa do cadastro; quando o cadastro é o nome de uma empresa, começa com "Oi!".

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/PercursoDaDemonstracaoTest.php` — `UC-VDPRO-24 · a mensagem pronta não chama empresa pelo primeiro nome, e prefere quem decide`.

Status: 🧪 — verde em MySQL local em 2026-12-28; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDPRO-25 · Depois do aceite, o sistema para de perguntar se o cliente viu a proposta · `must`

**Dado** um negócio aberto com a proposta aceita, **quando** o vendedor olha a mensagem pronta ou a lista de negócios parados, **então** a mensagem
combina o começo e a sugestão é marcar como ganho; sem aceite, a mensagem e a sugestão da etapa continuam as mesmas.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/PercursoDaDemonstracaoTest.php` — `UC-VDPRO-25 · com a proposta aceita, a mensagem e a sugestão combinam o começo`.

Status: 🧪 — verde em MySQL local em 2026-12-28; o veredito do CI entra no manifesto quando a lane rodar no PR.
