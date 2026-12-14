---
id: modules-producao-pages-producao-linha-index-casos
casos: Produção · Linha do tempo · /producao/linha
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do gestor + critério de aceite verificável (Dado/Quando/Então)
por_que: reprogramar para máquina que o operador não opera, ou por cima de outra OS, para a fábrica; ver a máquina de outra empresa é vazamento Tier 0.
owner: wagner
last_run: "2026-12-14"
last_run_ci: "2026-11-15 — Status por UC lido do manifesto scripts/casos-test-results.json (#10900, JUnit das lanes). UC sem entrada lá segue 🧪."
---

# Casos de Uso & Aceite — Produção · Linha do tempo (`/producao/linha`)

> **Âncora:** `prototipo-ui/cowork/Wagner/cowork-inbox/producao/Producao.casos.md` (UC-PCV-08, 09, 30) com as
> regras de Fluxos do `main` (UC-FLX-06, UC-FLX-08, UC-FLX-10, D3, US-PCP-028), que o protótipo passou a seguir no
> #9763. Os UCs não derivam do `.tsx`. Teste: `Modules/Producao/Tests/Feature/ProducaoLinhaContratoTest.php`.

## UC-PCV-08 · Linha do tempo por máquina · `must`

**Dado** etapas programadas no dia **Então** cada máquina mostra a carga em horas contra a capacidade do posto (a
mesma conta do Painel) · o bloco travado por arte ou por "Aguardando material" aparece tracejado · o bloco que
termina depois do fim do turno da empresa, ou depois da entrega prometida, tem borda de estouro · "Próximo dia
útil" mostra o dia seguinte do calendário de produção, pulando folga e feriado · etapa de outro dia ou de outra
empresa não aparece. Ver a linha pede `producao.access`.

Status: ✅

## UC-PCV-09 · Gargalo com sugestão aplicável · `should`

**Dado** uma máquina acima da capacidade e outra do mesmo setor com folga **Então** a sugestão diz as duas cargas
e propõe mover a menor etapa pendente que resolve, para a máquina cujo responsável a opera, no mesmo horário ou no
primeiro livre depois dele · **Quando** aplico **Então** a etapa muda de máquina e a de origem sai do vermelho ·
"Desfazer" volta a etapa para onde estava · máquina dentro da capacidade não gera sugestão. Regra simples (D5):
nunca move sozinho.

Status: ✅

## UC-PCV-30 · Reprogramar arrastando na linha do tempo · `must`

**Dado** uma etapa pendente **Quando** o PCP a arrasta (15 em 15 min) ou usa Alt+setas **Então** o horário muda,
e levar para outra linha troca a máquina dentro do mesmo setor · outro setor é recusado sem mudar nada ·
horário que choca com outra etapa da máquina é recusado e diz com qual OS · etapa em andamento ou concluída
não se move · passar do fim do turno move e avisa · trocando para máquina com operadores cadastrados que não
incluem o responsável, a tela pergunta quem faz e só grava com um operador dela (UC-FLX-08) · cada
reprogramação vira evento e avisa o responsável no app. Pede `producao.etapa.mover`; etapa de outra empresa → 404.

Status: ✅

## UC-PCLIN-01 · Agrupar por mídia na impressão · `could`

**Âncora:** alerta "Mesma mídia: dá para agrupar" da vista `Linha` de `producao-cv-page.jsx` ("Regra simples; o encaixe
na bobina é da versão 2") e lote 4.3 da auditoria, aprovado por [W] em 2026-11-05.

**Dado** hoje, numa máquina do setor de impressão, duas OS de orçamento que usam a mesma mídia (uma só cada) separadas
por bloco de outra mídia, a segunda ainda na fila, e o horário logo depois da primeira livre e dentro do
turno **Então** a tela avisa a mídia, a máquina e o horário, com "Agrupar" para quem tem `producao.etapa.mover` ·
**Quando** agrupo **Então** a etapa vai para esse horário pela mesma reprogramação do UC-PCV-30 e o aviso vira
"Agrupado por mídia" · sem bloco de outra mídia entre as duas, em máquina de outro setor, com a segunda já iniciada
ou sem caber, ou com horário já passado, não há aviso. Dado de outra empresa não entra. Nunca move sozinho.

Status: ✅

## UC-PCTEL-01 · A tela abre para quem tem acesso e pacote; sem um ou outro, 403 · `must`

**Dado** usuário da empresa 98 com a permissão da tela e o módulo no pacote **Quando** abre `/producao/linha` **Então** responde
200 com o componente `Producao/Linha/Index` · usuário da mesma empresa sem a permissão → 403 · empresa sem o módulo no pacote → 403. Os dados que a tela recebe são só da empresa da sessão: UC-PCTEL-03, em `../Quadro/Index.casos.md`.
Teste: `Modules/Producao/Tests/Feature/ProducaoTelasNoArContratoTest.php` (`UC-PCTEL-01`, dataset das 7 telas).

Status: 🧪 — teste escrito na onda E; o veredito entra quando a lane MySQL (verticais-pest) rodar.

## UC-PCLIN-02 · Carga que falha vira erro com "Tentar de novo" · `must`

**Dado** a carga das props deferidas falha (servidor fora ou sem internet) **Então** no lugar do skeleton que girava
para sempre aparece "Não foi possível carregar a linha do tempo", com "Nada foi alterado" e o botão "Tentar de novo", que pede
as mesmas props de novo (`_lib/falhaDoDeferido.ts` + `_components/ErroAoCarregar.tsx`, a forma do UC-PCPNL-01).

Status: 🧪 — teste escrito na onda E (`tests/js/producao-telas-onda-e.test.tsx`, vitest); o veredito entra quando a lane JS rodar.

## Trilha do tempo
- 2026-12-14 · [C] Onda E do gerente (telas da gráfica no ar): UC-PCTEL-01 e UC-PCLIN-02 (erro de carga). A aba Quadro ⇄ Linha leva o filtro (UC-PCV-06).
- 2026-11-17 · [M+C] Clicar no bloco abre a Ficha no painel lateral, como no Quadro, com `?os=` na URL (UC-PCOSF-09, em `../_components/FichaDaOs.casos.md`). O filtro e o dia continuam na URL junto do `?os=`; os casos desta tela foram relidos e seguem valendo.
- 2026-11-09 · [W+C] Auditoria lote 4.3: aviso de mesma mídia na Linha (UC-PCLIN-01). O Non-Goal do charter passa a valer só para o encaixe na bobina.
- 2026-11-06 · [W+C] Auditoria lote 3.5: clicar no bloco sem arrastar (ou Enter) abre a Ficha da OS por item; o arrastar para reprogramar segue igual. O caso é o UC-PCOSF-06, em `../_components/FichaDaOs.casos.md`; os casos desta tela foram relidos e seguem valendo.
