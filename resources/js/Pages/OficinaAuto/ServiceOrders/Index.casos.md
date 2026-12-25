---
id: resources-js-pages-oficina-auto-service-orders-index-casos
casos: Ordens de serviço da oficina · /oficina-auto/ordens-servico
irmaos: Index.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso E material de treino.
owner: wagner
last_run: "2026-12-22"
related_us: [US-OFICINA-004]
related_cu: [CU-OFI-05, CU-OFI-14, CU-OFI-15]
---

# Casos de Uso & Aceite — Ordens de serviço

> **Status:** ✅ passa (com prova no manifesto) · 🧪 teste cita o UC, sem veredito no manifesto · ⬜ não verificado · ❌ quebrou.
> A tela nasce neste PR: o veredito do Pest e do navegador é da lane.

## UC-OOS-01 · Ver as OS por situação
- **Persona:** balcão da oficina, procurando uma OS que já saiu do Pátio.
- **Aceite:** Dado OS em etapas diferentes · Quando escolhe Abertas, Atrasadas, Entregues ou Todas · Então vê só as OS daquela situação, e o número ao lado do nome é o mesmo da lista · E OS cancelada aparece só em Todas.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/ListaDeOrdensTest.php` + `tests/js/oficina-ordens.test.tsx`
- **Status: 🧪**

## UC-OOS-02 · Achar uma OS
- **Aceite:** Quando digita placa, veículo, cliente, serviço ou número (com ou sem #) · Então a lista mostra só as OS que casam, dentro da situação escolhida, a partir da página 1.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/ListaDeOrdensTest.php` + `tests/js/oficina-ordens.test.tsx`
- **Status: 🧪**

## UC-OOS-03 · Saber quanto somam
- **Aceite:** Dado um filtro com mais de uma página · Então o rodapé traz a quantidade e a soma de todas as OS do filtro, igual à soma do total de cada OS · E item excluído não conta · E OS aberta sem item mostra "a orçar", e retorno em garantia, que tem item e soma zero, mostra o zero.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/ListaDeOrdensTest.php` + `tests/js/oficina-ordens.test.tsx`
- **Status: 🧪**

## UC-OOS-04 · Cobrar o que está pronto
- **Aceite:** Quando escolhe A receber · Então vê só as OS prontas para retirar com valor em aberto no Financeiro · E quem não tem permissão de contas a receber não vê a opção.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/ListaDeOrdensTest.php` + `tests/js/oficina-ordens.test.tsx`
- **Status: 🧪**

## UC-OOS-05 · Uma oficina não vê a outra
- **Aceite:** Dado OS com o mesmo texto em duas empresas · Então a lista, a contagem e o total trazem só os da empresa da sessão, mesmo buscando pelo número da outra.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/ListaDeOrdensTest.php`
- **Status: 🧪**

## UC-OOS-06 · Lista grande abre no mesmo tempo
- **Aceite:** Dado mais OS na página · Então o número de consultas ao banco é o mesmo.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/ListaDeOrdensTest.php`
- **Status: 🧪**

## UC-OOS-07 · Abrir a OS
- **Aceite:** Quando clica na linha ou no número (também pelo teclado) · Então a OS abre na gaveta, sem sair da lista · E a OS entregue mostra a data de saída, nunca "Atrasada".
- **Teste:** `tests/js/oficina-ordens.test.tsx` + `tests/Browser/OficinaAuto/OficinaAutoTelasBrowserTest.php`
- **Status: 🧪**
