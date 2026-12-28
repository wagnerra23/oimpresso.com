---
id: modules-crm-pages-crm-vendasajustes-index-casos
casos: Crm · Ajustes de venda · /crm/vendas/ajustes
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa de quem usa + critério de aceite verificável
por_que: aqui se decide quem vê negócio de quem e quem aprova desconto. Pessoa de outra empresa ou função ligada sem querer muda o trabalho de todos.
owner: wagner
last_run: "2026-12-28"
last_run_nota: "2026-12-24: o trio nasce com a tela. Casos de servidor verdes em MySQL local; a tela desenhada com o que o servidor manda passa em tests/js/crm-vendas-telas.test.tsx."
related_us: [US-CRM-099, US-CRM-101, US-CRM-102, US-CRM-103, US-CRM-106, US-CRM-108, US-CRM-109, US-CRM-111]
---

# Casos de Uso & Aceite — Crm · Ajustes de venda (`/crm/vendas/ajustes`)

> **Âncora:** SPEC Crm US-CRM-099, US-CRM-101, US-CRM-102, US-CRM-103, US-CRM-106, US-CRM-108, US-CRM-109, US-CRM-111 e o [charter](Index.charter.md). Os UCs não derivam do `.tsx`.
> A tela em si (abre com dado real e vazia, sem erro grave de acessibilidade, botões mandam o pedido certo) é
> provada por `tests/js/crm-vendas-telas.test.tsx`, com o retrato conferido por UC-VDAJU-05.

---

## UC-VDAJU-01 · Tudo nasce desligado · `must`

Tudo nasce desligado: página do negócio, funil próprio, proposta, implantação e migração respondem 404.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/NegocioCompletoTest.php` — `UC-VDAJU-01 · tudo nasce desligado: página do negócio, funil próprio, proposta, implantação e migração respondem 404`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDAJU-02 · Só quem gerencia vendas liga função · `must`

Só quem gerencia vendas liga função, e ela vale só para a empresa dela.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/NegocioCompletoTest.php` — `UC-VDAJU-02 · só quem gerencia vendas liga função, e ela vale só para a empresa dela`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDAJU-03 · Etapas e chance da empresa · `must`

Etapas e chance da empresa: a previsão usa a chance dela e a etapa com negócio não some.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/NegocioCompletoTest.php` — `UC-VDAJU-03 · etapas e chance da empresa: a previsão usa a chance dela e a etapa com negócio não some`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDAJU-04 · A etapa exige campos antes de avançar · `must`

A etapa exige campos antes de avançar, mesmo pulando etapa.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/NegocioCompletoTest.php` — `UC-VDAJU-04 · a etapa exige campos antes de avançar, mesmo pulando etapa`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDAJU-05 · Toda tela nova existe e recebe do servidor os campos que ela desenha · `must`

Toda tela nova existe e recebe do servidor os campos que ela desenha.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/TelasTest.php` — `UC-VDAJU-05 · toda tela nova existe e recebe do servidor os campos que ela desenha`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDCON-01 · Rodízio · `must`

Rodízio: contatos novos do site vão um para cada, com tarefa de primeiro retorno.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ContatoNovoTest.php` — `UC-VDCON-01 · rodízio: contatos novos do site vão um para cada, com tarefa de primeiro retorno`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDCON-02 · Distribui por ramo · `must`

Distribui por ramo, região e porte; quem saiu da empresa não recebe.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ContatoNovoTest.php` — `UC-VDCON-02 · distribui por ramo, região e porte; quem saiu da empresa não recebe`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDCON-03 · Pedido que chega à noite ou no fim de semana conta a partir da abertura · `must`

Pedido que chega à noite ou no fim de semana conta a partir da abertura.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ContatoNovoTest.php` — `UC-VDCON-03 · pedido que chega à noite ou no fim de semana conta a partir da abertura`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDCON-05 · Importa lista com origem · `must`

Importa lista com origem: diz o que ficou de fora e por quê, e importar de novo não repete.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ContatoNovoTest.php` — `UC-VDCON-05 · importa lista com origem: diz o que ficou de fora e por quê, e importar de novo não repete`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDCON-06 · Desfaz a importação errada e guarda o que já foi usado · `must` [T0]

Desfaz a importação errada e guarda o que já foi usado; lote da vizinha dá 404.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ContatoNovoTest.php` — `UC-VDCON-06 · desfaz a importação errada e guarda o que já foi usado; lote da vizinha dá 404 [T0]`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDCON-07 · Contas em aberto entram uma vez · `must`

Contas em aberto entram uma vez, em aberto, com valor e data brasileiros; linha ruim é dita; desfazer cancela.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ContatoNovoTest.php` — `UC-VDCON-07 · contas em aberto entram uma vez, em aberto, com valor e data brasileiros; linha ruim é dita; desfazer cancela`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDCON-08 · Carga grande anda em pedaços na fila · `must`

Carga grande anda em pedaços na fila, com andamento, e coluna que falta é dita antes de gravar.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ContatoNovoTest.php` — `UC-VDCON-08 · carga grande anda em pedaços na fila, com andamento, e coluna que falta é dita antes de gravar`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDCON-11 · Dados de quem não virou cliente somem no prazo · `must`

Dados de quem não virou cliente somem no prazo; cliente, título e negócio aberto ficam; sem --valendo nada muda.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ContatoNovoTest.php` — `UC-VDCON-11 · dados de quem não virou cliente somem no prazo; cliente, título e negócio aberto ficam; sem --valendo nada muda`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDAUT-01 · Regra automática · `must`

Regra automática: chegou à etapa, cria a tarefa; perdeu, avisa o gerente; não repete enquanto aberta.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/RelatoriosEAutomacaoTest.php` — `UC-VDAUT-01 · regra automática: chegou à etapa, cria a tarefa; perdeu, avisa o gerente; não repete enquanto aberta`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDAJU-06 · Perguntas e roteiro por ramo · `must`

Perguntas e roteiro por ramo chegam ao negócio certo, e a resposta fica guardada pela pergunta.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/NegocioCompletoTest.php` — `UC-VDAJU-06 · perguntas e roteiro por ramo chegam ao negócio certo, e a resposta fica guardada pela pergunta`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDAJU-07 · Empresa sem o CRM no pacote não abre Vendas pelo endereço, com a regra ligada · `must`

**Dado** uma empresa cujo pacote não tem o CRM, **quando** alguém abre `/crm/funil`, `/crm/vendas`, `/crm/implantacoes` ou os ajustes pelo endereço,
**então** as telas abrem como sempre enquanto a regra "Módulo fora do plano não abre pelo endereço" estiver desligada (ela nasce desligada e só a
plataforma muda, em Superadmin › Clientes); ligada, a pessoa volta ao início com o aviso e nada é gravado; com o CRM no pacote, tudo abre.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/PercursoDaDemonstracaoTest.php` — `UC-VDAJU-07 · sem o CRM no pacote, as telas de Vendas só deixam de abrir pelo endereço com a regra da plataforma ligada`.

Status: 🧪 — verde em MySQL local em 2026-12-28; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDCON-12 · Valor da planilha · `must`

Valor em formato americano entra certo, e o que dá para ler de dois jeitos é recusado, como letra no meio do número.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php` — `UC-VDCON-12 · valor em formato americano entra certo, e o que dá para ler de dois jeitos é recusado`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDCON-13 · A mesma planilha duas vezes · `must`

Listas da empresa rodam uma por vez: a mesma planilha em dois lotes não repete ninguém.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php` — `UC-VDCON-13 · listas da empresa rodam uma por vez: a mesma planilha em dois lotes não repete ninguém`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-CAP-10 · Formulário do site pela tela · `must`

A empresa cria, desliga e religa o formulário do site pela tela, sem comando e sem chave no servidor.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php` — `UC-CAP-10 · a empresa cria, desliga e religa o formulário do site pela tela, sem comando e sem chave no servidor`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDCON-15 · Apagar dado de contato parado · `must`

A agenda apaga dado de contato parado só na empresa que ligou, sem chave no servidor. Vai junto o que o cadastro e a proposta guardam da pessoa: endereço, campos livres, quem respondeu, o motivo, a cópia do documento, os retornos, as notas com os arquivos, as ligações e o histórico de alterações. O item da tabela de preços fica.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php` — `UC-VDCON-15 · a agenda apaga dado de contato parado só na empresa que ligou, sem chave no servidor`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.
