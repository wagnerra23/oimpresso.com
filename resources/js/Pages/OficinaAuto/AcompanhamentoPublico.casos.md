---
id: resources-js-pages-oficina-auto-acompanhamento-publico-casos
casos: Acompanhar a OS (cliente) · /acompanhar-os/{token}
irmaos: AcompanhamentoPublico.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso E material de treino.
owner: wagner
last_run: "2026-12-24"
related_us: [US-OFICINA-050]
related_cu: [CU-OFI-15]
---

# Casos de Uso & Aceite — Acompanhar a OS (cliente)

> **Status:** ✅ passa (com prova no manifesto) · 🧪 teste cita o UC, sem veredito no manifesto · ⬜ não verificado · ❌ quebrou.

## UC-OAC-01 · O link abre a página, e só a desta OS
- **Aceite:** Dado o link da OS · Então abre sem login e sem valor · E link trocado, vencido ou de empresa com a função desligada responde 404, com a mesma mensagem.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/TelasDosRecursosTest.php`
- **Status: 🧪**

## UC-OAC-02 · Etapa, previsão e pronto
- **Aceite:** Então mostra a etapa atual, as feitas e a previsão · E, concluída, diz que está pronto para retirar.
- **Teste:** `tests/js/oficina-recursos.test.tsx`
- **Status: 🧪**
