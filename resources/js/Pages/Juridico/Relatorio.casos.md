---
id: pages-juridico-relatorio-casos
casos: Jurídico · relatório para a associação · /juridico/relatorio
irmaos: Relatorio.charter.md (lei) · Relatorio.tsx (tela)
tecnica: Caso de uso = narrativa de quem acompanha os casos pela associação + critério de aceite verificável (Dado/Quando/Então)
por_que: contagem pequena ou texto do advogado no relatório identifica a associada e expõe dado de saúde (LGPD art. 11) e sigilo profissional.
owner: wagner
last_run: "2026-12-04"
last_run_ci: "pendente — lane verticais-pest (MySQL) do PR da US-JURIDICO-008"
related_us: [US-JURIDICO-008]
---

# Casos de Uso & Aceite — Jurídico · relatório (`/juridico/relatorio`)

> **Âncora:** ADR 0461, LGPD art. 11 e 37, SPEC US-JURIDICO-008 ("casos abertos, deferidos e negados, agregados, sem nome nem dado de saúde; nada do que o advogado escreve no caso"). Padrão de tela PT-01 Lista. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-JURREL-00 | só com o pacote e `juridico.relatorio`; o menu usa o mesmo portão | must | `JuridicoRelatorioContratoTest` |
| UC-JURREL-01 | contagens tipo × situação corretas, por ano; encerrar exige resultado | must | `JuridicoRelatorioContratoTest` |
| UC-JURREL-02 | célula 1–4 vira "menos de 5" e a supressão complementar oculta a segunda menor | must | `JuridicoRelatorioContratoTest` |
| UC-JURREL-03 | nada identificável nem texto do advogado no payload nem no CSV | must | `JuridicoRelatorioContratoTest` |
| UC-JURREL-04 | exportar o CSV sai do mesmo array e grava `relatorio_exportado` | must | `JuridicoRelatorioContratoTest` |
| UC-JURREL-05 | a 98 não conta casos da 99 e vice-versa | must | `JuridicoRelatorioContratoTest` |

---

## UC-JURREL-00 · Menu e permissão · `must`
- **Aceite:** Dado usuário com `juridico.relatorio` e a empresa com os pacotes do Jurídico e do LinhaCuidado · Quando abre `/juridico/relatorio` · Então 200 e o item "Relatório" aparece no Jurídico. Sem a permissão, ou sem o pacote do Jurídico · Então 403 na tela e no CSV.
- **Teste:** `JuridicoRelatorioContratoTest` — `UC-JURREL-00`.
- **Status: 🧪**

## UC-JURREL-01 · Contagens por tipo × situação · `must`
- **Aceite:** Dado 7 casos de aposentadoria PcD abertos (novo ou em andamento), 5 encerrados deferidos e 2 negados, e um caso aberto em 2025 · Quando abre o relatório de 2026 · Então Abertos 7 e Total 14 na linha da aposentadoria PcD, o caso de 2025 não entra, e cada tipo do config tem uma linha. Encerrar um caso sem resultado, ou com resultado fora da lista · Então erro; reabrir apaga o resultado.
- **Teste:** `JuridicoRelatorioContratoTest` — `UC-JURREL-01`.
- **Status: 🧪**

## UC-JURREL-02 · Supressão de célula pequena · `must`
- **Aceite:** Dado a linha 7 · 5 · 2 · 0 · Então Negados = "menos de 5", Deferidos = "oculto" (complementar), Abertos = 7, zero publicado. Dado uma linha com um só caso · Então a célula e o total saem "menos de 5". Não existe total geral.
- **Teste:** `JuridicoRelatorioContratoTest` — `UC-JURREL-02`.
- **Status: 🧪**

## UC-JURREL-03 · Nada identificável · `must`
- **Aceite:** Dado um caso com prazo e anotação escritos pelo advogado · Quando abre o relatório e exporta o CSV · Então nem a página, nem o payload deferido, nem o CSV contêm o nome do associado, a descrição do prazo, a anotação, a OAB ou a data do caso; cada linha só tem tipo, rótulo, células e total.
- **Teste:** `JuridicoRelatorioContratoTest` — `UC-JURREL-03`.
- **Status: 🧪**

## UC-JURREL-04 · CSV registrado · `must`
- **Aceite:** Dado o relatório de 2026 · Quando exporta o CSV · Então as linhas são as da tela (mesmo array) e grava `relatorio_exportado` com quem exportou e só o ano. Abrir a tela não grava.
- **Teste:** `JuridicoRelatorioContratoTest` — `UC-JURREL-04`.
- **Status: 🧪**

## UC-JURREL-05 · Isolamento 98 × 99 · `must`
- **Aceite:** Dado 6 BPC deferidos na 99 · Quando a 98 abre o relatório · Então não os conta; a 99 vê os próprios 6 e não conta os da 98, na tela e no CSV.
- **Teste:** `JuridicoRelatorioContratoTest` — `UC-JURREL-05`.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Relatório por trimestre ou por ano de encerramento, se a associação pedir.

## Trilha do tempo
- 2026-12-04 · [CC] criado com a US-JURIDICO-008 (lote J1 da ADR 0461), trio carimbado por criar-tela.mjs. Refs: UI-0013 · ADR 0264 G-1/G-2.
