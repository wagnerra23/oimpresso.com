---
id: modules-associacoes-pages-associacoes-inicio-casos
casos: Associação · Início · /associacoes/inicio
irmaos: Inicio.charter.md (lei) · Inicio.tsx (tela)
tecnica: Caso de uso = narrativa de quem usa + critério de aceite verificável (Dado/Quando/Então)
por_que: a diretoria (sem formação técnica, muitas vezes no celular e com dor) via um ERP de vendas; precisa abrir e saber o que fazer.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "_pendente_ — veredito quando a lane MySQL (verticais-pest) e o e2e-gate rodarem no PR U1."
related_us: [US-ASSOC-028, US-ASSOC-008]
---

# Casos de Uso & Aceite — Associação · Início (`/associacoes/inicio`)

> **Âncora:** lista fechada U1-01..U1-10 (aba "Comercialização" do plano) · ADR 0475. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | U1 | O que defende | Peso | Teste |
|---|---|---|---|---|
| UC-INICIO-01 | U1-02 | 5 blocos e cada número leva à lista filtrada | must | `EspacoDaAssociacaoU1ContratoTest` · `u1-espaco-associacao.test.tsx` · `espaco-associacao.spec.ts` |
| UC-INICIO-02 | U1-03 | os 4 passos marcam sozinhos | must | `EspacoDaAssociacaoU1ContratoTest` · `espaco-associacao.spec.ts` |
| UC-INICIO-03 | U1-07 | bloco vazio com próximo passo e botão | must | `EspacoDaAssociacaoU1ContratoTest` · `u1-espaco-associacao.test.tsx` · `espaco-associacao.spec.ts` |
| UC-INICIO-04 | U1-02 | só a empresa da sessão (98 × 99) | must | `EspacoDaAssociacaoU1ContratoTest` |
| UC-INICIO-05 | U1-01 | menu só do espaço; sem a flag, menu inteiro | must | `EspacoDaAssociacaoU1ContratoTest` · `u1-espaco-associacao.test.tsx` · `espaco-associacao.spec.ts` |
| UC-INICIO-06 | U1-01 | Vendas, Fiscal, Estoque e Produção nem pelo endereço | must | `EspacoDaAssociacaoU1ContratoTest` · `espaco-associacao.spec.ts` |
| UC-INICIO-07 | U1-08 | todas as telas da associação em 390 px, sem rolagem lateral, toque de 44 px | must | `espaco-associacao.spec.ts` |
| UC-INICIO-08 | U1-09 | axe sem violação séria nos dois temas | must | `espaco-associacao.spec.ts` |
| UC-INICIO-09 | U1-10 | grade de telas (desktop e celular) revisada, nota ≥ 9,75 | must | `espaco-associacao.spec.ts` (artefato `u1-grade-telas`) |
| UC-INICIO-10 | — | processo por cadastro, com linha do tempo [T0] | must | `AssociacoesMotorDocumentosProcessosContratoTest` |
| UC-INICIO-11 | — | etapa atrasada no Início, sem travar | must | `AssociacoesMotorDocumentosProcessosContratoTest` |

---

## UC-INICIO-01 · 5 blocos e cada número leva à lista filtrada · `must`
- **Aceite:** Dado uma associação com associados ativos, um sem aceite e um pedido de carteirinha na etapa 2 · Quando a diretoria abre o Início · Então vê Associados, Laudos em andamento, Prazos de direitos da semana, Pendências da diretoria e Próximos encontros; tocar no número abre Associados já filtrado (ativos, etapa 2, aceite pendente).
- **Teste:** `Modules/Associacoes/Tests/Feature/EspacoDaAssociacaoU1ContratoTest.php`
- **Status: 🧪**

## UC-INICIO-02 · os 4 passos marcam sozinhos · `must`
- **Aceite:** Dado uma associação nova · Quando a diretoria cadastra diretoria e estatuto, traz um associado, convida alguém e gera um link do portal · Então cada passo aparece feito, sem ninguém marcar.
- **Teste:** `Modules/Associacoes/Tests/Feature/EspacoDaAssociacaoU1ContratoTest.php`
- **Status: 🧪**

## UC-INICIO-03 · bloco vazio com próximo passo e botão · `must`
- **Aceite:** Dado nenhum associado, encontro ou prazo · Então cada bloco diz o que fazer e tem o botão (Importar associados, Marcar um encontro, Ver os pedidos de direitos, Ver documentos).
- **Teste:** `tests/js/u1-espaco-associacao.test.tsx`
- **Status: 🧪**

## UC-INICIO-04 · só a empresa da sessão · `must`
- **Aceite:** Dado associados na empresa 99 · Quando a 98 abre o Início · Então conta zero.
- **Teste:** `Modules/Associacoes/Tests/Feature/EspacoDaAssociacaoU1ContratoTest.php`
- **Status: 🧪**

## UC-INICIO-05 · menu só do espaço · `must`
- **Aceite:** Dado a flag `espaco_associacao` no pacote da assinatura · Então o menu tem só Início, Associados, Saúde, Direitos, Captação e Associação (até 6 itens; Documentos e Mensalidades nas abas de Associação; o Jurídico entra por Direitos — ADR 0479), os que o módulo dono libera; sem a flag, o menu é o de sempre.
- **Teste:** `Modules/Associacoes/Tests/Feature/EspacoDaAssociacaoU1ContratoTest.php`
- **Status: 🧪**

## UC-INICIO-06 · nem pelo endereço · `must`
- **Aceite:** Quando a associação abre /sells, /products, /fiscal, /producao… · Então volta para o Início (JSON recebe 404); /home leva ao Início.
- **Teste:** `Modules/Associacoes/Tests/Feature/EspacoDaAssociacaoU1ContratoTest.php`
- **Status: 🧪**

## UC-INICIO-07 · 390 px e toque de 44 px · `must`
- **Aceite:** Em 390 × 844, nenhuma tela da associação passa da largura; botões e abas do Início, da importação e da ficha têm 44 px ou mais.
- **Teste:** `e2e/associacao/espaco-associacao.spec.ts`
- **Status: 🧪**

## UC-INICIO-08 · acessibilidade · `must`
- **Aceite:** axe (WCAG 2.1 A/AA) sem violação séria ou crítica, no tema claro e no escuro.
- **Teste:** `e2e/associacao/espaco-associacao.spec.ts`
- **Status: 🧪**

## UC-INICIO-09 · grade revisada · `must`
- **Aceite:** a cada run, a grade de telas (desktop e celular) sai como artefato; a revisão lado a lado, com nota e critério, fica no PR.
- **Teste:** `e2e/associacao/espaco-associacao.spec.ts`
- **Status: 🧪**

## UC-INICIO-10 · processo nasce por cadastro e tem linha do tempo `[T0]` · `must`
- **Aceite:** Dado um processo cadastrado pela tela (nome, etapas com prazo, checklist de documentos e documento de apoio), sem código · Quando a associação abre uma instância com responsável · Então vê a linha do tempo (aberto, anotações, etapas concluídas), o checklist com o que falta, e conclui etapa por etapa até o fim. A 99 não abre com o modelo da 98 nem mexe no processo dela; quem só lê não cadastra.
- **Prioridade:** must · **US:** US-ASSOC-008
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesMotorDocumentosProcessosContratoTest.php` — `UC-INICIO-10`.
- **Status: 🧪**

## UC-INICIO-11 · etapa atrasada aparece no Início, sem travar · `must`
- **Aceite:** Dado uma etapa que passou do prazo em dias · Então o Início mostra o pedido, a etapa e os dias de atraso, com link para a linha do tempo; a etapa continua podendo andar (nada bloqueia), e ao andar o aviso some. A 99 não vê os atrasos da 98.
- **Prioridade:** must · **US:** US-ASSOC-008
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesMotorDocumentosProcessosContratoTest.php` — `UC-INICIO-11`.
- **Status: 🧪**

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

## UC-INICIO-30 · Plano da associação, sem oferta ao associado · `must`
- **Aceite:** Dado a associação no computador · Quando abre o Início · Então o cartão "Plano da associação" mostra o plano atual (Associação ou Associação Premium), quantos associados ativos e o que o Premium inclui (aulas em grupo de até 6, avaliação antes da 1ª aula, agenda só em número); sem preço e sem botão de compra — mudar de plano é falar com a plataforma. Nada disso vai para o app do associado (lá, sem Premium, as aulas simplesmente não existem: UC-AMB-63). "Entender a dor" não aparece (ADR 0487 item 7).
- **US:** US-ASSOC-046.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoParceriasExtrasContratoTest.php` — `UC-INICIO-30`.
- **Status: 🧪**

## Histórico

- 2026-12-24 · [CC] lote de usabilidade "falhas visíveis": bloco que não carrega mostra aviso com "Tentar de novo". Só forma e avisos: o aceite dos demais UCs não foi alterado (sem nova execução dos testes PHP).
- 2026-12-04 · [CC] backlog das funções ainda não construídas (sem id, fora do gate), a partir das US planned do SPEC.
- 2026-12-04 · [CC] onda C: os 2 bullets da US-ASSOC-008 viraram UC-INICIO-10/11 (motor de processos), com teste em `AssociacoesMotorDocumentosProcessosContratoTest`. UCs 01..09 revalidados: nenhum muda.
- 2026-12-04 · [CC] onda D: o Plano da associação no Início virou UC-INICIO-30 (componente próprio `_components/PlanoDaAssociacao.tsx`).
