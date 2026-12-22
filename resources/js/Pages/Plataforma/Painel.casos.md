---
id: resources-js-pages-plataforma-painel-casos
casos: Painel da plataforma · /plataforma
irmaos: Painel.charter.md (lei) · Painel.tsx (tela)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: o Wagner olha a plataforma sem tocar dado de paciente.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "_pendente_ — veredito quando a lane verticais-pest e o e2e-gate publicarem o manifesto."
related_us: [US-SUPER-013]
---

# Casos de Uso & Aceite — Painel da plataforma

> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-PLAHUB-01 | só o superadmin, 6 abas, só números | must | `UsabilidadeU2ContratoTest (U2-01) · e2e/u2/usabilidade-u2.spec.ts (U2-01)` |
| UC-PLAHUB-02 | o código só conta | must | `UsabilidadeU2ContratoTest (U2-01)` |
| UC-PLAHUB-03 | acessível nos dois temas | should | `e2e/u2/usabilidade-u2.spec.ts (U2-07)` |
| UC-PLAHUB-04 | a operadora fica fora de todos os números | must | `UsabilidadeU2ContratoTest (U2-01)` |

---

## UC-PLAHUB-01 · só o superadmin, 6 abas, só números · `must`
- **Aceite:** Dado o superadmin · Quando abre a plataforma · Então vê as 6 abas e números; outro usuário recebe 403.
- **Status: 🧪**

## UC-PLAHUB-02 · o código só conta · `must`
- **Aceite:** Dado o serviço do painel · Quando lido · Então não toca coluna de pessoa, contato ou dado clínico.
- **Status: 🧪**

## UC-PLAHUB-03 · acessível nos dois temas · `should`
- **Aceite:** Dado as telas da plataforma · Quando o axe roda no tema claro e no escuro · Então não há violação séria.
- **Status: 🧪**

## UC-PLAHUB-04 · a operadora fica fora de todos os números · `must`
- **Aceite:** Dado um associado, atendimento, consulta ou convite cadastrado na empresa operadora · Quando o superadmin abre o Painel · Então nenhum número o conta (empresas, uso e semanas), e o dos clientes segue contado.
- **Origem:** 2026-12-22, [W]: o Painel mostrava 0 associações e 1 associado ativo, que era da operadora.
- **Status: 🧪**
