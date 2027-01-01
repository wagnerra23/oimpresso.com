---
id: modules-producao-pages-producao-roteiros-index-casos
casos: Produção · Roteiros · /producao/roteiros
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do gestor + critério de aceite verificável (Dado/Quando/Então)
por_que: roteiro fora da regra vira OS com etapas que ninguém treina; roteiro de outra empresa visível é vazamento Tier 0.
owner: wagner
last_run: "2026-12-31"
last_run_ci: "2026-11-15 — Status por UC lido do manifesto scripts/casos-test-results.json (#10900, JUnit das lanes). UC sem entrada lá segue 🧪."
---

# Casos de Uso & Aceite — Produção · Roteiros (`/producao/roteiros`)

> **Âncora:** `prototipo-ui/cowork/Wagner/cowork-inbox/producao/Producao.casos.md` (UC-PCV-13). Os UCs não derivam do `.tsx`.

---

## UC-PCV-13 · No máximo 2 trilhas · `must`
- **Persona:** gestor de produção.
- **Aceite:** O roteiro aceita até 2 trilhas em paralelo, e elas sempre terminam numa etapa de junção nomeada · Uma 3ª trilha ou trilha sem junção é recusada ao salvar. A junção é a etapa logo depois do bloco; nome diferente também é recusado.
- **Tenant:** roteiro da empresa 98 não aparece nem é alterado pela 99.
- **Teste:** `Modules/Producao/Tests/Feature/ProducaoRoteirosContratoTest.php`.
- **Status: ✅**

---

## Etapas da OS vêm do roteiro do produto (US-PCP-026 · UC-FLX-07)

> **Âncora:** US-PCP-026 do `memory/requisitos/Producao/SPEC.md` e o UC-FLX-07 do catálogo de fluxos
> (`app/Domain/Fsm/Modelos/CasosDoPrototipo.php:60`: *"Copia o roteiro de etapas do produto para a OS"*;
> regra *"Aprovado → Cria a OP com o roteiro do produto"* em `CatalogoModelos.php:156`). O endpoint que liga
> produtos ao roteiro e a cópia na aprovação vieram primeiro; o seletor na tela é o UC-PCROT-05/06.
> Prova: `ProducaoCriarOsDaVendaContratoTest`.

## UC-PCROT-01 · A OS nasce com as etapas do roteiro do produto · `must`

**Dado** o roteiro Impressão (Roland, 1,5 h) → Laminação (0,5 h) → Recorte (1 h), e o produto da venda ligado a
ele pela tela de Roteiros **Quando** a venda é aprovada **Então** a OS do item tem as três etapas nessa ordem, a
Impressão no posto Roland, e cada previsão dura o tempo da etapa, uma começando quando a anterior termina.
Ligar o produto a este roteiro o tira do roteiro em que estava.

Status: ✅

## UC-PCROT-02 · Produto sem roteiro não vira OS · `must`

**Dado** a venda com um item ligado a roteiro e outro sem, e a empresa sem roteiro padrão **Quando** é aprovada
**Então** só o item com roteiro ganha OS. Com roteiro padrão marcado, o item sem roteiro usa o padrão (UC-PCROT-07/09).

Status: ✅

## UC-PCROT-03 · Editar o roteiro não muda a OS já criada · `must`

**Dado** a OS criada com as etapas do roteiro **Quando** o gestor troca as etapas do roteiro **Então** o roteiro
passa a ter as etapas novas e a OS segue com as etapas, os postos e as previsões do dia da aprovação.

Status: ✅

## UC-PCROT-04 · Roteiro e produto de outra empresa nunca entram · `must`

**Quando** a empresa 98 tenta ligar produto ao roteiro da 99 **Então** 404; ligar produto da 99 ao roteiro dela
é recusado. **Dado** um vínculo da 98 apontando roteiro da 99 **Quando** a venda é aprovada **Então** nenhuma OS
nasce. A 99 não cria OS a partir da venda da 98.

Status: ✅

## UC-PCROT-05 · O roteiro mostra os produtos que usam ele · `must`

**Dado** o roteiro Lona ligado a "Lona 440 g impressa" e "Banner roll-up" **Quando** o gestor abre o roteiro
**Então** os dois aparecem pelo nome em "Produtos que usam este roteiro", e um vínculo que aponte produto de
outra empresa não aparece. Tirar o produto pelo chip grava na hora.
**Fonte:** bloco `pcv-rot-prod` da vista Roteiros (`producao-cv-os.jsx`, #9517) · UC-FLX-07.
**Teste:** `Modules/Producao/Tests/Feature/ProducaoRoteiroProdutosTelaContratoTest.php`.

Status: ✅

## UC-PCROT-06 · "Ligar produto" busca só produto ativo da empresa · `must`

**Quando** o gestor digita ao menos 2 letras do nome ou do código **Então** a lista traz só produtos ativos da
empresa dele e avisa quando o produto já está em outro roteiro ("sai do roteiro …"). A empresa 99 não acha
produto da 98; sem `producao.access`, 403.
**Teste:** `Modules/Producao/Tests/Feature/ProducaoRoteiroProdutosTelaContratoTest.php`.

Status: ✅

- Roteiro padrão da empresa para produto sem roteiro: UC-PCROT-07 (US-SELL-082).

## UC-PCTEL-01 · A tela abre para quem tem acesso e pacote; sem um ou outro, 403 · `must`

**Dado** usuário da empresa 98 com a permissão da tela e o módulo no pacote **Quando** abre `/producao/roteiros` **Então** responde
200 com o componente `Producao/Roteiros/Index` · usuário da mesma empresa sem a permissão → 403 · empresa sem o módulo no pacote → 403. Os dados que a tela recebe são só da empresa da sessão: UC-PCTEL-03, em `../Quadro/Index.casos.md`.
Teste: `Modules/Producao/Tests/Feature/ProducaoTelasNoArContratoTest.php` (`UC-PCTEL-01`, dataset das 7 telas).

Status: 🧪 — teste escrito na onda E; o veredito entra quando a lane MySQL (verticais-pest) rodar.

## UC-PCROT-13 · Carga que falha vira erro com "Tentar de novo" · `must`

**Dado** a carga das props deferidas falha (servidor fora ou sem internet) **Então** no lugar do skeleton que girava
para sempre aparece "Não foi possível carregar os roteiros", com "Nada foi alterado" e o botão "Tentar de novo", que pede
as mesmas props de novo (`_lib/falhaDoDeferido.ts` + `_components/ErroAoCarregar.tsx`, a forma do UC-PCPNL-01).

Status: 🧪 — teste escrito na onda E (`tests/js/producao-telas-onda-e.test.tsx`, vitest); o veredito entra quando a lane JS rodar.

## UC-PCROT-14 · Sem roteiro, o vazio leva ao próximo passo · `should`

**Dado** a empresa sem roteiro **Então** o vazio tem o botão "Novo roteiro" · **Dado** a empresa também sem posto ativo
**Então** o vazio diz para cadastrar os postos primeiro e leva a Postos e cadastros (cada etapa acontece num posto) ·
no celular, os botões do cabeçalho do roteiro quebram linha em vez de vazar.

Status: 🧪 — teste escrito na onda E (`tests/js/producao-telas-onda-e.test.tsx`, vitest); o veredito entra quando a lane JS rodar. A quebra de linha no celular é conferida no smoke.

## Trilha do tempo
- 2026-12-14 · [C] Onda E do gerente (telas da gráfica no ar): UC-PCTEL-01, UC-PCROT-13 (erro de carga) e UC-PCROT-14 (vazio com próximo passo).
- 2026-10-16 · [CL] thread 03 do playbook de Produção — trio nasce junto (charter + casos + teste).
- 2026-10-21 · [CL] UC-PCROT-05/06 — seletor "Produtos que usam este roteiro" na tela (Popover + Command do DS).
- 2026-10-20 · [CL] UC-PCROT-01..04 — o produto se liga ao roteiro e a OS copia as etapas na aprovação (US-PCP-026 · UC-FLX-07).

---

## Núcleo da gráfica na Venda V3 · F2 — venda aprovada vira uma OS da produção por item (US-SELL-082)

> **Âncora:** US-SELL-082 do `memory/requisitos/Sells/SPEC.md`; regra *"Aprovado → Cria a OS com itens e arquivos"*
> (UC-FLX-01, modelo `cv-pequena`) e *"Aprovado → Cria a OP com o roteiro do produto"* (UC-FLX-07, `grafica`) em
> `CatalogoModelos.php`. Sem flag: [W] ligou para todas as empresas em 2026-12-13.
> **Teste:** `Modules/Producao/Tests/Feature/ProducaoOsDaVendaV3ContratoTest.php`.

## UC-PCROT-07 · O gestor marca o roteiro padrão da empresa · `must`

**Dado** os roteiros Banner e Placa **Quando** o gestor clica "Usar como padrão" na Placa **Então** a Placa fica
padrão e o Banner deixa de ser (um por empresa), e a lista mostra o selo "padrão". Clicar de novo deixa a empresa
sem padrão. Roteiro padrão inativo não vale. A empresa 99 não marca roteiro da 98 (404); sem `producao.access`, 403.

Status: 🧪

## UC-PCROT-08 · A venda V3 da gráfica entra no processo do modelo · `must`

**Dado** a empresa com o modelo de fluxo Comunicação visual pequena, média com PCP ou Gráfica digital e offset (sem flag
desde 2026-12-13) **Quando** a Venda V3 grava a venda **Então** ela nasce no Orçamento do processo de venda do modelo, com
o início no histórico (sem ação, origem `venda_v3`). Com modelo sem produção (Balcão) ou no legado, nasce
no `venda_com_producao`, como antes.

Status: 🧪

## UC-PCROT-09 · Aprovada, vira uma OS por item com as medidas · `must`

**Dado** a venda V3 da gráfica com a lona (ligada ao roteiro Lona) e o adesivo (sem roteiro), e o roteiro padrão
marcado **Quando** a venda chega em Aprovado **Então** nascem 2 OS em Aguardando liberação: a da lona com o roteiro
Lona, a do adesivo com o padrão, cada uma com peças, altura, largura, área, tipo de impressão, local de aplicação e
funcionário do item (`sell_line_producao`). Sem roteiro padrão, só a lona ganha OS. Funcionário de outra empresa e
medida de outra empresa nunca entram; sem a tabela das medidas, a OS nasce sem elas.

Status: 🧪

## UC-PCROT-10 · "1 OS por produto" cria as OS da Produção uma vez só · `must`

**Dado** a venda da empresa com Producao no pacote **Quando** o vendedor escolhe "1 OS por produto"
na venda **Então** nasce uma OS do PCP por item e a mensagem diz quantas. Clicar de novo não cria nenhuma ("já
existem"), e aprovar a venda depois também não duplica OS nem etapas.

Status: 🧪

## UC-PCROT-11 · Sem Producao no pacote, o botão segue para a OS da oficina · `must`

**Dado** a empresa sem Producao no pacote **Quando** escolhe "1 OS por produto" **Então** a
Produção responde que a OS não é dela, nenhuma OS do PCP nasce, e o botão cria a OS da OficinaAuto como antes.

Status: 🧪

## UC-PCROT-12 · Só a empresa da venda, só quem altera venda ou produz · `must`

**Quando** a empresa 99 pede a OS da venda da 98 **Então** 404 e nada nasce. **Quando** quem só vê vendas pede
**Então** 403. Quem altera venda (`sell.update`, `direct_sell.update`) ou produz (`producao.access`) cria.

Status: 🧪

## UC-PCROT-15 · A OS leva os acabamentos do item · `must`

**Dado** uma linha da Venda V3 montada pelo cadastro de materiais (UC-V443) **Quando** a venda aprovada cria a OS
**Então** a OS guarda, além de peças, altura, largura e área, os acabamentos em texto ("Ilhós 8 un"), sem preço
(`pcp_ordens.acabamentos`). Linha sem acabamento deixa o campo vazio.
Teste: `tests/Feature/Sells/OrcamentoPorM2JornadaTest.php` (UC-V447, lane Sells · MySQL).

Status: 🧪

## UC-PCROT-16 · A OS leva as instruções de produção do item · `must`

**Dado** um item da Venda V3 com as instruções da aba Produção (UC-V449) **Quando** a venda aprovada cria a OS
**Então** a OS guarda equipamento/setor e local de estoque pelo **nome**, prioridade, prazo da equipe, prazo da etapa,
observação de produção e caminho do arquivo de arte (`pcp_ordens`), e a Ficha mostra esses campos (prioridade Normal não aparece).
**E** o acabamento escolhido na venda vai em `acabamentos` só quando a linha não tem composição.
**E** posto ou local de outra empresa não vira nome na OS (Tier 0), e a observação interna do item não vem (UC-V450).
Teste: `Modules/Producao/Tests/Feature/ProducaoOsDaVendaV3ContratoTest.php` (lane Verticais) e `tests/js/producao-ficha-componente.test.tsx` (vitest).

Status: 🧪 — vitest passou em 2026-12-22; a parte do servidor ainda sem run.

## UC-PCROT-17 · O gestor desativa o roteiro que não usa mais · `must`

**Dado** um roteiro que a gráfica parou de usar **Quando** o gestor clica "Desativar" e confirma **Então** o roteiro
fica com o selo "inativo" e deixa de gerar OS: o produto ligado a ele conta como produto sem roteiro (cai no roteiro
padrão, se houver, ou fica sem OS, UC-PCROT-02), e não entra no prazo pela fila (UC-PCPRZ). Desativar o roteiro padrão
tira a marca de padrão. O vínculo dos produtos fica, e "Reativar" volta a gerar a OS sem religar nada. Não há como
apagar: as OS já criadas guardam o roteiro que seguiram. A empresa 99 não desativa roteiro da 98 (404); sem
`producao.access`, 403.
Origem: na limpeza de um teste em 2026-12-22 o roteiro não tinha como sair de uso.
Teste: `Modules/Producao/Tests/Feature/ProducaoOsDaVendaV3ContratoTest.php` (`UC-PCROT-17`, lane Verticais).

Status: 🧪 — sem run ainda; a tela (botão e selo) se confere no smoke pós-deploy.

## UC-PCROT-18 · A OS não leva medida que não é mais a do item · `V0` · `must`

**Dado** um item vendido por medida cuja quantidade mudou na tela de edição de sempre, que não conhece as medidas
**Quando** a OS nasce **Então** ela leva a quantidade vendida, o tipo de impressão, o local e as instruções, sem peças,
altura, largura e área. Antes a OS mandava fazer a peça antiga. Um centésimo de diferença (a casa decimal da empresa) não conta.
Teste: `Modules/Producao/Tests/Feature/ProducaoOsDaVendaV3ContratoTest.php` (`UC-PCROT-18`, lane Verticais).

Status: 🧪 — sem run ainda.

- 2026-12-31 · [M+C] UC-PCROT-18 — medida velha não vai para a OS.
- 2026-12-23 · [M+C] UC-PCROT-17 — desativar e reativar roteiro; inativo não gera OS nem entra no prazo.
- 2026-12-22 · [M+C] UC-PCROT-16 — instruções de produção do item na OS e na Ficha.
- 2026-12-21 · [CC] UC-PCROT-15 — acabamentos do item na OS (US-SELL-087).
- 2026-12-13 · [CL] UC-PCROT-07..12 — núcleo da gráfica na Venda V3, frente F2 (US-SELL-082).
