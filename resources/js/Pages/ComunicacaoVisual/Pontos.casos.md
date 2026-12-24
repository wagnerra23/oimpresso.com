---
id: resources-js-pages-comunicacao-visual-pontos-casos
casos: Pontos instalados · /comunicacao-visual/pontos
irmaos: Pontos.charter.md (lei) · Pontos.tsx (código)
tecnica: Caso de uso = o que a pessoa faz + critério de aceite verificável (Dado/Quando/Então)
por_que: placa sem número vira "aquela do corredor", e norma esquecida reprova a vistoria.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "2026-12-24 — nasce com a tela; veredito vem do CI do PR (Pest ComunicacaoVisual MySQL e vitest)."
---

# Casos de Uso & Aceite — Pontos instalados (`/comunicacao-visual/pontos`)

> **Âncora:** SPEC US-COMVIS-053. Só com a função "pontos_instalados" ligada.

| UC | Caso | Prioridade | Origem | Teste | Status |
|---|---|---|---|---|---|
| UC-CVPTO-01 | Número e lugar na planta | must | US-COMVIS-053 · lista de casos da comunicação visual | `PontosETerceirizadosContratoTest` | 🧪 |
| UC-CVPTO-02 | Acessibilidade e segurança antes de aprovar | must | US-COMVIS-053 · lista de casos da comunicação visual | `PontosETerceirizadosContratoTest` | 🧪 |
| UC-CVPTO-04 | Histórico, troca e o que quebra sempre | must | US-COMVIS-053 · lista de casos da comunicação visual | `PontosETerceirizadosContratoTest` | 🧪 |
| UC-CVPTO-05 | Etiquetas em PDF | should | US-COMVIS-053 · lista de casos da comunicação visual | `PontosETerceirizadosContratoTest` | 🧪 |
| UC-CVPTO-06 | Nada de outra empresa | must `[T0]` | US-COMVIS-053 · lista de casos da comunicação visual | `PontosETerceirizadosContratoTest` | 🧪 |
| UC-CVPTO-07 | Quem é só da rua não abre | must | US-COMVIS-053 · lista de casos da comunicação visual | `PontosETerceirizadosContratoTest` | 🧪 |

### UC-CVPTO-01 · Número e lugar na planta · `must`

**Quando** cadastro a placa **Então** ela ganha o número seguinte e eu a ponho na planta com um toque.
Teste: `PontosETerceirizadosContratoTest`.

Status: 🧪

### UC-CVPTO-02 · Acessibilidade e segurança antes de aprovar · `must`

**Dado** placa de sanitário sem braile ou rota de fuga sem material fotoluminescente **Quando** aprovo a lista **Então** é recusado, dizendo quais.
Teste: `PontosETerceirizadosContratoTest`.

Status: 🧪

### UC-CVPTO-04 · Histórico, troca e o que quebra sempre · `must`

**Então** cada ponto mostra o que já foi feito, a data de trocar e os que tiveram três chamados em doze meses.
Teste: `PontosETerceirizadosContratoTest`.

Status: 🧪

### UC-CVPTO-05 · Etiquetas em PDF · `should`

**Quando** peço **Então** sai uma etiqueta com QR por ponto.
Teste: `PontosETerceirizadosContratoTest`.

Status: 🧪

### UC-CVPTO-06 · Nada de outra empresa · `must` `[T0]`

**Quando** uso local, ponto ou OS da empresa 99 **Então** 404 ou recusa.
Teste: `PontosETerceirizadosContratoTest`.

Status: 🧪

### UC-CVPTO-07 · Quem é só da rua não abre · `must`

**Dado** só `comvis.campo` **Então** a tela recusa.
Teste: `PontosETerceirizadosContratoTest`.

Status: 🧪
