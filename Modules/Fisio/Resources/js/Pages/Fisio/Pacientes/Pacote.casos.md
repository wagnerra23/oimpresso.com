---
id: modules-fisio-pages-fisio-pacientes-pacote-casos
casos: Fisio · Pacote e cobrança · /fisio/pacientes/{id}/pacote
irmaos: Pacote.charter.md (lei) · Pacote.tsx (tela)
tecnica: Caso de uso = narrativa do fisioterapeuta + critério de aceite verificável (Dado/Quando/Então)
por_que: o pacote vendido é dinheiro já recebido pela clínica; sessão debitada duas vezes ou título duplicado em outro módulo vira cobrança errada ao paciente.
owner: wagner
last_run: "2026-12-28"
last_run_ci: "_pendente_ — o veredito entra quando a lane MySQL do Fisio rodar FisioPacoteTelaTest."
related_us: [US-FISIO-021, US-FISIO-020, US-FISIO-022]
---

# Casos de Uso & Aceite — Fisio · Pacote e cobrança (`/fisio/pacientes/{id}/pacote`)

> **Âncora:** SPEC do Fisio §"F3 · Dinheiro" (US-FISIO-020 e 021), etapa F3 §3.4.2 e §3.7, e o protótipo `Financeiro.dc.html`. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-FPK-01 | tela mostra o saldo derivado do ledger | must | `FisioPacoteTelaTest` |
| UC-FPK-02 | abrir pacote e registrar sessão; sem saldo, erro e nada lançado | must | `FisioPacoteTelaTest` |
| UC-FPK-03 | sem `fisio.editar` vê, mas não escreve (403) | must | `FisioPacoteTelaTest` |
| UC-FPK-04 | paciente e pacote de outra empresa: 404 | must | `FisioPacoteTelaTest` |
| UC-FPK-05 | cobrança lê os títulos da venda, só da empresa, sem gravar título | must | `FisioPacoteTelaTest` |
| UC-FPK-06 | pacote sem venda: cobrança vazia, sem erro | should | `FisioPacoteTelaTest` |
| UC-FPK-07 | ligar a venda do paciente ao pacote, sem gravar título | must | `FisioPacoteVendaTest` |
| UC-FPK-08 | recusa venda de outro paciente, outra empresa, não finalizada ou já ligada | must | `FisioPacoteVendaTest` |
| UC-FPK-09 | venda cancelada tira a sobra do saldo e encerra o pacote | must | `FisioPacoteVendaTest` |
| UC-FPK-10 | comprovante (voucher) do pacote em PDF: só sessões, sem valor; quem vê imprime; outra empresa 404 sem log | must | `FisioPacoteTelaTest` |
| UC-FPK-11 | "Vender/Renovar pacote" abre a venda do núcleo com paciente, serviço e origem do pacote | must | `FisioPacoteRenovarTest` · `FisioPacoteRenovarRegrasTest` |
| UC-FPK-12 | venda finalizada liga ao pacote; renovação soma as sessões uma vez só, sem título no Fisio; cancelada tira o que creditou | must | `FisioPacoteRenovarTest` · `FisioPacoteRenovarRegrasTest` |
| UC-FPK-13 | venda de outra empresa ou de outro cliente com a origem do pacote não mexe nele; a 99 não vê a tela | must | `FisioPacoteRenovarTest` |

---

## UC-FPK-01 · Saldo do pacote vem do ledger · `must`
- **Persona:** fisioterapeuta conferindo quantas sessões restam.
- **Aceite:** Dado um pacote de 10 sessões com 1 usada · Quando abre a aba · Então vê 9 de saldo e uma sessão na lista; o número vem da soma do ledger.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioPacoteTelaTest.php`
- **Status: 🧪**

## UC-FPK-02 · Abrir pacote e registrar sessão · `must`
- **Aceite:** Quando abre um pacote de 1 sessão e registra uma sessão · Então o saldo vai a 0; registrar de novo devolve erro no campo `pacote` e não lança nada. Na tela, "Registrar sessão" pede confirmação (mostra o saldo atual) antes do mesmo POST sem corpo; sem saldo, o botão fica desligado e diz por quê; "Devolver" pede o motivo no diálogo do DS no lugar do `window.prompt` (render: `tests/js/fisio-usabilidade-lote.test.tsx` L-01/L-02). O saldo continua vindo só do servidor.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioPacoteTelaTest.php`
- **Status: 🧪**

## UC-FPK-03 · Só quem edita escreve · `must`
- **Aceite:** Dado usuário com `fisio.access` e sem `fisio.editar` · Quando tenta abrir pacote · Então recebe 403 e nenhum pacote nasce; a tela continua abrindo.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioPacoteTelaTest.php`
- **Status: 🧪**

## UC-FPK-04 · Outra empresa não abre `[T0]` · `must`
- **Aceite:** Dado paciente e pacote da 99 · Quando a 98 abre a tela ou registra sessão · Então 404, e o saldo da 99 fica intacto.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioPacoteTelaTest.php`
- **Status: 🧪**

## UC-FPK-05 · Cobrança é leitura do Financeiro `[T0]` · `must`
- **Aceite:** Dado o pacote ligado a uma venda e títulos dessa venda na 98 e na 99 · Quando a 98 abre a aba · Então vê só o título da 98, e a contagem de `fin_titulos` não muda.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioPacoteTelaTest.php`
- **Status: 🧪**

## UC-FPK-06 · Sem venda, sem erro · `should`
- **Aceite:** Dado pacote sem venda ligada · Quando abre a aba · Então a cobrança vem vazia e a nota, ausente.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioPacoteTelaTest.php`
- **Status: 🧪**

## UC-FPK-07 · Ligar a venda ao pacote · `must`
- **Persona:** recepção que acabou de vender o pacote na tela de venda.
- **Aceite:** Dado um pacote sem venda e uma venda finalizada do paciente · Quando liga a venda na aba · Então o pacote guarda o id da venda, a venda some da lista de opções e a contagem de `fin_titulos` não muda (o título é do Financeiro, pela venda). E a cobrança sai com o número da venda ("Venda 0003"), o mesmo das outras telas.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioPacoteVendaTest.php`
- **Status: 🧪**

## UC-FPK-08 · Só a venda certa `[T0]` · `must`
- **Aceite:** Quando tenta ligar venda de outro paciente, de outra empresa, não finalizada, ou uma venda que já paga outro pacote · Então erro no campo `transaction_id` e nenhum pacote muda.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioPacoteVendaTest.php`
- **Status: 🧪**

## UC-FPK-09 · Venda cancelada · `must`
- **Aceite:** Dado pacote de 10 com 3 sessões usadas e venda ligada · Quando a venda é cancelada no núcleo · Então um estorno de −7 zera o saldo, o pacote fica encerrado e os 3 débitos continuam; o mesmo aviso de novo não lança outro estorno. Devolver dinheiro é do Financeiro.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioPacoteVendaTest.php`
- **Status: 🧪**

## UC-FPK-10 · Comprovante (voucher) do pacote · `must`
- **Persona:** recepção ou fisioterapeuta que entrega ao paciente o papel do pacote (pedido do [W] em 2026-11-12: "o voucher é o comprovante do pacote de sessões").
- **Aceite:** Dado um pacote de 10 com duas sessões realizadas e uma devolvida · Quando clico em "Imprimir comprovante" · Então abre um PDF na base comum dos impressos com a clínica no cabeçalho, "Pacote nº", o paciente, 10 contratadas, 2 usadas, 8 restam, validade e ritmo, e a lista de sessões com a devolvida marcada · E o comprovante não mostra valor em dinheiro e diz que não é recibo nem nota fiscal (o preço é da venda do núcleo; da venda só aparece o número) · Quem só tem `fisio.access` imprime · Cada impressão grava no `activity_log` só os ids · Pacote de outra empresa dá 404 e nada vai ao log.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioPacoteTelaTest.php`
- **Status: 🧪**

## UC-FPK-11 · Vender ou renovar pela venda do núcleo · `must`
- **Persona:** recepção que vai cobrar o pacote (ou o próximo pacote) do paciente.
- **Aceite:** Dado um pacote com serviço escolhido · Quando clica em "Vender pacote" (sem venda ligada) ou "Renovar pacote" (com venda) · Então a venda do núcleo abre em `/sells/create` com o paciente como cliente, o serviço do pacote com quantidade 1 e `origem=fisio_pacote:<id>`; o preço é o da tela de venda, o Fisio não manda valor. Pacote sem serviço: a venda abre só com o paciente e a tela avisa.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioPacoteRenovarTest.php` · `Modules/Fisio/Tests/Feature/FisioPacoteRenovarRegrasTest.php`
- **Status: 🧪**

## UC-FPK-12 · Venda finalizada soma o saldo uma vez · `must`
- **Aceite:** Dado pacote de 10 com 1 sessão usada · Quando a 1ª venda com a origem é finalizada · Então ela fica ligada ao pacote e o saldo segue 9 (as sessões entraram na abertura) · Quando uma venda de renovação com 2 unidades do serviço é finalizada, e o aviso chega duas vezes · Então entram +20 uma vez só (saldo 29, contratadas 30, usadas 1) com `ref = venda:<id>`; rascunho não conta; a contagem de `fin_titulos` não muda pelo Fisio (o título nasce da venda, no Financeiro) · Quando a venda da renovação é cancelada · Então sai o que ela creditou (saldo 9) e o pacote segue ativo.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioPacoteRenovarTest.php`
- **Status: 🧪**

## UC-FPK-13 · Só a empresa e o paciente do pacote `[T0]` · `must`
- **Aceite:** Dado pacote da 98 · Quando chega venda finalizada da 99, ou da 98 para outro cliente, com `origem=fisio_pacote:<id deste pacote>` · Então o pacote não liga venda, o saldo não muda e nenhum lançamento nasce · E a 99 abrindo a aba do paciente da 98 recebe 404.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioPacoteRenovarTest.php`
- **Status: 🧪**

## UC-CLIJOR-01 · Do primeiro contato ao dinheiro recebido na clínica · `must`
- **Aceite:** Dado uma clínica fictícia (98, vizinha 99) · Quando a recepção cadastra e marca, o fisioterapeuta avalia, assina a evolução e vende um pacote de 10 sessões por 899,90, e o caixa recebe no Pix · Então a sessão fica "Realizado", o pacote com 9 de saldo, o título em 0,00, a venda paga, o recibo com nome e valor, o dia fecha em 899,90 com 1 baixa e a fila fiscal lista o recebimento · E clique duplo não repete nada · E a vizinha recebe 404.
- **Teste:** `Modules/Fisio/Tests/Feature/JornadaClinicaTest.php`
- **Status: 🧪**

- 2026-12-24 · [CC] a chave por clique evita gastar duas sessões e o pacote se encerra pela gestão (UC-FGES-01 e 05). Casos em `resources/js/Pages/Gestao/Painel.casos.md`.
