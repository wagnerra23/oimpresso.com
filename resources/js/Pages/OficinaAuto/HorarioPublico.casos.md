---
id: resources-js-pages-oficina-auto-horario-publico-casos
casos: Pedir horário (cliente) · /pedir-horario/{token}
irmaos: HorarioPublico.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso E material de treino.
owner: wagner
last_run: "2026-12-24"
related_us: [US-OFICINA-051]
related_cu: [CU-OFI-15]
---

# Casos de Uso & Aceite — Pedir horário (cliente)

> **Status:** ✅ passa (com prova no manifesto) · 🧪 teste cita o UC, sem veredito no manifesto · ⬜ não verificado · ❌ quebrou.

## UC-OHP-01 · O pedido espera a oficina
- **Aceite:** Dado o link de horário · Quando o cliente envia o pedido · Então ele aparece em Gestão, Automação, e a agenda não muda · E tocar duas vezes não repete o pedido.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/AutomacaoTest.php` + `tests/js/oficina-automacao.test.tsx`
- **Status: 🧪**

## UC-OHP-02 · Link trocado ou função desligada
- **Aceite:** Dado link trocado, vencido ou de empresa com a função desligada · Então responde 404 com a mesma mensagem.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/AutomacaoTest.php` + `tests/js/oficina-automacao.test.tsx`
- **Status: 🧪**
