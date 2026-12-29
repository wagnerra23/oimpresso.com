---
id: resources-js-pages-oficina-auto-service-orders-show-casos
casos: Detalhe da OS · /oficina-auto/service-orders/{id}
irmaos: Show.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso E material de treino.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "2026-09-09 CT100 (oimpresso-staging, main 755f6de79, MySQL oimpresso_staging): 49 passed / 10 failed (146 assertions) nos 12 arquivos citados pelos UCs. As 10 falhas sao PRE-EXISTENTES e nao vem desta tela — o container roda o main SEM a mudanca do PR. Causa medida: 3 do ServiceOrderStagePipelineTest esperam os stages disponivel/locada/recolhida, dominio LOCACAO erradicado (proibicoes.md 2026-06-09 + RUNBOOK-erradicacao-locacao.md, que nomeia este teste entre os 7 pendentes); as demais sao comparacao estrita int x float (145 vs 145.0). Status dos UC segue 🧪 — nenhum sobe a ✅ com este run."
related_us: [US-OFICINA-001, US-OFICINA-003, US-OFICINA-035, US-OFICINA-038, US-OFICINA-039, US-OFICINA-040, US-OFICINA-041, US-OFICINA-047]
related_cu: [CU-OFI-04, CU-OFI-05, CU-OFI-07, CU-OFI-08, CU-OFI-09, CU-OFI-10, CU-OFI-11, CU-OFI-13, CU-OFI-15, CU-OFI-16]
---

# Casos de Uso & Aceite — Detalhe da OS (Show)

> **Contrato 🧪 (régua por tela · Onda 0b/ADR 0320).** Estas telas de OS (Show/Edit/Create) tinham
> Pest de sobra mas **nenhum `.casos.md`** — comportamento sem contrato que a régua pudesse citar.
> Este doc estabelece o contrato + rastreabilidade (G-2): cada UC cita um teste que já existe e o
> defende. **Status 🧪** (em prova) porque o teste é Pest e ainda **não** está no manifesto de vereditos
> (`casos-test-results.json`, alimentado por e2e/JUnit) — subir pra ✅ exige um run coletado no CT100
> (o "dente" da régua). Mesmo estado do golden `Sells/Create` (também 🧪/0%).
>
> **Status:** ✅ passa (prova no manifesto) · 🧪 em prova (teste cita o UC, sem veredito no manifesto) · ⬜ não verificado · ❌ quebrou.

---

## UC-OSH-01 · Ver a OS como fonte-da-verdade
- **Persona:** mecânico/atendente (Martinho biz=164).
- **Como usa:** abre a OS e vê veículo (placa/tipo), cliente, `order_type`, datas e os itens (peças+serviços) com subtotal.
- **Aceite:** Dado uma OS do business atual · Quando abre `/oficina-auto/service-orders/{id}` · Então vê o resumo + a lista de itens + o total.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/ServiceOrderCrudTest.php`
- **Status: 🧪**

## UC-OSH-02 · Timeline append-only de transições FSM
- **Persona:** governança / atendente.
- **Aceite:** Dado uma OS que avançou de etapa · Quando abre o Show · Então a timeline mostra as transições (ator, timestamp) em ordem, sem editar/apagar (append-only, ADR 0143).
- **Teste:** `Modules/OficinaAuto/Tests/Feature/FsmTransitionTest.php`
- **Status: 🧪**

## UC-OSH-03 · OS de outro business não vaza (Tier 0)
- **Persona:** qualquer — invariante de segurança.
- **Aceite:** Dado uma OS do business B · Quando um usuário do business A tenta abrir · Então 404 (global scope `business_id`, ADR 0093).
- **Teste:** `Modules/OficinaAuto/Tests/Feature/VehicleMultiTenantTest.php`
- **Status: 🧪**

## UC-OSH-04 · Total/itens exibidos batem com peça×qty + hora
- **Persona:** atendente (cobrança) — **Tier-0 valor**.
- **Aceite:** Dado itens (peça×qty + hora×horas) · Quando abre o Show · Então o total exibido é a soma dos itens. ⚠️ Hoje OS mecânica retorna R$ 0 (buraco US-OFICINA-027) — o dente de cálculo é outro chip.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/ServiceOrderItemTest.php`
- **Status: 🧪**

## UC-OSH-05 · Registrar como o veículo entrou (avarias + combustível)
- **Persona:** atendente na recepção do pátio.
- **Aceite:** Dado a OS sendo aberta · Quando o atendente registra as avarias observadas e o nível de combustível · Então os dois ficam gravados na OS, e ambos são **opcionais** (entrada sem check-in é aceita).
- **Regressão que defende:** discussão com o cliente na entrega (*"esse amassado já estava?"*) sem prova do estado de entrada.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/ServiceOrderCheckinTest.php`
- **Status: 🧪**

## UC-OSH-06 · Vistoria mostra o que é crítico primeiro
- **Persona:** mecânico/atendente montando o orçamento.
- **Aceite:** Dado itens de vistoria com severidades diferentes · Quando a vistoria da OS é consultada · Então os **críticos vêm no topo**, e o total recomendado soma **só** o que precisa de ação — o que está em ordem não entra no orçamento.
- **Regressão que defende:** empurrar item que está OK pro orçamento (perda de confiança do cliente) ou esconder o crítico no fim da lista.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/DviInspectionItemTest.php`
- **Status: 🧪**

## UC-OSH-07 · O que a vistoria achou vira item da OS — uma vez só
- **Persona:** atendente convertendo vistoria em orçamento.
- **Aceite:** Dado um item de vistoria com valor sugerido · Quando é convertido · Então vira item da OS com aquele valor; **reconverter o mesmo item é recusado**, e item de outra OS não é alcançável.
- **Regressão que defende:** orçamento inflado por conversão dupla — dinheiro do cliente.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/ServiceOrderDviToOrcamentoTest.php`
- **Status: 🧪**

## UC-OSH-08 · O balcão vê em que pé está a aprovação
- **Persona:** atendente cobrando o cliente que não respondeu.
- **Aceite:** Dado uma OS com pedido de aprovação enviado · Quando o Show é aberto · Então o estado de aprovação aparece **derivado das colunas de decisão** (pendente/aprovado/recusado); reenviar redispara o aviso ao cliente.
- **Regressão que defende:** estado de aprovação guardado em duplicidade e divergindo do que o cliente respondeu.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/ServiceOrderApprovalGateTest.php`
- **Status: 🧪**

## UC-OSH-09 · Concluir a OS gera a venda com o total dos itens `[V0]`
- **Persona:** [W] / financeiro — **Tier-0 valor**.
- **Aceite:** Dado uma OS com itens lançados · Quando entra no estado final de sucesso · Então nasce a venda derivada com total igual à **soma dos itens**; OS sem itens gera venda com total zero (comportamento legado preservado — o valor é ajustado à mão depois).
- **Regressão que defende:** faturar valor diferente do que foi orçado e aprovado.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/ServiceOrderObserverItemsAndHttpTest.php`
- **Status: 🧪**

## UC-OSH-10 · O gate de etapa barra no servidor, não só na tela
- **Persona:** invariante de processo.
- **Aceite:** Dado uma transição com requisito bloqueante não cumprido · Quando é disparada · Então o **servidor** recusa (não basta a tela esconder o botão); transição **sem regra cadastrada** não é bloqueada.
- **Regressão que defende:** burlar o gate chamando a rota direto — o pátio avança OS sem vistoria/orçamento.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/ServiceOrderStageGateTest.php`
- **Status: 🧪**

## UC-OSH-11 · A venda derivada de outro negócio não é exibida `[T0]`
- **Persona:** invariante multi-tenant ([ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md)).
- **Aceite:** Dado uma OS do negócio A apontando para uma venda do negócio B · Quando o Show monta o bloco de venda derivada · Então **nada** da venda de B é exposto (degrada para vazio, não vaza).
- **Regressão que defende:** número de nota e valor de outro cliente do ERP aparecendo na tela.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/ServiceOrderSheetVendaDerivadaTest.php`
- **Status: 🧪**

---

## Entrega com foto do serviço (US-OFICINA-047 · UC-FLX-22) — parcial: foto exigida, assinatura falta

> **Âncora:** catálogo de fluxos, modelo "Oficina mecânica" (`CatalogoModelos`), processo de venda,
> etapa **"Entregue · Fotos do serviço"**, e o UC-FLX-22 (*"só conclui com foto do serviço e
> assinatura do cliente"*). Esta entrega cobre a **foto**. A **assinatura do cliente não existe na
> Oficina** e fica fora: o único padrão de assinatura do repo é o da entrega do pedido no app
> (`PedidoEntregaController`, ajuste `app_entrega_exige_assinatura`). Estado do caso: **parcial**.
>
> **Onde a regra mora:** `StageGateEvaluator` (mesmo gate do UC-OSH-10), regra `servico_foto` na ação
> `entregar` (Pronto p/ retirar → Entregue). Não está no `concluir_servico` porque a entrega é o último
> ponto antes de o veículo sair e é a etapa que o modelo do catálogo marca.
>
> **O que é "foto do serviço":** imagem anexada à OS (laudo) ou a um item da vistoria, enviada **a
> partir** da entrada da OS em `em_execucao` na trilha FSM. O anexo não tem marcação própria de "foto
> do serviço" — o laudo e a vistoria usam o mesmo anexo —, então a data de envio contra a entrada na
> execução é o que separa o antes do depois. **Limite:** OS que chegou a Pronto p/ retirar sem passar
> por `em_execucao` na trilha (importada ou repontuada) não tem referência; aí qualquer foto da OS
> conta. PDF não conta (o app aceita PDF como anexo).
>
> Prova: `Modules/OficinaAuto/Tests/Feature/ServiceOrderEntregaFotoTest.php` (lane `PHP / Pest (Sells · MySQL)`).

## UC-OSH-12 · Entregar sem foto do serviço é recusado
- **Persona:** mecânico/atendente no balcão.
- **Aceite:** Dado uma OS em Pronto p/ retirar que entrou em execução há 1 h, com só a foto do diagnóstico (de antes) e um PDF · Quando pede "Entregar ao cliente" · Então o servidor responde **422** com o requisito `servico_foto` pendente e a OS continua em Pronto p/ retirar.
- **Regressão que defende:** veículo sai sem registro do serviço feito.
- **Status: 🧪**

## UC-OSH-13 · Com foto do serviço, a entrega passa
- **Aceite:** Dado a mesma OS com uma imagem enviada depois de entrar em execução · Quando pede "Entregar ao cliente" · Então a OS vai para **Entregue** e a trilha não marca liberação.
- **Status: 🧪**

## UC-OSH-14 · Gerente libera sem foto, e a liberação fica na trilha
- **Aceite:** Dado um usuário com papel gerente da empresa · Quando entrega sem foto **sem** pedir liberação · Então é barrado e vê que pode liberar · Quando pede com liberação · Então entrega, e a trilha guarda `gate_override` e `gate_unmet = [servico_foto]` com o usuário.
- **Status: 🧪**

## UC-OSH-15 · Foto de outra empresa não conta `[T0]`
- **Aceite:** Dado uma imagem da empresa 99 apontando para a OS da 98, e nenhuma sessão (como no app) · Quando o gate avalia a entrega · Então a foto **não** conta; a mesma foto na empresa 98 conta (controle positivo).
- **Regressão que defende:** sem sessão, o escopo global do anexo não filtra — a foto de outro cliente liberaria a entrega.
- **Status: 🧪**

## UC-OSH-16 · No app a entrega não acontece: só na web
- **Aceite:** Dado a OS em Pronto p/ retirar, com o fluxo semeado (a ação "entregar" fatura a OS — `EntregarOsOficina`, #12049) · Quando o app lista as ações · Então "entregar" **não aparece** · Quando o app tenta executar · Então volta `nao_suportada` ("só pode ser feita na web") e a OS continua em Pronto p/ retirar · Com foto do serviço, a resposta é a mesma · Outra empresa → `nao_encontrado`.
- **Por quê:** o app não move valor nem estoque (`AcoesOsDoApp`). Desde o #12049 entregar pode gerar a venda e baixar o estoque, então a entrega é só pela web, onde a regra da foto vale (UC-OSH-12 a 15). Decisão [W] 2026-12-08. Medido em produção na mesma data: nenhuma ação de OS feita pelo app nas 17.591 passagens de etapa gravadas.
- **Status: 🧪**

---

## Assinatura do cliente na entrega (US-OFICINA-048 · UC-FLX-22) — completa o UC-FLX-22

> **Âncora:** UC-FLX-22 (*"só conclui com foto do serviço e assinatura do cliente"*). A foto é a
> US-OFICINA-047 acima; aqui entra a **assinatura**, no mesmo gate (`StageGateEvaluator`, ação
> `entregar`), requisito `assinatura`.
>
> **Por empresa, desligada por padrão:** `business.common_settings[oficina_entrega_exige_assinatura]`
> (liga/desliga com `php artisan oficina:entrega-assinatura <biz> --ligar|--desligar`). Desligada,
> o checklist da entrega é exatamente o de antes (só a foto) — o piloto ao vivo não muda nada.
>
> **Onde se colhe:** quadro de assinatura dentro do checklist da entrega (`ServiceOrderSignaturePad`
> no `ServiceOrderStageGate`), que aparece enquanto o requisito está pendente. O PNG segue o contrato
> da entrega do pedido no app (data URL, ≤ 200 KB) e fica no módulo Arquivos anexado à linha de
> `oficina_os_assinaturas` — **não à OS**, cujo anexo é foto do laudo e contaria como foto do serviço.
>
> **Limite declarado:** o app não tem quadro de assinatura da OS; com o ajuste ligado, a entrega pelo
> app volta `bloqueado` até a assinatura ser colhida na web.
>
> Prova: `Modules/OficinaAuto/Tests/Feature/ServiceOrderEntregaAssinaturaTest.php` (lane `PHP / Pest (Sells · MySQL)`).

## UC-OSH-17 · Desligada por padrão, a entrega não pede assinatura
- **Aceite:** Dado uma empresa sem o ajuste e uma OS com a foto do serviço · Quando o gate avalia a entrega · Então o checklist é só `servico_foto` e a OS é entregue.
- **Regressão que defende:** ligar a assinatura em todas as empresas sem pedido (o piloto parar de entregar).
- **Status: 🧪**

## UC-OSH-18 · Ligada e sem assinatura, a entrega é recusada
- **Aceite:** Dado o ajuste ligado e a OS com foto mas sem assinatura · Quando pede "Entregar ao cliente" · Então **422** com o único pendente `assinatura`, e a OS continua em Pronto p/ retirar.
- **Status: 🧪**

## UC-OSH-19 · Com a assinatura salva no quadro, a entrega passa
- **Aceite:** Dado o ajuste ligado · Quando salva a assinatura (PNG) com o nome de quem recebe · Então **201**, o anexo fica na assinatura (business da OS), a galeria da OS não ganha foto, e "Entregar ao cliente" leva a OS para **Entregue**.
- **Status: 🧪**

## UC-OSH-20 · Imagem que não é PNG é recusada
- **Aceite:** Quando envia data URL que não é PNG · Então **422** em `assinatura_png` · Quando envia vazio · Então erro de validação · Em ambos nada é gravado e o requisito segue pendente.
- **Status: 🧪**

## UC-OSH-21 · Assinatura de outra empresa não conta `[T0]`
- **Aceite:** Dado uma linha de assinatura (com anexo) da empresa 99 apontando para a OS da 98 · Quando o gate avalia a entrega · Então o requisito `assinatura` segue pendente e a entrega é recusada.
- **Regressão que defende:** a assinatura de outro cliente liberar a entrega (o gate também roda pelo app, sem sessão).
- **Status: 🧪**

## UC-OSH-22 · O ajuste liga e desliga por empresa
- **Aceite:** Quando roda `oficina:entrega-assinatura <biz> --ligar` · Então a empresa passa a exigir e a outra não muda · Com `--desligar` volta a não exigir.
- **Status: 🧪**

## UC-OSH-23 · Assinatura colhida não se troca nem se apaga
- **Aceite:** Dado a assinatura já salva para a OS · Quando envia outra assinatura · Então **409**, o PNG gravado continua ativo (não vai para a lixeira), não nasce segundo anexo e "recebido por" não muda · Quando tenta alterar ou apagar a linha da assinatura · Então é recusado e a linha segue intacta.
- **Regressão que defende:** trocar a assinatura de uma OS já entregue — a assinatura é a prova de que o cliente recebeu o veículo (auditoria 2026-11-05, eixo 5 A9).
- **Fora:** o `POST /arquivos/{id}/excluir` do módulo Arquivos ainda manda qualquer anexo da empresa para a lixeira, inclusive o PNG da assinatura — é do módulo Arquivos.
- **Status: 🧪**


## Peças compatíveis com o veículo (US-AUTO-008) — backend, atrás de flag

> **Âncora:** decisão [W] 2026-10-26 no SPEC — *"catálogo de peças com marca e modelo em texto; a
> peça compatível aparece na OS daquele veículo"*. O veículo ganha `brand`/`model` (texto) e a
> empresa marca "esta peça serve em <marca> <modelo> de <ano> a <ano>" em `oficina_pecas_compativeis`.
> Modelo vazio = toda a marca. Comparação sem caixa e sem espaço nas pontas.
>
> **Desligado por padrão:** `OFICINA_CATALOGO_PECAS_ENABLED=false` → as rotas
> `ordens-servico/{order}/pecas-compativeis` devolvem 404. A tela (sugestão no formulário de item)
> vem em PR próprio, depois do protótipo aprovado.
>
> Prova: `Modules/OficinaAuto/Tests/Feature/PecasCompativeisContratoTest.php` (lane `PHP / Pest (Sells · MySQL)`).

## UC-OSPECA-01 · Na OS aparecem só as peças daquela marca, modelo e ano
- **Persona:** atendente da oficina lançando peça na OS de um veículo.
- **Aceite:** Dado peças marcadas para VW Gol 2010–2020, VW (toda a marca), VW Saveiro e VW Gol 1995–2005 · Quando a OS é de um Gol 2016 · Então aparecem só a do Gol 2010–2020 e a da marca.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/PecasCompativeisContratoTest.php` — `UC-OSPECA-01 · na OS do veículo aparecem só as peças daquela marca/modelo e ano`.
- **Regressão que defende:** decisão [W] 2026-10-26 (marca e modelo em texto; a compatível aparece na OS daquele veículo).
- **Status: ⬜** — não verificado: CT 100 fora do ar, aguarda a lane `sells-pest` do CI.

## UC-OSPECA-02 · Sem marca não há sugestão, e marcar de novo não duplica
- **Persona:** atendente marcando uma peça como compatível.
- **Aceite:** Dado um veículo sem marca · Então a lista vem vazia · Quando a mesma peça é marcada duas vezes para Fiat Strada · Então fica uma linha só (a segunda atualiza o ano).
- **Teste:** `Modules/OficinaAuto/Tests/Feature/PecasCompativeisContratoTest.php` — `UC-OSPECA-02 · veículo sem marca não recebe sugestão, e marcar de novo não duplica`.
- **Regressão que defende:** sugestão errada em veículo sem marca e catálogo com linhas repetidas.
- **Status: ⬜** — não verificado: CT 100 fora do ar, aguarda a lane `sells-pest` do CI.

## UC-OSPECA-03 · Peça e veículo de outra empresa não entram `[T0]`
- **Persona:** qualquer usuário da empresa 98; a 99 é a adversária.
- **Aceite:** Marcar peça da empresa 99 pela 98 é recusado · Compatibilidade gravada na 99 não aparece na OS da 98 · Pedir a lista de um veículo da 99 pela 98 é recusado.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/PecasCompativeisContratoTest.php` — `UC-OSPECA-03 · peça e veículo de outra empresa não entram (Tier 0)`.
- **Regressão que defende:** ADR 0093: peça ou compatibilidade de outra empresa aparecendo na OS.
- **Status: ⬜** — não verificado: CT 100 fora do ar, aguarda a lane `sells-pest` do CI.

## UC-OSPECA-04 · O catálogo nasce desligado
- **Persona:** dono da oficina antes de ligar o recurso.
- **Aceite:** Sem a variável do servidor e sem a regra `peca_pelo_carro` da empresa, o serviço diz desligado e as rotas devolvem 404.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/PecasCompativeisContratoTest.php` — `UC-OSPECA-04 · o catálogo nasce desligado`.
- **Regressão que defende:** feature nova ligada sem decisão [W] no piloto ao vivo.
- **Status: ⬜** — não verificado: CT 100 fora do ar, aguarda a lane `sells-pest` do CI.
## UC-OSH-24 · Excluir item pede confirmação e a situação aparece por extenso
- **Persona:** atendente na tela da OS.
- **Aceite:** Dado um item na OS (gaveta ou tela cheia) · Quando clica em excluir · Então abre o diálogo "Excluir item da OS?" com o nome do item e nada é apagado até confirmar; depois a tela relê a OS e o total vem do servidor. A situação aparece como etapa por extenso, nunca a chave interna.
- **Regressão que defende:** `window.confirm()` nativo e o status como texto cru (`em_servico`).
- **Teste:** `tests/js/oficina-os-excluir-item.test.tsx`
- **Status: 🧪**

## UC-OSH-25 · O topo da OS mostra placa, veículo e cliente, com Conversar, Imprimir e Editar
- **Persona:** atendente na tela da OS.
- **Aceite:** Dado uma OS com veículo · Então o topo mostra a placa, o veículo e o cliente, os botões Conversar (com telefone), Imprimir e Editar, e a volta para Ordens de serviço. A tela cheia usa o que a página já trouxe, sem segunda leitura.
- **Regressão que defende:** a tela passava `subtitle`/`actions` ao `shared/PageHeader`, que só lê `description`/`action` — placa, Imprimir e Editar não apareciam. Resolvido com o `@/Components/PageHeader` canônico (ADR 0189).
- **Teste:** `tests/js/oficina-os-excluir-item.test.tsx`
- **Status: 🧪**

## UC-OSH-26 · Avançar etapa na própria tela da OS, sabendo o que falta
- **Persona:** mecânico/atendente que abriu a OS pelo link (achado do teste de usabilidade por tarefa, 2026-12-06).
- **Aceite:** Dado a OS (gaveta ou tela cheia) · Então a tela diz em que etapa ela está, o que falta para a próxima e traz o botão com o nome da ação (`ServiceOrderStageGate`), desligado enquanto falta algo; as demais ações da etapa ficam ao lado (`ServiceOrderFsmActionPanel`), sem repetir a principal. Transição pelo `ExecuteStageActionService`, com confirmação nas críticas; depois de avançar, a tela relê a OS.
- **Regressão que defende:** avançar a OS exigia voltar ao Quadro e abrir o card.
- **Teste:** `tests/js/oficina-os-excluir-item.test.tsx`
- **Status: 🧪**

## UC-OSH-27 · A OS mostra a cobrança que gerou e leva ao título
- **Persona:** atendente que acabou de concluir o serviço e precisa cobrar.
- **Aceite:** Dado uma OS concluída com peça e mão de obra · Então a página da OS e a gaveta do quadro mostram "Cobrança" com o valor a receber e o link para o título no Financeiro, já filtrado nele. Quem não vê contas a receber lê que a cobrança existe, sem valor nem link. OS sem venda diz por quê (ainda não concluída, ou concluída sem cliente).
- **Regressão que defende:** a OS faturava e não dizia onde estava o título; "Abrir #venda" na gaveta não fazia nada fora da lista de Vendas.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/CobrancaDaOsContratoTest.php` · `tests/js/oficina-os-cobranca.test.tsx` · e2e `tarefas2-servicos.spec.ts` (T27)
- **Status: 🧪**

## UC-OSH-28 · A etapa que cobra diz cliente e valor antes de confirmar `[V0]`
- **Persona:** mecânico que clica em "Concluir serviço" ou "Entregar ao cliente".
- **Aceite:** Dado uma etapa que gera a venda · Quando clica nela (checklist da gaveta ou painel) · Então um diálogo diz o valor e o cliente que serão cobrados, e só confirmar executa. Dado uma OS sem cliente (nem na OS, nem no veículo) · Então a etapa fica travada no checklist, com o link para Editar OS; o servidor recusa e nem o gerente libera ([W] 2026-12-21). OS já concluída antes dessa regra segue para a entrega. O valor e o cliente vêm do servidor, com a regra de quem gera a venda. Etapa que não cobra segue sem diálogo novo.
- **Regressão que defende:** o botão do checklist faturava no primeiro clique, e a OS sem cliente fechava sem cobrar ninguém e sem avisar.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/CobrancaDaOsContratoTest.php` · `tests/js/oficina-os-cobranca.test.tsx`
- **Status: 🧪**

## UC-OSH-29 · Na primeira requisição depois do login, a OS de outra empresa não abre `[T0]`
- **Persona:** invariante de isolamento.
- **Aceite:** Dado um usuário autenticado cuja sessão ainda não tem empresa (primeiro acesso depois do login ou do "lembrar de mim") · Quando abre pela URL a OS, a edição ou o veículo de outra empresa · Então recebe 404. A empresa dona abre normalmente.
- **Regressão que defende:** o `{order}` da rota é resolvido antes do `SetSessionData`; sem empresa na sessão o filtro sumia e a OS alheia abria com cliente e valores.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/CobrancaDaOsContratoTest.php` · e2e `tarefas2-servicos.spec.ts` (QA T27)
- **Status: 🧪**

## UC-OSH-30 · A gaveta e a tela cheia mostram o mesmo detalhe, em quatro abas
- **Persona:** atendente que abre a OS pelo Pátio, pela Fila, pela lista ou pelo link.
- **Aceite:** Dado uma OS · Quando abre em qualquer um desses lugares · Então vê os mesmos dados, nas abas Serviço, Vistoria e fotos, Aprovação e cobrança e Histórico; a gaveta leva à tela cheia. Sem vistoria lançada, "Pedir aprovação" fica desligado.
- **Regressão que defende:** as duas telas montavam dados separados, e uma mostrava o que a outra não tinha.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/DetalheDaOsTest.php` · `tests/js/oficina-os-excluir-item.test.tsx`
- **Status: 🧪**

## UC-OSH-31 · Os passos dizem onde a OS está, e o prazo vencido aparece
- **Persona:** mecânico/atendente.
- **Aceite:** Dado uma OS em uma etapa · Então os passos mostram o que passou, onde está e o que falta; OS fora do fluxo aparece na primeira etapa, como no Pátio; cancelada não marca passo feito. Dado prazo vencido · Então a OS aberta aparece atrasada, e a entregue não. Etapa de outra empresa nunca aparece `[T0]`.
- **Regressão que defende:** o detalhe dizia sempre "no prazo", porque lia um campo que nunca fica verdadeiro.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/DetalheDaOsTest.php`
- **Status: 🧪**

## UC-OSH-32 · Quem só consulta a OS vê a conferência, sem o botão de avançar
- **Persona:** usuário com permissão só de ver a OS.
- **Aceite:** Dado um usuário sem a permissão de atualizar a OS · Quando abre o detalhe · Então vê o que falta e lê que não avança esta etapa, sem botão; pedir direto ao servidor volta 403.
- **Regressão que defende:** botão que só falha depois do clique.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/DetalheDaOsTest.php` · e2e `tarefas2-servicos.spec.ts` (QA T27)
- **Status: 🧪**

---

## Rastreabilidade (âncora no SDD §6 · [ADR 0351](../../../../memory/decisions/0351-sdd-from-source.md))

| UC | Peso | Âncora (CU/US) |
|---|---|---|
| UC-OSH-01 | must | CU-OFI-04 · US-OFICINA-001 |
| UC-OSH-02 | must | CU-OFI-07 · US-OFICINA-003 |
| UC-OSH-03 | must `[T0]` | CU-OFI-15 · US-OFICINA-001 |
| UC-OSH-04 | must `[V0]` | CU-OFI-05 · US-OFICINA-001 |
| UC-OSH-05 | must | CU-OFI-11 · US-OFICINA-038 · US-OFICINA-039 |
| UC-OSH-06 | should | CU-OFI-09 · US-OFICINA-035 |
| UC-OSH-07 | should | CU-OFI-10 · US-OFICINA-040 |
| UC-OSH-08 | should | CU-OFI-13 · US-OFICINA-041 |
| UC-OSH-09 | must `[V0]` | CU-OFI-16 · US-OFICINA-001 |
| UC-OSH-10 | should | CU-OFI-08 · US-OFICINA-003 |
| UC-OSH-11 | must `[T0]` | CU-OFI-15 · US-OFICINA-001 |
| UC-OSH-12 | must | CU-OFI-08 · US-OFICINA-047 · UC-FLX-22 |
| UC-OSH-13 | must | CU-OFI-08 · US-OFICINA-047 · UC-FLX-22 |
| UC-OSH-14 | should | CU-OFI-08 · US-OFICINA-047 · UC-FLX-22 |
| UC-OSH-15 | must `[T0]` | CU-OFI-15 · US-OFICINA-047 |
| UC-OSH-16 | must | CU-OFI-08 · US-OFICINA-047 · UC-FLX-22 |
| UC-OSH-17 | must | CU-OFI-08 · US-OFICINA-048 · UC-FLX-22 |
| UC-OSH-18 | must | CU-OFI-08 · US-OFICINA-048 · UC-FLX-22 |
| UC-OSH-19 | must | CU-OFI-08 · US-OFICINA-048 · UC-FLX-22 |
| UC-OSH-20 | should | CU-OFI-08 · US-OFICINA-048 |
| UC-OSH-21 | must `[T0]` | CU-OFI-15 · US-OFICINA-048 |
| UC-OSH-22 | should | US-OFICINA-048 |
| UC-OSH-24 | should | CU-OFI-05 · US-OFICINA-001 |
| UC-OSH-25 | must | CU-OFI-04 · US-OFICINA-001 |
| UC-OSH-26 | should | CU-OFI-07 · US-OFICINA-003 · ADR 0143 |
| UC-OSH-27 | must `[V0]` | CU-OFI-16 · US-OFICINA-001 |
| UC-OSH-28 | must `[V0]` | CU-OFI-07 · CU-OFI-16 · US-OFICINA-003 |
| UC-OSH-29 | must `[T0]` | CU-OFI-15 · US-OFICINA-001 |
| UC-OSH-30 | should | CU-OFI-04 · US-OFICINA-001 |
| UC-OSH-31 | must `[T0]` | CU-OFI-07 · CU-OFI-15 · US-OFICINA-003 |
| UC-OSH-32 | should | CU-OFI-07 · US-OFICINA-003 · ADR 0143 |
| UC-OSPECA-01 | must | US-AUTO-008 |
| UC-OSPECA-02 | should | US-AUTO-008 |
| UC-OSPECA-03 | must `[T0]` | US-AUTO-008 |
| UC-OSPECA-04 | must | US-AUTO-008 |

> ⚖️ **Força do veredito:** lane `PHP / Pest (OficinaAuto · MySQL)`, criada em 2026-07-27 —
> **ADVISORY**: reprova fica visível e **não bloqueia merge** (não está em
> `governance/required-checks-baseline.json`). Os mesmos arquivos entram na suíte completa
> noturna (registrados em `phpunit.xml`).

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

> Regra G-2: UC declarado sem teste citando o id = órfão. Ficam SEM token até existir teste real.

- **[BACKLOG] Painel fiscal da OS (`CU-OFI-17` · US-OFICINA-042/018)** — o card mostra o split entre peça e serviço, mas **não emite** documento fiscal, e **nenhum teste do repo o cobre** (varrido em 2026-07-27: 0 arquivos). Decisão de produto pendente: contratar ou virar Non-Goal explícito.

- **[BACKLOG] Adicionar/excluir item via Sheet (optimistic)** — coberto por `ServiceOrderItemHttpIntegrationTest`.
- **[BACKLOG] Imprimir A4** — coberto por `ServiceOrderPrintTest`.

## Como rodar a suíte
- **Pest (CT 100):** `docker exec oimpresso-staging php artisan test --filter=ServiceOrder` (Tier 0: teste roda no CT 100, nunca local).
- **Cadência:** rodar ao fim de toda mexida na tela. UC que vira ❌ = regressão → lição + conserto antes de seguir.

## Trilha do tempo
- 2026-12-29 · [W+CC] UC-OSH-55: OS concluída com cobrança não cancela sem `controle`. Decisão do [W] ("Impedir"); UC-OSH-45 ajustado.
- 2026-12-28 · [CC] UC-OSH-52 a UC-OSH-54: casco com o fornecedor, por empresa (US-OFICINA-052). Pest escrito, ainda sem run.
- 2026-12-28 · [CC] UC-OSH-47 a UC-OSH-51: OS cancelada não prende a peça de novo, a separação usa os dois locais, a compra recebida em outra unidade separa, a tela diz quanto foi separado, e peça cobrada por etapa não sai duas vezes. Vitest verde; Pest escrito, ainda sem run.
- 2026-12-28 · [CC] UC-OSH-45 e UC-OSH-46: cancelar ou excluir solta a peça sem depender de `controle`, e a peça que chega já fica separada. Pest escrito, ainda sem run.
- 2026-12-22 · [W+CC] Forma nova aprovada pelo [W] no protótipo: gaveta e tela cheia com o mesmo corpo. UC-OSH-24, 25 e 26 reescritos para ela; UC-OSH-30, 31 e 32 novos. Pest escrito, ainda sem run.
- 2026-12-21 · [W+CC] UC-OSH-28: OS sem cliente não conclui (antes só avisava). Decisão do [W].
- 2026-12-21 · [CC] UC-OSH-27..29 — a OS mostra a cobrança, a etapa que cobra confirma com valor e cliente, e o isolamento vale na 1ª requisição depois do login. Pest escrito, ainda sem run.
- 2026-10-21 · [CC] UC-OSH-17..22 — assinatura do cliente na entrega (US-OFICINA-048 · UC-FLX-22), por empresa e desligada por padrão. Fecha o que o UC-OSH-12..16 deixou parcial.
- 2026-10-20 · [CC] UC-OSH-12..16 — entrega exige foto do serviço (US-OFICINA-047 · UC-FLX-22). Parcial: assinatura do cliente fica fora (não existe na Oficina).
- 2026-07-03 · [CC] contrato inicial (4 UCs 🧪) a partir do charter + Pest existente (régua por tela Onda 0b). UC sobe pra ✅ quando um run CT100 alimentar o manifesto (dente da régua).

## UC-OSH-33 · Cada item diz o que falta e o que dá para fazer (funções por empresa)
- **Aceite:** Dado funções ligadas · Então a linha do item mostra mecânico, tempo, peça em falta ou atrasada, garantia e casco, com o que pede atenção primeiro · E o menu do item traz só as ações das funções ligadas e do momento da OS.
- **Teste:** `tests/js/oficina-recursos.test.tsx` + `Modules/OficinaAuto/Tests/Feature/Casos/TelasDosRecursosTest.php`
- **Status: 🧪**

## UC-OSH-34 · Registrar o sim do cliente, inteiro ou em parte
- **Aceite:** Quando registra a aprovação no balcão e desmarca um item · Então ele sai da OS e fica como recusado · E item de segurança recusado só vai com o nome de quem está ciente.
- **Teste:** `tests/js/oficina-recursos.test.tsx` + `Modules/OficinaAuto/Tests/Feature/Casos/PequenaOrcamentoTest.php`
- **Status: 🧪**

## UC-OSH-35 · Seções das funções ligadas, com a permissão de cada um `[V0]`
- **Aceite:** Dado nenhuma função ligada · Então a OS é a mesma de antes · E cada seção (entrega, garantia, frota, seguradora, lucro, reabrir) só aparece com a função dela · E liberar sem receber, reabrir e glosa são do gerente · E quem não pode ver valores não recebe nenhum.
- **Teste:** `tests/js/oficina-recursos.test.tsx` + `Modules/OficinaAuto/Tests/Feature/Casos/TelasDosRecursosTest.php`
- **Status: 🧪**

## UC-OSH-36 · Assistente com IA só sugere (função `ia`)
- **Aceite:** Dado a função ligada e a OS aberta · Quando pede serviço, causa, texto, vistoria ou foto · Então vê a sugestão marcada como de IA e nada muda na OS até clicar em cada uma · E a IA não recebe nome, placa nem telefone · E IA fora do ar não mexe na OS.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/AssistenteIaTest.php` + `tests/js/oficina-automacao.test.tsx`
- **Status: 🧪**

## UC-OSH-37 · Item da OS ligado à peça do cadastro `[V0]`
- **Aceite:** Dado "Adicionar item" com o tipo Peça · Quando escolhe a peça por nome ou código · Então a descrição e o preço de venda vêm do cadastro, o que a pessoa já escreveu fica, e o item passa a separar, encomendar e baixar do estoque · E trocar a peça solta a que estava separada e separa a nova · E quem não pode ver valores não recebe o preço · E peça de outra empresa não aparece · E "Separar peças" conta quais ficaram de fora por não estarem no cadastro.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/PercursoDaDemonstracaoTest.php` + `tests/js/oficina-percurso-demonstracao.test.tsx`
- **Status: 🧪**

## UC-OSH-38 · Só diz "enviado" quando o link saiu `[V0]`
- **Aceite:** Quando pede a aprovação · Então a OS diz "Link enviado" só depois que o WhatsApp aceita o link · E, se ele não pode sair, diz o motivo (cliente sem celular, por exemplo) · E um pedido novo recomeça a conta · E o pedido depende dos itens da OS, que é o que o cliente vê, e não da vistoria: orçamento vazio não vai para ninguém.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/PercursoDaDemonstracaoTest.php` + `tests/js/oficina-percurso-demonstracao.test.tsx`
- **Status: 🧪**

## UC-OSH-44 · Duas pessoas na mesma OS não desfazem o trabalho uma da outra
- **Aceite:** Dado duas telas gravando a mesma OS no mesmo instante · Quando uma conclui e a outra cancela, lança item, dá desconto ou separa a peça · Então a segunda espera a primeira e confere como a OS ficou: ou soma certo, ou recebe um aviso para atualizar a página · E a OS cancelada nunca fica com venda em aberto, item não entra calado em OS já cobrada, e a peça sai do estoque uma vez só
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/ConcluirAoMesmoTempoTest.php`
- **Status: 🧪**

## UC-OSH-45 · Cancelar ou excluir a OS solta a peça separada `[V0]`
- **Aceite:** Dado a função `pecas` ligada, com ou sem `controle`, e a peça separada · Quando a OS é cancelada (pela etapa ou pela edição) ou excluída · Então a peça volta ao saldo do local de onde saiu, uma vez só · E sem `controle` a situação e o carro ficam como antes, e a OS que já tem cobrança não cancela (UC-OSH-55) · E excluir OS já concluída não devolve a peça usada · E com `pecas` desligada nada muda.
- **Regressão que defende:** só a função `controle` soltava a peça; sem ela, a peça ficava presa numa OS que não existia mais.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/PecaPresaEChegadaTest.php`
- **Status: 🧪**

## UC-OSH-55 · OS concluída com cobrança não se cancela pela metade `[V0]`
- **Aceite:** Dado uma OS concluída, com venda de 480,00 a receber e 2 peças baixadas, numa empresa sem `controle` · Quando alguém cancela pela etapa ou pela edição · Então é recusado com o motivo, e situação, etapa, venda e saldo ficam iguais · E com `controle` o cancelamento segue, cancela a venda e devolve as 2 peças · E OS sem cobrança continua cancelando.
- **Regressão que defende:** a OS ficava cancelada com a venda a receber e as peças fora do estoque.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/PecaPresaEChegadaTest.php`
- **Status: 🧪**

## UC-OSH-46 · A peça que chega fica separada para a OS `[V0]` `[T0]`
- **Aceite:** Dado uma OS aberta e aprovada · Quando marca "Peça chegou", liga uma compra já recebida, ou a compra ligada dá entrada depois · Então a peça é separada para a OS, só até o que há de saldo livre, e repetir não separa em dobro · E antes do sim do cliente, ou com a OS cancelada, nada é separado · E peça sem cadastro, serviço de fora, peça do cliente e produto sem controle de estoque chegam sem reservar nada · E compra de uma empresa não mexe na OS de outra.
- **Regressão que defende:** a peça encomendada entrava no saldo livre e o balcão podia vendê-la antes de alguém clicar em "Separar peças".
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/PecaPresaEChegadaTest.php`
- **Status: 🧪**

## UC-OSH-47 · A OS cancelada não prende a peça de novo `[V0]`
- **Aceite:** Dado a função `pecas` ligada, com ou sem `controle`, e a OS cancelada pela etapa · Quando clica em "Separar peças", registra o sim no balcão ou o cliente abre o link que já tinha · Então é recusado, o saldo não muda e a OS não vira aprovada · E o botão não aparece · E com `pecas` desligada o link segue como antes.
- **Regressão que defende:** sem `controle`, cancelar muda só a etapa; a separação olhava só a situação e tirava a peça do saldo para uma OS cancelada.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/SeparacaoDaPecaTest.php` + `Modules/OficinaAuto/Tests/Feature/Casos/ConcluirAoMesmoTempoTest.php` + `tests/js/oficina-recursos.test.tsx`
- **Status: 🧪**

## UC-OSH-48 · A peça dividida entre locais é separada inteira `[V0]` `[T0]`
- **Aceite:** Dado parte da peça separada num local e saldo em outro · Quando separa de novo ou a peça chega · Então o que falta sai do outro local, e repetir não tira em dobro · E cancelar, reabrir, mudar a quantidade ou tirar o item devolve cada parte ao local de onde saiu · E saldo em local de outra empresa não entra.
- **Regressão que defende:** com 1 de 2 separada no primeiro local, a que chegava no segundo ficava no saldo livre, e a tela não acusava falta.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/SeparacaoDaPecaTest.php` + `Modules/OficinaAuto/Tests/Feature/Casos/ConcluirAoMesmoTempoTest.php`
- **Status: 🧪**

## UC-OSH-49 · Compra recebida por quem é de outra unidade separa a peça `[V0]`
- **Aceite:** Dado as funções `pecas` e `unidades`, e a OS da unidade A · Quando a compra ligada a ela dá entrada por alguém que só trabalha na B · Então a peça é separada para a OS, uma vez só · E essa pessoa continua sem abrir a OS da A.
- **Regressão que defende:** o filtro de unidade de quem estava logado escondia a OS do próprio sistema, e a falha ia só para o log.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/SeparacaoDaPecaTest.php`
- **Status: 🧪**

## UC-OSH-50 · A tela diz quanto da peça está separado
- **Aceite:** Quando separa · Então a resposta diz se separou tudo, parte ou nada, e o que faltou · E a nota do item diz "1 de 2 separadas" · E a falta da encomenda aparece depois que ela chegou · E, para quem vê valores, a peça que custou mais do que o orçado fica marcada enquanto a OS está aberta · E o formulário do item mostra o que está livre e o que já é desta OS.
- **Regressão que defende:** "Peças separadas." e "separada" apareciam mesmo com zero ou com parte.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/SeparacaoDaPecaTest.php` + `tests/js/oficina-recursos.test.tsx` + `tests/js/oficina-percurso-demonstracao.test.tsx`
- **Status: 🧪**

## UC-OSH-51 · Peça cobrada numa etapa não sai do estoque de novo `[V0]`
- **Aceite:** Dado as funções `pecas` e `cobranca`, e a peça já cobrada numa etapa · Quando separa de novo · Então o saldo não muda e a peça não conta como falta · E concluir não baixa outra vez, e reabrir devolve uma vez só.
- **Regressão que defende:** a separação ignorava a cobrança por etapa: a OS de 2 tirava 4.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/SeparacaoDaPecaTest.php`
- **Status: 🧪**

## UC-OSH-52 · Casco com o fornecedor: 3 de 150, voltaram 2, deve 300, ficam 150 `[V0]`
- **Aceite:** Dado a função `casco_fornecedor` e 3 cascos de 150 (450) · Quando 2 voltam · Então o fornecedor deve 300 e 150 ficam na oficina · E o casco recusado vira 150 de custo da OS · E crédito acima do que ele deve, ou repetido, é recusado · E voltou = pago + recusado + devido.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/CascoDoFornecedorTest.php`
- **Status: 🧪**

## UC-OSH-53 · Casco devolvido em partes fecha no centavo `[V0]`
- **Aceite:** Dado 1,5 casco de 33,33 · Quando volta em três vezes · Então a soma das partes é o total, e recusar tudo zera o que o fornecedor deve.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/CascoDoFornecedorTest.php`
- **Status: 🧪**

## UC-OSH-54 · Desligada, o casco segue como antes `[V0]`
- **Aceite:** Dado só `pecas` ligada · Quando marca o casco como devolvido · Então ele sai da lista inteiro, sem extrato, e as ações de crédito e recusa não existem · E ligar depois não traz de volta o que estava encerrado · E outra empresa e quem não pode mudar a OS são recusados na rota.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/CascoDoFornecedorTest.php`
- **Status: 🧪**

## UC-OSH-43 · A venda da OS tem número e a OS se explica sozinha
- **Aceite:** Quando a OS conclui · Então a venda nasce numerada na mesma sequência da venda do balcão, e reabrir não renumera a antiga · E o desconto do item aparece ao lado da conta · E OS cobrada ou cancelada não oferece mudar os itens, e a cancelada diz isso no topo e não mostra valor a receber, lucro, cobrança futura nem nota a emitir · E OS fechada não oferece levar item da vistoria ao orçamento · E o retorno em garantia diz de qual OS veio, com o link nas duas · E o próximo passo diz o que falta fazer, em verbo · E, faltando gasto, a tela mostra "Sobra até aqui", sem chamar de lucro · E clientes de mesmo nome se distinguem pela cidade e pelo fim do celular.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/PercursoDaDemonstracaoTest.php` + `tests/js/oficina-percurso-demonstracao.test.tsx`
- **Status: 🧪**

## UC-OSH-42 · O lucro diz quando a mão de obra não entrou na conta
- **Aceite:** Dado uma OS com mão de obra cobrada · Quando a equipe está desligada, falta o custo da hora ou o tempo não foi marcado · Então "Lucro desta OS" avisa que esse gasto ficou de fora e o que fazer · E, com tempo e custo da hora, o gasto entra e o aviso some.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/PercursoDaDemonstracaoTest.php`
- **Status: 🧪**

## UC-OSH-39 · Sem WhatsApp, a pessoa manda o link e o código
- **Aceite:** Dado uma oficina sem número de saída (ou cliente que não aceita mensagem) · Quando pede a aprovação · Então a tela mostra o link para copiar ou abrir na conversa, e o código à parte · E o código abre o orçamento · E cliente de outra empresa gravado na OS não gera link.
- **Regressão que defende:** a tela dizia "Link enviado em…" com o link nunca enviado, e não havia como mandar por outro meio.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/DaAgendaAoPixTest.php` + `tests/js/oficina-aprovacoes.test.tsx`
- **Status: 🧪**

## UC-OSH-40 · A entrega diz o que falta antes do clique, e a foto abre `[V0]` `[T0]`
- **Aceite:** Dado a função `entrega` com a conta em aberto · Então "Pagamento recebido" aparece entre o que falta, com o valor, e some quando paga · E a foto da OS abre por endereço assinado, só para a empresa dona.
- **Regressão que defende:** "Tudo certo para entregar" seguido de recusa; foto guardada no disco privado e mostrada quebrada.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/DaAgendaAoPixTest.php`
- **Status: 🧪**

## UC-OSH-41 · Mudou de etapa, some o botão da etapa anterior
- **Aceite:** Dado uma OS em execução · Quando concluo o serviço · Então "Concluir serviço" some na hora e ficam só as ações da etapa nova.
- **Regressão que defende:** por alguns segundos, "Concluir serviço" seguia ao lado de "Entregar ao cliente" com o serviço já concluído.
- **Teste:** `tests/js/oficina-etapa-anterior.test.tsx`
- **Status: 🧪**
