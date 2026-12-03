---
id: pages-juridico-escritorioauditoria-casos
casos: Jurídico · /juridico/escritorio/auditoria
irmaos: EscritorioAuditoria.charter.md (lei) · EscritorioAuditoria.tsx (tela)
tecnica: Caso de uso = narrativa do escritório + critério de aceite verificável (Dado/Quando/Então)
por_que: dado de saúde do cliente de um escritório aparecendo para outro, ou rascunho de IA saindo numa peça, quebra sigilo profissional e LGPD.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "pendente — lane do Juridico (MySQL) do PR do lote J2"
related_us: [US-JURIDICO-021]
---

# Casos de Uso & Aceite — Jurídico · /juridico/escritorio/auditoria

> **Âncora:** ADR 0468, SPEC US-JURIDICO-021, LOTE-J2.md. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## UC-ESCAUD-00 · Registro da empresa, nunca o da 99 · `must`
- **Aceite:** Dado um acesso a prova num caso da 98 e outro num caso da 99 · Quando o gestor da 98 abre a auditoria · Então vê o da 98 com a ação “Abriu a prova” e o detalhe “Prova #7”, e não vê o da 99.
- **Teste:** `GestaoContratoTest` — `UC-ESCAUD-00`.
- **Status: 🧪**

## UC-ESCAUD-01 · Filtro Exportações · `must`
- **Aceite:** Dado uma exportação de dossiê e uma visita ao caso · Quando filtra por Exportações · Então só a exportação aparece, com versão e páginas no detalhe.
- **Teste:** `GestaoContratoTest` — `UC-ESCAUD-01`.
- **Status: 🧪**

## UC-ESCAUD-02 · Exportar o registro · `must`
- **Aceite:** Dado um acesso registrado · Quando o gestor exporta · Então recebe o CSV com o cabeçalho e a linha, e a exportação fica no registro com quem exportou.
- **Teste:** `GestaoContratoTest` — `UC-ESCAUD-02`.
- **Status: 🧪**

## UC-ESCAUD-03 · Registro só se inclui · `must`
- **Aceite:** Dado um registro · Quando alguém tenta mudar ou apagar · Então é recusado.
- **Teste:** `GestaoContratoTest` — `UC-ESCAUD-03`.
- **Status: 🧪**
