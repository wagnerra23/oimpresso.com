---
id: modules-associacoes-pages-associacoes-relatorios-casos
casos: Associações · Relatórios · /associacoes/relatorios
irmaos: Relatorios.charter.md (lei) · Relatorios.tsx (tela)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: relatório com número de outra empresa ou com nome de associada para conselho e prefeitura é vazamento.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "_pendente_ — o trio nasce com a US-ASSOC-036. O veredito entra quando a lane MySQL rodar AssociacoesAtividadesContratoTest."
related_us: [US-ASSOC-036, US-ASSOC-014, US-ASSOC-011, US-ASSOC-045]
---

# Casos de Uso & Aceite — Associações · Relatórios (`/associacoes/relatorios`)

> **Âncora:** US-ASSOC-036 (SPEC) e canvas AssocRelatorios. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-ASSOCR-00 | números do ano contam só o que existe na empresa | must | `AssociacoesAtividadesContratoTest` |
| UC-ASSOCR-01 | cada relatório aponta para quem já o gera | must | `AssociacoesAtividadesContratoTest` |
| UC-ASSOCR-02 | "antes do relatório do ano" diz o que falta | must | `AssociacoesAtividadesContratoTest` |
| UC-ASSOCR-03 | a 99 não vê números da 98 `[T0]` | must | `AssociacoesAtividadesContratoTest` |
| UC-ASSOCR-04 | sem valor, nome de associada ou saúde nas props | must | `AssociacoesAtividadesContratoTest` |
| UC-ASSOCR-05 | pedidos negados por órgão e etapa, só números `[T0]` | must | `AssociacoesMotorDocumentosProcessosContratoTest` |
| UC-ASSOCR-20 | painel do gabinete da parceria: só números agregados, por link assinado `[T0]` | must | `AssociacoesGestaoParceriasExtrasContratoTest` |
| UC-ASSOCR-21 | pesquisa: só totais, sem nome, e só com 5 ou mais respostas `[T0]` | must | `AssociacoesGestaoParceriasExtrasContratoTest` |

---

## UC-ASSOCR-00 · Números do ano · `must`
- **Aceite:** Dado associadas ativas, uma assembleia e duas atividades no ano · Quando abre `/associacoes/relatorios` · Então os números batem com esse conjunto.
- **Status: 🧪**

## UC-ASSOCR-01 · Onde baixar cada relatório · `must`
- **Aceite:** Então a lista traz associadas, inadimplência (planilha de `/associacoes/mensalidades/exportar`), atividades (PDF de `/associacoes/atividades/relatorio`) e assembleias; a prestação de contas só aparece com a Captação instalada.
- **Status: 🧪**

## UC-ASSOCR-02 · Antes do relatório do ano · `must`
- **Aceite:** Dado uma assembleia realizada sem ata e uma atividade sem lista · Então os itens "Atas das assembleias" e "Listas de presença das atividades" vêm em aberto, com a tela que resolve.
- **Status: 🧪**

## UC-ASSOCR-03 · Isolamento `[T0]` · `must`
- **Aceite:** Dado atividades e assembleias da 98 · Quando a 99 abre a tela · Então os números dela não contam nada da 98.
- **Status: 🧪**

## UC-ASSOCR-04 · Só números · `must`
- **Aceite:** Então as props não trazem nome de associada, CID, laudo nem soma em dinheiro.
- **Status: 🧪**

## UC-ASSOCR-05 · Onde os pedidos travaram `[T0]` · `must`
- **Aceite:** Dado pedidos negados registrados pelas associadas · Então a associação vê os casos dela agrupados por órgão e etapa, com quantos casos e em quantas cidades, para levar a ofício — sem nome e sem o que foi dito. A 99 não conta nada da 98. A visão da rede (agregado publicado por adesão) fica fora desta tela.
- **Prioridade:** must · **US:** US-ASSOC-014
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesMotorDocumentosProcessosContratoTest.php` — `UC-ASSOCR-05`.
- **Status: 🧪**

## UC-ASSOCR-20 · Painel da parceria para o gabinete `[T0]` · `must`
- **Aceite:** Dado um projeto da Captação (a parceria, com ou sem emenda) com atividades ligadas · Quando a associação gera o "Link para o gabinete" e o gabinete o abre, sem login · Então vê só números somados — atividades, presenças e metas (itens do plano de trabalho) com atividade —, sem nome de associada nem valor. O link é assinado e vale 90 dias: trocar a empresa na URL → 403; projeto que não é da empresa → 404; a 99 não gera link do projeto da 98 (404); sem `associacoes.editar` → 403.
- **US:** US-ASSOC-011.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoParceriasExtrasContratoTest.php` — `UC-ASSOCR-20`.
- **Status: 🧪**

## UC-ASSOCR-21 · Pesquisa só somada, com 5 ou mais `[T0]` · `must`
- **Aceite:** Dado uma pesquisa aberta pela associação · Quando há menos de 5 respostas · Então a tela não mostra nem os totais nem quantas responderam; com 5 ou mais, mostra o total de cada resposta, sem nome. A 99 não vê nem encerra a pesquisa da 98 (404).
- **US:** US-ASSOC-045.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoParceriasExtrasContratoTest.php` — `UC-ASSOCR-21`.
- **Status: 🧪**

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- _(painel do gabinete e resultado da pesquisa saíram do backlog em 2026-12-04: UC-ASSOCR-20 e UC-ASSOCR-21.)_

## Histórico

- 2026-12-25 · Só textos: a tela diz "associado" em toda parte, como o menu. Testes PHP do módulo e de tela (vitest) rodados neste dia; os de navegador não foram rodados. Nenhum UC muda.
- 2026-12-24 · [CC] lote de usabilidade "falhas visíveis": copiar e gerar o link do gabinete dizem o resultado; bloco que não carrega mostra aviso com "Tentar de novo". Só forma e avisos: o aceite dos demais UCs não foi alterado (sem nova execução dos testes PHP).
- 2026-12-04 · [CC] backlog das funções ainda não construídas (sem id, fora do gate), a partir das US planned do SPEC.
- 2026-12-04 · [CC] onda C: o bullet da US-ASSOC-014 virou UC-ASSOCR-05, com teste em `AssociacoesMotorDocumentosProcessosContratoTest`. UCs 00..04 revalidados: nenhum muda.
- 2026-12-04 · [CC] onda D: painel do gabinete por link assinado (UC-ASSOCR-20) e pesquisa só somada com 5+ (UC-ASSOCR-21).
