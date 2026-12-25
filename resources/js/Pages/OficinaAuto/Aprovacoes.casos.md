---
id: resources-js-pages-oficina-auto-aprovacoes-casos
casos: Aprovações da oficina · /oficina-auto/aprovacoes
irmaos: Aprovacoes.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso E material de treino.
owner: wagner
last_run: "2026-12-25"
related_us: [US-OFICINA-041]
related_cu: [CU-OFI-13, CU-OFI-15]
---

# Casos de Uso & Aceite — Aprovações da oficina

> **Status:** ✅ passa (com prova no manifesto) · 🧪 teste cita o UC, sem veredito no manifesto · ⬜ não verificado · ❌ quebrou.
> A tela nasce neste PR: o veredito do Pest e do navegador é da lane.
> A resposta do cliente, pelo link, tem os casos dela em `AprovacaoPublica.casos.md` (UC-OAP).

## UC-OAS-01 · Ver quem ainda não respondeu
- **Persona:** balcão da oficina, começando o dia.
- **Aceite:** Dado OS com o orçamento enviado · Então vê uma linha por OS, do envio mais antigo para o mais novo, com "Enviado hoje", "Esperando há N dias", "Aprovado", "Recusado" ou "Link ainda não enviado" · E OS que já está em serviço, entregue ou cancelada não aparece. · E carro com placa e sem marca nem modelo aparece como "Veículo", nunca como "Sem veículo".
- **Teste:** `Modules/OficinaAuto/Tests/Feature/AprovacoesDaOficinaTest.php` + `tests/js/oficina-aprovacoes.test.tsx` + `tests/Browser/OficinaAuto/OficinaAutoTelasBrowserTest.php`
- **Status: 🧪**

## UC-OAS-02 · Saber quanto está parado
- **Aceite:** Então o número no topo é a soma só dos orçamentos enviados e sem resposta: aprovado, recusado, não enviado e item excluído ficam de fora · E o total de cada linha é o mesmo da OS.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/AprovacoesDaOficinaTest.php` + `tests/js/oficina-aprovacoes.test.tsx`
- **Status: 🧪**

## UC-OAS-03 · Enviar o orçamento que falta
- **Aceite:** Dado uma OS em diagnóstico sem envio · Então vê se está pronta ou quantos itens faltam · Quando falta item, o botão abre a OS · Quando está pronta e confirma o envio · Então a OS muda de etapa e o link sai para o cliente · E se o servidor recusar a etapa, o link não sai.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/AprovacoesDaOficinaTest.php` + `tests/js/oficina-aprovacoes.test.tsx`
- **Status: 🧪**

## UC-OAS-04 · Cobrar a resposta
- **Aceite:** Quando reenvia o link · Então o pedido sai uma vez e o botão trava · E se o servidor diz que o link não saiu, a tela não diz que saiu · E a linha avisa quando o link venceu (7 dias) ou quando o cliente não tem telefone.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/AprovacoesDaOficinaTest.php` + `tests/js/oficina-aprovacoes.test.tsx`
- **Status: 🧪**

## UC-OAS-05 · Só mexe quem pode
- **Aceite:** Dado quem só consulta OS · Então vê a lista e abre a OS, sem botão de enviar nem de avançar · E quem não vê OS recebe 403.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/AprovacoesDaOficinaTest.php` + `tests/js/oficina-aprovacoes.test.tsx`
- **Status: 🧪**

## UC-OAS-06 · Uma oficina não vê a outra
- **Aceite:** Dado orçamento esperando resposta em outra empresa · Então ele não aparece nas listas nem entra na soma.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/AprovacoesDaOficinaTest.php`
- **Status: 🧪**

## UC-OAS-07 · Lista grande abre no mesmo tempo
- **Aceite:** Dado mais OS na lista · Então o número de consultas ao banco é o mesmo.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/AprovacoesDaOficinaTest.php`
- **Status: 🧪**

## UC-OAS-08 · Seguir depois da resposta
- **Aceite:** Quando o cliente aprovou e a pessoa confirma "Separar peças" · Então a OS vai para Aguardando peças · E a recusada abre a OS para rever o orçamento.
- **Teste:** `tests/js/oficina-aprovacoes.test.tsx`
- **Status: 🧪**
