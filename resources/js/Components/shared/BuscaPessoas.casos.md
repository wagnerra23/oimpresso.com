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
- **Aceite:** Dado um paciente com CPF e celular · Quando o profissional busca pelo nome, pelos 4 últimos dígitos do celular (exatamente 4), pelo celular completo (10 a 13 dígitos) ou pelo CPF completo · Então o paciente aparece e leva à ficha, com só o final dos números. Nenhum tamanho intermediário compara (5 a 9 dígitos, CPF pela metade), e só as buscas com número que compara contam no limite por minuto (a busca e a lista de pacientes dividem o limite) — ninguém reconstrói um número por tentativas, e digitar não gasta a cota.
- **Status: 🧪**

## UC-BUSCA-02 · a Recepção vai à agenda, nunca à ficha · `must`
- **Aceite:** Dado a Recepção · Quando acha o paciente · Então abre a agenda com ele escolhido; a ficha segue 403. Sem o pacote da clínica (o mesmo portão das telas), a busca não acha ninguém; e as listas de contatos do ERP (`/contacts`, `/cliente`, `/check-mobile`…) respondem 404 no espaço, também por XHR. No ERP, o `/check-mobile` exige quem cadastra/edita contato (`customer.create`/`update`, `supplier.create`/`update` ou `customer.view_own`/`supplier.view_own`, senão 403 — e a tela segue o envio em qualquer erro, a conferência é aviso), só acha pelo celular completo, comparado pelo número nacional sem o DDI 55 (sufixo curto não acha) e só diz os nomes a quem tem `customer.view`/`supplier.view` (ADR 0481, emenda da 0479 D4).
- **Status: 🧪**

## UC-BUSCA-03 · não atravessa empresa · `must`
- **Aceite:** Dado pessoas em outras empresas (a associação 98 e o ERP 99, com nomes próprios) · Quando a clínica busca por nome ou número · Então nenhuma delas aparece e todo id devolvido é da clínica; empresa fora de espaço não tem a busca.
- **Status: 🧪**

## UC-BUSCA-04 · associação acha o associado e abre a ficha única · `must`
- **Aceite:** Dado a diretoria com acesso · Quando busca · Então acha o associado; sem acesso, ninguém.
- **Status: 🧪**
