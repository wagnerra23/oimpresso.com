---
id: resources-js-pages-ponto-relatorios-index-casos
casos: Catálogo de relatórios do ponto · /ponto/relatorios
irmaos: Index.charter.md (lei) · SDD-espelho-e-jornada-v1.0.md §5.3 F8 + §6.5 (contrato)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: é a vitrine de compliance do módulo — e a única tela cujo contrato é sobre o que ele NÃO entrega.
owner: wagner
last_run: "2026-12-14"
last_run_ci: "69 de 69 UC do Ponto com veredito pass no manifesto scripts/casos-test-results.json (fonte: test-results/pest-ponto-junit.xml). Lane PHP / Pest (Ponto - MySQL) run 34215745965 em main (sha dced5fd3d8, 2026-09-08T10:32Z): 302 passed - 1 skipped - 1009 assertions, coherent=true, provou_algo=true. Li ASSERTIONS, nao a conclusion: 1009 > 0 prova que a suite rodou e nao caiu no skip-as-pass da lane (LC-13). O unico skipped da run nao e UC (o coletor trata skip como nao-pass, e os 69 vieram pass). A lane e ADVISORY: reprova e visivel, nao bloqueia merge."
---

# Casos de Uso & Aceite — Catálogo de relatórios

> **Cobre:** US-PONTO-009 (UC-RELIDX-10..12) · US-PONTO-019 (UC-RELIDX-13..16).

> **Âncora:** `CU-PONTO-14` (§6.5) e o fluxo **F8** (§5.3) do
> [SDD](../../../../memory/requisitos/Ponto/SDD-espelho-e-jornada-v1.0.md) + US-PONTO-006/009
> (ambas `_pendente_` no SPEC). Fonte 4 (Delphi) **ausente** — SDD §0.1.
>
> 📌 **O contrato desta tela é a honestidade dela.** O `RelatorioController@gerar()` é
> `abort(501)` **para qualquer chave**, inclusive `espelho` (o PDF do espelho sai por outra
> rota — F3, `EspelhoController@imprimir`). O valor do caso de uso aqui não é "o relatório
> funciona", é **"a tela não promete o que não entrega"** — a US-PONTO-009 (AEJ) é a
> prioridade regulatória #1 do audit sênior, e uma tela que insinua que o AEJ existe é pior
> que uma tela que declara que ele falta.
>
> ⚖️ **Força do veredito:** lane `PHP / Pest (Ponto · MySQL)` — **advisory**: fica vermelha
> visível, não bloqueia merge (SDD §8.1).
>
> **Status:** ✅ verde na lane · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ vermelho.

## Rastreabilidade

| UC | Caso de uso | Prio | Âncora | Teste | Status |
|----|-------------|------|--------|-------|--------|
| UC-RELIDX-01 | Relatório não implementado aparece marcado como indisponível | should | `CU-PONTO-14` + F8 | `RelatorioCatalogoContratoTest` | ✅ verde na lane |
| UC-RELIDX-02 | Nenhum relatório do catálogo entrega download sem aviso | should | `CU-PONTO-14` + F8 | `RelatorioCatalogoContratoTest` | ✅ verde na lane |
| UC-RELIDX-03 | Relatório por colaborador não gera sem um escolhido | must | `CU-PONTO-14` + Portaria 671 Art. 85 | `RelatorioCatalogoContratoTest` | ✅ verde na lane |
| UC-RELIDX-04 | Relatório disponível, COM os insumos que exige, leva ao gerador | must | `CU-PONTO-14` + F3/F8 | `RelatorioCatalogoContratoTest` | ✅ verde na lane |
| UC-RELIDX-05 | Relatório de colaborador de outro empregador é recusado | must `[T0]` | `CU-PONTO-12` + ADR 0093 | `RelatorioCatalogoContratoTest` | ✅ verde na lane |
| UC-RELIDX-06 | AFD sai no leiaute 671 (cabeçalho · tipo 7 · trailer · assinatura) | must | Portaria MTP 671/2021 (leiaute AFD) + ADR 0413 W7 | `RelatorioLegalContratoTest` | 🧪 sem veredito |
| UC-RELIDX-07 | Marcação fora do período não entra, e o hash do 1º registro encadeia com a anterior | must | Portaria MTP 671/2021 (hash SHA-256 do tipo 7) | `RelatorioLegalContratoTest` | 🧪 sem veredito |
| UC-RELIDX-08 | Sem a identidade do REP-P configurada o AFD não sai e o catálogo o marca indisponível | must | `CU-PONTO-14` + [W] 2026-09-30 | `RelatorioLegalContratoTest` | 🧪 sem veredito |
| UC-RELIDX-09 | GET do AFD: o próprio baixa, o de outro empregador é 404, o AFDT não está no catálogo | must `[T0]` | `CU-PONTO-12` + ADR 0093 + ADR 0413 W7 | `RelatorioLegalContratoTest` | 🧪 sem veredito |
| UC-RELIDX-10 | AEJ sai no leiaute 002 (vínculo · REP · horário · pares E/S · desconsiderada · falta · BH) | must | Leiaute AEJ (MTE) + ADR 0420 | `RelatorioLegalContratoTest` | 🧪 sem veredito |
| UC-RELIDX-11 | AEJ com dado legal ausente é recusado com a contagem, nunca preenchido | must | ADR 0420 §3 | `RelatorioLegalContratoTest` | 🧪 sem veredito |
| UC-RELIDX-12 | GET do AEJ traz só o empregador da sessão | must `[T0]` | `CU-PONTO-12` + ADR 0093 | `RelatorioLegalContratoTest` | 🧪 sem veredito |
| UC-RELIDX-13 | Horas Extras: HE de cada natureza no mês, hh:mm, por colaborador | must | US-PONTO-019 | `RelatorioFolhaContratoTest` | 🧪 sem veredito |
| UC-RELIDX-14 | Atrasos e Faltas: falta só vira dia quando cheia e sem trabalho | must | US-PONTO-019 + CLT art. 130 (falta injustificada é dia) | `RelatorioFolhaContratoTest` | 🧪 sem veredito |
| UC-RELIDX-15 | Banco de Horas: crédito e débito do mês e saldo atual com sinal | must | US-PONTO-019 | `RelatorioFolhaContratoTest` | 🧪 sem veredito |
| UC-RELIDX-16 | Exportação só do empregador da sessão, CSV para download, 3 cards disponíveis | must `[T0]` | `CU-PONTO-12` + ADR 0093 + US-PONTO-019 | `RelatorioFolhaContratoTest` | 🧪 sem veredito |
| UC-RELIDX-18 | Erro e tempo esgotado do gerador aparecem no cartão do relatório | should | `CU-PONTO-14` + onda F backend | `ListasFiltroServidorContratoTest` + `ponto-onda-f-backend.test.tsx` | 🧪 teste cita o UC, sem veredito |
| UC-RELIDX-17 | Relatório indisponível vem marcado, sem botão travado, depois dos disponíveis | should | UC-RELIDX-01 + onda F (sai botão morto e "Em breve") | `ponto-usabilidade-onda-f.test.tsx` | 🧪 teste cita o UC, sem veredito |

> 📋 **O que a lane disse até agora (run de 2026-08-28, commit anterior ao fix):**
> `UC-RELIDX-01` ✓ · `UC-RELIDX-02` ✓ · `UC-RELIDX-05` ✓ · **`UC-RELIDX-03` ⨯ · `UC-RELIDX-04` ⨯**.
>
> Os dois vermelhos eram **defeito do teste, não do código** — e o próprio erro provou que a
> feature funciona: o destino real do redirect foi `/ponto/espelho/21/imprimir?mes=2026-08`.
> O `04` usava `toContain(needle, mensagem)`, e `toContain` recebe needles **variádicos** —
> a frase de erro virou uma 2ª agulha (§5 2026-07-28). O `03` exigia "sem redirect", mas
> falha de validação em requisição web **redireciona de volta com erros**, e isso É a recusa
> correta; o contrato certo é "não redireciona **pro gerador**".
>
> Os três seguem **🧪 sem veredito** de propósito: o `05` ficou verde num commit anterior a
> este fix, e status se lê do manifesto da lane — não da minha memória do run passado.

**[BACKLOG]:**

- ~~`[BACKLOG]` **AEJ (Portaria MTP 671/2021 Anexo VI)** — US-PONTO-009, `_pendente_`. É a
  prioridade regulatória #1 e exige **revisão da Eliana [E] + ADR formal antes de codar** (o
  SPEC marca como pré-requisito duro). Não vira UC agora: US sem código gera UC órfão e o
  `casos-gate` G-2 pune ([proibicoes §5](../../../../memory/proibicoes.md) 2026-07-16).~~
  **Reescrito em 2026-09-30** (thread 12b): ADR formal = [0420](../../../../memory/decisions/0420-ponto-aej-le-apuracao-e-falha-fechada.md)
  (decisão [W] no chat, leiaute AEJ `002` oficial do MTE). A revisão da Eliana **não foi feita** —
  [W] mandou seguir. Sem `.p7s`, como o AFD. Virou `UC-RELIDX-10..12`.
- ~~`[BACKLOG]` AFD legacy (Portaria MTE 1.510/2009) — US-PONTO-006, mesma situação.~~
  **Reescrito em 2026-09-30** (thread 12): a ADR 0413 W7 fixou a ordem **AFD → AEJ** e tirou o
  **AFDT** do catálogo (formato da 1510/2009). O AFD que sai é o do **REP-P, por colaborador,
  sem .p7s** e só com a identidade do REP-P configurada ([W] 2026-09-30) — virou `UC-RELIDX-06..09`.
- ~~`[BACKLOG]` O `espelho`, único `disponivel: true`, também cai em 501 por esta rota.~~
  **RESOLVIDO em 2026-08-28** — e o registro fica porque a forma dele acertou: a corrida de
  02/08 declarou a suspeita **sem afirmar**, dizendo que não tinha medido o clique. Estava
  certa. Medido em 28/08: `gerar()` era `abort(501)` para **qualquer** chave, inclusive a
  única habilitada. Decisão [W] no mesmo dia: **o espelho sai por colaborador**, nunca em
  lote — o catálogo passa a ser atalho para o gerador que já existe (F3), com o colaborador
  obrigatório. Virou `UC-RELIDX-03/04/05`.

---

## UC-RELIDX-01 · Relatório não implementado aparece marcado como indisponível · `should`

- **Persona:** RH/DP procurando o arquivo que a fiscalização pediu. Precisa saber, **antes de
  clicar**, se o sistema entrega — e não descobrir no meio de uma auditoria do MTE.
- **Aceite:** Dado o catálogo de relatórios · Quando abro `/ponto/relatorios` · Então cada
  relatório traz um indicador de disponibilidade, e os que **não** estão implementados vêm
  marcados como indisponíveis.
- **Teste:** `Modules/Ponto/Tests/Feature/RelatorioCatalogoContratoTest.php` — `UC-RELIDX-01`.
- **Contrato:** `CU-PONTO-14` (SDD §6.5, *"o catálogo de relatórios não promete o que não
  entrega"*) · F8 (§5.3) · o próprio docblock do controller (*"chave `disponivel`: se o
  relatório já foi implementado"*).
- **Regressão que defende:** a flag é **mantida à mão** — o docblock diz literalmente *"quando
  cada um for implementado, trocar `false` por `true`"*. Nada liga a flag ao
  `ReportService` real. O modo de falha natural é o **inverso do habitual**: alguém marca
  `true` "porque vai implementar em seguida", e a tela passa a prometer AEJ que não existe.
  Este UC fixa que **pelo menos um** relatório não-implementado siga declarado como tal,
  travando a marcação em massa.
- **Nota de escrita:** o assert **não** enumera as 7 chaves indisponíveis de hoje — isso
  transformaria toda implementação legítima (que vira uma `false` em `true`) numa reprova. Ele
  verifica a **forma do contrato**: todo item tem o indicador, e o conjunto dos indisponíveis
  não é vazio enquanto `gerar()` for 501.
- **Status: 🧪 sem veredito.**

---

## UC-RELIDX-02 · Nenhum relatório do catálogo entrega download sem aviso · `should`

- **Persona:** a mesma. O dano aqui não é o erro — é o **silêncio**: pedir o AFD numa
  fiscalização, receber um arquivo vazio ou uma página de erro crua, e só perceber depois.
- **Aceite:** Dado um relatório marcado como indisponível · Quando peço a geração dele ·
  Então recebo uma recusa **explícita** — nunca um arquivo, nunca uma resposta de sucesso.
- **Teste:** `RelatorioCatalogoContratoTest.php` — `UC-RELIDX-02`.
- **Contrato:** `CU-PONTO-14` (*"nenhum botão leva a erro 501 sem aviso"*) · F8
  (*"`RelatorioController@gerar()` é `abort(501)` para qualquer chave"*).
- **Regressão que defende:** o par catálogo↔geração pode divergir em duas direções, e as duas
  machucam: a flag vira `true` sem o gerador existir (promessa falsa), ou o gerador passa a
  devolver algo (um PDF vazio, um CSV sem linhas) em vez de recusar. Este UC ancora o lado da
  **recusa explícita**: enquanto não houver implementação, a resposta tem de ser uma negativa
  reconhecível, não conteúdo.
- **Nota de escrita:** o assert é *"não é sucesso"*, não *"é exatamente 501"*. Trocar o 501 por
  um 404 com mensagem, ou por um redirect com toast, é correção **legítima** de UX — e um
  assert cravado no 501 reprovaria a melhoria.
- **Status: 🧪 sem veredito.**

---

## UC-RELIDX-03 · Relatório por colaborador não gera sem um escolhido · `must`

- **Persona:** RH/DP fechando folha. Pede o espelho no catálogo sem reparar que não escolheu
  ninguém no filtro.
- **Aceite:** Dado um relatório que sai por colaborador · Quando peço a geração sem informar
  colaborador · Então recebo uma **recusa** — nunca um documento escolhido por padrão.
- **Teste:** `RelatorioCatalogoContratoTest.php` — `UC-RELIDX-03`.
- **Contrato:** `CU-PONTO-14` · **Portaria MTP 671/2021 Art. 85** (o espelho é peça de
  fiscalização, e o de outra pessoa não serve).
- **Regressão que defende:** o modo de falha é *silencioso e plausível* — alguém torna
  `colaborador` opcional "pra facilitar", o gerador assume um default, e o operador leva pra
  auditoria o espelho **de outra pessoa**. Não dá erro, não dá tela branca: dá o documento
  errado com cara de certo.
- **Nota de escrita:** o caso **não** hardcoda a chave `espelho` — ele deriva do catálogo pelo
  par (`disponivel` && `requer_colaborador`). Um segundo relatório por-colaborador no futuro
  passa a ser exercido de graça, em vez de nascer descoberto.
- **Status: 🧪 sem veredito.**

---

## UC-RELIDX-04 · Relatório disponível, COM os insumos que exige, leva ao gerador · `must`

- **Persona:** a mesma. Ela escolheu o colaborador e o período; o botão está habilitado.
- **Aceite:** Dado um relatório marcado como **disponível** · Quando peço a geração com os
  insumos que ele declara exigir · Então **não** recebo "não implementado", e sim o gerador.
- **Teste:** `RelatorioCatalogoContratoTest.php` — `UC-RELIDX-04`.
- **Contrato:** `CU-PONTO-14` (o outro lado dele) · F3 (`EspelhoController@imprimir`, o PDF que
  existe) · F8 (o catálogo).
- **Regressão que defende:** é a **direção oposta** do UC-RELIDX-01/02, e o defeito que ela
  descreve estava vivo em produção: o catálogo marcava `disponivel: true` e a rota respondia
  501 assim mesmo. O 01/02 impede prometer o que não existe; este impede **negar o que existe**.
- **Nota de escrita:** o assert é *"não é 501"* + *"redireciona carregando o colaborador
  escolhido"*. Não crava a URL final: o destino do PDF é contrato do F3, e mudá-lo lá não
  pode reprovar aqui.
- **⚠️ O título carrega a condição de propósito.** A 1ª redação era *"leva ao gerador, não a
  'não implementado'"* — e o `pr-critic` a leu como invariante **incondicional**, concluindo
  que travar o botão sem colaborador quebrava o contrato. Ele estava errado no mérito (a
  condição sempre esteve no Aceite: *"com os insumos que ele declara exigir"*), mas o título
  convidava ao erro. Contrato que precisa do corpo pra não ser mal lido é contrato mal
  escrito — a condição subiu pro título.
- **Status: 🧪 sem veredito.**

---

## UC-RELIDX-05 · Relatório de colaborador de outro empregador é recusado · `must` `[T0]`

- **Persona:** adversário — um id de colaborador alheio digitado na URL.
- **Aceite:** Dado um colaborador de **outro** empregador · Quando peço o espelho dele pelo
  catálogo · Então recebo **404** — nunca o PDF, nunca redirect para o gerador.
- **Teste:** `RelatorioCatalogoContratoTest.php` — `UC-RELIDX-05`.
- **Contrato:** `CU-PONTO-12` (SDD §6.5) · [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md)
  · LGPD Art. 7º.
- **Regressão que defende:** o catálogo **redireciona** para outro controller, e a tentação é
  deixar a defesa por conta do destino (o `EspelhoController` de fato valida o tenant). Isso
  faria o isolamento depender de quem está do outro lado do redirect — e um redirect a mais
  no meio do caminho, um dia, quebraria a corrente sem ninguém notar. O caso trava a recusa
  **na entrada**.
- **Nota de escrita:** aqui o assert **crava o 404** (diferente do 01/02, que evitam cravar
  status). É deliberado: em vazamento cross-tenant o código importa — 404 é "não existe pra
  você", e 403 já confirmaria a existência do recurso alheio.
- **Status: 🧪 sem veredito.**

---

## UC-RELIDX-06 · AFD sai no leiaute 671 · `must`

- **Persona:** RH/DP entregando à fiscalização o arquivo fonte das marcações de um colaborador.
- **Aceite:** Dado um colaborador com marcações REP-P no mês, a identidade do REP-P configurada e
  o CNPJ do empregador cadastrado · Quando gero o AFD do mês · Então o arquivo tem o cabeçalho
  tipo 1 (302 posições, INPI 190-206, versão "004", CRC-16/KERMIT), **um tipo 7 por marcação
  REP-P** daquele colaborador (137 posições, CPF, segundos zerados, SHA-256 encadeado), o trailer
  com a contagem e a linha reservada à assinatura. Marcação MANUAL e marcação de outro
  colaborador **não** entram.
- **Teste:** `Modules/Ponto/Tests/Feature/RelatorioLegalContratoTest.php` — `UC-RELIDX-06`.
- **Contrato:** Portaria MTP 671/2021 + leiaute AFD (gov.br) · ADR 0413 W7 (gerado de
  `ponto_marcacoes`, nunca da apuração) · [W] 2026-09-30 (REP-P, por colaborador).
- **Nota de escrita:** o esperado é montado no teste campo a campo, com CRC e hash **próprios do
  teste** — não chama o serviço para conferir o serviço.
- **Status: 🧪 sem veredito.**

## UC-RELIDX-07 · Período recorta o arquivo, não a cadeia · `must`

- **Aceite:** Dada uma marcação REP-P no mês anterior e outra no mês pedido · Quando gero o AFD do
  mês · Então só a do mês entra, e o hash dela encadeia com o hash da anterior (a cadeia é do
  colaborador, não do arquivo).
- **Teste:** `RelatorioLegalContratoTest.php` — `UC-RELIDX-07`.
- **Status: 🧪 sem veredito.**

## UC-RELIDX-08 · Sem identidade do REP-P, o AFD não sai · `must`

- **Aceite:** Dado que o nº INPI do REP-P ou o CNPJ do desenvolvedor não estão configurados ·
  Então o gerador recusa com o motivo e o catálogo marca o AFD como indisponível. Número de
  registro legal não se inventa ([W] 2026-09-30).
- **Teste:** `RelatorioLegalContratoTest.php` — `UC-RELIDX-08`.
- **Status: 🧪 sem veredito.**

## UC-RELIDX-09 · AFD pela rota do catálogo · `must` `[T0]`

- **Aceite:** Dado o meu colaborador · Quando peço o AFD · Então baixo o arquivo, e o nome dele
  não carrega CPF. Dado um colaborador de outro empregador · Então **404**. E o catálogo não lista
  mais o AFDT (ADR 0413 W7).
- **Teste:** `RelatorioLegalContratoTest.php` — `UC-RELIDX-09`.
- **Contrato:** `CU-PONTO-12` · [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md) · LGPD Art. 7º.
- **Status: 🧪 sem veredito.**

## UC-RELIDX-10 · AEJ no leiaute 002 · `must`

- **Aceite:** Dado um colaborador com escala, 4 marcações REP-P num dia, uma marcação anulada com
  motivo, uma falta apurada e um crédito de banco de horas · Quando gero o AEJ do mês · Então saem
  os registros 01 · 02 (REP-P com o INPI) · 03 · 04 (turno 08-12/13-17, 480 min) · 05 (pares E/S
  numerados, horário só na 1ª entrada, `D` com o motivo gravado) · 07 (falta tipo 2, BH tipo 3) ·
  08 · 99 e a linha da assinatura com 100 posições.
- **Teste:** `RelatorioLegalContratoTest.php` — `UC-RELIDX-10`. Esperado montado campo a campo.
- **Contrato:** leiaute AEJ `002` (MTE) · [ADR 0420](../../../../memory/decisions/0420-ponto-aej-le-apuracao-e-falha-fechada.md).
- **Status: 🧪 sem veredito.**

## UC-RELIDX-11 · Dado legal ausente é recusa · `must`

- **Aceite:** marcação manual (sem motivo gravado), colaborador sem CPF ou PTRP sem identidade ·
  Então o AEJ **não sai**, e a recusa diz quantos casos de cada tipo — nunca um motivo inventado.
- **Teste:** `RelatorioLegalContratoTest.php` — `UC-RELIDX-11`.
- **Status: 🧪 sem veredito.**

## UC-RELIDX-12 · AEJ só do empregador da sessão · `must` `[T0]`

- **Aceite:** Dado um colaborador do meu empregador e outro de outro empregador com marcação no
  mesmo mês · Quando baixo o AEJ · Então o CPF do outro **não** aparece no arquivo.
- **Teste:** `RelatorioLegalContratoTest.php` — `UC-RELIDX-12`.
- **Contrato:** `CU-PONTO-12` · [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Status: 🧪 sem veredito.**

## UC-RELIDX-13 · Horas Extras para a folha · `must`

- **Aceite:** Dado um colaborador com HE diurna, noturna, de feriado, adicional noturno e DSR apurados em dois dias do mês e um dia fora do mês · Quando gero "Horas Extras" da competência · Então sai uma linha dele com cada natureza somada em `hh:mm`, só do mês, e o número de dias apurados.
- **Teste:** `RelatorioFolhaContratoTest.php` — `UC-RELIDX-13`.
- **Contrato:** US-PONTO-019 (lacuna "exportação do ponto para folha e contabilidade", 2026-10-25).
- **Status: 🧪 sem veredito.**

## UC-RELIDX-14 · Atrasos e Faltas para a folha · `must`

- **Aceite:** Dado atraso, saída antecipada, uma falta de dia inteiro e meio dia faltado · Quando gero "Atrasos e Faltas" · Então as horas somam tudo e os dias de falta contam só o dia inteiro sem trabalho.
- **Teste:** `RelatorioFolhaContratoTest.php` — `UC-RELIDX-14`.
- **Status: 🧪 sem veredito.**

## UC-RELIDX-15 · Banco de Horas para a folha · `must`

- **Aceite:** Dado crédito e débito apurados no mês e saldo devedor · Quando gero "Banco de Horas" · Então saem o crédito e o débito do mês e o saldo atual com sinal negativo.
- **Teste:** `RelatorioFolhaContratoTest.php` — `UC-RELIDX-15`.
- **Status: 🧪 sem veredito.**

## UC-RELIDX-16 · Exportação só do empregador da sessão · `must` `[T0]`

- **Aceite:** Dado colaborador do meu empregador e de outro, ambos com HE no mês · Quando baixo "Horas Extras" · Então o arquivo é CSV para download, traz o meu e não traz o do outro; e os cards Horas Extras, Banco de Horas e Atrasos e Faltas aparecem disponíveis.
- **Teste:** `RelatorioFolhaContratoTest.php` — `UC-RELIDX-16`.
- **Contrato:** `CU-PONTO-12` · [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Status: 🧪 sem veredito.**

- 2026-12-12 · revalidado na onda de usabilidade do Ponto (PR claude/ux-ponto): mudanças só de apresentação (header canon, rótulos acessíveis, confirmação no DS, feedback de erro no campo). Nenhum UC muda de aceite nem de status.

---

## UC-RELIDX-17 · Relatório indisponível vem marcado, sem botão travado, depois dos disponíveis · `should`

- **Aceite:** Dado o catálogo · Quando um relatório tem `disponivel: false` · Então o cartão diz "Indisponível" e explica em texto que o sistema ainda não o gera, sem botão; dentro de cada grupo, os disponíveis vêm primeiro.
- **Teste:** [`tests/js/ponto-usabilidade-onda-f.test.tsx`](../../../../../tests/js/ponto-usabilidade-onda-f.test.tsx) — `UC-RELIDX-17`.
- **Âncora:** UC-RELIDX-01 + onda F (sai botão morto e "Em breve").
- **Só apresentação:** nenhuma prop, rota ou endpoint novo.
- **Status: 🧪 teste cita o UC, sem veredito de lane.**

- 2026-12-14 · revalidado na onda F de usabilidade do Ponto (PR claude/admiring-brahmagupta-n35u12-ponto): só apresentação — indisponível sem botão morto e depois dos disponíveis, ícones fora do leitor de tela. Nenhuma regra de marcação, banco de horas, apuração ou fechamento mudou; nenhum UC antigo muda de aceite nem de status.

---

## UC-RELIDX-18 · Erro e tempo esgotado do gerador aparecem no cartão do relatório · `should`

- **Aceite:** Dado um relatório disponível · Quando clico em "Gerar" · Então o pedido sai pelo mesmo GET de leitura com `Accept: application/json`; se o gerador recusa (422 com o motivo legal, validação, 404 de colaborador de outro empregador, 501 de relatório que não existe), a mensagem aparece no cartão (role="alert"), em vez da página de erro crua do navegador; se passar de 60 segundos, o pedido é cancelado e a tela diz que demorou demais; deu certo, o arquivo é baixado com o nome que o servidor deu. Ctrl/⌘-clique segue abrindo o link como antes.
- **Teste:** [`ListasFiltroServidorContratoTest.php`](../../../../../Modules/Ponto/Tests/Feature/ListasFiltroServidorContratoTest.php) — `UC-RELIDX-18` (contrato JSON 422/404/501 do endpoint) · [`tests/js/ponto-onda-f-backend.test.tsx`](../../../../../tests/js/ponto-onda-f-backend.test.tsx) — `UC-RELIDX-18` (mensagem no cartão, cancelamento por tempo, nome do arquivo).
- **Âncora:** `CU-PONTO-14` ("o catálogo não promete o que não entrega") + pedido da onda F (#12356). Não há job: o gerador é síncrono, então o "status do job" é a própria resposta do GET.
- **Status: 🧪 teste cita o UC, sem veredito de lane.**

- 2026-12-14 · onda F backend (PR claude/onda-f-backend-ponto): Gerar por fetch com erro e tempo esgotado na tela. Nenhum gerador mudou.
