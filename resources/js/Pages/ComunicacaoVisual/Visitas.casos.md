---
id: resources-js-pages-comunicacao-visual-visitas-casos
casos: Visitas técnicas · /comunicacao-visual/visitas
irmaos: Visitas.charter.md (lei) · Visitas.tsx (código)
tecnica: Caso de uso = o que a pessoa faz + critério de aceite verificável (Dado/Quando/Então)
por_que: visita que ninguém marcou direito vira viagem perdida, e visita feita sem orçamento é venda esquecida.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "2026-12-24 — nasce com a tela; veredito vem do CI do PR (Pest ComunicacaoVisual MySQL e vitest)."
---

# Casos de Uso & Aceite — Visitas técnicas (`/comunicacao-visual/visitas`)

> **Âncora:** SPEC US-COMVIS-062. Só com a função "visitas" ligada.

| UC | Caso | Prioridade | Origem | Teste | Status |
|---|---|---|---|---|---|
| UC-CVVIS-01 | Marcar visita com dia, hora e endereço | must | US-COMVIS-062 · lista de casos da comunicação visual | `VisitaTecnicaContratoTest` | 🧪 |
| UC-CVVIS-02 | O técnico não fica em dois lugares | must | US-COMVIS-062 · lista de casos da comunicação visual | `VisitaTecnicaContratoTest` | 🧪 |
| UC-CVVIS-03 | Cliente ausente | must | US-COMVIS-062 · lista de casos da comunicação visual | `VisitaTecnicaContratoTest` | 🧪 |
| UC-CVVIS-11 | Visita feita e sem orçamento | must | US-COMVIS-062 · lista de casos da comunicação visual | `VisitaTecnicaContratoTest` | 🧪 |
| UC-CVVIS-17 | A semana por dia | should | US-COMVIS-062 · lista de casos da comunicação visual | `tests/js/cv-visita-e-rua.test.tsx` | 🧪 |

### UC-CVVIS-01 · Marcar visita com dia, hora e endereço · `must`

**Dado** a função desligada **Quando** abro a rota **Então** 404. Ligada, a visita nasce com o endereço do cadastro do cliente e aparece na semana.
Teste: `VisitaTecnicaContratoTest`.

Status: 🧪

### UC-CVVIS-02 · O técnico não fica em dois lugares · `must`

**Dado** uma visita das 9h às 10h **Quando** marco outra visita ou uma instalação da mesma pessoa às 9h30 **Então** a recusa diz com quem e quando; horário encostado passa.
Teste: `VisitaTecnicaContratoTest`.

Status: 🧪

### UC-CVVIS-03 · Cliente ausente · `must`

**Quando** o técnico marca que não deu **Então** pede o motivo, guarda no histórico e a visita volta para remarcar.
Teste: `VisitaTecnicaContratoTest`.

Status: 🧪

### UC-CVVIS-11 · Visita feita e sem orçamento · `must`

**Dado** uma visita feita **Quando** ninguém fez o orçamento **Então** ela aparece na lista do que está parado, e some quando vira orçamento.
Teste: `VisitaTecnicaContratoTest`.

Status: 🧪

### UC-CVVIS-17 · A semana por dia · `should`

**Quando** abro a semana **Então** as visitas vêm agrupadas por dia e o que está parado fica em cima.
Teste: `tests/js/cv-visita-e-rua.test.tsx`.

Status: 🧪

## Depois do percurso de 24/12

### UC-CVVIS-25 · O dia sugerido é um dia que se pode marcar · `must`

**Dada** a semana de hoje aberta **Quando** marco uma visita **Então** o dia começa em hoje, não na segunda que já passou; noutra semana à frente, começa na segunda dela.
Teste: `tests/js/cv-rua-consertos.test.tsx`.

Status: 🧪
