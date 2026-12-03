---
id: modules-captacao-pages-captacao-projetos-casos
casos: Captação · Projetos · /captacao/projetos
irmaos: Projetos.charter.md (lei) · Projetos.tsx (tela)
tecnica: Caso de uso = narrativa de quem cadastra + critério de aceite verificável (Dado/Quando/Então)
por_que: o grupo de fibromialgia ainda sem CNPJ precisa começar o projeto mesmo assim; líder de outra empresa ou projeto vazando entre empresas é dano Tier 0; valor errado em projeto é prestação de contas errada.
owner: wagner
last_run: "2026-12-02"
last_run_ci: "_pendente_ — o trio nasce junto com o código da onda 2. O veredito entra quando a lane verticais-pest (MySQL) rodar CaptacaoFontesProjetosContratoTest."
related_us: [US-CAPT-002, US-CAPT-008, US-CAPT-009]
---

# Casos de Uso & Aceite — Captação · Projetos (`/captacao/projetos`)

> **Âncora:** ADR 0452 D1, D2, D3 (proponente e líder), D5 (situação) e D8 (dado pessoal). Padrão de tela PT-01 Lista. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-CAPTP-00 | item "Projetos" no menu, mesma regra da rota | must | `CaptacaoFontesProjetosContratoTest` |
| UC-CAPTP-01 | projeto de grupo sem CNPJ nasce como ideia, com data | must | `CaptacaoFontesProjetosContratoTest` |
| UC-CAPTP-02 | CNPJ do proponente validado | must | `CaptacaoFontesProjetosContratoTest` |
| UC-CAPTP-03 | líder só da empresa da sessão (D8) | must | `CaptacaoFontesProjetosContratoTest` |
| UC-CAPTP-04 | situação pela lista do D5, com data da mudança | must | `CaptacaoFontesProjetosContratoTest` |
| UC-CAPTP-05 | empresa 99 não vê nem altera projeto da 98 | must | `CaptacaoFontesProjetosContratoTest` |
| UC-CAPTP-06 | gravar exige `captacao.editar` | must | `CaptacaoFontesProjetosContratoTest` |
| UC-CAPTP-07 | valor volta como número e negativo é recusado | must | `CaptacaoFontesProjetosContratoTest` |
| UC-CAPTP-08 | projeto ligado a uma fonte da mesma empresa; filtro por fonte | must | `CaptacaoFontesProjetosContratoTest` |
| UC-CAPTP-09 | a lista mostra aportes e emendas ligados ao projeto | must | `CaptacaoFontesProjetosContratoTest` |
| UC-CAPTP-10 | chamamento público (MROSC): instrumento obrigatório; outro tipo limpa o termo | must | `CaptacaoGestaoProjetoContratoTest` |
| UC-CAPTP-11 | progresso e próximo prazo na lista, urgente até 7 dias | must | `CaptacaoGestaoProjetoContratoTest` |

---

## UC-CAPTP-00 · Chegar à tela pelo menu `[T0]` · `must`
- **Persona:** diretoria da associação abrindo o sistema.
- **Aceite:** Dado usuário com `captacao.access` numa empresa com o pacote `captacao_module` · Quando o menu é montado · Então o dropdown "Captação" tem o item que leva a `/captacao/projetos`. Sem o pacote, o item some.
- **Regressão que defende:** tela que responde 200 e ninguém alcança.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoFontesProjetosContratoTest.php`
- **Status: 🧪**

## UC-CAPTP-01 · Projeto de grupo ainda sem CNPJ `[T0]` · `must`
- **Persona:** líder do grupo vinculado à rede, com um projeto de saúde e sem CNPJ.
- **Aceite:** Dado título, proponente sem CNPJ e tipo · Quando cadastra · Então o projeto nasce na empresa da sessão, em `ideia`, com a data de hoje e o autor — a situação e a empresa vindas do request são ignoradas — e aparece na lista.
- **Regressão que defende:** grupo em formação barrado; projeto nascendo em situação forjada.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoFontesProjetosContratoTest.php`
- **Status: 🧪**

## UC-CAPTP-02 · CNPJ do proponente validado · `must`
- **Persona:** quem cadastra a associação proponente.
- **Aceite:** Dado um CNPJ com dígito verificador errado · Quando cadastra · Então o servidor recusa no campo e nada nasce. Com CNPJ válido, grava como digitado.
- **Regressão que defende:** inscrição em lei de incentivo com CNPJ que o órgão recusa.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoFontesProjetosContratoTest.php`
- **Status: 🧪**

## UC-CAPTP-03 · Líder é contato da mesma empresa `[T0]` · `must`
- **Persona:** quem escolhe a líder do projeto.
- **Aceite:** Dado um contato da empresa 99 · Quando um usuário da 98 o indica como líder · Então o servidor recusa. Com contato da 98, grava e a lista mostra o nome. A busca de líder só devolve contatos da empresa da sessão.
- **Regressão que defende:** a FK para `contacts` aceita contato de outra empresa (ADR 0452 D8).
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoFontesProjetosContratoTest.php`
- **Status: 🧪**

## UC-CAPTP-04 · Situação com a data da mudança · `must`
- **Persona:** diretoria acompanhando o projeto de ideia a encerrado.
- **Aceite:** Dado um projeto em `ideia` · Quando muda para `inscrito` · Então a situação e a data de hoje ficam gravadas; repetir a mesma situação não muda a data; situação fora da lista do D5 é recusada.
- **Regressão que defende:** perder quando o projeto mudou de fase.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoFontesProjetosContratoTest.php`
- **Status: 🧪**

## UC-CAPTP-05 · Isolamento entre empresas `[T0]` · `must`
- **Persona:** usuário de outra empresa com o mesmo módulo.
- **Aceite:** Dado um projeto da empresa 98 · Quando um usuário da 99 abre a lista, edita ou muda a situação · Então o projeto não aparece e as duas ações respondem 404 sem mudar nada.
- **Regressão que defende:** vazamento Tier 0 (ADR 0093).
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoFontesProjetosContratoTest.php`
- **Status: 🧪**

## UC-CAPTP-06 · Gravar exige permissão de edição · `must`
- **Persona:** membro da diretoria só com leitura.
- **Aceite:** Dado `captacao.access` sem `captacao.editar` · Quando abre a lista, cadastra, edita, muda situação ou busca líder · Então vê a lista e as outras ações respondem 403.
- **Regressão que defende:** quem só consulta alterando projeto.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoFontesProjetosContratoTest.php`
- **Status: 🧪**

## UC-CAPTP-07 · Valor como número · `must`
- **Persona:** tesoureira conferindo o pedido e o aprovado.
- **Aceite:** Dado valor negativo ou fim de execução antes do início · Quando cadastra · Então o servidor recusa. Com valores válidos, a lista devolve número (não texto) e a tela formata a moeda em runtime.
- **Regressão que defende:** valor gravado como texto de moeda e somado errado na onda 3.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoFontesProjetosContratoTest.php`
- **Status: 🧪**

## UC-CAPTP-08 · Projeto ligado à fonte `[T0]` · `must`
- **Persona:** diretoria inscrevendo o projeto num edital ou numa emenda.
- **Aceite:** Dado uma fonte da empresa 98 · Quando o projeto é cadastrado com ela · Então a fonte fica gravada no projeto, aparece na lista como link e o filtro `?fonte=` mostra só os projetos dela. Fonte de outra empresa é recusada no cadastro e ignorada no filtro (a lista não vaza nem esvazia).
- **Regressão que defende:** projeto solto, sem saber a que edital ou emenda concorre; FK aceitando fonte de outra empresa (ADR 0093).
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoFontesProjetosContratoTest.php`
- **Status: 🧪**

## UC-CAPTP-09 · O que está ligado ao projeto · `must`
- **Persona:** tesoureira abrindo a lista de projetos.
- **Aceite:** Dado um projeto com um aporte na lista, um aporte retirado e duas emendas · Quando a lista carrega · Então o projeto mostra 1 aporte e 2 emendas, cada um com link para a tela já filtrada pelo projeto, e o link da prestação de contas do projeto.
- **Regressão que defende:** contar aporte retirado; telas que não levam uma à outra.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoFontesProjetosContratoTest.php`
- **Status: 🧪**

---

## UC-CAPTP-10 · Chamamento público (MROSC) com instrumento `[T0]` · `must`
- **Persona:** diretoria inscrevendo a associação num chamamento público da prefeitura (Lei 13.019/2014).
- **Aceite:** Dado o tipo "Chamamento público (MROSC)" · Quando cadastra sem instrumento, ou com instrumento fora de termo de fomento / termo de colaboração / acordo de cooperação · Então o servidor recusa no campo. Com instrumento e número do termo, grava e a lista devolve os dois. Trocar para outro tipo limpa instrumento e número.
- **Regressão que defende:** parceria MROSC sem o instrumento que a lei exige; termo pendurado em projeto que não é MROSC.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoGestaoProjetoContratoTest.php`
- **Status: 🧪**

## UC-CAPTP-11 · Progresso e próximo prazo na lista · `must`
- **Persona:** quem acompanha vários projetos e precisa saber qual aperta primeiro.
- **Aceite:** Dado um projeto com etapas e exigências · Quando a lista carrega · Então cada linha traz o progresso (etapas concluídas + exigências atendidas sobre o total; sem nenhuma, vazio) e o próximo prazo (inscrição no edital antes de inscrito, etapa aberta, prestação de contas não entregue), marcado urgente quando faltam 7 dias ou menos, ou já venceu.
- **Regressão que defende:** prazo de edital perdido por não aparecer na lista.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoGestaoProjetoContratoTest.php`
- **Status: 🧪**

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Alerta de prestação de contas vencendo ou vencida (ADR 0452 D6) — onda 4.
- **[BACKLOG]** Mostrar na lista de projetos o total captado contra o aprovado (hoje só na tela `/captacao/aportes`, US-CAPT-003).

## Trilha do tempo
- 2026-12-02 · [CC] ADR 0470: chamamento público (MROSC) e gestão do projeto — UC-CAPTP-10..11.
- 2026-12-01 · [CC] trio carimbado por `criar-tela.mjs` e preenchido com a onda 2 da ADR 0452 (US-CAPT-002).
- 2026-12-02 · [CC] US-CAPT-008: tela ligada às outras da Captação (links e filtros por projeto/fonte).
