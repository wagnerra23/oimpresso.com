---
id: resources-js-pages-comunicacao-visual-extra-publico-casos
casos: Serviço a mais, na página do cliente · /extra-cv/{token}
irmaos: ExtraPublico.charter.md (lei) · ExtraPublico.tsx (código)
tecnica: Caso de uso = o que a pessoa faz + critério de aceite verificável (Dado/Quando/Então)
por_que: serviço feito sem o sim por escrito é serviço que não se cobra.
owner: wagner
last_run: "2026-12-30"
last_run_ci: "2026-12-24 — nasce com a tela; veredito vem do CI do PR (Pest ComunicacaoVisual MySQL e vitest)."
---

# Casos de Uso & Aceite — Serviço a mais, na página do cliente (`/extra-cv/{token}`)

> **Âncora:** SPEC US-COMVIS-065. A empresa vem do token; a página não mostra nada de outra OS.

| UC | Caso | Prioridade | Origem | Teste | Status |
|---|---|---|---|---|---|
| UC-CVRUA-11 | Serviço a mais só com o sim | must `[V0]` | US-COMVIS-065 · lista de casos da comunicação visual | `EquipeDeRuaContratoTest` | 🧪 |
| UC-CVRUA-17 | Só responde com o nome | must | US-COMVIS-065 · lista de casos da comunicação visual | `tests/js/cv-visita-e-rua.test.tsx` | 🧪 |
| UC-CVRUA-35 | Função desligada, o link não abre nem aceita resposta | must `[T0]` | US-COMVIS-065 · pedido do [W] em 2026-12-30 | `EquipeDeRuaContratoTest` | 🧪 |

### UC-CVRUA-11 · Serviço a mais só com o sim · `must` `[V0]`

**Dado** um serviço pedido no local **Quando** o cliente recusa ou não responde **Então** nada é cobrado; aceito, entra na venda da OS como serviço, uma vez só.
Teste: `EquipeDeRuaContratoTest`.

Status: 🧪

### UC-CVRUA-17 · Só responde com o nome · `must`

**Quando** o cliente abre o link **Então** o botão só libera com o nome; respondido ou vencido, não há botão.
Teste: `tests/js/cv-visita-e-rua.test.tsx`.

Status: 🧪

### UC-CVRUA-35 · Função desligada, o link não abre nem aceita resposta · `must` `[T0]`

**Dado** um link de serviço a mais já enviado e a função "Serviço a mais no local" desligada na empresa do pedido **Quando** o cliente abre o link ou manda o sim **Então** a página responde 404 e nada é gravado nem cobrado, mesmo com a função ligada em outra empresa. Ligada de novo dentro das 48 horas, o mesmo link volta a valer. O que o cliente já tinha aceitado continua na cobrança da OS. Com a função ligada nada muda.
Teste: `EquipeDeRuaContratoTest`.

Status: 🧪
