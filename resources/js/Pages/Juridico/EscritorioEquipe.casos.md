---
id: pages-juridico-escritorioequipe-casos
casos: Jurídico · /juridico/escritorio/equipe
irmaos: EscritorioEquipe.charter.md (lei) · EscritorioEquipe.tsx (tela)
tecnica: Caso de uso = narrativa do escritório + critério de aceite verificável (Dado/Quando/Então)
por_que: dado de saúde do cliente de um escritório aparecendo para outro, ou rascunho de IA saindo numa peça, quebra sigilo profissional e LGPD.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "pendente — lane do Juridico (MySQL) do PR do lote J2"
related_us: [US-JURIDICO-020]
---

# Casos de Uso & Aceite — Jurídico · /juridico/escritorio/equipe

> **Âncora:** ADR 0468, SPEC US-JURIDICO-020, LOTE-J2.md. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## UC-ESCEQP-00 · Pessoas da empresa com acesso e OAB · `must`
- **Aceite:** Dado o advogado da 98 com OAB e o da 99 · Quando o gestor da 98 abre a equipe · Então vê o advogado da 98 com acesso ao Jurídico, OAB e papel sem `#`, a própria linha marcada como “você”, e ninguém da 99.
- **Teste:** `GestaoContratoTest` — `UC-ESCEQP-00`.
- **Status: 🧪**

## UC-ESCEQP-01 · Sem o Jurídico, sem casos · `must`
- **Aceite:** Dado um usuário da 98 sem `juridico.access` · Quando a equipe abre · Então ele aparece sem acesso e com zero casos.
- **Teste:** `GestaoContratoTest` — `UC-ESCEQP-01`.
- **Status: 🧪**

## UC-ESCEQP-02 · Sem user.view, 403 · `must`
- **Aceite:** Dado o advogado sem `user.view` · Quando abre a equipe, a auditoria ou a exportação · Então 403.
- **Teste:** `GestaoContratoTest` — `UC-ESCEQP-02`.
- **Status: 🧪**
