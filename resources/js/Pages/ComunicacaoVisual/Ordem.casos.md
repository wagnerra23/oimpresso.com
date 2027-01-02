---
id: resources-js-pages-comunicacao-visual-ordem-casos
casos: Ficha da OS · /comunicacao-visual/ordens/{id}
irmaos: Ordem.charter.md (lei) · Ordem.tsx (código)
tecnica: Caso de uso = narrativa de quem produz na gráfica + critério de aceite verificável (Dado/Quando/Então)
por_que: a lista das OS dizia onde cada uma estava, mas nenhuma tela dizia o que produzir, e a API de apontamentos não tinha tela.
owner: wagner
last_run: "2027-01-01"
last_run_ci: "2026-12-24 — a OS da calculadora espera arte e sinal, tira o estoque e vira venda (UC-CVLIB, UC-CVBXA, UC-CVFEC); veredito vem do CI do PR. ---- 2026-12-24 — conserto dos casos reprovados na avaliação independente; veredito vem do CI do PR. ---- 2026-12-24 — envelopamento (UC-CVENV-01..08); os outros UCs seguem como estavam. ---- 2026-12-14 — nasce com a tela (onda E, parte 1); os casos rodam na lane verticais-pest (MySQL) deste trabalho, OsFichaContratoTest. Sem MySQL local: verificado só php -l, bun build da tela e os guards do repo."
---

<!-- REVALIDAÇÃO 2027-01-01 (G-6): terminar a produção muito acima da área da OS abre uma pergunta (UC-CVAPT-06, em Index.casos.md). Os casos da ficha (cv-ficha-da-os.test.tsx) foram reexecutados e passam. -->
# Casos de Uso & Aceite — Ficha da OS (`/comunicacao-visual/ordens/{id}`)

> **Âncora:** onda E do gerente de gabinete ("telas da gráfica no ar", 2026-12-14). A lista das OS
> ([`Ordens.casos.md`](Ordens.casos.md)) mostrava número, cliente e etapa; as peças com medida, material e
> acabamento só existiam no banco, e o hub dizia "Apontamentos — em breve" com a API pronta desde o Sprint 1.

> **Valor:** a ficha não mostra preço. Apontar não muda a etapa nem o valor da OS.

| UC | Caso | Prioridade | Teste | Status |
|---|---|---|---|---|
| UC-CVOSF-01 | A ficha abre a OS desta empresa com peças, arquivo e instalação; a OS da 99 é 404 | must `[T0]` | `OsFichaContratoTest` | 🧪 |
| UC-CVOSF-02 | As peças trazem medida, material e o nome e a quantidade dos acabamentos, sem preço | must | `OsFichaContratoTest` | 🧪 |
| UC-CVOSF-03 | Quem só vê abre a ficha sem ações nem link do orçamento; sem permissão 403 | must | `OsFichaContratoTest` | 🧪 |
| UC-CVOSF-04 | Iniciar e finalizar a produção pela ficha aparece nela, com os m² produzidos | must | `OsFichaContratoTest` | 🧪 |
| UC-CVOSF-05 | A Agenda aberta pela ficha já vem com a OS escolhida; OS da 99 é ignorada | should `[T0]` | `OsFichaContratoTest` | 🧪 |
| UC-CVOSF-06 | A tela do instalador sabe a OS da instalação, para abrir a ficha | should `[T0]` | `OsFichaContratoTest` | 🧪 |
| UC-CVOSF-07 | OS faturada mostra a venda gerada, só se a venda for desta empresa | should `[T0]` | `OsFichaContratoTest` | 🧪 |
| UC-CVMUD-01 | Função desligada responde 404 e nada muda | must `[T0]` | `MudancasDoCombinadoContratoTest` | 🧪 |
| UC-CVMUD-02 | Remarcar guarda o motivo e respeita a agenda | must | `MudancasDoCombinadoContratoTest` | 🧪 |
| UC-CVMUD-03 | Cancelar a instalação libera a equipe | must | `MudancasDoCombinadoContratoTest` | 🧪 |
| UC-CVMUD-04 | A equipe foi e não instalou | must | `MudancasDoCombinadoContratoTest` | 🧪 |
| UC-CVMUD-05 | Instalação incompleta guarda o que faltou | should | `MudancasDoCombinadoContratoTest` | 🧪 |
| UC-CVMUD-06 | A visita cobrada entra na venda como serviço | must `[V0]` | `MudancasDoCombinadoContratoTest` | 🧪 |
| UC-CVMUD-07 | Cancelar a OS com a produção começada | must `[V0]` | `MudancasDoCombinadoContratoTest` | 🧪 |
| UC-CVMUD-08 | Quando não dá para cancelar | must | `MudancasDoCombinadoContratoTest` | 🧪 |
| UC-CVMUD-09 | Serviço de terceiro | must `[V0]` | `MudancasDoCombinadoContratoTest` | 🧪 |
| UC-CVMUD-10 | Entrega em partes | must | `MudancasDoCombinadoContratoTest` | 🧪 |
| UC-CVMUD-11 | Pendências antes de instalar | must | `MudancasDoCombinadoContratoTest` | 🧪 |
| UC-CVMUD-12 | Aviso de pronto | should | `MudancasDoCombinadoContratoTest` | 🧪 |
| UC-CVMUD-13 | Nada de outra empresa | must `[T0]` | `MudancasDoCombinadoContratoTest` | 🧪 |
| UC-CVMUD-15 | A ficha mostra valor e custo só para quem pode | must `[LGPD]` | `MudancasDoCombinadoContratoTest` | 🧪 |
| UC-CVMUD-16 | Ligar por empresa, em grupos | must `[T0]` | `FuncoesCommandContratoTest` | 🧪 |
| UC-CVMUD-17 | A entrega diz o que saiu, e mudar o pedido pede confirmação | must | `MudancasDoCombinadoContratoTest` · `tests/js/cv-mudancas-do-combinado.test.tsx` | 🧪 |
| UC-CVMUD-18 | OS cancelada ainda fecha terceiro e peça do cliente | must | `MudancasDoCombinadoContratoTest` | 🧪 |
| UC-CVMUD-19 | A mesma entrega enviada de novo não conta duas vezes | must `[V0]` | `MudancasDoCombinadoContratoTest` · `tests/js/cv-mudancas-do-combinado.test.tsx` | 🧪 |
| UC-CVMUD-20 | As três funções consertadas nascem ligadas, e cada empresa desliga | must `[T0]` | `FuncoesCommandContratoTest` | 🧪 |
| UC-CVMUD-21 | As funções só de tela nascem ligadas em quem tem o pacote, e cada empresa desliga · US-COMVIS-089 | must `[T0]` | `FuncoesCommandContratoTest` | 🧪 |
| UC-CVMUD-22 | A empresa que recebe o pacote depois abre o módulo com elas ligadas · US-COMVIS-089 | must `[T0]` | `FuncoesCommandContratoTest` | 🧪 |
| UC-CVMUD-23 | Cada função é só de tela ou das que agem sozinhas · US-COMVIS-089 | must | `FuncoesCommandContratoTest` | 🧪 |
| UC-CVDIA-01 | Parar esperando o cliente | must | `DiaADiaDaOsContratoTest` | 🧪 |
| UC-CVDIA-02 | Parada há mais de 30 dias | should | `DiaADiaDaOsContratoTest` | 🧪 |
| UC-CVDIA-03 | Alteração de arte além do combinado | must `[V0]` | `DiaADiaDaOsContratoTest` | 🧪 |
| UC-CVDIA-04 | Retalho que serve | should | `DiaADiaDaOsContratoTest` | 🧪 |
| UC-CVDIA-05 | Peça do cliente | must | `DiaADiaDaOsContratoTest` | 🧪 |
| UC-CVDIA-06 | Garantia por material | should | `DiaADiaDaOsContratoTest` | 🧪 |
| UC-CVDIA-07 | Conferir a arte | must | `DiaADiaDaOsContratoTest` | 🧪 |
| UC-CVDIA-08 | Nada de outra empresa | must `[T0]` | `DiaADiaDaOsContratoTest` | 🧪 |
| UC-CVDIA-09 | OS parada não muda de etapa | must | `DiaADiaDaOsContratoTest` · `tests/js/cv-mudancas-do-combinado.test.tsx` | 🧪 |
| UC-CVDIA-10 | Desfazer o uso do retalho | should `[T0]` | `DiaADiaDaOsContratoTest` | 🧪 |
| UC-CVMUD-24 | Serviço no terceiro com a função desligada não prende a OS | must `[T0]` | `MudancasDoCombinadoContratoTest` | 🧪 |
| UC-CVMUD-25 | Entrega em partes com a função desligada não prende a OS | must `[T0]` | `MudancasDoCombinadoContratoTest` | 🧪 |
| UC-CVMUD-26 | Peça do cliente com a função desligada não prende a OS | must `[T0]` | `MudancasDoCombinadoContratoTest` | 🧪 |
| UC-CVMUD-27 | As funções que agem sozinhas nascem ligadas em quem tem o pacote, e cada empresa desliga · US-COMVIS-089 | must `[T0]` | `FuncoesCommandContratoTest` | 🧪 |
| UC-CVMUD-28 | O aviso de pronto que falha não desfaz a etapa · US-COMVIS-031 | must | `MudancasDoCombinadoContratoTest` | 🧪 |
| UC-CVMUD-29 | A empresa desliga o aviso da instalação ao cliente · US-COMVIS-090 | must `[T0]` | `FuncoesCommandContratoTest` | 🧪 |
| UC-CVMUD-30 | Função que nasce desligada não liga sozinha, nem ao abrir o módulo · US-COMVIS-089 | must `[T0]` | `FuncoesCommandContratoTest` | 🧪 |
| UC-CVMGR-01 | Só quem o cliente autorizou aprova | must | `CombinadoMediaEGrandeContratoTest` | 🧪 |
| UC-CVMGR-02 | Padrão de cor com prova | should | `CombinadoMediaEGrandeContratoTest` | 🧪 |
| UC-CVMGR-03 | Multa por atraso do contrato | must `[V0]` | `CombinadoMediaEGrandeContratoTest` | 🧪 |
| UC-CVMGR-04 | Entregar a outro e pedido de compra | should | `CombinadoMediaEGrandeContratoTest` | 🧪 |
| UC-CVMGR-05 | Duas aprovações | must `[V0]` | `CombinadoMediaEGrandeContratoTest` | 🧪 |
| UC-CVMGR-06 | Dado variável | must | `CombinadoMediaEGrandeContratoTest` | 🧪 |
| UC-CVMGR-07 | Laudo de qualidade | should | `CombinadoMediaEGrandeContratoTest` | 🧪 |
| UC-CVFPE-01 | A soma das vendas é o total | must `[V0]` | `FaturaPorEntregaContratoTest` | 🧪 |
| UC-CVFPE-02 | Centavo que não divide | must `[V0]` | `FaturaPorEntregaContratoTest` | 🧪 |
| UC-CVFPE-03 | O que não pode ser cobrado | must | `FaturaPorEntregaContratoTest` | 🧪 |
| UC-CVFPE-04 | Quem não usa segue igual | must `[T0] | `FaturaPorEntregaContratoTest` | 🧪 |
| UC-CVFPE-05 | Duas entregas faturadas juntas não cobram em dobro | must `[V0]` | `FaturaPorEntregaAoMesmoTempoTest` | 🧪 |
| UC-CVAUT-07 | A IA revisa o texto da arte | should `[T0]` | `AutomacaoDaGraficaContratoTest` | 🧪 |

## UC-CVOSF-01 · A ficha abre a OS desta empresa com peças, arquivo e instalação; a OS da 99 é 404 · `must` `[T0]`

**Dado** uma OS da empresa 98 em produção, com uma peça, um arquivo e uma instalação agendada, e uma OS gêmea da
empresa 99 com o mesmo tipo de dado e um apontamento **Quando** o operador abre a ficha da OS da 98 **Então** vêm a
etapa Produção com o próximo passo Acabamento, o cliente, o orçamento, o arquivo e a instalação da 98, e nada da 99
(nem arquivo, nem instalação, nem apontamento). Abrir a OS da 99 dá 404.

Status: 🧪

## UC-CVOSF-02 · As peças trazem medida, material e o nome e a quantidade dos acabamentos, sem preço · `must`

**Dado** a peça "Faixa" de 3 × 1 m, 2 unidades, 6 m², em lona, com 32 ilhós e 16,5 m de bainha **Quando** a ficha abre **Então**
a peça mostra exatamente isso ("Ilhós: 32 un.", "Bainha: 16,5 m"; acabamento fixo sai só com o nome), e nenhum preço, subtotal ou valor de acabamento chega à tela.

Status: 🧪

## UC-CVOSF-03 · Quem só vê abre a ficha sem ações nem link do orçamento; sem permissão 403 · `must`

**Dado** um usuário só com `comvis.os.view` **Então** ele abre a ficha sem botão de etapa, sem agendar, sem apontar e
sem o link do orçamento (o número aparece sem link). O operador com `comvis.os.update_status` e
`comvis.apontamento.create` tem as ações. Sem permissão da CV, 403.

Status: 🧪

## UC-CVOSF-04 · Iniciar e finalizar a produção pela ficha aparece nela, com os m² produzidos · `must`

**Quando** o operador inicia a produção da peça na "Plotter 1" **Então** a ficha mostra o apontamento aberto dele
nesta OS. **Quando** ele finaliza com 6,5 m² **Então** a ficha lista o apontamento finalizado com 6,5 m² produzidos
de 6 m² orçados e o nome do operador, e não há mais apontamento aberto. A etapa e o valor da OS não mudam. Com um
apontamento aberto noutra OS, a tela não oferece iniciar e leva até a OS dele.

Status: 🧪

## UC-CVOSF-05 · A Agenda aberta pela ficha já vem com a OS escolhida; OS da 99 é ignorada · `should` `[T0]`

**Quando** o gerente clica "Agendar instalação" na ficha **Então** a Agenda abre com `?os={id}` e o formulário já
vem com a OS escolhida. Um `?os=` de OS da 99 (ou de OS encerrada) é ignorado: nada vem escolhido.

Status: 🧪

## UC-CVOSF-06 · A tela do instalador sabe a OS da instalação, para abrir a ficha · `should` `[T0]`

**Dado** uma instalação agendada pela OS **Quando** o instalador abre a instalação **Então** ela traz o id da OS e a
tela oferece "Ver a OS: peças, medidas e arte". A instalação da 99 continua não encontrada.

Status: 🧪

## UC-CVOSF-07 · OS faturada mostra a venda gerada, só se a venda for desta empresa · `should` `[T0]`

**Dado** a OS ligada a uma venda da empresa **Então** a ficha mostra o número da venda com link para ela. Se a
ligação apontar para uma venda de outra empresa (linha corrompida), a ficha não mostra venda nenhuma.

Status: 🧪

## UC-CVOSF-08 · A OS abre ao lado da conversa da Jana, sem o menu e cabendo em 576px · `must`

**Quando** a ficha abre pelo link da Jana
(`/comunicacao-visual/ordens/{id}`) com `lado=1`, num quadro de 576px **Então** não há o menu do sistema (moldura
`lado`, UC-SHELL-09), nenhum elemento passa da largura do quadro e não há rolagem lateral; sem erro de JS e sem falha
crítica ou séria de acessibilidade. É a mesma rota, o mesmo controlador e as mesmas ações da ficha inteira
(UC-JUNICA-32). Teste: `tests/Browser/ComunicacaoVisual/ComunicacaoVisualTelasBrowserTest.php`, os dois
`UC-CVOSF-08 …`; na falha, o teste lista o que vazou.

Status: ⬜

## UC-CVOSF-09 · A etapa que a Jana preencheu espera a pessoa salvar na ficha · `should` `[T0]`

**Dado** que a Jana preencheu pela conversa a próxima etapa da OS (UC-JUNICA-34) **Quando** a pessoa abre a ficha
**Então** vê "A Jana preencheu, falta você salvar" com a etapa de → para. **Salvar** é o mesmo avançar etapa da tela,
com o id do rascunho; o servidor confere de novo permissão e etapa. **Descartar** fecha o rascunho e a OS fica como
estava. Se a OS mudou depois que a Jana preencheu, o aviso diz isso, mostra a etapa de agora e só oferece
Descartar; se um colega salvou com a ficha já aberta, o Salvar volta "mudou" e a ficha recarrega (UC-JUNICA-37).
Acima do Salvar, o aviso diz que a OS não volta de etapa depois de salva (UC-JUNICA-38).

Status: 🧪 (`tests/js/cv-ordem-rascunho-jana.test.tsx` e `OsRascunhoDaJanaTest`)

## UC-CVOSF-10 · Da OS entregue à prévia da NFS-e · `should` `[T0]`

**Dado** uma OS entregue que já virou venda **Quando** quem emite nota (`nfse.emit`) toca em "Emitir NFS-e" **Então** abre
a emissão com o cliente, a descrição e o valor da parte de serviço da venda (`/nfse/emitir?transaction_id=…&separada=1`,
UC-NFSEM-08); a ficha só leva até lá, quem emite é a tela do NFSe. Sem a permissão ou antes de entregar o botão não
aparece; entregue e ainda sem venda, a ficha diz que a NFS-e sai depois que a OS virar venda. OS de outra empresa é 404.
Teste: `tests/js/cv-ordem-nfse.test.tsx` · `OsFichaContratoTest` (`UC-CVOSF-10 …`) ·
`e2e/usabilidade-tarefas/tarefas2-producao.spec.ts` (T26).

Status: 🧪

## Quando o combinado muda (US-COMVIS-024..031, 2026-12-24)

> Origem: lista de casos da gráfica por porte pedida pelo [W]. Cada bloco só aparece com a função ligada na empresa.

### UC-CVMUD-01 · Função desligada responde 404 e nada muda · `must` `[T0]`

**Dado** uma empresa com as funções desligadas **Quando** alguém chama remarcar, cancelar, terceiro, entrega, pendência, mudar ou repetir **Então** a rota responde 404 e nada muda; a ficha não mostra nenhum bloco novo. Só quem cuida do cadastro (`comvis.material.manage`) liga, e só na própria empresa.
Teste: `MudancasDoCombinadoContratoTest` · `tests/js/cv-mudancas-do-combinado.test.tsx`.

Status: 🧪

### UC-CVMUD-02 · Remarcar guarda o motivo e respeita a agenda · `must`

**Dado** uma instalação agendada **Quando** remarco com dia, hora, motivo e causa **Então** a janela muda, o histórico guarda o antes e o depois, e o cliente só recebe a nova data se a pessoa marcar isso na hora. Data passada e equipe ou veículo ocupados são recusados; a própria janela antiga não conta como conflito.
Teste: `MudancasDoCombinadoContratoTest`.

Status: 🧪

### UC-CVMUD-03 · Cancelar a instalação libera a equipe · `must`

**Dado** uma instalação agendada **Quando** cancelo com motivo **Então** a equipe e o veículo podem ser agendados no mesmo horário. Sem motivo, ou já cancelada, é recusado.
Teste: `MudancasDoCombinadoContratoTest`.

Status: 🧪

### UC-CVMUD-04 · A equipe foi e não instalou · `must`

**Dado** uma instalação que já começou **Quando** marco "Não deu" **Então** ela espera nova data e segura a entrega da OS; só dá para cobrar a visita quando a causa foi do cliente.
Teste: `MudancasDoCombinadoContratoTest` · `tests/js/cv-mudancas-do-combinado.test.tsx`.

Status: 🧪

### UC-CVMUD-05 · Instalação incompleta guarda o que faltou · `should`

**Dado** que instalou só uma parte **Quando** registro **Então** o que faltou fica no histórico da OS e a entrega continua segura.
Teste: `MudancasDoCombinadoContratoTest`.

Status: 🧪

### UC-CVMUD-06 · A visita cobrada entra na venda como serviço · `must` `[V0]`

**Dado** a OS de 600,00 com uma visita de 80,00 a cobrar **Quando** ela vira venda **Então** o total é 680,00 e a visita está na linha de serviço; sem visita, a venda é idêntica à de antes.
Teste: `MudancasDoCombinadoContratoTest`.

Status: 🧪

### UC-CVMUD-07 · Cancelar a OS com a produção começada · `must` `[V0]`

**Dado** 4 de 10 m² impressos de uma OS de 600,00 **Quando** abro o cancelamento **Então** vejo a parte feita (240,00), o gasto e a sugestão; ao confirmar, a OS, as etapas pendentes e a instalação são canceladas e o valor a cobrar fica anotado. O valor da OS não muda e nenhuma venda, nota ou boleto nasce.
Teste: `MudancasDoCombinadoContratoTest`.

Status: 🧪

### UC-CVMUD-08 · Quando não dá para cancelar · `must`

**Dado** uma impressão em andamento, ou uma OS entregue ou faturada **Quando** tento cancelar **Então** é recusado, com o motivo.
Teste: `MudancasDoCombinadoContratoTest`.

Status: 🧪

### UC-CVMUD-09 · Serviço de terceiro · `must` `[V0]`

**Dado** um corte a laser enviado com custo 120,50 **Quando** tento mandar a OS para a entrega **Então** é recusado até ele voltar; voltou com defeito, tem de ser refeito. O custo entra no custo real da OS e não muda o preço. Equipamento alugado custa e não segura a saída. Fornecedor de outra empresa é recusado. Com a função desligada, o serviço que ficou fora não segura a OS (UC-CVMUD-24).
Teste: `MudancasDoCombinadoContratoTest`.

Status: 🧪

Na tela, o custo digitado com ponto (`150.50`) vale o mesmo que com vírgula: `cv-mudancas-do-combinado.test.tsx`, `UC-CVMUD-09`.

### UC-CVMUD-10 · Entrega em partes · `must`

**Dado** 2 faixas **Quando** entrego 1 **Então** falta 1 e a OS não conclui; não dá para entregar mais do que falta; a peça que voltou com avaria volta a faltar; as etiquetas saem numeradas "1 de 3". Com a função desligada, o que falta entregar não segura a OS (UC-CVMUD-25).
Teste: `MudancasDoCombinadoContratoTest`.

Status: 🧪

### UC-CVMUD-11 · Pendências antes de instalar · `must`

**Dado** uma pendência do local ou de documento **Quando** tento agendar **Então** é recusado, e documento que vence antes do dia também; pendência de segurança ou de carga trava a conclusão da instalação. Desligada a função, nada trava.
Teste: `MudancasDoCombinadoContratoTest`.

Status: 🧪

### UC-CVMUD-12 · Aviso de pronto · `should`

**Dado** a OS chegando à etapa Entrega **Quando** a função está ligada **Então** o cliente recebe um aviso, uma vez; desligada, nada sai. A data em que ficou pronta é guardada sempre.
Teste: `MudancasDoCombinadoContratoTest`.

Status: 🧪

### UC-CVMUD-13 · Nada de outra empresa · `must` `[T0]`

**Dado** OS, instalação, terceiro e pendência da empresa 99 **Quando** a 98 chama qualquer uma das rotas novas **Então** recebe 404 e nada muda.
Teste: `MudancasDoCombinadoContratoTest`.

Status: 🧪

### UC-CVMUD-15 · A ficha mostra valor e custo só para quem pode · `must` `[LGPD]`

**Dado** um terceiro com custo e uma visita a cobrar **Quando** quem não vê orçamento nem custo abre a ficha **Então** esses números não chegam à página.
Teste: `MudancasDoCombinadoContratoTest` · `tests/js/cv-mudancas-do-combinado.test.tsx`.

Status: 🧪

### UC-CVMUD-16 · Ligar por empresa, em grupos · `must` `[T0]`

**Dado** funções publicadas e desligadas **Quando** ligo um grupo delas numa empresa pelo comando **Então** só essa empresa muda, a saída diz como estava e como ficou, e função que manda mensagem ao cliente é recusada.
Teste: `FuncoesCommandContratoTest`.

Status: 🧪

## Dia a dia da OS (US-COMVIS-034..038, 2026-12-24)

> Origem: a mesma lista de casos da gráfica. Tudo desligado por empresa.

### UC-CVMUD-17 · A entrega diz o que saiu · `must`

**Dado** uma OS com duas faixas **Quando** entrego uma **Então** o registro mostra "1 × Faixa" e quem recebeu. "Mudar o pedido" explica o que acontece e só abre a versão nova depois da confirmação.
Teste: `MudancasDoCombinadoContratoTest` · `tests/js/cv-mudancas-do-combinado.test.tsx`.

Status: 🧪

A OS entregue de uma vez, sem registro de entrega, aparece completa; a etiqueta do volume traz as peças.

### UC-CVMUD-18 · OS cancelada fecha o que ficou fora · `must`

**Dado** uma OS cancelada com serviço no terceiro e uma peça do cliente **Quando** registro a volta ou o cancelamento e devolvo a peça **Então** os dois fecham; nada novo entra na OS.
Teste: `MudancasDoCombinadoContratoTest`.

Status: 🧪

### UC-CVMUD-19 · A mesma entrega enviada de novo não conta duas vezes · `must` `[V0]`

**Dado** uma entrega gravada cuja resposta se perdeu **Quando** a pessoa grava de novo o mesmo formulário, mesmo na última entrega ou com a OS já concluída **Então** vale a que já entrou e o que falta não muda; com outra quantidade, recusa. Uma segunda entrega igual, em outro formulário, conta.
Teste: `MudancasDoCombinadoContratoTest` · `tests/js/cv-mudancas-do-combinado.test.tsx`.

Status: 🧪

### UC-CVMUD-20 · As três funções consertadas nascem ligadas, e cada empresa desliga · `must` `[T0]`

**Dado** uma empresa com o pacote da Comunicação Visual que nunca escolheu **Quando** esta versão é publicada **Então** a proposta com opções, a entrega em partes e o faturar por entrega ficam ligados nela; quem já tinha desligado continua sem, e qualquer uma desliga na tela Materiais. Faturar por entrega só aparece onde a venda da OS está ligada.
Teste: `FuncoesCommandContratoTest`.

Status: 🧪

### UC-CVMUD-21 · As funções só de tela nascem ligadas em quem tem o pacote, e cada empresa desliga · `must` `[T0]`

**Dado** uma empresa com o pacote da Comunicação Visual **Quando** esta versão é publicada **Então** ficam ligadas nela as funções que só acrescentam tela, botão ou aviso interno e que ela nunca escolheu. A que ela já tinha desligado continua desligada, e a que ela ligou por conta própria continua ligada. Empresa sem o pacote não recebe nada. Desfazer a publicação tira só o que ela ligou e ninguém mexeu depois.
Teste: `FuncoesCommandContratoTest`.

Status: 🧪

### UC-CVMUD-22 · A empresa que recebe o pacote depois abre o módulo com elas ligadas · `must` `[T0]`

**Dado** uma empresa que recebeu o pacote depois da publicação **Quando** alguém dela abre o orçamento ou Materiais **Então** as funções que ela nunca escolheu ficam ligadas, as só de tela e as que agem sozinhas, e as telas do módulo abrem com todas juntas, até a do dia da equipe de rua. O administrador do sistema navegando não liga nada, a empresa sem o pacote não abre, e a empresa vizinha fica como estava. O que foi desligado em Materiais não volta a ligar.
Teste: `FuncoesCommandContratoTest`.

Status: 🧪

### UC-CVMUD-23 · Cada função é só de tela ou das que agem sozinhas · `must`

**Dado** a lista de funções da gráfica **Quando** uma função é criada **Então** ela entra em uma lista só: a das que só acrescentam tela, ou a das que agem sozinhas, com a frase do que ela muda. A venda no financeiro e a mensagem ao cliente nunca entram na primeira. Cada lista tem a sua publicação, com as mesmas funções da lista.
Teste: `FuncoesCommandContratoTest`.

Status: 🧪

### UC-CVDIA-09 · OS parada não muda de etapa · `must`

**Dado** uma OS parada esperando o cliente **Quando** alguém (ou a Jana) tenta mudar a etapa **Então** a tela recusa, diz o motivo e pede "Voltar a produzir". Com a função desligada, a OS não fica presa.
Teste: `DiaADiaDaOsContratoTest` · `tests/js/cv-mudancas-do-combinado.test.tsx`.

Status: 🧪

### UC-CVDIA-10 · Desfazer o uso do retalho · `should` `[T0]`

**Dado** um retalho marcado na OS por engano **Quando** toco em "Não usei" **Então** ele volta para a sobra e o histórico guarda os dois registros. Depois da entrega não volta; o de outra empresa responde 404.
Teste: `DiaADiaDaOsContratoTest`.

Status: 🧪

### UC-CVDIA-01 · Parar esperando o cliente · `must`

**Dado** uma OS com prazo **Quando** paro porque falta aprovar a arte e volto seis dias depois **Então** o prazo anda seis dias e o histórico mostra os dois momentos.
Teste: `DiaADiaDaOsContratoTest` · `tests/js/cv-regras-de-preco.test.tsx`.

Status: 🧪

### UC-CVDIA-02 · Parada há mais de 30 dias · `should`

**Dado** uma OS parada **Quando** passa de 30 dias **Então** a ficha pede para rever o preço.
Teste: `DiaADiaDaOsContratoTest`.

Status: 🧪

### UC-CVDIA-03 · Alteração de arte além do combinado · `must` `[V0]`

**Dado** duas alterações inclusas e 35,00 cada extra **Quando** registro a terceira e a quarta **Então** 70,00 entram na venda da OS como serviço.
Teste: `DiaADiaDaOsContratoTest`.

Status: 🧪

### UC-CVDIA-04 · Retalho que serve · `should`

**Dado** sobras guardadas com a medida **Quando** abro uma OS do mesmo material **Então** aparecem as que cabem na peça, a menor primeiro, e cada uma sai uma vez só.
Teste: `DiaADiaDaOsContratoTest`.

Status: 🧪

### UC-CVDIA-05 · Peça do cliente · `must`

**Dado** um veículo deixado para envelopar **Quando** registro o estado, um dano e tento entregar a OS **Então** a OS só conclui depois da devolução. Com a função desligada, a peça que ficou na gráfica não segura a OS (UC-CVMUD-26).
Teste: `DiaADiaDaOsContratoTest` · `tests/js/cv-regras-de-preco.test.tsx`.

Status: 🧪

### UC-CVDIA-06 · Garantia por material · `should`

**Dado** material com 12 meses de garantia **Quando** abro a OS entregue **Então** vejo até quando vale e se já venceu.
Teste: `DiaADiaDaOsContratoTest`.

Status: 🧪

### UC-CVDIA-07 · Conferir a arte · `must`

**Dado** uma imagem ou PDF na OS **Quando** abro a ficha **Então** aviso de qualidade baixa, proporção diferente da peça ou cor de tela; arquivo vetorial não é medido.
Teste: `DiaADiaDaOsContratoTest` · `tests/js/cv-regras-de-preco.test.tsx`.

Status: 🧪

### UC-CVDIA-08 · Nada de outra empresa · `must` `[T0]`

**Dado** OS, retalho e peça da empresa 99 **Quando** a 98 tenta mexer **Então** é 404 em todas as rotas.
Teste: `DiaADiaDaOsContratoTest`.

Status: 🧪

## Backlog — prosa honesta, sem id

- `[BACKLOG]` Imprimir a ficha da OS para a produção (folha de produção em PDF), no mesmo padrão do PDF do orçamento.
- `[BACKLOG]` Concluir a instalação avançar a OS sozinha (lacuna B4, segunda metade; já no backlog da lista).

## Trilha do tempo
- 2026-12-14 · [CC] nasce na onda E (telas da gráfica no ar, parte 1): ficha, apontamento pela tela e Agenda com a OS escolhida.
- 2026-12-15 · [CC] UC-CVOSF-08: a ficha ao lado da conversa da Jana, medida a 576px (etapa 3 do RUNBOOK-tela-unica §8).
- 2026-12-15 · [CC] UC-CVOSF-09: o rascunho da Jana aparece na ficha com Salvar e Descartar.
- 2026-12-15 · [CC] UC-CVOSF-09: o Salvar sobre OS que um colega mudou não grava e mostra a etapa de agora (UC-JUNICA-37).
- 2026-12-15 · [CC] UC-CVOSF-09: o aviso diz antes do Salvar que a etapa não tem volta (UC-JUNICA-38).
- 2026-12-21 · [CC] UC-CVOSF-10: "Emitir NFS-e" na ficha entregue, da régua de usabilidade (T26).
- 2026-12-24 · [CC] UC-CVDIA-01..08: espera do cliente, alteração de arte, retalho, peça do cliente, garantia e conferência da arte, desligados por empresa.
- 2026-12-24 · [CC] UC-CVMUD-17, 18, UC-CVDIA-09, 10: consertos do primeiro uso numa empresa de demonstração.
- 2026-12-24 · [CC] UC-CVMUD-01..15: remarcar, cancelar, terceiro, entrega em partes, pendências e aviso de pronto, desligados por empresa.
- 2026-12-24 · [CC] UC-CVOSF-02: a ficha passa a dizer quantos ilhós e quantos metros de bainha; antes só o nome chegava à produção (ensaio na empresa de demonstração).
- 2026-12-30 · [CC] UC-CVMUD-21..23: as funções só de tela ficam ligadas em quem tem o pacote e nunca escolheu; UC-CVMUD-01 passa a falar da função desligada.
- 2026-12-30 · [CC] UC-CVMUD-24..26: serviço no terceiro, entrega em partes e peça do cliente só seguram a OS com a função ligada; desligar com algo em aberto não prende mais.
- 2026-12-30 · [CC] UC-CVMUD-27 e 28, UC-CVFEC-08..10, UC-CVLIB-07: as funções que agem sozinhas também nascem ligadas; a venda da OS cria os produtos na primeira venda e deixa como está a OS entregue antes; desligar a liberação solta a OS que esperava arte ou sinal.
- 2026-12-31 · [CC] UC-CVMUD-29: o WhatsApp da instalação marcada e da concluída vira função da empresa.

### UC-CVRUA-18 · Licença, ART e autorização com os dados que o fiscal pede · `must`

**Dado** a autorização que só permite das 22h às 6h **Quando** marco de manhã **Então** é recusado; número, responsável e o arquivo ficam na OS.
Teste: `EquipeDeRuaContratoTest`.

Status: 🧪

## Envelopamento de veículo (US-COMVIS-068)

### UC-CVENV-01 · Vistoria assinada · `must`

**Quando** registro quilometragem, avaria com foto e assinatura **Então** a vistoria fica guardada e não muda mais.
Teste: `EnvelopamentoContratoTest`.

Status: 🧪

### UC-CVENV-02 · Sem vistoria não começa · `must`

**Dado** um veículo sem a assinatura **Quando** avanço para a aplicação **Então** é recusado.
Teste: `EnvelopamentoContratoTest`.

Status: 🧪

### UC-CVENV-03 · Vaga sem choque · `must`

**Quando** ponho dois veículos na mesma vaga e hora **Então** a recusa diz qual está lá.
Teste: `EnvelopamentoContratoTest`.

Status: 🧪

### UC-CVENV-04 · Data de devolver e conferência · `must`

**Dado** a data vencida **Então** aparece o atraso; devolver pede tudo conferido e guarda os cuidados.
Teste: `EnvelopamentoContratoTest`.

Status: 🧪

### UC-CVENV-05 · Painéis numerados · `should`

**Dado** uma peça mais larga que a bobina **Quando** peço o mapa **Então** vejo cada painel, a sobreposição e onde começa.
Teste: `EnvelopamentoContratoTest`.

Status: 🧪

### UC-CVENV-06 · Histórico pela placa · `must` `[T0]`

**Quando** busco a placa **Então** vejo tudo o que já foi feito nela, só nesta empresa.
Teste: `EnvelopamentoContratoTest`.

Status: 🧪

### UC-CVENV-07 · Vistoria e devolução na tela · `must`

**Quando** falta quilometragem, desenho, nome ou aceite **Então** o botão não libera; a devolução pede todos os itens.
Teste: `tests/js/cv-fachada-e-veiculo.test.tsx`.

Status: 🧪

### UC-CVENV-08 · Mapa de montagem na tela · `should`

**Quando** toco em painéis **Então** vejo o desenho numerado e a posição de cada um.
Teste: `tests/js/cv-fachada-e-veiculo.test.tsx`.

Status: 🧪

## Gráfica média e grande (US-COMVIS-043 a 048), cada parte com a sua função ligada

### UC-CVMGR-01 · Só quem o cliente autorizou aprova · `must`

**Dado** pessoas autorizadas cadastradas para o cliente **Quando** alguém aceita pelo link **Então** a página pede o nome, só aceita o de uma delas e guarda quem foi; sem cadastro, aceita como sempre.
Teste: `CombinadoMediaEGrandeContratoTest` · `tests/js/cv-media-e-grande.test.tsx`.

Status: 🧪

### UC-CVMGR-02 · Padrão de cor com prova · `should`

**Dado** a cor da marca do cliente cadastrada **Quando** abro uma OS dele **Então** vejo a referência e se a prova está aprovada, vencida ou se falta.
Teste: `CombinadoMediaEGrandeContratoTest`.

Status: 🧪

### UC-CVMGR-03 · Multa por atraso do contrato · `must` `[V0]`

**Dado** 2% ao dia até 10% sobre um pedido de 1.000,00 **Quando** a OS atrasa 3 e depois 10 dias **Então** a ficha mostra 60,00 e depois 100,00, só para quem vê valor, e o valor da OS não muda.
Teste: `CombinadoMediaEGrandeContratoTest`.

Status: 🧪

### UC-CVMGR-04 · Entregar a outro e pedido de compra · `should`

**Dado** uma agência que compra e outro que recebe **Quando** preencho no orçamento **Então** sai no documento, na OS, na etiqueta e na cobrança.
Teste: `CombinadoMediaEGrandeContratoTest`.

Status: 🧪

### UC-CVMGR-05 · Duas aprovações · `must` `[V0]`

**Dado** um orçamento acima do valor da empresa **Quando** quero mandar o link ou criar a OS **Então** espera o comercial e o financeiro, pessoas diferentes; se o total muda, aprova de novo.
Teste: `CombinadoMediaEGrandeContratoTest` · `tests/js/cv-media-e-grande.test.tsx`.

Status: 🧪

### UC-CVMGR-06 · Dado variável · `must`

**Dado** uma lista de nomes ou números **Quando** colo na peça **Então** vazio e repetido são recusados com o número da linha, e depois só os que falharam aparecem para reimprimir.
Teste: `CombinadoMediaEGrandeContratoTest` · `tests/js/cv-media-e-grande.test.tsx`.

Status: 🧪

### UC-CVMGR-07 · Laudo de qualidade · `should`

**Dado** uma OS em acabamento **Quando** registro a conferência **Então** o lote só sai aprovado com tudo certo, e o laudo abre em PDF.
Teste: `CombinadoMediaEGrandeContratoTest`.

Status: 🧪

### UC-CVFPE-01 · A soma das vendas é o total · `must` `[V0]`

**Dado** um pedido de 750,00 entregue em partes **Quando** cobro duas entregas e concluo a OS **Então** as vendas somam 750,00 ao centavo, pela conta e pelas linhas gravadas; tocar duas vezes não cobra de novo.
Teste: `FaturaPorEntregaContratoTest`.

Status: 🧪

### UC-CVFPE-02 · Centavo que não divide · `must` `[V0]`

**Dado** três peças por 100,00 **Quando** cobro uma de cada vez **Então** saem 33,33, 33,33 e 33,34.
Teste: `FaturaPorEntregaContratoTest`.

Status: 🧪

### UC-CVFPE-03 · O que não pode ser cobrado · `must`

**Dado** a última parte do pedido ou uma OS com parte já cobrada **Quando** tento cobrar a última ou cancelar a OS **Então** a tela recusa e diz o que fazer.
Teste: `FaturaPorEntregaContratoTest`.

Status: 🧪

### UC-CVFPE-04 · Quem não usa segue igual · `must` `[T0]`

**Dado** uma OS sem entrega cobrada **Quando** ela é concluída **Então** sai uma venda só, como sempre; e outra empresa não cobra esta entrega.
Teste: `FaturaPorEntregaContratoTest`.

Status: 🧪

### UC-CVFPE-05 · Duas entregas faturadas juntas não cobram em dobro · `must` `[V0]`

**Dado** duas entregas da mesma OS **Quando** duas pessoas faturam uma cada no mesmo instante **Então** a soma cobrada é o valor do que saiu, e a segunda responde que não há valor novo. A mesma entrega faturada duas vezes vira uma venda só.
Teste: `FaturaPorEntregaAoMesmoTempoTest`.

Status: 🧪

## Depois do percurso de 24/12

### UC-CVRUA-26 · Licença vencida não trava a obra para sempre · `must`

**Dado** um documento vencido em "Antes de instalar" **Quando** coloco a validade nova na linha, incluo a renovada com o mesmo nome ou tiro o item **Então** a equipe volta a poder registrar a chegada; o que foi renovado ou tirado, por quem e quando, fica em "O que mudou". Os campos têm o nome à vista e a tela diz o que cada item segura.
Teste: `EquipeDeRuaContratoTest` · `tests/js/cv-rua-consertos.test.tsx`.

Status: 🧪

### UC-CVRUA-30 · A instalação diz quem vai e o que faltou · `should`

**Quando** abro a ficha da OS **Então** cada instalação mostra a equipe e o veículo, e a que ficou com retorno diz o que faltou.
Teste: `EquipeDeRuaContratoTest`.

Status: 🧪

## UC-CVAUT-07 · A IA revisa o texto da arte · `should` `[T0]`

**Dado** uma arte em imagem ou PDF na OS **Quando** peço a revisão **Então** a IA aponta o trecho, a correção e o motivo; o mesmo arquivo não é pago duas vezes, e no limite de IA do mês a tela diz isso. Arquivo de outra empresa responde 404.
Teste: `AutomacaoDaGraficaContratoTest` · `tests/js/cv-automacao.test.tsx`.

Status: 🧪

## Sinal e saldo da OS (US-COMVIS-081)

### UC-CVSDO-01 · O saldo certo · `must` `[V0]`

**Dado** o sinal pago e um serviço combinado depois **Quando** abro a OS **Então** vejo o total, o recebido e quanto falta; receber mais que o saldo é recusado.
Teste: `SaldoDaOsContratoTest`.

Status: 🧪

### UC-CVSDO-02 · Registro por engano · `must`

**Quando** desfaço o pagamento registrado **Então** o saldo volta; valor, forma e dia são conferidos.
Teste: `SaldoDaOsContratoTest`.

Status: 🧪

### UC-CVSDO-03 · Instalada com saldo · `must`

**Dado** a obra instalada com saldo **Quando** abro a atenção do dia **Então** aparece com o texto pronto para o cliente, com o valor só para quem vê orçamento (UC-CVFIC-07), e nada é enviado.
Teste: `SaldoDaOsContratoTest`.

Status: 🧪

### UC-CVSDO-04 · A venda leva o sinal · `must` `[V0]`

**Dado** o sinal registrado **Quando** a OS vira venda **Então** ele entra como pagamento uma vez, e só o saldo fica a receber.
Teste: `SaldoDaOsContratoTest`.

Status: 🧪

### UC-CVSDO-05 · De outra empresa, desligada e sem ver valor · `must` `[T0]`

**Então** 404 para outra empresa e com a função desligada; 403 para quem não vê valor.
Teste: `SaldoDaOsContratoTest`.

Status: 🧪

### UC-CVSDO-06 · O cartão na ficha · `must`

**Quando** registro o que o cliente pagou **Então** a tela pede valor e forma; depois da venda, não dá para mexer.
Teste: `tests/js/cv-rede-e-atencao.test.tsx`.

Status: 🧪

## Arte aprovada e sinal pago antes de produzir (US-COMVIS-082, por empresa)

### UC-CVLIB-01 · Não produz sem arte e sinal · `must` `[V0]`

**Dado** a função ligada com sinal de 40% **Quando** a OS nasce da calculadora **Então** ela fica parada, a etapa Produção é recusada com o que falta, e quando a arte é aprovada e o sinal entra inteiro ela volta sozinha com o prazo da OS e o de cada peça andando os mesmos dias.
Teste: `OsDaCalculadoraContratoTest` · `tests/js/cv-os-da-calculadora.test.tsx`.

Status: 🧪

### UC-CVLIB-02 · O sinal do cliente vale antes · `must` `[V0]`

**Dado** um cliente com sinal próprio no cadastro **Então** vale o dele; zero dispensa. Sem o registro de pagamentos ligado, só a arte conta.
Teste: `OsDaCalculadoraContratoTest`.

Status: 🧪

### UC-CVLIB-03 · Mudou a arte, aprova de novo · `must`

**Quando** o cliente pede alteração **Então** a aprovação cai e a OS espera outra; a Jana ao lado também não passa por cima.
Teste: `OsDaCalculadoraContratoTest` · `tests/js/cv-os-da-calculadora.test.tsx`.

Status: 🧪

### UC-CVLIB-04 · Desligar não deixa OS presa · `must` `[T0]`

**Então** outra empresa é 404, quem não muda OS é 403, a OS que já produzia segue, e desligar a função solta a que estava esperando.
Teste: `OsDaCalculadoraContratoTest`.

Status: 🧪

### UC-CVLIB-05 · A máquina espera junto · `must` `[V0]`

**Dado** a OS sem arte ou sem sinal, ou parada por um dos dois **Quando** tento iniciar a impressão **Então** o cronômetro recusa e a ficha diz por quê, sem o botão. A OS que já produzia segue, e desligada a máquina começa como sempre.
Teste: `OsDaCalculadoraContratoTest` · `tests/js/cv-media-e-grande.test.tsx`.

Status: 🧪

### UC-CVLIB-06 · Arte trocada com a OS já em produção · `must` `[V0]`

**Dado** a arte aprovada e a OS na produção **Quando** o arquivo aprovado é trocado ou retirado, ou o cliente pede alteração **Então** a aprovação cai, a ficha diz que a arte mudou, e a máquina não começa peça nova até alguém registrar quem aprovou de novo. A OS segue na produção e o prazo não para. Foto ou arquivo a mais, ou tirar o que entrou depois da aprovação, não derruba nada.
Teste: `OsDaCalculadoraContratoTest` · `tests/js/cv-os-da-calculadora.test.tsx`.

Status: 🧪

### UC-CVLIB-07 · Desligar solta a OS mesmo com a espera do cliente ligada · `must` `[T0]`

**Dado** a liberação da produção e a espera do cliente ligadas, uma OS parada esperando a arte e outra que a equipe parou porque falta o cliente mandar algo **Quando** desligo a liberação em Materiais **Então** a que esperava a arte volta ao trabalho, com o prazo andando os dias parados, e vai para a produção; a parada por outro motivo continua parada. A OS que a equipe para à mão por arte ou sinal com a liberação já desligada fica como a equipe deixou; parada assim com a liberação ligada, ela também volta ao desligar, porque as duas ficam gravadas do mesmo jeito.
Teste: `OsDaCalculadoraContratoTest`.

Status: 🧪

## Material que sai do estoque (US-COMVIS-083, por empresa)

### UC-CVBXA-01 · Sai o impresso e o perdido · `must` `[V0]`

**Dado** dois lotes de lona **Quando** a impressão termina com perda **Então** sai a soma dos dois pelo custo de cada lote, e a entrega tira só o que ninguém apontou, uma vez.
Teste: `OsDaCalculadoraContratoTest`.

Status: 🧪

### UC-CVBXA-02 · O que não dá para baixar aparece · `must`

**Então** material do cliente não sai; sem compra lançada sai sem custo e a ficha avisa; material sem produto com estoque é listado. Nada trava a produção.
Teste: `OsDaCalculadoraContratoTest` · `tests/js/cv-os-da-calculadora.test.tsx`.

Status: 🧪

### UC-CVBXA-03 · Desligada não mexe no estoque · `must` `[T0]`

**Então** nada sai com a função desligada, nem na outra empresa.
Teste: `OsDaCalculadoraContratoTest`.

Status: 🧪

### UC-CVBXA-04 · Chapa inteira cobrada, chapa inteira baixada · `must` `[V0]`

**Dado** 3 placas de 1 × 1 m em chapa de 2,44 × 1,22, que o orçamento cobrou como 2 chapas **Quando** a OS é entregue sem apontamento **Então** saem 5,954 m², e não 3; mudar o cadastro depois não muda a conta, entregar de novo não tira outra vez, e o pós-cálculo usa esse custo.
Teste: `OsDaCalculadoraContratoTest`.

Status: 🧪

### UC-CVBXA-05 · A perda sai junto, o mínimo não · `must` `[V0]`

**Dado** material com 10% de perda **Quando** a OS é entregue sem apontamento **Então** 8 m² tiram 8,8. A peça menor que o mínimo tira a área dela com a perda: o mínimo é só preço.
Teste: `OsDaCalculadoraContratoTest`.

Status: 🧪

### UC-CVBXA-06 · O medido vale mais que o previsto · `must` `[V0]`

**Então** a peça apontada inteira não tira mais nada na entrega, mesmo com perda no cadastro; a apontada em parte tira o resto da área na proporção do orçamento (8 m² com 10% de perda, 3 bons e 1 perdido: saem 4 ao terminar e 5 × 1,10 = 5,5 na entrega); o perdido não conta como peça pronta nem como sobra; na chapa apontada também vale o medido, sem completar até a chapa inteira (decisão do dono pendente); e o que uma peça gastou a mais não abate da peça que ninguém apontou.
Teste: `OsDaCalculadoraContratoTest`.

Status: 🧪

### UC-CVBXA-07 · Chapa não sai de quem não deve · `must` `[T0]`

**Então** nada sai com o material do cliente, com a função desligada, nem do estoque de outra empresa.
Teste: `OsDaCalculadoraContratoTest`.

Status: 🧪

### UC-CVBXA-08 · Sobra que virou retalho não sai duas vezes · `must` `[V0]`

**Dado** a sobra da chapa guardada como retalho com a OS de origem já entregue **Quando** outra OS marca esse retalho **Então** a peça que cabe nele não tira material, nem ao imprimir nem ao entregar. Retalho sem OS de origem, ou cuja sobra ainda não saiu do estoque, não muda a baixa.
Teste: `OsDaCalculadoraContratoTest`.

Status: 🧪

### UC-CVBXA-09 · Impressão em andamento segura a entrega · `must` `[V0]`

**Dado** um trabalho começado e não terminado na OS, com a função ligada **Quando** tento entregar **Então** a etapa é recusada, com quem e em qual máquina. Trabalho terminado depois da entrega fica registrado e não tira material de novo. Desligada, a entrega segue como antes.
Teste: `OsDaCalculadoraContratoTest`.

Status: 🧪

### UC-CVBXA-10 · Retalho que cobre parte ou tudo · `must` `[V0]`

**Dado** 3 placas orçadas em 2 chapas e 1 delas saindo de retalho **Então** a entrega tira 1 chapa, que é o que as outras 2 gastam. Quando o retalho cobre a OS inteira, nada sai e o custo do material é zero no pós-cálculo e no lucro; sem essa prova, o custo continua desconhecido.
Teste: `OsDaCalculadoraContratoTest`.

Status: 🧪

### UC-CVBXA-11 · A ficha explica o material · `must` `[V0]`

**Então** a peça mostra o material previsto com o motivo ("2 chapas inteiras", "com 10% de perda") e, antes da entrega, a ficha diz "Vai sair na entrega: X m²". O número é o que a entrega tira, calculado no servidor.
Teste: `OsDaCalculadoraContratoTest` · `tests/js/cv-os-da-calculadora.test.tsx` · `tests/js/cv-ficha-da-os.test.tsx`.

Status: 🧪

## Material guardado para a OS (US-COMVIS-085, por empresa)

### UC-CVRES-01 · Desligada, nada é guardado · `must` `[T0]`

**Então** aprovar não guarda nada e nenhuma OS é segurada. A função também não vale sem a baixa do estoque ligada.
Teste: `ReservaEMetroDaBobinaContratoTest`.

Status: 🧪

### UC-CVRES-02 · Aprovou, guardou; a falta chega a quem compra · `must` `[V0]`

**Dado** 40 m² de lona **Quando** a OS A (30 m²) e depois a B (15 m²) são aprovadas **Então** o saldo segue 40, ficam 10 livres, a ficha da B diz que faltam 5 e a lista de compras pede 5. Aprovar de novo não guarda duas vezes.
Teste: `ReservaEMetroDaBobinaContratoTest` · `tests/js/cv-material-da-os.test.tsx`.

Status: 🧪

### UC-CVRES-03 · A outra OS não usa o que está guardado · `must` `[V0]`

**Então** a B não vai para a produção nem começa a imprimir enquanto a A tem material guardado na frente, e a mensagem diz quanto falta. A impressão da A consome a reserva dela, sem tirar duas vezes. Se ninguém está na frente, a falta de saldo só avisa.
Teste: `ReservaEMetroDaBobinaContratoTest`.

Status: 🧪

### UC-CVRES-04 · Cancelar solta uma vez só · `must` `[V0]`

**Quando** a A é cancelada **Então** os 30 m² voltam a ficar livres uma vez e a falta da B some. Reaberta, a A guarda de novo, atrás da B. Excluir também solta.
Teste: `ReservaEMetroDaBobinaContratoTest`.

Status: 🧪

### UC-CVRES-05 · Passar a vez e guardar OS antiga · `must`

**Então** quem reservou depois passa na frente pelo botão; a OS aprovada antes de ligar a função guarda pelo botão, e o segundo clique não repete.
Teste: `ReservaEMetroDaBobinaContratoTest`.

Status: 🧪

### UC-CVRES-06 · A entrega consome a reserva · `must` `[V0]`

**Quando** a OS é entregue sem apontamento **Então** sai do saldo e do lote o que estava guardado. Reaberta, não guarda o que já saiu.
Teste: `ReservaEMetroDaBobinaContratoTest`.

Status: 🧪

### UC-CVRES-07 · Recusa na rota; desligar solta · `must` `[T0]`

**Então** quem só vê recebe 403, a OS da 99 é 404, com a função desligada a rota é 404, e desligar solta todas as reservas.
Teste: `ReservaEMetroDaBobinaContratoTest`.

Status: 🧪

## Metro real da bobina (US-COMVIS-086, por empresa)

### UC-CVBOB-01 · Desligada, o apontamento tira na hora · `must` `[T0]`

**Então** nada muda: sai o impresso e o perdido ao terminar, e a rota do metro é 404.
Teste: `ReservaEMetroDaBobinaContratoTest`.

Status: 🧪

### UC-CVBOB-02 · Duas OS juntas na bobina · `must` `[V0]`

**Dado** 4 peças de 0,75 × 0,60 de duas OS, com o arranjo aceito na bobina de 1,50 **Quando** o operador confirma 1,20 m **Então** sai 1,80 m² do saldo e do lote, e cada OS fica com 0,60 m e metade do custo. A segunda confirmação, pela outra OS, é recusada, e a entrega não tira de novo.
Teste: `ReservaEMetroDaBobinaContratoTest`.

Status: 🧪

### UC-CVBOB-03 · Previsto, real e diferença · `must` `[V0]`

**Dado** previsto 4 m **Quando** saem 5 m, com 0,5 perdido **Então** a ficha mostra 1 m a mais (25%), o custo real vai para a OS e o perdido entra nos números do mês pelo motivo. Perda sem motivo, perda maior que o usado e metro que não dá as peças são recusados. O mesmo envio repetido não grava de novo. Quem não vê custo não recebe o valor.
Teste: `ReservaEMetroDaBobinaContratoTest` · `tests/js/cv-material-da-os.test.tsx`.

Status: 🧪

### UC-CVBOB-04 · Desfazer uma vez só · `must` `[V0]`

**Então** o material volta ao mesmo lote e ao saldo uma vez. Depois da entrega não se desfaz.
Teste: `ReservaEMetroDaBobinaContratoTest`.

Status: 🧪

### UC-CVBOB-05 · Ninguém informou o metro · `must` `[V0]`

**Então** a entrega tira o impresso e o perdido apontados, como sem a função. Se o metro foi informado, vale o metro.
Teste: `ReservaEMetroDaBobinaContratoTest`.

Status: 🧪

### UC-CVBOB-06 · Imprimiu só uma parte · `must` `[V0]`

**Então** o previsto passa a ser o que falta, e o resto sai na próxima confirmação ou na entrega.
Teste: `ReservaEMetroDaBobinaContratoTest`.

Status: 🧪

### UC-CVBOB-07 · A sobra do rolo · `should` `[V0]`

**Dado** o lote da bobina informado **Então** a ficha compara a sobra medida com a da conta. Com retalhos ligados, a sobra pode ser guardada; ela continua no saldo, e desfazer a retira da prateleira.
Teste: `ReservaEMetroDaBobinaContratoTest`.

Status: 🧪

### UC-CVBOB-08 · Recusa na rota; consome a reserva · `must` `[T0]`

**Então** quem não aponta recebe 403, a OS da 99 é 404 e só quem muda a OS desfaz. O metro confirmado consome o que estava guardado, e desfazer guarda de novo.
Teste: `ReservaEMetroDaBobinaContratoTest`.

Status: 🧪

## A OS entregue vira venda, por empresa (US-COMVIS-084)

### UC-CVFEC-01 · Venda com comissão, sinal e parcelas · `must` `[V0]`

**Dado** que o administrador ligou **Quando** a OS é entregue **Então** nasce uma venda com o total do orçamento, o vendedor na comissão, o sinal como pagamento e o saldo nas parcelas combinadas, fechando no centavo. Sem nota nem boleto.
Teste: `OsDaCalculadoraContratoTest` · `tests/js/cv-os-da-calculadora.test.tsx`.

Status: 🧪

### UC-CVFEC-02 · Cancelada com valor vira venda · `must` `[V0]`

**Quando** cancelo cobrando parte **Então** a venda é desse valor mais a visita perdida e a arte extra já feitas, igual ao saldo da OS; o que foi pago entra até ele, e a ficha mostra quanto devolver e registra a devolução.
Teste: `OsDaCalculadoraContratoTest` · `tests/js/cv-os-da-calculadora.test.tsx`.

Status: 🧪

### UC-CVFEC-03 · Receber o cancelamento pela OS · `must` `[V0]`

**Dado** a venda desligada **Então** recebo pela própria OS até o valor combinado no cancelamento.
Teste: `OsDaCalculadoraContratoTest`.

Status: 🧪

### UC-CVFEC-04 · Produto e serviço separados · `must` `[V0]`

**Então** a venda se divide na parte da NF-e e na da NFS-e, com o desconto na proporção, e a natureza segue pendente até o contador decidir.
Teste: `OsDaCalculadoraContratoTest`.

Status: 🧪

### UC-CVFEC-05 · Só liga com o cadastro certo · `must`

**Dado** o produto do faturamento controlando estoque **Então** a função não liga e diz por quê; pelo terminal também não.
Teste: `OsDaCalculadoraContratoTest`.

Status: 🧪

### UC-CVFEC-06 · Entregue e a venda não nasceu · `must` `[V0]`

**Dado** a OS entregue com a função ligada e um cadastro errado **Então** a ficha avisa, "Criar a venda" diz o motivo e, arrumado o cadastro, cria uma só. A entregue antes de ligar não avisa nem cria.
Teste: `OsDaCalculadoraContratoTest` · `tests/js/cv-os-da-calculadora.test.tsx`.

Status: 🧪

### UC-CVFEC-07 · Ligar a venda da OS pelo modo suporte · `must` `[T0]`

**Dado** o administrador do oimpresso dentro da empresa de um cliente pelo modo suporte **Quando** liga "Venda da OS entregue" **Então** a função liga só nessa empresa. Quem não é administrador, mesmo no modo suporte, é recusado com o motivo.
Teste: `OsDaCalculadoraContratoTest`.

Status: 🧪

### UC-CVFEC-08 · Tudo ligado por padrão: da OS parada à venda que fecha · `must` `[V0]`

**Dado** uma empresa com o pacote que nunca escolheu, sem os dois produtos da venda, e uma lona com 50 m² de saldo, comprada a 20 **Quando** as 60 funções ligam por padrão e um orçamento de 900 (8 m² de lona por 400, 2 m² de vinil por 200 e instalação de 300) vira OS **Então** ela nasce parada esperando a arte, o saldo da lona segue em 50 e a produção é recusada. Aprovada a arte e entregue, nasce uma venda só, de 900, no cliente do orçamento, com 600 no produto de material e 300 no de serviço, sem pagamento lançado; os dois produtos nascem nessa hora, sem controle de estoque; a lona sai uma vez, 8 m² ao custo de 160, e o saldo fica em 42. Pedir de novo a venda e a baixa da OS entregue devolve a mesma venda e não tira outra vez. Quem cuida do cadastro não desliga a venda da OS (403); o administrador desliga, e com a baixa e a liberação também desligadas a OS seguinte não para, não vira venda e não mexe no estoque.
Teste: `OsDaCalculadoraContratoTest`.

Status: 🧪

### UC-CVFEC-09 · A OS entregue antes de a venda ligar fica como está · `must` `[V0]`

**Dado** OS entregues na véspera e na manhã do dia em que a função liga, uma delas entregue pela tela e gravada de novo depois de ligar, outras entregues depois de ligar, e uma ainda na entrega **Então** as de antes não prometem venda nem aparecem como venda que faltou nascer: a ficha segue mandando lançar a venda, e "Criar a venda" recusa com "lance a venda à mão", sem criar nada. No dia de ligar vale a hora em que a entrega foi gravada na trilha da OS; sem trilha, a última gravação da OS. As entregues depois de ligar contam, e a que ainda não foi entregue promete a venda sem aviso de venda faltando. Desligada a função, nenhuma promete.
Teste: `OsDaCalculadoraContratoTest`.

Status: 🧪

### UC-CVFEC-10 · Duas primeiras vendas ao mesmo tempo criam um par de produtos só · `must` `[V0]`

**Dado** a empresa com a venda da OS ligada, sem os dois produtos, e duas OS entregues, uma de 470 e outra de 240 **Quando** as duas viram venda no mesmo instante **Então** existem dois produtos, e não quatro. A venda que esperou a outra nasce normalmente ou é recusada com "Crie a venda de novo", sem deixar nada pela metade; criada de novo, cada OS tem a sua venda, uma só, e as duas somam 710.
Teste: `PrimeiraVendaDaOsAoMesmoTempoTest`.

Status: 🧪

## Segunda avaliação (24/12)

### UC-CVSDO-07 · O sinal se reparte pelas entregas · `must` `[V0]`

**Dado** o sinal pago e a OS cobrada por entrega **Quando** cada entrega vira venda **Então** a venda leva do sinal o que cabe nela, o resto passa para a próxima, e o cliente deve só o que falta. O que ele paga direto na venda também baixa o saldo da OS.
Teste: `FaturaPorEntregaContratoTest`.

Status: 🧪

### UC-CVSDO-08 · Pagou depois da entrega cobrada · `must` `[V0]`

**Dado** uma entrega já cobrada e em aberto **Quando** registro o pagamento na OS **Então** ela recebe primeiro, e o que sobra espera a próxima.
Teste: `FaturaPorEntregaContratoTest`.

Status: 🧪

### UC-CVSDO-09 · Cancelar com sinal pago · `must` `[V0]`

**Dado** o sinal pago **Quando** cancelo a OS **Então** a janela diz quanto sobra para devolver, a atenção do dia avisa até a devolução ser registrada, e não dá para devolver mais do que sobra.
Teste: `SaldoDaOsContratoTest` · `tests/js/cv-mudancas-do-combinado.test.tsx` · `tests/js/cv-rede-e-atencao.test.tsx`.

Status: 🧪

### UC-CVSDO-10 · Cancelar cobrando mais que o sinal · `must` `[V0]`

**Dado** um valor a cobrar maior que o sinal **Quando** cancelo **Então** falta receber só a diferença.
Teste: `SaldoDaOsContratoTest`.

Status: 🧪

### UC-CVSDO-11 · As formas de receber começam pelo Pix · `should`

**Dado** uma empresa que não deu nome às vagas livres de forma de pagamento **Quando** registro o sinal **Então** a lista começa pelo Pix e não mostra "Pagamento personalizado". A vaga que a empresa nomeou aparece com o nome dela.
Teste: `SaldoDaOsContratoTest`.

Status: 🧪

### UC-CVSDO-12 · OS concluída vira venda só na empresa que ligou · `must` `[V0]` `[T0]`

**Dado** a função "OS concluída vira venda" ligada numa empresa **Quando** a OS paga é concluída nela **Então** nasce a venda com o total aceito, já paga. Nas outras empresas nada muda. Não emite nota: os dois produtos ficam com a tributação pendente.
Teste: `SaldoDaOsContratoTest`.

Status: 🧪

### UC-CVSDO-13 · Sinal estornado pela venda · `must` `[V0]`

**Dado** o sinal que já entrou na venda **Quando** a venda estorna ou apaga o pagamento **Então** ele deixa de contar como recebido, volta a faltar, e o cartão diz quanto foi estornado.
Teste: `FaturaPorEntregaContratoTest`.

Status: 🧪

### UC-CVSDO-14 · O sinal aparece no Financeiro no dia · `must` `[V0]` `[T0]`

**Dada** a venda da OS ligada **Quando** registro o sinal **Então** o Financeiro mostra o valor recebido naquele dia, com a forma certa (Pix é Pix); desfazer tira, sem apagar o rastro, e a devolução sai como pagamento. **Dada** a venda desligada **Então** nada vai para o Financeiro na hora, porque a venda feita à mão já leva o pagamento, e a tela diz isso.
Teste: `SaldoDaOsContratoTest`.

Status: 🧪

### UC-CVSDO-15 · O mesmo dinheiro conta uma vez · `must` `[V0]`

**Dado** o sinal no Financeiro **Quando** a OS vira venda, paga em parte ou inteira **Então** ele passa para o título da venda, o recebido segue sendo só o que o cliente pagou, e em aberto fica só o saldo.
Teste: `SaldoDaOsContratoTest`.

Status: 🧪

### UC-CVSDO-16 · O mesmo envio não paga duas vezes · `must` `[V0]` `[T0]`

**Dado** um pagamento ou uma devolução registrada **Quando** a resposta se perde e a pessoa manda de novo **Então** fica um registro só, porque o envio leva um número. Dois pagamentos iguais de verdade, um depois do outro, entram os dois. O número vale para aquela OS daquela empresa.
Teste: `SaldoDaOsContratoTest` · `tests/js/cv-ficha-da-os.test.tsx`.

Status: 🧪

## Depois do percurso da gráfica (24/12)

### UC-CVFIC-01 · A arte chega depois que o orçamento virou OS · `must` `[T0]`

**Dado** a OS aberta sem a arte **Quando** anexo, troco ou removo um arquivo **Então** valem os mesmos formatos e tamanho do orçamento, a conferência da arte roda para o arquivo novo e o arquivo que o orçamento ainda usa não some do disco. Se a arte já estava aprovada, volta a esperar aprovação. OS encerrada não muda; OS ou arquivo de outra empresa é 404.
Teste: `OsDaCalculadoraContratoTest` · `tests/js/cv-ficha-da-os.test.tsx`.

Status: 🧪

### UC-CVFIC-02 · Aprovar arte com prova · `must`

**Dado** a OS sem arquivo **Quando** registro a aprovação **Então** preciso escrever como ela foi aprovada fora do sistema. **Dado** a arte fora de proporção ou com qualidade baixa **Então** leio os avisos e confirmo, e o histórico guarda que foi aprovada assim.
Teste: `OsDaCalculadoraContratoTest` · `tests/js/cv-ficha-da-os.test.tsx`.

Status: 🧪

### UC-CVFIC-03 · O serviço de chamado não espera arte · `must`

**Dado** o orçamento que nasceu de um chamado **Quando** vira OS **Então** não espera arte, e com prazo correndo também não espera o sinal; sem prazo, o sinal segue a regra da empresa. A OS comum continua parando.
Teste: `ManutencaoContratoTest` · `tests/js/cv-ficha-da-os.test.tsx`.

Status: 🧪

### UC-CVFIC-04 · Entregar com saldo pergunta · `must` `[V0]`

**Dado** a OS com saldo **Quando** marco entregue, na ficha ou na lista **Então** a tela diz quanto falta e pergunta se entrego assim mesmo. Não barra, e a escolha entra no histórico, com o valor só para quem vê preço.
Teste: `SaldoDaOsContratoTest` · `tests/js/cv-ficha-da-os.test.tsx`.

Status: 🧪

### UC-CVFIC-05 · Pronta com pendência pergunta · `should`

**Dado** nome para reimprimir, ou peça sem produção registrada quando as outras têm **Quando** marco pronta **Então** a tela avisa e pergunta. O que ficou para reimprimir se resolve também depois da entrega.
Teste: `OsDaCalculadoraContratoTest` · `tests/js/cv-ficha-da-os.test.tsx`.

Status: 🧪

### UC-CVFIC-06 · O cartão do dinheiro diz a verdade · `must` `[V0]`

**Quando** abro o pagamento **Então** o valor vem sugerido (o sinal que falta, depois o saldo) e o texto diz se o dinheiro entra sozinho na venda ou se fica só na OS. Cancelar atualiza o cartão na hora. "Foi engano" pergunta antes e deixa no histórico quem desfez, quando e o valor.
Teste: `SaldoDaOsContratoTest` · `tests/js/cv-ficha-da-os.test.tsx` · `tests/js/cv-rede-e-atencao.test.tsx`.

Status: 🧪

### UC-CVFIC-09 · Cancelar conta a obra · `must` `[V0]`

**Dado** ida à obra, material gasto lá e dano **Quando** cancelo **Então** o gasto soma tudo, o valor sugerido não cobra do cliente o dano da gráfica, e a janela lembra do terceirizado que não vai mais; o lembrete fica no histórico.
Teste: `SaldoDaOsContratoTest` · `tests/js/cv-ficha-da-os.test.tsx`.

Status: 🧪

### UC-CVFIC-10 · Começar o trabalho · `must`

**Quando** começo o trabalho numa OS na etapa Arte, com arte e sinal certos **Então** ela passa para Produção, na empresa que ligou "Começar o trabalho muda a etapa"; nas outras a etapa só muda no botão. A máquina se escolhe do cadastro, e o nome escrito diferente vira o do cadastro; os m² que faltam vêm sugeridos; a linha mostra peça, perda, motivo e lote.
Teste: `OsDaCalculadoraContratoTest` · `tests/js/cv-ficha-da-os.test.tsx`.

Status: 🧪

### UC-CVFIC-11 · Garantia só do que foi vendido · `must`

**Dado** as regras de garantia da fonte, do LED e da lona **Quando** entrego uma faixa **Então** só a lona e as partes que valem para todo pedido entram.
Teste: `ManutencaoContratoTest`.

Status: 🧪

### UC-CVFIC-12 · Vaga e devolução do veículo · `should`

**Quando** a saída vem antes da entrada, ou depois da hora de devolver **Então** a tela diz qual dos dois está errado. Devolver sem a vistoria assinada só com a pessoa ciente, e fica marcado. Devolvido, a vaga some.
Teste: `EnvelopamentoContratoTest` · `tests/js/cv-ficha-da-os.test.tsx` · `tests/js/cv-fachada-e-veiculo.test.tsx`.

Status: 🧪

### UC-CVFIC-13 · Marcar a instalação entra no histórico · `should`

**Quando** marco a instalação da equipe ou do terceirizado **Então** "O que mudou" mostra dia, horário e quem marcou.
Teste: `PontosETerceirizadosContratoTest`.

Status: 🧪

### UC-CVFIC-14 · A ficha diz tudo o que falta · `must`

**Dado** arte e sinal faltando **Então** o selo diz os dois. A etapa que seria recusada fica travada com o motivo, e a lista leva à ficha em vez de oferecer o botão. Com instalação vendida o destaque é instalar. Parcelas e o que fica por conta do cliente aparecem, e a venda à mão abre com o cliente.
Teste: `OsDaCalculadoraContratoTest` · `tests/js/cv-ficha-da-os.test.tsx`.

Status: 🧪

### UC-CVFIC-15 · Ficha curta · `should`

**Dado** várias funções ligadas e sem uso nesta OS **Então** elas viram botões em "Se precisar nesta OS"; com registro, o cartão volta ao lugar. Enquanto grava, a tela avisa, e o formulário só fecha com a ficha nova.
Teste: `tests/js/cv-ficha-da-os.test.tsx`.

Status: 🧪

### UC-CVFIC-17 · Sem ida marcada, o destaque é agendar · `must`

**Dada** a OS na etapa Instalação sem nenhuma ida marcada **Então** o botão em destaque é "Agendar instalação", que abre a agenda com a OS escolhida, e "Marcar entregue" fica discreto. Com a ida marcada, volta ao normal.
Teste: `tests/js/cv-ficha-da-os.test.tsx`.

Status: 🧪

### UC-CVFIC-18 · O que é do cliente vira linha a conferir · `should`

**Dada** a função de pendências ligada e o orçamento com "Fica por conta do cliente" **Quando** ele é aprovado **Então** cada item vira uma linha em "Antes de instalar".
Teste: `OrcamentoDaFachadaContratoTest`.

Status: 🧪

### UC-CVENV-11 · Vistoria sem assinatura avisa na produção · `should`

**Dado** o veículo recebido e a vistoria ainda sem assinatura **Quando** olho "Começar o trabalho" **Então** a tela avisa qual veículo falta.
Teste: `tests/js/cv-ficha-da-os.test.tsx`.

Status: 🧪

## Função desligada não prende a OS (US-COMVIS-027, 028 e 037)

> Origem: pedido do [W] em 2026-12-30. A gráfica liga a função, usa e desliga com algo em aberto. A rota que daria baixa responde 404 com a função desligada, e a trava lia a pendência no banco: a OS ficava sem saída. Agora cada uma das três travas só vale com a função dela ligada. O registro fica, e ligar de novo traz a trava de volta. Nenhum valor nem estoque muda: só quando a OS pode mudar de etapa.

### UC-CVMUD-24 · Serviço no terceiro com a função desligada não prende a OS · `must` `[T0]`

**Dado** um corte a laser que ainda não voltou e a função "Serviço de terceiro" desligada depois disso **Quando** mando a OS para a entrega **Então** ela segue, e a ficha libera o botão da etapa, sem o motivo embaixo; registrar a volta responde 404 e o serviço continua como enviado. Ligada de novo, o mesmo serviço volta a segurar até a volta ser registrada. Com a função ligada nada muda, e a chave de outra empresa não conta.
Teste: `MudancasDoCombinadoContratoTest`.

Status: 🧪

### UC-CVMUD-25 · Entrega em partes com a função desligada não prende a OS · `must` `[T0]`

**Dado** 2 faixas, 1 entregue, e a função "Entrega em partes" desligada depois disso **Quando** marco a OS como entregue **Então** ela conclui; registrar o resto responde 404, a entrega feita continua registrada e o valor da OS não muda. Com a função ligada nada muda: falta 1 e a OS não conclui.
Teste: `MudancasDoCombinadoContratoTest`.

Status: 🧪

### UC-CVMUD-26 · Peça do cliente com a função desligada não prende a OS · `must` `[T0]`

**Dado** uma placa do cliente guardada na gráfica e a função "Peça do cliente" desligada depois disso **Quando** marco a OS como entregue **Então** ela conclui; devolver responde 404 e a peça continua registrada como não devolvida. Ligada de novo, a devolução ainda se registra. Com a função ligada nada muda: a OS só conclui depois da devolução.
Teste: `MudancasDoCombinadoContratoTest`.

Status: 🧪

## Funções que agem sozinhas ligadas em quem tem o pacote (US-COMVIS-089)

> Origem: pedido do [W] em 2026-12-30, "pode ligar as 17 também", depois de ler a recomendação de ligar uma a uma por empresa. As 17 que mexem em preço, custo, estoque, etapa ou venda, travam o trabalho ou falam com o cliente passam a nascer ligadas como as só de tela. Nada gravado é recalculado: muda o que acontece daqui em diante, e cada empresa desliga em Materiais. O que cada uma faz com números está nos casos dela (UC-CVLIB, UC-CVBXA, UC-CVRES, UC-CVBOB, UC-CVFEC, UC-CVPNL-16 e 25).

### UC-CVMUD-27 · As funções que agem sozinhas nascem ligadas em quem tem o pacote, e cada empresa desliga · `must` `[T0]`

**Dado** uma empresa com o pacote da Comunicação Visual **Quando** esta versão é publicada **Então** ficam ligadas nela as funções que agem sozinhas e que ela nunca escolheu, e a venda da OS passa a valer dali em diante. A que ela já tinha desligado continua desligada, a que ela ligou por conta própria continua ligada, e publicar de novo não muda nada. Empresa sem o pacote não recebe nada. O que ela desliga, liga de novo ou ajusta depois passa a ser escolha dela. Desfazer a publicação tira só o que ela ligou e ninguém mexeu depois.
Teste: `FuncoesCommandContratoTest`.

Status: 🧪

### UC-CVMUD-28 · O aviso de pronto que falha não desfaz a etapa · `must`

**Dado** o aviso de pronto ligado e o envio falhando (canal fora do ar, erro de quem escuta o evento) **Quando** mando a OS para a entrega **Então** a resposta é de sucesso, a etapa fica gravada com a hora em que ficou pronta, e o aviso foi tentado uma vez. A falha vai para o log.
Teste: `MudancasDoCombinadoContratoTest`.

Status: 🧪

### UC-CVMUD-29 · A empresa desliga o aviso da instalação ao cliente · `must` `[T0]`

**Dado** a função "Avisar a instalação" desligada **Quando** marco ou concluo uma instalação **Então** ela é gravada e o cliente não recebe WhatsApp. Na publicação, a função nasce ligada em quem tem o pacote e desligada em quem já tinha desligado o aviso de pronto; abrir o módulo não religa.
Teste: `FuncoesCommandContratoTest` e `InstalacaoAvisoClienteContratoTest`.

Status: 🧪
