---
id: modules-whatsapp-pages-atendimento-painel-index-casos
casos: Painel do atendimento · /atendimento/painel
irmaos: Index.charter.md (lei)
tecnica: Caso de uso = narrativa do supervisor + critério de aceite verificável (Dado/Quando/Então)
por_que: reúne números de clientes e liga funções que mandam mensagem; vazar de empresa ou ligar sem querer é o que não pode acontecer.
owner: wagner
last_run: "2026-12-30"
---

> ⚠️ **2026-12-30 (G-6) — só forma.** O título da tela passou a repetir o rótulo da aba do Atendimento e o botão "Voltar às conversas" saiu (a aba faz esse papel). Nenhum comportamento dos UCs mudou; eles não foram reexecutados por causa desta nota.

# Casos de Uso & Aceite — Painel do atendimento

> US-WA-335 · charter `Index.charter.md`. Prazo (UC-CXU-45), nota baixa (UC-CXU-75) e pesquisa (UC-CXU-40) estão em
> `../CaixaUnificada/Index.casos.md`.
>
> **Status:** ✅ passa (prova no manifesto G-7) · 🧪 teste cita o UC (veredito do CI) · ⬜ não verificado · ❌ quebrou.

## UC-CXU-52 · Os números contam por atendimento e só da empresa · `[T0]`
- **Persona:** gestor.
- **Aceite:** Dado atendimentos da 98 e da 99 · Então abertos, resolvidos, primeira resposta e prazo são só da 98.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-52 · …`.
- **Regressão que defende:** isolamento por empresa (ADR 0093).
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-59 · Contrato de suporte dá prazo e horas
- **Persona:** dono que vende suporte.
- **Aceite:** Dado a função ligada · Então o cliente tem o prazo do contrato, o tempo anotado desconta das horas do mês e o que passa aparece à parte · O serviço à parte abre um orçamento com o cliente e a descrição, e o orçamento feito aparece na conversa · Nada vira cobrança sozinho.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-59 · …` e `tests/js/caixa-unificada-atendimento-completo.test.tsx`.
- **Regressão que defende:** função nova.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-66 · As conversas de quem saiu são passadas
- **Persona:** supervisor.
- **Aceite:** Quando passo as conversas · Então vão para quem enxerga o canal, e as outras voltam para a fila · As já encerradas também, para o cliente que voltar não cair em quem saiu.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-66 · …`.
- **Regressão que defende:** ficavam com quem não trabalha mais ali.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-67 · O agora, o período e o risco
- **Persona:** supervisor.
- **Aceite:** Então vejo filas, equipe, o período anterior ao lado, os clientes que pedem atenção e a planilha, sem fórmula escondida.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-67 · …` e `tests/js/caixa-unificada-atendimento-completo.test.tsx`.
- **Regressão que defende:** função nova.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-68 · Problema geral só prepara o aviso
- **Persona:** supervisor num dia de sistema fora.
- **Aceite:** Quando preparo · Então o texto fica pronto para quem autorizou, e não sai.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-68 · …`.
- **Regressão que defende:** mensagem em massa sai só pela mão da pessoa.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-69 · Conferir qualidade e ligar funções
- **Persona:** dono.
- **Aceite:** Então quem atendeu não dá nota ao próprio atendimento, função desconhecida não liga e nada grava antes de salvar.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-69 · …` e `tests/js/caixa-unificada-atendimento-completo.test.tsx`.
- **Regressão que defende:** função nova.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-89 · O painel diz que o envio automático está travado
- **Persona:** dono que ligou uma função.
- **Aceite:** Dado a trava de envio ligada · Então o painel avisa, junto das funções, que nada sai para clientes.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` e `tests/js/caixa-unificada-atendimento-completo.test.tsx` — `UC-CXU-89 · …`.
- **Regressão que defende:** a pessoa lia "Salvo" e nada saía.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-92 · Artigo velho volta para conferir
- **Persona:** quem escreve a ajuda.
- **Aceite:** Dado a função ligada e um artigo sem conferir há seis meses · Então o autor é avisado uma vez e o painel lista o artigo · Quando alguém marca "Continua certo" · Então ele sai da lista.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` e `tests/js/caixa-unificada-atendimento-completo.test.tsx` — `UC-CXU-92 · …`.
- **Regressão que defende:** função nova.
- **Status: 🧪** — MySQL e vitest locais 2026-12-24.

## UC-CXU-98 · Mensagem de antes da abertura não é resposta
- **Persona:** supervisor que acompanha prazo e tempo de resposta.
- **Aceite:** Dado um atendimento aberto · Quando chega atrasada uma mensagem da equipe de antes da abertura · Então ela não conta como primeira resposta nem para o prazo, e a resposta de verdade é a que vale · Registro antigo nessa situação fica fora do tempo de resposta, que nunca é negativo.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-98 · …`.
- **Regressão que defende:** fila com primeira resposta de "-5 min" e prazo apagado (2026-12-30).
- **Status: 🧪**
