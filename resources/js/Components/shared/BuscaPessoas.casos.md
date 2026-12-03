---
id: resources-js-components-shared-buscapessoas-casos
casos: Busca global de pessoas · (barra do topo e Ctrl/⌘+K no espaço da empresa)
irmaos: BuscaPessoas.tsx (componente) · app/Http/Controllers/Busca/BuscaPessoasController.php
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: quem tem dor e névoa mental acha a pessoa pelo pedaço que lembra: nome, CPF ou telefone.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "_pendente_ — veredito quando a lane verticais-pest e o e2e-gate publicarem o manifesto."
related_us: [US-CLIN-007, US-ASSOC-028]
---

# Casos de Uso & Aceite — Busca global de pessoas

> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-BUSCA-01 | acha por nome, CPF ou telefone e abre a ficha | must | `UsabilidadeU2ContratoTest (U2-02) · e2e/u2/usabilidade-u2.spec.ts (U2-02)` |
| UC-BUSCA-02 | a Recepção vai à agenda, nunca à ficha | must | `UsabilidadeU2ContratoTest (U2-02) · e2e/u2/usabilidade-u2.spec.ts (U2-02)` |
| UC-BUSCA-03 | não atravessa empresa | must | `UsabilidadeU2ContratoTest (U2-02)` |
| UC-BUSCA-04 | associação acha o associado e abre a ficha única | must | `UsabilidadeU2ContratoTest (U2-02)` |

---

## UC-BUSCA-01 · acha por nome, CPF ou telefone e abre a ficha · `must`
- **Aceite:** Dado um paciente com CPF e celular · Quando o profissional busca qualquer pedaço · Então o paciente aparece e leva à ficha, com só o final dos números.
- **Status: 🧪**

## UC-BUSCA-02 · a Recepção vai à agenda, nunca à ficha · `must`
- **Aceite:** Dado a Recepção · Quando acha o paciente · Então abre a agenda com ele escolhido; a ficha segue 403.
- **Status: 🧪**

## UC-BUSCA-03 · não atravessa empresa · `must`
- **Aceite:** Dado pessoas com o mesmo nome em outra empresa · Quando a clínica busca · Então só aparecem as dela; empresa fora de espaço não tem a busca.
- **Status: 🧪**

## UC-BUSCA-04 · associação acha o associado e abre a ficha única · `must`
- **Aceite:** Dado a diretoria com acesso · Quando busca · Então acha o associado; sem acesso, ninguém.
- **Status: 🧪**
