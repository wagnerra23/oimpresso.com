---
id: resources-js-pages-site-loginvivafibro-casos
casos: Entrada VivaFibro · /entrar/vivafibro
irmaos: LoginVivaFibro.charter.md (lei) · LoginVivaFibro.tsx (tela)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: a associação que vê a marca de outro sistema desconfia do produto que comprou.
owner: wagner
last_run: "2026-12-02"
last_run_ci: "_pendente_ — veredito quando a lane de Feature publicar o manifesto."
related_us: [US-ASSOC-017]
---

# Casos de Uso & Aceite — Entrada VivaFibro (`/entrar/vivafibro`)

> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-VFLOGIN-01 | a entrada abre com a marca e guarda a marca na sessão | must | `VivaFibroEntradaTest` |
| UC-VFLOGIN-02 | o Entrar do site leva à entrada VivaFibro | must | `VivaFibroEntradaTest` |

---

## UC-VFLOGIN-01 · Entro pela marca VivaFibro · `must`
- **Aceite:** Dado um visitante sem sessão · Quando abre `/entrar/vivafibro` · Então vê a tela `Site/LoginVivaFibro` e a sessão guarda `marca=vivafibro`.
- **Teste:** `VivaFibroEntradaTest` — `UC-VFLOGIN-01`.
- **Status: 🧪**

## UC-VFLOGIN-02 · O site leva à entrada certa · `must`
- **Aceite:** Dado o site vivafibro.com.br · Quando a pessoa clica em Entrar · Então vai para `/entrar/vivafibro`, nunca para o login do oimpresso.
- **Teste:** `VivaFibroEntradaTest` — `UC-VFLOGIN-02`.
- **Status: 🧪**
