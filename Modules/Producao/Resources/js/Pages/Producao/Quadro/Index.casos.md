---
id: modules-producao-pages-producao-quadro-index-casos
casos: Produção · Quadro · /producao/quadro
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do gestor + critério de aceite verificável (Dado/Quando/Então)
por_que: OS em duas colunas ou na coluna errada engana o PCP; OS de outra empresa no quadro é vazamento Tier 0.
owner: wagner
last_run: "2026-12-14"
last_run_ci: "2026-11-15 — Status por UC lido do manifesto scripts/casos-test-results.json (#10900, JUnit das lanes). UC sem entrada lá segue 🧪."
---

# Casos de Uso & Aceite — Produção · Quadro (`/producao/quadro`)

> **Âncora:** `prototipo-ui/cowork/Wagner/cowork-inbox/producao/Producao.casos.md` (UC-PCV-05) e o catálogo de
> fluxos (`app/Domain/Fsm/Modelos/CasosDoPrototipo.php`, UC-FLX-10 e UC-FLX-13). Os UCs não derivam do `.tsx`.
> Teste: `Modules/Producao/Tests/Feature/ProducaoQuadroContratoTest.php`.

## UC-PCV-05 · Quadro por setor ou por máquina · `must`

**Dado** OS em etapas de setores diferentes **Então** cada OS aparece uma vez, na coluna do setor da etapa atual
(a em andamento; sem ela, a próxima pendente) · OS com todas as etapas concluídas sai do quadro · O cartão traz
nº, cliente, etapa atual + máquina, progresso, prazo e responsável · OS da empresa 99 nunca aparece para a 98.
Ver o quadro pede `producao.access`.

Status: ✅

## UC-PCV-06 · Filtro igual no quadro e na linha · `must`

**Dado** o filtro "Travadas por arte" + responsável "Marcos" **Quando** troco do Quadro para a Linha **Então** o
filtro continua e os blocos visíveis são os das mesmas OS · "Limpar" volta tudo. O filtro inteiro (busca,
situação, responsável, setor) mora na URL e o servidor o devolve normalizado em `filtro`; a regra de passar é
uma só, `Pages/Producao/_lib/filtro.ts` (teste `tests/js/producao-filtro.test.ts`). A Linha do tempo existe e
importa o mesmo módulo, então a mesma URL dá o mesmo filtro nas duas telas.

Status: 🧪 — os testes provam a regra única e o filtro vindo da URL. Desde a onda E (2026-12-14) a aba também
leva o filtro entre Quadro e Linha: `_components/ProducaoAbas.tsx` monta o endereço com `urlDaAba` (`_lib/filtro.ts`),
que copia `q`, `so`, `resp` e `setor` e deixa de fora a OS aberta, o agrupar e o dia (teste no mesmo
`tests/js/producao-filtro.test.ts`). Falta o veredito da lane JS.

## UC-PCV-07 · O PCP move a OS de coluna à mão · `should`

**Dado** a OS no setor Impressão **Quando** o PCP arrasta o cartão para a coluna Acabamento, ou usa ⋮ › "Mover
para Acabamento" (teclado) **Então** a OS muda de coluna · o histórico da OS ganha "Moveu para Acabamento (à mão)"
com o nome de quem moveu · vale para qualquer setor da empresa, para frente ou para trás, como no protótipo.
Mover só troca a coluna: nenhuma etapa, apontamento ou situação muda. A coluna manual some quando o operador
inicia ou conclui uma etapa depois do movimento. Pede `producao.etapa.mover`; OS de outra empresa → 404.

**Diverge do caso do Cowork:** `Producao.casos.md` pede também que o apontamento aberto na etapa anterior seja
fechado com motivo "movida pelo PCP". Não entra: o protótipo não fecha apontamento, e a coordenação escolheu
seguir o protótipo (UI-0029). Fica registrado no `_saida-06.md`.

Status: ✅

## UC-FLX-10 · Alocar quem e quando começa, pelo cartão · `must`

**Dado** a etapa pendente de uma OS no quadro **Quando** o gestor (com `producao.etapa.mover`) escolhe outro
responsável e outro início **Então** o cartão passa a mostrar a pessoa e o horário novos, e o fim previsto mantém
a duração da etapa · Sem a permissão, o botão não aparece e a lista de pessoas vem vazia.

Status: ✅

## UC-FLX-13 · Simular a bobina com as OS marcadas · `must`

**Dado** OS da comunicação visual com peças medidas numa mídia **Quando** o gestor marca as OS e abre "Simular
bobina" **Então** escolhe a mídia, cadastra a largura útil se faltar, e vê as faixas desenhadas com os metros e a
perda do arranjo contra imprimir uma a uma · OS sem peça medida não pode ser marcada.

Status: ✅

## UC-PCISO-04 · Coluna manual de outra empresa não move o cartão · `must`

**Dado** uma coluna manual da empresa 99 com a mesma OS-id de uma OS da 98 **Quando** o gestor da 98 abre o Quadro
**Então** o cartão fica na coluna da etapa atual · **Controle:** o movimento feito pela 98 muda o cartão e a linha da
99 não é tocada. Prova: `ProducaoIsolamentoEmpresasContratoTest`.

Status: ✅

## UC-PCTEL-01 · A tela abre para quem tem acesso e pacote; sem um ou outro, 403 · `must`

**Dado** usuário da empresa 98 com a permissão da tela e o módulo no pacote **Quando** abre `/producao/quadro` **Então** responde
200 com o componente `Producao/Quadro/Index` · usuário da mesma empresa sem a permissão → 403 · empresa sem o módulo no pacote → 403.
Teste: `Modules/Producao/Tests/Feature/ProducaoTelasNoArContratoTest.php` (`UC-PCTEL-01`, dataset das 7 telas).

Status: 🧪 — teste escrito na onda E; o veredito entra quando a lane MySQL (verticais-pest) rodar.

## UC-PCTEL-03 · Quadro, Linha, Painel, Roteiros e Postos só recebem dado da empresa da sessão · `must`

**Dado** um posto e uma OS com etapa na empresa 98 e outros na 99 **Quando** o gestor da 98 abre as telas **Então** o
cartão da OS da 98 está no Quadro e o da 99 não · a Linha do tempo lista a máquina da 98 e não a da 99, nem blocos da OS
da 99 · a carga das máquinas do Painel idem · a lista de postos de Roteiros e de Postos e cadastros idem. Cada assert
tem o controle positivo (o dado da 98 aparece). Teste: `Modules/Producao/Tests/Feature/ProducaoTelasNoArContratoTest.php` (`UC-PCTEL-03`).

Status: 🧪 — teste escrito na onda E; o veredito entra quando a lane MySQL (verticais-pest) rodar.

## UC-PCQUA-01 · Carga que falha vira erro com "Tentar de novo" · `must`

**Dado** a carga das props deferidas falha (servidor fora ou sem internet) **Então** no lugar do skeleton que girava
para sempre aparece "Não foi possível carregar o quadro", com "Nada foi alterado" e o botão "Tentar de novo", que pede
as mesmas props de novo (`_lib/falhaDoDeferido.ts` + `_components/ErroAoCarregar.tsx`, a forma do UC-PCPNL-01).

Status: 🧪 — teste escrito na onda E (`tests/js/producao-telas-onda-e.test.tsx`, vitest); o veredito entra quando a lane JS rodar.

## UC-PCQUA-02 · Quadro vazio diz de onde a OS vem · `should`

**Dado** a empresa sem OS com etapa aberta **Então** o quadro mostra "Nenhuma OS em produção agora" e explica que a OS
nasce da venda (Vendas → Criar OS → 1 OS por produto), com as etapas do roteiro do produto ou do padrão · os botões
levam a Vendas (`/sells`) e a Roteiros (`/producao/roteiros`).

Status: 🧪 — teste escrito na onda E (`tests/js/producao-telas-onda-e.test.tsx`, vitest); o veredito entra quando a lane JS rodar.

## Trilha do tempo
- 2026-12-14 · [C] Onda E do gerente (telas da gráfica no ar): UC-PCTEL-01, UC-PCTEL-03 (isolamento das 5 vistas), UC-PCQUA-01 (erro de carga) e UC-PCQUA-02 (vazio com caminho). UC-PCV-06: a aba agora leva o filtro entre Quadro e Linha (`urlDaAba`).
- 2026-11-17 · [M+C] O número do cartão de uma OS por item abre a Ficha no painel lateral, com `?os=` na URL (UC-PCOSF-08, em `../_components/FichaDaOs.casos.md`). Os casos desta tela foram relidos e seguem valendo; o filtro na URL (UC-PCV-06) continua igual e convive com o `?os=`.
- 2026-11-06 · [W+C] Auditoria lote 3.5: o número do cartão de uma OS por item é link para a Ficha. O caso é o UC-PCOSF-06, em `../_components/FichaDaOs.casos.md`; os casos desta tela foram relidos e seguem valendo.
