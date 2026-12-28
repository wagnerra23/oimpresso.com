---
id: modules-associacoes-pages-associacoes-mensalidades-casos
casos: Associações · Mensalidades · /associacoes/mensalidades
irmaos: Mensalidades.charter.md (lei) · Mensalidades.tsx (tela)
tecnica: Caso de uso = narrativa de quem usa + critério de aceite verificável (Dado/Quando/Então)
por_que: mensalidade é dinheiro da associação: baixa fora do Financeiro ou de outra empresa quebra o caixa e vaza dado da associada.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "_pendente_ — nasce com o canvas aprovado (ADR 0470). O veredito entra quando a lane MySQL rodar AssociacoesGestaoTelasContratoTest."
related_us: [US-ASSOC-024, US-ASSOC-032]
---

# Casos de Uso & Aceite — Associações · Mensalidades (`/associacoes/mensalidades`)

> **Âncora:** ADR 0470 (D0: cada associação é uma empresa). Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-ASSOCM-00 | lista do mês com situação e KPIs | must | `AssociacoesGestaoTelasContratoTest` |
| UC-ASSOCM-01 | gerar o mês | must | `AssociacoesGestaoTelasContratoTest` |
| UC-ASSOCM-02 | marcar como pago = baixa no Financeiro | must | `AssociacoesGestaoTelasContratoTest` |
| UC-ASSOCM-03 | suspender | must | `AssociacoesGestaoTelasContratoTest` |
| UC-ASSOCM-04 | 2ª via ainda não envia | must | `AssociacoesGestaoTelasContratoTest` |
| UC-ASSOCM-05 | exportar CSV | must | `AssociacoesGestaoTelasContratoTest` |
| UC-ASSOCM-06 | alcance e permissão [T0] | must | `AssociacoesGestaoTelasContratoTest` |
| UC-ASSOCM-07 | "Marcar como pago" na conta que recebe | must | `AssociacoesGestaoCompletaContratoTest` |
| UC-ASSOCM-08 | vazios e sem conta bancária | must | `AssociacoesGestaoCompletaContratoTest` |
| UC-ASSOCM-09 | ação recusada diz o motivo na tela; suspender confirma no diálogo do DS | should | `tests/js/associacoes-confirmar-acao.test.tsx` |
| UC-ASSOCM-10 | conta só a mensalidade nova e diz o vencimento em aberto | must | `AssociacoesGestaoTelasContratoTest` |

---

## UC-ASSOCM-00 · lista do mês com situação e KPIs · `must`
- **Aceite:** Dado associadas ativas com e sem título · Quando abre a tela · Então lista só as da empresa da sessão, com a situação (em dia, em aberto, atrasada, sem mensalidade) e os KPIs previsto, recebido, em aberto e sem mensalidade.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoTelasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCM-01 · gerar o mês · `must`
- **Aceite:** Dado a regra da mensalidade preenchida · Quando gera o mês · Então cada associada ativa ganha um título; gerar de novo não duplica.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoTelasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCM-02 · marcar como pago = baixa no Financeiro · `must`
- **Aceite:** Dado título em aberto e conta bancária cadastrada · Quando marca como pago · Então nasce a baixa (TituloBaixa) no que venceu e na deste mês, com a forma de pagamento escolhida. O mês seguinte só entra por "Receber adiantado"; repetir o clique avisa e não baixa nada. Sem conta: recusa com aviso, nada muda.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoTelasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCM-03 · suspender · `must`
- **Aceite:** Quando suspende · Então a assinatura de mensalidade é pausada na Cobrança Recorrente.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoTelasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCM-04 · 2ª via ainda não envia · `must`
- **Aceite:** Quando pede a 2ª via · Então a tela avisa que o canal não está ligado e nada muda.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoTelasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCM-05 · exportar CSV · `must`
- **Aceite:** Quando exporta · Então baixa o CSV (;, UTF-8 com BOM) da lista do mês.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoTelasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCM-06 · alcance e permissão [T0] · `must`
- **Aceite:** A empresa 99 não age sobre associada da 98; quem só tem `associacoes.access` vê, mas agir responde 403.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoTelasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCM-07 · "Marcar como pago" na conta que recebe · `must`
- **Aceite:** Dado a conta escolhida na regra · Quando marca como pago · Então a baixa cai nessa conta; se a conta for apagada, volta para a primeira conta ativa da empresa.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoCompletaContratoTest.php` — `UC-ASSOCM-07` (US-ASSOC-032).
- **Status: 🧪**

## UC-ASSOCM-08 · vazios e sem conta bancária · `must`
- **Aceite:** Sem conta no Financeiro · Então a tela avisa (títulos sem boleto nem PIX, sem onde dar baixa) com Cadastrar conta; sem associada ativa mostra o próximo passo (Associadas); busca ou filtro sem resultado mostra Limpar busca.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoCompletaContratoTest.php` — `UC-ASSOCM-08` (US-ASSOC-032).
- **Status: 🧪**

## UC-ASSOCM-09 · ação recusada diz o motivo na tela; suspender confirma no diálogo do DS · `should`
- **Âncora:** charter de Mensalidades (a BulkBar faz 2ª via, pagar e suspender) + o gap `error_recovery` do scorecard de 2026-12-06 (`window.confirm` e erro de validação mudo).
- **Aceite:** Dado uma ação da BulkBar ou "Gerar mensalidades do mês" · Quando o servidor recusa (erro de validação, ex.: `mensalidade` ou `associadas`) · Então a tela mostra "Não deu certo" com a mensagem do servidor, sem sair da lista. Quando pede "Suspender" · Então abre o diálogo do Design System dizendo quantas associadas e o que acontece; "Voltar" não envia nada e "Suspender mensalidade" envia. Nenhum valor é calculado na tela.
- **Teste:** `tests/js/associacoes-confirmar-acao.test.tsx` — `UC-ASSOCM-09`.
- **Status: 🧪**

## UC-ASSOCM-10 · Conta só a mensalidade nova e diz o vencimento em aberto · `must`
- **Aceite:** Dado associados que já têm a mensalidade do período · Quando a tesouraria gera de novo, na ficha ou no lote · Então a mensagem conta só as novas, diz quantos já tinham, e "Próximo vencimento" mostra o que está em aberto, não o do mês seguinte. Com a do período já paga, a ficha diz "Nenhuma mensalidade a gerar agora."
- **Regressão que defende:** "Mensalidades geradas para 5" quando só uma era nova; próximo vencimento um mês depois do título que ainda vai vencer.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoTelasContratoTest.php`
- **Status: 🧪**

## UC-ASSJOR-01 · Do cadastro pelo QR à mensalidade recebida e à prestação de contas · `must`
- **Aceite:** Dado uma associação fictícia (98, vizinha 99) · Quando a pessoa se cadastra pelo link, a tesouraria gera e recebe a mensalidade, e o projeto recebe o aporte e lança a despesa com nota · Então cada valor entra no Financeiro uma vez só, "Marcar como pago" não baixa o mês seguinte e a prestação fecha com o que foi lançado · E a vizinha não vê nada.
- **Teste:** `Modules/Associacoes/Tests/Feature/JornadaAssociacaoTest.php`
- **Status: 🧪**

## Histórico

- 2026-12-25 · UC-ASSOCM-10 novo, com teste escrito junto. A tela passa a dizer "associado" em toda parte, como o menu, e "1 paga" no singular. Nenhum outro UC muda.
- 2026-12-24 · [CC] lote de usabilidade "falhas visíveis": só forma e acessibilidade: KPIs de filtro no `KpiCard` do DS (UC-ASSOCM-00 também em `tests/js/associacoes-falhas-visiveis.test.tsx`) e cabeçalhos com `scope`. Só forma e avisos: o aceite dos demais UCs não foi alterado (sem nova execução dos testes PHP).
- 2026-12-24 · [CC] "Retomar suspensa" na barra de seleção (UC-ASSOCV-06 e 36). Casos em `resources/js/Pages/Gestao/Painel.casos.md`.
