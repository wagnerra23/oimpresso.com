---
id: resources-js-pages-comunicacao-visual-rede-casos
casos: Rede de lojas · /comunicacao-visual/rede
irmaos: Rede.charter.md (lei) · Rede.tsx (código)
tecnica: Caso de uso = o que a pessoa faz + critério de aceite verificável (Dado/Quando/Então)
por_que: campanha espalhada em planilhas perde loja no caminho.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "2026-12-24 — nasce com a tela; veredito vem do CI do PR (Pest ComunicacaoVisual MySQL e vitest)."
---

# Casos de Uso & Aceite — Rede de lojas (`/comunicacao-visual/rede`)

> **Âncora:** SPEC US-COMVIS-073. Só com a função "rede_de_lojas" ligada.

| UC | Caso | Prioridade | Origem | Teste | Status |
|---|---|---|---|---|---|
| UC-CVRED-15 | Só com a função ligada | must | US-COMVIS-073 · lista de casos da comunicação visual | `RedeDeLojasContratoTest` | 🧪 |

### UC-CVRED-15 · Só com a função ligada · `must`

**Dado** a função desligada **Então** 404. Quem só vê a OS abre a lista e não muda nada.
Teste: `RedeDeLojasContratoTest`.

Status: 🧪
