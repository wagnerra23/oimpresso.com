---
id: resources-js-pages-oficina-auto-frota-publica-casos
casos: Página da frota (gestor) · /frota/{token}
irmaos: FrotaPublica.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso E material de treino.
owner: wagner
last_run: "2026-12-24"
related_us: [US-OFICINA-050]
related_cu: [CU-OFI-15]
---

# Casos de Uso & Aceite — Página da frota (gestor)

> **Status:** ✅ passa (com prova no manifesto) · 🧪 teste cita o UC, sem veredito no manifesto · ⬜ não verificado · ❌ quebrou.

## UC-OFR-01 · O link abre só a frota deste cliente
- **Aceite:** Dado o link da frota · Então abre sem login com os carros e as OS dele · E contrato parado, link trocado ou função desligada responde 404.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/TelasDosRecursosTest.php` + `Modules/OficinaAuto/Tests/Feature/Casos/GrandeFrotaTest.php`
- **Status: 🧪**

## UC-OFR-02 · Contestar e contar defeito
- **Aceite:** Quando contesta uma OS · Então ela aparece contestada e fica fora da fatura até a oficina responder · Quando conta um defeito · Então ele aparece em Gestão, Hoje.
- **Teste:** `tests/js/oficina-recursos.test.tsx` + `Modules/OficinaAuto/Tests/Feature/Casos/GrandeFrotaTest.php`
- **Status: 🧪**
