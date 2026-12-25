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

## UC-OGE-09 · Mensagem pronta, envio da pessoa
- **Aceite:** Dado orçamento parado, carro pronto, agenda de amanhã, serviço recusado ou manutenção chegando · Então o texto aparece pronto, sem quem pediu para não receber · E nada é enviado pelo sistema · Quando marca que enviou ou dispensa · Então sai da lista.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/AutomacaoTest.php` + `tests/js/oficina-automacao.test.tsx`
- **Status: 🧪**

## UC-OGE-10 · O dia, o que fugiu do normal e o que volta
- **Aceite:** Então mostra só o que tem alguém esperando, as OS com tempo, custo ou margem fora do normal, a manutenção prevista e o defeito que se repete · E dinheiro só a quem pode ver.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/AutomacaoTest.php`
- **Status: 🧪**

## UC-OGE-11 · Horário livre e pedido de horário
- **Aceite:** Quando aceita um pedido · Então escolhe entre horários que respeitam turno, box e agenda, ou outro · E placa sem cadastro pede o cadastro antes.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/AutomacaoTest.php` + `tests/js/oficina-automacao.test.tsx`
- **Status: 🧪**

## UC-OGE-12 · Perguntar sobre as OS
- **Aceite:** Quando pergunta em linguagem comum · Então vê como a pergunta foi entendida e a lista vem da consulta da própria empresa, não da IA.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/AssistenteIaTest.php` + `tests/js/oficina-automacao.test.tsx`
- **Status: 🧪**

## UC-OGE-13 · Resumo do mês da frota
- **Aceite:** Então a IA escreve a partir dos gastos reais, sem receber placa nem cliente, e número que não estava nos dados vem apontado.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/AssistenteIaTest.php` + `tests/js/oficina-automacao.test.tsx`
- **Status: 🧪**

## UC-OGE-14 · Km e horas da frota, da planilha ou do rastreador
- **Aceite:** Quando cola as linhas da planilha do cliente, ou o sistema dele manda no endereço assinado · Então a manutenção vencida é refeita com esses números · E linha com placa de outro cliente, número errado ou fora de ordem fica de fora, dizendo qual.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/GrandeFrotaTest.php` + `tests/js/oficina-recursos.test.tsx`
- **Status: 🧪**

## UC-OGE-15 · Serviço pronto e planos de manutenção à vista
- **Aceite:** Dado um serviço pronto com peça · Então a busca da peça tem espaço próprio ao lado do tipo e da lixeira, e traz o preço · E a Frota lista todos os planos de manutenção, os vencidos primeiro, com o intervalo de cada um e a opção de tirar da lista.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/PercursoDaDemonstracaoTest.php` + `tests/js/oficina-percurso-demonstracao.test.tsx`
- **Status: 🧪**
