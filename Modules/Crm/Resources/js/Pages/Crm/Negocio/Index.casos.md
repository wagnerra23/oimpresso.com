---
id: modules-crm-pages-crm-negocio-index-casos
casos: Crm · Negócio · /crm/negocios/{id}
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa de quem usa + critério de aceite verificável
por_que: a página muda valor, responsável e etapa de um negócio e cria mensalidade. Errar o escopo mostra cliente de outra empresa; errar a edição ao mesmo tempo apaga o que o colega gravou.
owner: wagner
last_run: "2026-12-28"
last_run_nota: "2026-12-28: revalidado depois da mudança de 28/12 na tela. No GitHub (cabeça d0bc60a5), verdes a lane Verticais e tests/js/crm-vendas-telas.test.tsx; os casos de PercursoDaDemonstracaoTest estavam verdes só em MySQL local e entram na lane neste PR. 2026-12-24: o trio nasce com a tela. Casos de servidor verdes em MySQL local; a tela desenhada com o que o servidor manda passa em tests/js/crm-vendas-telas.test.tsx."
related_us: [US-CRM-100, US-CRM-103, US-CRM-104, US-CRM-107, US-CRM-108]
---

# Casos de Uso & Aceite — Crm · Negócio (`/crm/negocios/{id}`)

> **Âncora:** SPEC Crm US-CRM-100, US-CRM-103, US-CRM-104, US-CRM-107, US-CRM-108 e o [charter](Index.charter.md). Os UCs não derivam do `.tsx`.
> A tela em si (abre com dado real e vazia, sem erro grave de acessibilidade, botões mandam o pedido certo) é
> provada por `tests/js/crm-vendas-telas.test.tsx`, com o retrato conferido por UC-VDAJU-05.

---

## UC-VDNEG-01 · Corrige valor · `must`

Corrige valor, previsão, título e responsável, e a história guarda antes e depois.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/NegocioCompletoTest.php` — `UC-VDNEG-01 · corrige valor, previsão, título e responsável, e a história guarda antes e depois`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDNEG-02 · Duas pessoas editando · `must`

Duas pessoas editando: a segunda não apaga a primeira.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/NegocioCompletoTest.php` — `UC-VDNEG-02 · duas pessoas editando: a segunda não apaga a primeira`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDNEG-03 · Perder exige motivo · `must`

Perder exige motivo, pela página e pelo quadro; "outro" exige explicar.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/NegocioCompletoTest.php` — `UC-VDNEG-03 · perder exige motivo, pela página e pelo quadro; "outro" exige explicar`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDNEG-04 · Reabrir pede motivo · `must`

Reabrir pede motivo, volta para uma etapa aberta e fica na história.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/NegocioCompletoTest.php` — `UC-VDNEG-04 · reabrir pede motivo, volta para uma etapa aberta e fica na história`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDNEG-05 · Tarefa no negócio · `must`

Tarefa no negócio: hoje e atrasadas aparecem, fazer duas vezes grava uma, e o primeiro retorno fica marcado.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/NegocioCompletoTest.php` — `UC-VDNEG-05 · tarefa no negócio: hoje e atrasadas aparecem, fazer duas vezes grava uma, e o primeiro retorno fica marcado`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDNEG-07 · Pessoas da negociação com papel de quem decide e quem usa · `must`

Pessoas da negociação com papel de quem decide e quem usa.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/NegocioCompletoTest.php` — `UC-VDNEG-07 · pessoas da negociação com papel de quem decide e quem usa`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDNEG-08 · Negócio de outra empresa não abre nem muda · `must` [T0]

Negócio de outra empresa não abre nem muda.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/NegocioCompletoTest.php` — `UC-VDNEG-08 · negócio de outra empresa não abre nem muda [T0]`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDPRO-07 · Mostra se o cliente abriu e quando · `must`

Mostra se o cliente abriu e quando; a equipe abrindo não conta.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/PropostaTest.php` — `UC-VDPRO-07 · mostra se o cliente abriu e quando; a equipe abrindo não conta`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDPRO-14 · O texto pronto traz o primeiro nome · `must`

O texto pronto traz o primeiro nome, a validade e o link, e nada é enviado.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/PropostaTest.php` — `UC-VDPRO-14 · o texto pronto traz o primeiro nome, a validade e o link, e nada é enviado`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDFEC-01 · Só ganha com cliente e com proposta aceita ou valor confirmado · `must`

Só ganha com cliente e com proposta aceita ou valor confirmado.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/FechamentoTest.php` — `UC-VDFEC-01 · só ganha com cliente e com proposta aceita ou valor confirmado`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDFEC-02 · Ganho vira contrato com itens · `must`

Ganho vira contrato com itens, valor, quem aceitou e o prometido, e a implantação nasce com as tarefas.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/FechamentoTest.php` — `UC-VDFEC-02 · ganho vira contrato com itens, valor, quem aceitou e o prometido, e a implantação nasce com as tarefas`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDFEC-03 · A mensalidade nasce só quando pedem · `must`

A mensalidade nasce só quando pedem, com o valor aceito, e não cobra antes do dia escolhido.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/FechamentoTest.php` — `UC-VDFEC-03 · a mensalidade nasce só quando pedem, com o valor aceito, e não cobra antes do dia escolhido`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDFEC-04 · Aditivo soma no contrato que já existe e só muda a mensalidade quando alguém confirma · `must`

Aditivo soma no contrato que já existe e só muda a mensalidade quando alguém confirma.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/FechamentoTest.php` — `UC-VDFEC-04 · aditivo soma no contrato que já existe e só muda a mensalidade quando alguém confirma`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDFEC-05 · Reabrir o ganho desfaz contrato e implantação que ninguém tocou · `must`

Reabrir o ganho desfaz contrato e implantação que ninguém tocou, e recusa se já há mensalidade ou tarefa feita.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/FechamentoTest.php` — `UC-VDFEC-05 · reabrir o ganho desfaz contrato e implantação que ninguém tocou, e recusa se já há mensalidade ou tarefa feita`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDFEC-06 · Contrato e mensalidade de outra empresa dão 404 · `must` [T0]

Contrato e mensalidade de outra empresa dão 404.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/FechamentoTest.php` — `UC-VDFEC-06 · contrato e mensalidade de outra empresa dão 404 [T0]`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDCON-10 · Nota do contato pelo perfil e pelo interesse · `must`

Nota do contato pelo perfil e pelo interesse, com o porquê.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ContatoNovoTest.php` — `UC-VDCON-10 · nota do contato pelo perfil e pelo interesse, com o porquê`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDAUT-02 · Mensagem pronta por etapa · `must`

Mensagem pronta por etapa, com a da empresa valendo mais; nada é enviado.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/RelatoriosEAutomacaoTest.php` — `UC-VDAUT-02 · mensagem pronta por etapa, com a da empresa valendo mais; nada é enviado`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDAUT-03 · A IA só roda ligada e dentro do limite · `must`

A IA só roda ligada e dentro do limite, sem telefone nem e-mail, e o texto é rascunho.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/RelatoriosEAutomacaoTest.php` — `UC-VDAUT-03 · a IA só roda ligada e dentro do limite, sem telefone nem e-mail, e o texto é rascunho`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDNEG-13 · Demonstração com link, resultado e próximo passo · `must`

Demonstração: marca com link, guarda o que o cliente viu e já deixa o próximo passo; o segundo clique não repete.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/NegocioCompletoTest.php` — `UC-VDNEG-13 · demonstração: marca com link, guarda o que o cliente viu e já deixa o próximo passo; o segundo clique não repete`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDFEC-07 · Contrato assinado conferido e guardado · `must`

Contrato assinado no gov.br ou com certificado: guarda o deste negócio, com quem assinou, e recusa o que foi mudado.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/FechamentoTest.php` — `UC-VDFEC-07 · contrato assinado no gov.br ou com certificado: guarda o deste negócio, com quem assinou, e recusa o que foi mudado`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDFEC-08 · Duas propostas aceitas somam · `must`

Duas propostas aceitas somam no negócio, no contrato e na mensalidade.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php` — `UC-VDFEC-08 · duas propostas aceitas somam no negócio, no contrato e na mensalidade`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDFEC-09 · Cancelou, o negócio reabre · `must`

Cancelada a implantação ou a mensalidade, o negócio reabre; o que foi feito fica guardado.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php` — `UC-VDFEC-09 · cancelada a implantação ou a mensalidade, o negócio reabre; o que foi feito fica guardado`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDFEC-10 · O que não se desfaz · `must`

Contrato com acréscimo ou implantação concluída não se desfaz.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php` — `UC-VDFEC-10 · contrato com acréscimo ou implantação concluída não se desfaz`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDNEG-14 · Anotar no negócio · `must` [T0]

Anotação no negócio fica na história com quem escreveu; vazia é recusada e a vizinha não alcança.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php` — `UC-VDNEG-14 · anotação no negócio fica na história com quem escreveu; vazia é recusada e a vizinha não alcança [T0]`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDNEG-15 · Duas pessoas nas pessoas do negócio · `must`

Duas pessoas mexendo nas pessoas do negócio: a tela antiga é avisada e nada some.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php` — `UC-VDNEG-15 · duas pessoas mexendo nas pessoas do negócio: a tela antiga é avisada e nada some`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDNEG-16 · História com antes e depois · `must` [T0]

A história mostra antes e depois no jeito que se lê, e nome de gente de fora não aparece.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php` — `UC-VDNEG-16 · a história mostra antes e depois no jeito que se lê, e nome de gente de fora não aparece [T0]`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDJOR-01 · Do primeiro contato à mensalidade recebida, numa empresa de software · `must`

Dado uma empresa de software fictícia (98, vizinha 99) com as funções de vendas ligadas · Quando o contato vira negócio, a cliente aceita pelo link a proposta de 480,00 por mês mais 1.200,00 de implantação, a implantação é vendida, feita e aceita, uma dúvida vira chamado com meia hora de trabalho, e a mensalidade é recebida no Financeiro · Então o negócio vale 1.680,00, a implantação fica concluída, a fatura e o título são de 480,00 e recebem uma baixa só, e o lucro da cliente fecha em 1.170,00 antes da mensalidade.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/JornadaEmpresaDeSoftwareTest.php` — `UC-VDJOR-01 · do primeiro contato à mensalidade recebida, e o lucro do cliente fecha no centavo`.

Status: 🧪 — verde em MySQL local em 2026-12-25; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDFEC-11 · Ganhar com proposta em aberto · `must`

Dado um negócio de valor confirmado com uma proposta que o cliente ainda não aceitou · Quando a pessoa vai marcar como ganho · Então o ganho é recusado e a janela diz antes o que falta; cancelada a proposta, o contrato que vai nascer aparece com o valor por mês e o de uma vez. A mensalidade da proposta não some mais do contrato sem aviso.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/PercursoDaDemonstracaoTest.php` — `UC-VDFEC-11 · proposta em aberto não deixa ganhar pelo valor confirmado, e a tela diz antes o que falta e qual contrato nasce`.

Status: 🧪 — verde em MySQL local em 2026-12-28; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDFEC-12 · Aceite dado fora do link · `must` [T0]

Dado uma proposta com o cliente, que disse sim por telefone, WhatsApp, e-mail, papel ou pessoalmente · Quando quem edita o funil registra quem aceitou e por onde · Então a proposta fica aceita com o mesmo retrato e a mesma conta do aceite pelo link, o nome de quem registrou aparece na proposta, na história e no contrato, e o contrato nasce com a mensalidade. Segundo clique não grava outro; a vizinha não alcança.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/PercursoDaDemonstracaoTest.php` — `UC-VDFEC-12 · aceite dado fora do link: a equipe registra quem e por onde, e o contrato nasce com a mensalidade [T0]`.

Status: 🧪 — verde em MySQL local em 2026-12-28; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDFEC-13 · Aceite que não se registra · `must`

Proposta que espera aprovação de desconto, vencida, cancelada ou de negócio fechado não recebe aceite registrado pela equipe.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/PercursoDaDemonstracaoTest.php` — `UC-VDFEC-13 · aceite não se registra em proposta que espera aprovação, vencida, cancelada ou de negócio fechado`.

Status: 🧪 — verde em MySQL local em 2026-12-28; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDNEG-17 · Tarefa do sistema acaba com o negócio · `must`

Ganhar encerra o primeiro retorno marcado pelo sistema e perder encerra tudo o que o sistema marcou; a tarefa que a pessoa marcou à mão continua, e o tempo do primeiro retorno não é inventado.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/PercursoDaDemonstracaoTest.php` — `UC-VDNEG-17 · ganhar ou perder encerra o que o sistema marcou, e a tarefa que a pessoa marcou continua`.

Status: 🧪 — verde em MySQL local em 2026-12-28; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDNEG-18 · Reabrir na etapa certa · `must`

Reabrir sugere a etapa em que o negócio estava, e não a última do funil.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/PercursoDaDemonstracaoTest.php` — `UC-VDNEG-18 · reabrir sugere a etapa em que o negócio estava`.

Status: 🧪 — verde em MySQL local em 2026-12-28; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDNEG-19 · História com a resposta escrita · `must`

A história mostra "Gráfica" e "Até 5 pessoas", e não o código guardado.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/PercursoDaDemonstracaoTest.php` — `UC-VDNEG-19 · a história escreve a resposta como a tela mostra, e não o código`.

Status: 🧪 — verde em MySQL local em 2026-12-28; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-VDNEG-20 · Proposta mandada leva o negócio junto · `must`

**Dado** um negócio em Lead ou Qualificado, **quando** o vendedor gera o link da proposta pela primeira vez, **então** o negócio vai para Proposta e o valor
passa a ser o da primeira opção; quem já está adiante não volta, valor confirmado à mão não muda e gerar outro link não mexe em nada. Se a etapa
exige um campo que falta, o negócio fica onde está e a proposta vai mesmo assim.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/PercursoDaDemonstracaoTest.php` — `UC-VDNEG-20 · mandar a proposta leva o negócio para Proposta, com o valor dela`.

Status: 🧪 — verde em MySQL local em 2026-12-28; o veredito do CI entra no manifesto quando a lane rodar no PR.
