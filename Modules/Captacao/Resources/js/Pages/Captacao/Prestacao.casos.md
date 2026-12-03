---
id: modules-captacao-pages-captacao-prestacao-casos
casos: Captação · Prestação de contas · /captacao/prestacao
irmaos: Prestacao.charter.md (lei) · Prestacao.tsx (tela)
tecnica: Caso de uso = narrativa de quem presta contas + critério de aceite verificável (Dado/Quando/Então)
por_que: a associação que recebe recurso público por parceria (MROSC, Lei 13.019/2014) precisa provar cada despesa com nota, comprovante e item do plano de trabalho, mostrar o que cada meta alcançou e entregar no prazo; conta errada ou prazo perdido vira devolução do recurso, e despesa de uma empresa aparecendo em outra é vazamento Tier 0.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "_pendente_ — o trio nasce junto com o código da onda 4. O veredito entra quando a lane verticais-pest (MySQL) rodar CaptacaoPrestacaoContratoTest."
related_us: [US-CAPT-004]
---

# Casos de Uso & Aceite — Captação · Prestação de contas (`/captacao/prestacao`)

> **Âncora:** ADR 0452 D1 (acesso), D2 (Tier 0), D4 (dados) e D6 (prazo); MROSC — Lei 13.019/2014 (despesa com nota, comprovante e item do plano; relatórios de execução do objeto e financeira; prestação final em até 90 dias do fim da vigência); regra mestre de valor (dupla prova e antes→depois). Padrão de tela PT-01 Lista. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-CAPTC-00 | item "Prestação de contas" no menu, mesma regra da rota | must | `CaptacaoPrestacaoContratoTest` |
| UC-CAPTC-01 | plano de trabalho numerado na empresa do projeto; resultado da meta | must | `CaptacaoPrestacaoContratoTest` |
| UC-CAPTC-02 | despesa só com nota, comprovante e item do plano, dentro do período | must | `CaptacaoPrestacaoContratoTest` |
| UC-CAPTC-03 | 99 não vê nem mexe na prestação de contas da 98 | must | `CaptacaoPrestacaoContratoTest` |
| UC-CAPTC-04 | gravar exige `captacao.editar` | must | `CaptacaoPrestacaoContratoTest` |
| UC-CAPTC-05 | despesa e item saem com motivo, sem apagar; item com despesa fica | must | `CaptacaoPrestacaoContratoTest` |
| UC-CAPTC-06 | execução financeira com dupla prova e antes→depois | must | `CaptacaoPrestacaoContratoTest` |
| UC-CAPTC-07 | prazo do projeto ou do MROSC, alerta e entrega | must | `CaptacaoPrestacaoContratoTest` |
| UC-CAPTC-08 | relatórios de execução do objeto e financeira em PDF | must | `CaptacaoPrestacaoContratoTest` |

---

## UC-CAPTC-00 · Chegar à tela pelo menu `[T0]` · `must`
- **Persona:** tesoureira da associação abrindo o sistema.
- **Aceite:** Dado usuário com `captacao.access` numa empresa com o pacote `captacao_module` · Quando o menu é montado · Então o dropdown "Captação" (grupo Rede) tem o item que leva a `/captacao/prestacao`. Sem o pacote, o item some e a rota responde 403.
- **Regressão que defende:** tela que responde 200 e ninguém alcança.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoPrestacaoContratoTest.php`
- **Status: 🧪**

## UC-CAPTC-01 · Montar o plano de trabalho `[T0]` · `must`
- **Persona:** coordenadora transcrevendo o plano de trabalho aprovado.
- **Aceite:** Dado um projeto da empresa da sessão · Quando inclui itens com descrição, meta e valor previsto · Então cada item nasce com o próximo número (1, 2…) na empresa do projeto — nunca na vinda do request; sem descrição ou com valor negativo é recusado. Quando registra o resultado da meta · Então o texto e a data ficam no item e voltam na tela, com o previsto como número.
- **Regressão que defende:** item do plano em outra empresa; meta sem resultado no relatório.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoPrestacaoContratoTest.php`
- **Status: 🧪**

## UC-CAPTC-02 · Despesa do MROSC `[T0]` · `must`
- **Persona:** tesoureira lançando a nota de uma compra do projeto.
- **Aceite:** Dado um projeto com plano de trabalho · Quando lança despesa sem número da nota, sem arquivo do comprovante ou sem item do plano · Então o servidor recusa no campo. Item de outro projeto ou de outra empresa, data antes do início ou depois do fim da execução (ou no futuro), CNPJ do fornecedor inválido e valor zero também são recusados. Com tudo · Então a despesa grava na empresa do projeto, o arquivo fica no `Modules/Arquivos`, a linha volta com valor numérico, item e selo "completa", e o comprovante abre por rota própria com `nosniff`.
- **Regressão que defende:** despesa sem prova na prestação de contas (glosa e devolução do recurso).
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoPrestacaoContratoTest.php`
- **Status: 🧪**

## UC-CAPTC-03 · Isolamento entre empresas `[T0]` · `must`
- **Persona:** usuário de outra empresa com o mesmo módulo.
- **Aceite:** Dado projeto, item e despesa da empresa 98 · Quando a 99 abre a tela com o projeto, pede os alertas, inclui item, lança despesa, registra resultado, retira despesa, abre o comprovante, gera o PDF ou registra a entrega · Então não vê nada e toda ação responde 404, sem mudar o banco.
- **Regressão que defende:** vazamento Tier 0 (ADR 0093) de despesa, nota e comprovante.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoPrestacaoContratoTest.php`
- **Status: 🧪**

## UC-CAPTC-04 · Gravar exige permissão de edição · `must`
- **Persona:** membro da diretoria só com leitura.
- **Aceite:** Dado `captacao.access` sem `captacao.editar` · Quando abre a prestação de contas e o relatório · Então vê; quando inclui item, lança despesa, registra resultado ou entrega · Então responde 403.
- **Regressão que defende:** quem só consulta mexendo na prestação de contas.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoPrestacaoContratoTest.php`
- **Status: 🧪**

## UC-CAPTC-05 · Nada se apaga · `must`
- **Persona:** tesoureira que lançou a nota no projeto errado.
- **Aceite:** Dado uma despesa · Quando retira sem motivo · Então é recusado; com motivo · Então ela fica no banco com `removido_em`, motivo, quem retirou e o arquivo, e sai da lista. Retirar de novo não muda data nem motivo; apagar pelo Model lança erro. Item do plano com despesa na lista não sai; sem despesa, sai com motivo, não se apaga e não aceita despesa nova.
- **Regressão que defende:** prestação de contas sem rastro; despesa órfã de item.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoPrestacaoContratoTest.php`
- **Status: 🧪**

## UC-CAPTC-06 · Execução financeira `[valor]` · `must`
- **Persona:** diretoria conferindo o saldo antes de entregar as contas.
- **Aceite:** Dado um projeto com dois itens, aportes em dinheiro e em bens e despesas em cada item (e uma de outro projeto) · Quando abre a prestação · Então o executado é a soma das despesas não retiradas do projeto, igual à soma das linhas da lista e à soma por item (dupla prova); o recebido só conta dinheiro; o saldo é recebido menos executado; cada item mostra previsto, executado e saldo. Antes→depois: lançar soma exatamente o lançado e retirar devolve exatamente o retirado. Despesa antiga sem nota nem item aparece como incompleta e "sem item".
- **Regressão que defende:** relatório financeiro somando despesa retirada ou de outro projeto (regra mestre de valor).
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoPrestacaoContratoTest.php`
- **Status: 🧪**

## UC-CAPTC-07 · Prazo e alerta (D6) · `must`
- **Persona:** coordenadora que não pode perder o prazo do órgão.
- **Aceite:** Dado o prazo gravado no projeto · Então ele vale; sem ele, vale o fim da execução mais 90 dias (MROSC). Com o projeto em execução ou em prestação de contas: a até 30 dias, "perto"; passado, "atrasada"; antes disso, "no prazo"; fora dessas situações, ainda não corre. A lista de alertas traz só os perto e atrasados da empresa, o mais urgente antes. Quando registra a entrega (não no futuro) · Então o projeto sai dos alertas e aparece como entregue.
- **Regressão que defende:** prestação de contas vencida sem aviso; alerta que não para depois da entrega.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoPrestacaoContratoTest.php`
- **Status: 🧪**

## UC-CAPTC-08 · Relatórios em PDF · `must`
- **Persona:** presidente assinando a prestação de contas para o órgão.
- **Aceite:** Dado um projeto com plano, resultado e despesa · Quando gera o relatório de execução do objeto · Então ele traz o objetivo, cada meta com o resultado (texto escapado) e quantas metas estão sem resultado. Quando gera o relatório de execução financeira · Então ele traz os mesmos números da tela, formatados em pt-BR na hora de gerar, e a relação de pagamentos com a nota. As duas rotas respondem PDF.
- **Regressão que defende:** relatório com número diferente da tela; HTML injetado pelo texto do resultado.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoPrestacaoContratoTest.php`
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Despesa virar título a pagar no Financeiro — depende de porta pública do Financeiro para contas a pagar (US-CAPT-005 entregou só o aporte).
- **[BACKLOG]** Presença ligada à meta do plano e painel do gabinete com agregados — US-ASSOC-011 (Modules/Associacoes).
- **[BACKLOG]** Prestação de contas parcial por período (relatórios anuais em parceria de mais de um ano).

## Trilha do tempo
- 2026-12-01 · [CC] trio no molde do PT-01 de `criar-tela.mjs`, preenchido com a onda 4 da ADR 0452 (US-CAPT-004).
- 2026-12-03 · [CC] revalidado após o selo "Tabela aprovada · valor não digitado" no item de rubrica de tecnologia (E1-08): só exibe a origem do item, nenhum UC muda.
