---
id: resources-js-pages-site-loginvivafibro-casos
casos: Entrada VivaFibro · /entrar/vivafibro
irmaos: LoginVivaFibro.charter.md (lei) · LoginVivaFibro.tsx (tela)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: a associação que vê a marca de outro sistema desconfia do produto que comprou.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "_pendente_ — veredito quando a lane de Feature publicar o manifesto."
related_us: [US-ASSOC-017]
---

# Casos de Uso & Aceite — Entrada VivaFibro (`/entrar/vivafibro`)

> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-VFLOG-01 | a entrada abre com a marca e guarda a marca na sessão | must | `VivaFibroEntradaTest` |
| UC-VFLOG-02 | o Entrar do site leva ao sistema em app.vivafibro.com.br | must | `VivaFibroEntradaTest` |
| UC-VFLOG-03 | em app.vivafibro.com.br o /login abre com a marca, mesmo sem sessão | must | `VivaFibroEntradaTest` |
| UC-VFLOG-04 | app.vivafibro.com.br abre direto o sistema, sem vitrine | should | `VivaFibroEntradaTest` |
| UC-VFLOG-05 | em app.vivafibro.com.br os links ficam no próprio endereço | must | `VivaFibroEntradaTest` |

---

## UC-VFLOG-01 · Entro pela marca VivaFibro · `must`
- **Aceite:** Dado um visitante sem sessão · Quando abre `/entrar/vivafibro` · Então vê a tela `Site/LoginVivaFibro` e a sessão guarda `marca=vivafibro`.
- **Teste:** `VivaFibroEntradaTest` — `UC-VFLOG-01`.
- **Status: 🧪**

## UC-VFLOG-02 · O site leva à entrada certa · `must`
- **Aceite:** Dado o site vivafibro.com.br · Quando a pessoa clica em Entrar (topo ou menu do celular) · Então vai para `https://app.vivafibro.com.br/login`, nunca para oimpresso.com. _(Até 2026-12-08 ia para `oimpresso.com/entrar/vivafibro`; o endereço segue funcionando.)_
- **Teste:** `VivaFibroEntradaTest` — `UC-VFLOG-02`.
- **Status: 🧪**

## UC-VFLOG-03 · Saio e volto com a marca · `must`
- **Aceite:** Dado um visitante sem sessão (como quem acabou de sair, porque o logout limpa a sessão) · Quando abre `https://app.vivafibro.com.br/login` · Então vê `Site/LoginVivaFibro` com a marca VivaFibro; em `oimpresso.com/login` segue o login do sistema.
- **Teste:** `VivaFibroEntradaTest` — `UC-VFLOG-03`.
- **Status: 🧪**

## UC-VFLOG-04 · O endereço do sistema não tem vitrine · `should`
- **Aceite:** Dado um visitante sem sessão · Quando abre `https://app.vivafibro.com.br/` · Então vai para `/login` (a vitrine é o vivafibro.com.br).
- **Teste:** `VivaFibroEntradaTest` — `UC-VFLOG-04`.
- **Status: 🧪**

## UC-VFLOG-05 · Depois de entrar continuo em app.vivafibro.com.br · `must`
- **Aceite:** Dada uma requisição em `app.vivafibro.com.br` · Quando o sistema monta links, assets e redirects · Então a raiz é `https://app.vivafibro.com.br`, não `oimpresso.com`. Os módulos não mudam por endereço: vêm do pacote da empresa.
- **Teste:** `VivaFibroEntradaTest` — `UC-VFLOG-05`.
- **Status: 🧪**
