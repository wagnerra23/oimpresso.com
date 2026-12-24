---
id: resources-js-pages-comunicacao-visual-frota-casos
casos: Frota do cliente · /comunicacao-visual/frota
irmaos: Frota.charter.md (lei) · Frota.tsx (código)
tecnica: Caso de uso = o que a pessoa faz + critério de aceite verificável (Dado/Quando/Então)
por_que: cliente com 30 carros pergunta quantos faltam, e a resposta estava em 30 fichas.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "2026-12-24 — nasce com a tela; veredito vem do CI do PR (Pest ComunicacaoVisual MySQL e vitest)."
---

# Casos de Uso & Aceite — Frota do cliente (`/comunicacao-visual/frota`)

> **Âncora:** SPEC US-COMVIS-054. Só com a função "envelopamento" ligada.

| UC | Caso | Prioridade | Origem | Teste | Status |
|---|---|---|---|---|---|
| UC-CVATE-09 | A frota de um cliente | must | US-COMVIS-054 · lista de casos da comunicação visual | `AtencaoDoDiaContratoTest` · `tests/js/cv-rede-e-atencao.test.tsx` | 🧪 |

### UC-CVATE-09 · A frota de um cliente · `must`

**Dado** três veículos **Então** cada placa aparece com a data, a situação do serviço mais novo e as fotos.
Teste: `AtencaoDoDiaContratoTest` · `tests/js/cv-rede-e-atencao.test.tsx`.

Status: 🧪
