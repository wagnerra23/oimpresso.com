---
id: resources-js-pages-oficina-auto-gestao-casos
casos: Gestão da oficina · /oficina-auto/gestao
irmaos: Gestao.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso E material de treino.
owner: wagner
last_run: "2026-12-24"
related_us: [US-OFICINA-050]
related_cu: [CU-OFI-15]
---

# Casos de Uso & Aceite — Gestão da oficina

> **Status:** ✅ passa (com prova no manifesto) · 🧪 teste cita o UC, sem veredito no manifesto · ⬜ não verificado · ❌ quebrou.

## UC-OGE-01 · Sem função ligada, nada muda
- **Aceite:** Dado a empresa sem função ligada · Então a rota responde 404, a aba não aparece no menu e a OS, a Agenda e a Nova OS recebem o mesmo de antes.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/TelasDosRecursosTest.php`
- **Status: 🧪**

## UC-OGE-02 · Só as partes ligadas
- **Aceite:** Dado algumas funções ligadas · Então a tela mostra só as partes delas, e os números e ajustes só a quem pode.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/TelasDosRecursosTest.php` + `tests/js/oficina-recursos.test.tsx`
- **Status: 🧪**

## UC-OGE-03 · A busca não sai da empresa
- **Aceite:** Quando procura pessoa, fornecedor, peça ou compra · Então só acha o que é da própria empresa.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/TelasDosRecursosTest.php`
- **Status: 🧪**

## UC-OGE-04 · Turno, contrato e ajuste são do gerente
- **Aceite:** Dado quem não é gerente · Então não vê nem muda turnos, contratos e ajustes.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/TelasDosRecursosTest.php`
- **Status: 🧪**

## UC-OGE-05 · Quem não vê preço não apaga preço
- **Aceite:** Dado quem não pode ver valores · Quando edita um item · Então o preço dele continua o mesmo.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/TelasDosRecursosTest.php`
- **Status: 🧪**

## UC-OGE-06 · Nomes no lugar de números
- **Aceite:** Então a OS diz quem está com o serviço e os planos do carro pelo nome.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/TelasDosRecursosTest.php`
- **Status: 🧪**

## UC-OGE-07 · Parte que não carrega
- **Aceite:** Quando a leitura falha · Então a parte diz por quê e deixa tentar de novo, sem derrubar as outras.
- **Teste:** `tests/js/oficina-recursos.test.tsx`
- **Status: 🧪**

## UC-OGE-08 · Montar um serviço pronto
- **Aceite:** Quando monta peças e mão de obra · Então vê o total e o serviço pode ser lançado numa OS de uma vez.
- **Teste:** `tests/js/oficina-recursos.test.tsx` + `Modules/OficinaAuto/Tests/Feature/Casos/PequenaOrcamentoTest.php`
- **Status: 🧪**
