---
id: modules-associacoes-pages-associacoes-relatorios-casos
casos: Associações · Relatórios · /associacoes/relatorios
irmaos: Relatorios.charter.md (lei) · Relatorios.tsx (tela)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: relatório com número de outra empresa ou com nome de associada para conselho e prefeitura é vazamento.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "_pendente_ — o trio nasce com a US-ASSOC-036. O veredito entra quando a lane MySQL rodar AssociacoesAtividadesContratoTest."
related_us: [US-ASSOC-036, US-ASSOC-014]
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

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Dado uma parceria com emenda · Quando o gabinete abre o painel · Então vê só números agregados (atividades, presenças, metas), sem nome de associada (US-ASSOC-011).
- **[BACKLOG]** Dado uma pesquisa da associação · Então a associação vê só totais e só quando houver 5 ou mais respostas (US-ASSOC-045).

## Histórico

- 2026-12-04 · [CC] backlog das funções ainda não construídas (sem id, fora do gate), a partir das US planned do SPEC.
- 2026-12-04 · [CC] onda C: o bullet da US-ASSOC-014 virou UC-ASSOCR-05, com teste em `AssociacoesMotorDocumentosProcessosContratoTest`. UCs 00..04 revalidados: nenhum muda.
