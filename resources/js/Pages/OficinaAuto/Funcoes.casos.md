---
id: resources-js-pages-oficina-auto-funcoes-casos
casos: Funções da oficina por empresa · /oficina-auto/funcoes
irmaos: Funcoes.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso E material de treino.
owner: wagner
last_run: "2026-12-24"
related_us: [US-OFICINA-050]
related_cu: [CU-OFI-15]
---

# Casos de Uso & Aceite — Funções da oficina por empresa

> **Status:** ✅ passa (com prova no manifesto) · 🧪 teste cita o UC, sem veredito no manifesto · ⬜ não verificado · ❌ quebrou.

## UC-OFE-01 · Só quem cuida da plataforma
- **Aceite:** Dado o dono ou o gerente da oficina · Quando abre a tela ou manda ligar · Então é recusado e nada muda.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/FuncoesPorEmpresaTest.php`
- **Status: 🧪**

## UC-OFE-02 · Liga na empresa escolhida
- **Aceite:** Quando liga ou desliga · Então muda só naquela empresa, vale na hora e fica registrado quem mudou, quando e o que era antes.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/FuncoesPorEmpresaTest.php` + `tests/js/oficina-funcoes.test.tsx`
- **Status: 🧪**

## UC-OFE-03 · Carro pronto sem pagar segura a Entrega
- **Aceite:** Dado um carro pronto com valor a receber · Então a função Entrega não liga e o motivo aparece · Quando recebe · Então ela pode ser ligada e o carro sai.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/FuncoesPorEmpresaTest.php`
- **Status: 🧪**

## UC-OFE-04 · Ninguém deixa de ver preço de surpresa
- **Aceite:** Dado alguém da oficina sem a permissão de ver valores · Então a função Equipe espera e diz quantas pessoas são.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/FuncoesPorEmpresaTest.php`
- **Status: 🧪**

## UC-OFE-05 · Falta de cadastro
- **Aceite:** Dado a empresa sem limite de IA, com uma unidade só ou sem local de estoque · Então as funções que dependem disso ficam desligadas, com o motivo.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/FuncoesPorEmpresaTest.php`
- **Status: 🧪**

## UC-OFE-06 · Só as oficinas na lista
- **Aceite:** Dado o superadmin, que passa em qualquer conferência de pacote · Então a lista traz só as empresas com a assinatura da oficina · Quando procura outra pelo nome ou número · Então ela aparece com o aviso de que está sem o pacote.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/FuncoesPorEmpresaTest.php`
- **Status: 🧪**
