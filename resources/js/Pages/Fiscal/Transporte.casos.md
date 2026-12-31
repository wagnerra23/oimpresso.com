---
casos: Fiscal/Transporte — MDF-e, CT-e e frete contratado (desligados por empresa)
irmaos: Transporte.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — o contrato de teste nasce junto com a tela, não depois.
owner: wagner
last_run: "2026-12-31"
related_us: [US-FISCAL-029]
---

# Casos de Uso & Aceite — Fiscal/Transporte

> **Status:** ✅ passa · 🧪 teste cita o UC e passa · ⬜ não verificado · ❌ quebrou.
> Regra das notas e dos rascunhos: `Modules/NfeBrasil/Tests/Feature/TransporteRascunhoTest.php` (UC-FTX-01..04).
> Tela: `Modules/Fiscal/Tests/Feature/TransporteControllerTest.php` (UC-FTX-10..15). MySQL, tenant 98, vizinho 99.
> Transmissão: `Modules/NfeBrasil/Tests/Feature/TransporteEmissaoTest.php` (UC-FTX-20..28, montagem, assinatura e XSD
> oficial de verdade, SEFAZ simulada), `Modules/Fiscal/Tests/Feature/TransporteTransmitirTest.php` (UC-FTX-29..31) e
> `tests/js/fiscal-transporte-acoes.test.tsx` (UC-FTX-32).

---

## UC-FTX-01 · Só entram as NF-e que pedem MDF-e
- **Persona:** quem expede a entrega da gráfica (US-COMVIS-016).
- **Aceite:** Dado NF-e da empresa · Quando lista as candidatas · Então só aparecem modelo 55 autorizadas nos
  últimos 30 dias, com destino fora do município de saída e sem MDF-e aberto; a NF-e de outra empresa nunca aparece.
- **Status: 🧪**

## UC-FTX-02 · MDF-e nasce em rascunho e prende as notas
- **Aceite:** Dado uma nota candidata · Quando grava o MDF-e · Então ele fica em rascunho, sem número, e a nota sai
  da lista de candidatas; cancelado, ela volta.
- **Status: 🧪**

## UC-FTX-03 · Nota alheia ou já presa não entra
- **Aceite:** Dado nota de outra empresa, ou já em MDF-e aberto, ou nenhuma nota · Quando grava · Então erro e nada é gravado.
- **Status: 🧪**

## UC-FTX-04 · CT-e só com contatos da empresa
- **Aceite:** Dado remetente e destinatário da empresa · Quando grava o CT-e · Então fica em rascunho, sem número;
  com contato de outra empresa, erro.
- **Status: 🧪**

## UC-FTX-10 · Flag desligada esconde a tela
- **Aceite:** Dado a flag `useV2FiscalTransporte` desligada para a empresa · Quando abre `/fiscal/transporte` ou grava · Então 404.
- **Regressão que defende:** documento de transporte aparecendo antes de a empresa ser ligada.
- **Status: 🧪**

## UC-FTX-11 · Sem permissão não entra nem grava
- **Aceite:** Sem `fiscal.access` · 403 na tela. Com `fiscal.access` e sem `fiscal.nfe.acoes` · 403 ao gravar e nada gravado.
- **Status: 🧪**

## UC-FTX-12 · A tela lista só a empresa da sessão
- **Aceite:** Dado nota na empresa 98 e na 99 · Quando a 98 abre a tela (mesmo com `business_id=99` na query) · Então
  as listas vêm adiadas e só com a 98.
- **Status: 🧪**

## UC-FTX-13 · Gravar o MDF-e pela tela
- **Aceite:** Dado nota candidata · Quando envia o formulário (com `business_id` de outra empresa no corpo) · Então o
  rascunho é gravado na empresa da sessão com a nota.
- **Status: 🧪**

## UC-FTX-14 · Formulário do MDF-e recusa o que não serve
- **Aceite:** nota de outra empresa, placa fora do padrão ou peso com vírgula · erro no campo e nada gravado.
- **Status: 🧪**

## UC-FTX-15 · Gravar o CT-e pela tela
- **Aceite:** contatos da empresa · rascunho com o valor digitado (`1500.00`); destinatário de outra empresa · erro.
- **Status: 🧪**

## UC-FTX-20 · Transmitir o MDF-e das notas da carga
- **Persona:** quem expede a entrega da gráfica.
- **Aceite:** Dado MDF-e com duas notas para cidades diferentes, uma delas com local de entrega · Quando transmite · Então o
  XML passa no leiaute oficial com o emitente, as cidades de descarga e o valor lidos das notas, volta autorizado, e o XML
  com o protocolo fica guardado. Mesmo na empresa que emite NF-e em produção, vai para a homologação, na série 800.
- **Status: 🧪**

## UC-FTX-21 · Sem resposta da SEFAZ, não sai duas vezes
- **Aceite:** Dado que a SEFAZ não respondeu · Quando transmite de novo · Então o sistema consulta a chave antes: se ela já
  autorizou, só registra; se não conhece, reenvia o mesmo XML, com a mesma chave.
- **Regressão que defende:** dois MDF-e abertos para a mesma viagem.
- **Status: 🧪**

## UC-FTX-22 · Recusado guarda o motivo e reaproveita o número
- **Aceite:** Recusado · fica com o código e o motivo da SEFAZ; transmitido de novo, sai com o mesmo número. Autorizado não
  transmite outra vez.
- **Status: 🧪**

## UC-FTX-23 · O que está errado para antes da SEFAZ
- **Aceite:** sem CPF do condutor, nota de outro estado, município fora da tabela ou MDF-e de outra empresa · mensagem com o
  que corrigir e nada enviado.
- **Status: 🧪**

## UC-FTX-24 · Encerrar, trocar o motorista e cancelar
- **Aceite:** Encerrado no município de descarga · motorista novo entra com a sequência seguinte · cancelamento só com motivo
  e até 24 horas. Pedido recusado pela SEFAZ fica registrado e o documento continua como estava.
- **Status: 🧪**

## UC-FTX-25 · CT-e do Simples
- **Persona:** transportadora do Simples.
- **Aceite:** Quando transmite · Então sai no grupo do Simples, sem destaque de ICMS nem IBS e CBS, passa no leiaute oficial, e
  cancela até 168 horas.
- **Status: 🧪**

## UC-FTX-26 · CT-e do regime normal, conferido à mão
- **Aceite:** Dado frete de mil com ICMS de 12% em abril de 2027 · Então ICMS 120, base do IBS e da CBS 880, IBS 0,88, CBS
  91,52 e total 1.092,40. Em dezembro de 2026 o total repete o frete. Transporte que começa em outro estado sai no grupo do
  ICMS de outra UF; isento sai sem valor.
- **Status: 🧪**

## UC-FTX-27 · CT-e incompleto não vai à SEFAZ
- **Aceite:** sem RNTRC, sem valor do frete, CFOP que não combina com o percurso, recebedor sem contato, regime normal sem a
  situação do ICMS, ou frete que pede divisão do ICMS com o estado de destino · mensagem e nada enviado.
- **Status: 🧪**

## UC-FTX-28 · O frete contratado chega da SEFAZ
- **Persona:** financeiro da empresa que contrata transportadora.
- **Aceite:** Quando busca · Então cada CT-e entra uma vez, com valor, ICMS, notas e percurso, dizendo se quem paga é a
  empresa; o cancelado fica marcado; o cursor só avança com o lote gravado e a próxima busca espera uma hora.
- **Status: 🧪**

## UC-FTX-29 · Transmitir nasce desligado
- **Aceite:** sem a função na empresa · 404, mesmo com a tela aberta pela flag. Com ela e sem `fiscal.nfe.acoes` · 403. Com as
  duas · transmite, encerra e cancela, e a recusa da SEFAZ volta escrita na tela.
- **Status: 🧪**

## UC-FTX-30 · DAMDFE, DACTE e XML
- **Aceite:** autorizado · abre o PDF e baixa o XML com o protocolo; documento de outra empresa · 404.
- **Status: 🧪**

## UC-FTX-31 · O frete vem junto com as notas recebidas
- **Aceite:** só na empresa que ligou `cte_do_frete`; a falha dele não repete nem derruba a busca das notas.
- **Status: 🧪**

## UC-FTX-33 · Frete de empresa acima do sublimite

**Dado** uma empresa com CRT 2 **Quando** falta a situação do ICMS do frete **Então** o CT-e não é enviado e diz o que falta. **Quando** ela é
"tributado" a 12% **Então** 1.000,00 sai com ICMS 120,00.

Status: 🧪 (`TransporteEmissaoTest`)

## UC-FTX-32 · Nada vai à SEFAZ sem confirmação
- **Aceite:** o botão segue a situação do documento, a confirmação diz se é teste, e cancelar pede o motivo antes.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Chego na tela pela barra do Fiscal, só com a flag ligada (PR da aba).
- **[BACKLOG]** Produção: a empresa que já emitia em outro sistema informa o último número antes de ligar.
- **[BACKLOG]** CT-e com divisão do ICMS com o estado de destino, e registro D100 do SPED com o frete contratado.

## Trilha do tempo
- 2026-12-21 · [C] fatia 1: lista e rascunho, protótipo `fiscal-transporte.jsx` já no git.
- 2026-12-24 · [C] transmissão, encerramento, cancelamento e condutor (homologação), DAMDFE e DACTE, e o CT-e do frete.
