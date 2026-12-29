---
id: requisitos-oficina-auto-briefing
module: OficinaAuto
status: piloto
status_nota: "piloto LIVE em produção (Martinho, mecânica pesada)"
updated_at: "2026-12-29"
distilled_at: "2026-12-29"
distilled_by: "agente (2026-12-29: re-leitura restrita ao que mudou no módulo desde 12-21, até o #13610, conferida no código de `3bf2b8146b`; `jana:distill-module-truth` não rodou, porque só roda no CT 100; antes, 2026-12-21: capacidades e gaps conferidos no código por amostragem, e re-leitura do que entrou desde 12-06 — #12028, #12049, #12169 e a cobrança da OS; antes, 2026-12-06: re-leitura das telas tocadas no lote de usabilidade #12028 — ServiceOrders Create/Edit/Show, Vehicles Create/Edit/Index/Show, AprovacaoPublica, e do drawer de item; antes, auditoria do módulo 2026-11-05, lote 5, docs)"
related_adrs:
  - "0171-oficinaauto-ativacao-piloto-martinho-faseada"
  - "0194-correcao-dominio-oficinaauto-martinho-mecanica-pesada"
  - "0265-oficina-reparo-erradica-locacao"
  - "0264-governanca-executavel-trio-dominio-e2e"
---

# BRIEFING — OficinaAuto

## Estado atual
Módulo vertical de oficina de reparo de veículos pesados (CNAE 4520-0/01). Piloto LIVE em produção
para o Martinho desde 2026-05-13 (import do Firebird; ativação formal faseada em 2026-05-20, ADR 0171).
O domínio é reparo (`order_type ∈ {manutencao, mecanica}`); locação foi erradicada (ADR 0265; gate
`dominio:check`, ADR 0264 G-4). O resíduo de schema que sobrou está medido em
[`RUNBOOK-erradicacao-locacao.md`](RUNBOOK-erradicacao-locacao.md).

Auditoria completa em 2026-11-05 (6 eixos, base `origin/main` `46a6f44d22`):
[página da auditoria](https://claude.ai/artifact/8ofoqHQrYaEc9Xpak7tSrd). Os consertos correm em
lotes separados; este BRIEFING descreve o código de `origin/main`, não o que os lotes ainda vão fazer.

Contagens vivas não se restateiam aqui: US e casos em
`node scripts/governance/requisitos-status.mjs OficinaAuto` (`_STATUS-GENERATED.md`); âncoras do
SPEC em `node scripts/governance/anchor-lint.mjs`; superfície HTTP em `SUPERFICIE.md`.

## Capacidades
- **Funções por empresa, todas desligadas** (`RecursosDaOficina`, comando `oficinaauto:recursos`): controle da OS,
  venda com as peças em linha, orçamento, peças, casco com o fornecedor, entrega, garantia, equipe, cobrança dividida,
  frota, unidades, acompanhamento, automação e IA. O que cada uma muda e como ligar: [`RUNBOOK-recursos-por-empresa.md`](RUNBOOK-recursos-por-empresa.md).
  As telas já existem: `Gestao.tsx`, as partes da OS que cada função acrescenta e os links públicos de acompanhamento,
  frota e pedido de horário. Quem opera a plataforma liga por empresa em `/oficina-auto/funcoes` (`Funcoes.tsx`, só
  superadmin, #13400), que avisa antes o que ficaria preso (`Services/Recursos/AntesDeLigar.php`).
  Com `pecas`, a encomenda que chega fica separada para a OS aprovada, e cancelar ou excluir a OS solta a peça mesmo
  sem `controle` (UC-OSH-45, UC-OSH-46; 2026-12-28). A separação junta saldo de mais de um local e devolve cada parte
  ao seu; OS cancelada e peça já cobrada numa etapa não separam de novo (UC-OSH-47 a UC-OSH-51; 2026-12-28).
- **OS no quadro Kanban** (`ServiceOrders/Board.tsx`, processo FSM `oficina_mecanica_os`, recepção →
  … → entregue). A transição passa por `ExecuteStageActionService`; o `ServiceOrder` usa o trait
  `GuardsFsmTransitions` (#9840), então UPDATE direto em `current_stage_id` é barrado no Model.
- **Pátio** (a tela do quadro, forma aprovada em 2026-12-22): faixa do que pede ação (atrasadas,
  esperando o cliente, prontas a receber), colunas por etapa, box ou mecânico, e visões Quadro
  e Fila. O cartão mostra a conferência da próxima etapa, a resposta do cliente e o pagamento
  (`Services/SituacaoNoPatio.php`, só leitura); o botão só ganha destaque quando dá para avançar.
- **Ordens de serviço** (`ServiceOrders/Index.tsx`, 2026-12-22): todas as OS, inclusive as entregues, por
  situação com contagem, busca, mecânico, páginas de 25 e o total do filtro inteiro
  (`Services/ListaDeOrdens.php`, só leitura).
- **Aprovações** (`Aprovacoes.tsx`, 2026-12-22): orçamentos esperando o cliente, quanto somam e há quanto
  tempo, e as OS em diagnóstico que faltam enviar; reenvia o link, envia o orçamento e segue para as peças
  (`Services/AprovacoesDaOficina.php`, só leitura). Nesta aba não se registra a resposta pelo cliente: isso é a aprovação
  no balcão, na OS, com a função `orcamento` ligada. A OS só diz "enviado" depois que o WhatsApp aceitou o link
  (`MarcarLinkEnviadoJob`, #13436).
- **Aprovação item a item** (#13378): item novo, trocado ou mais caro depois do sim do cliente derruba a aprovação, e a OS
  só conclui com novo sim ou liberação do gerente (`Services/AprovacaoDosItens.php`).
- **Uma mudança por vez na mesma OS** (#13431, #13454): concluir, cancelar, lançar item e separar peça travam a OS e
  conferem de novo, então duas telas não geram duas vendas nem baixam a peça duas vezes (`Services/UmaPorVez.php`).
- **Oficina nova nasce com as etapas** (#13436): a empresa sem nenhuma etapa ganha as da oficina na primeira OS, no Pátio
  ou na tela Funções; quem já tem as suas fica como está (`Services/ServiceOrderPipelineStarter.php`).
- **Aviso na Jana** (2026-12-22): orçamento sem resposta há 3 dias vira cartão que leva à aba Aprovações
  (`Services/Motor/OrcamentoEsperandoClienteSinal.php`). O cartão só avisa.
- **Nova OS e Editar OS** (2026-12-24): o mesmo formulário, dentro do módulo. Busca o veículo por placa, modelo
  ou cliente, avisa a OS já aberta e o último km, pede o relato e já define prazo, mecânico e box
  (`Services/FormularioDaOs.php`, só leitura). "Urgente" do protótipo não entrou: falta coluna e regra na fila.
- **Agenda** (`Agenda.tsx`, 2026-12-22): veículos marcados por dia, na mesma tabela do app das lojas; marca,
  confirma e cancela, e a chegada abre a Nova OS preenchida, que ao ser criada atende a entrada
  (`Services/AgendaDaOficina.php`). Não avisa o cliente.
- **Detalhe da OS** (forma aprovada em 2026-12-22): a gaveta e a tela cheia são o mesmo corpo, com os
  passos até a entrega, o que falta para a próxima etapa e as abas Serviço, Vistoria e fotos,
  Aprovação e cobrança e Histórico (`Services/EtapasDaOs.php`, só leitura).
- **Entrega com evidência**: a ação de entregar exige foto do serviço feito (#9660) e, por empresa,
  assinatura do cliente (#9711; liga/desliga em `php artisan oficina:entrega-assinatura`).
- **DVI (vistoria digital)**: itens, decisão do cliente e foto por item; item reprovado vira linha de
  orçamento (`DviInspectionController@toOrcamento`).
- **Fotos e laudo A4** da OS (`ServiceOrderPhotoController`, `ServiceOrderController@printInvoice`);
  itens de OS (peça, mão de obra, serviço) em `oficina_service_order_items`.
- **Aprovação pública** por link com token HMAC + PIN de 4 dígitos com lockout (`/aprovar-os/{token}`,
  `Public/AprovacaoOsController`, `AprovacaoPublica.tsx`, `EnviarLinkAprovacaoWhatsappJob`; US-OFICINA-014).
- **Venda derivada da OS**: o `ServiceOrderObserver` cria a venda e baixa o estoque quando a coluna
  `status` vira `concluida`, o que hoje acontece pela ação "Concluir serviço" do fluxo (D1, 2026-12-07). A OS não devolve venda de outra empresa (#10146).
- **OS de garantia aberta pela devolução** (#12169): quando a venda devolvida veio de uma OS daqui, os itens
  a refazer abrem uma OS nova, ligada à original (`garantia_de_id`), com itens a valor zero e uma por
  ocorrência (`Services/OsDeGarantiaDaDevolucao.php`).
- **Veículos e ficha** (`Vehicles/Index.tsx` e `Show.tsx`, forma nova em 2026-12-23): quem está na oficina
  agora (OS aberta), revisão vencida por km ou data, busca por placa, modelo ou cliente; a ficha junta os
  serviços já feitos, a próxima revisão e o dono (`Services/ListaDeVeiculos.php`, só leitura).
- **Cadastro de veículo** com placa Mercosul e lookup de placa pluggable (`Services/PlacaLookup/*`), no cadastro e
  também na edição (`Vehicles/_components/useConsultaPlaca.ts`, UC-OVE-04).
- **Cadastro rápido de veículo dentro da nova OS** (o `QuickAddVehicleSheet` da venda, ADR 0251): o
  veículo novo entra selecionado sem sair do drawer (UC-OCR-09).
- **Lembrete de revisão** por km estimado e por data (#9888; `oficinaauto:lembretes-revisao`,
  atrás de `OFICINA_LEMBRETE_REVISAO_ENABLED`, desligado por padrão).
- **Casco com o fornecedor** (função `casco_fornecedor`, desligada): o que falta devolver, o que ele deve, pagou e recusou (US-OFICINA-052)
- **Catálogo de peças compatíveis** por veículo, marca, modelo e motor em texto
  (`ordens-servico/{order}/pecas-compativeis`, `PecaCompativelController`, #9979), desligado por padrão: liga no servidor
  inteiro por `OFICINA_CATALOGO_PECAS_ENABLED` ou por empresa pela regra `peca_pelo_carro`, que serve também o balcão
  (US-AP-017). Sem busca OEM.
- **API do app mobile**: OS, veículos, placa, garantia e agenda de revisão em
  `routes/api/app/oficina.php` e `routes/api/app/os-arquivos.php`. O contrato é do módulo AppMobile
  (`memory/requisitos/AppMobile/API-CONTRATO-v1.md`).
- **Abrir OS a partir da venda** (`POST /sells/{id}/create-os`, `SellController@createOs`).
- Importer Firebird do Martinho + comandos de limpeza, relatório e sanity-check da migração.

## Gaps
- **D1 — fechado em 2026-12-07 (conclusão pelo fluxo).** A conclusão passa pela ação "Concluir serviço"
  (`oficina_mecanica_os.concluir_servico`, side effect `ConcluirOsOficina`), que grava `status = concluida` e
  dispara o `ServiceOrderObserver` (venda derivada + baixa de estoque, uma vez). "Entregar" (`EntregarOsOficina`)
  fatura a OS que chegou pronta antes do deploy e grava `status = entregue`. No legado `cacamba_manutencao`, o
  `ConcluirServicoCacamba` também conclui. O select do Edit não oferece mais "Concluída" para OS no fluxo e o
  servidor recusa (UC-OED-16); OS **fora** do fluxo (sem etapa) segue concluindo pelo select. Migration de dados
  `2026_12_07_120000` só liga as ações, não mexe em OS. Contrato: UC-OED-14..18.
- **Resíduo de locação no schema**: `vehicles.current_status` (`disponivel|locada|…`),
  `vehicles.vehicle_type` com valores de caçamba e o processo FSM `cacamba_locacao` ainda seedado.
  Aguarda ADR própria ([W]); medição no RUNBOOK de erradicação.
- **Apontamento multi-mecânico**: a OS tem um único `assigned_user_id` (US-AUTO-006). Mecânico e tempo por serviço só
  existem com a função `equipe` ligada.
- **NF-e/NFS-e da OS** é presentacional; a venda derivada é só `Transaction` (SDD D-2).
- **Documentação**: RUNBOOKs de tela antigos (V0) e CAPTERRA-FICHA com diferencial "dual mode
  locação" contrário à ADR 0265 — em revisão no lote 5 da auditoria.

## Última mudança
2026-12-22 a 29: Pátio, Ordens de serviço, Aprovações, Agenda, Nova OS e Veículos na forma nova; funções por empresa com
telas; aprovação item a item; uma mudança por vez na OS; casco com o fornecedor e peça por motor (#13610). OS cancelada não
fala mais de cobrança, e retorno em garantia mostra zero (#13465).

2026-12-21: a OS mostra a cobrança que gerou (situação e caminho até o título), "Concluir serviço" pede
confirmação com valor e cliente, e a OS sem cliente (nem na OS, nem no veículo) não conclui, nem com a
liberação do gerente: o checklist leva a Editar OS (UC-OSH-27/28/29, UC-OED-19/20; trava decidida pelo [W]). Tier 0: a 1ª requisição depois do login não abre mais OS, veículo nem
checklist de outra empresa (`EscopoPorNegocioDaSessao`).

Dez/2026 (#12028): usabilidade das telas da OS e de veículos — resumo de erros no topo, confirmação
ao descartar o drawer, AlertDialog do DS ao excluir item, Ctrl+Enter, cabeçalho canônico no Show
(placa, Imprimir e Editar voltaram a aparecer). **Correção de valor no drawer de item** (UC-OED-13):
valor e quantidade passam a usar `NumericInputPtBR` — o campo aceitava só ponto decimal, e editar um
item carregado do servidor ("850.50") sem mexer reenviava 85050. O select de status do Edit foi
**mantido** de propósito: é o único escritor de `status` (gap D1).

Out–nov/2026: trava FSM no `ServiceOrder` (#9840), entrega exige foto (#9660) e assinatura (#9711),
lembrete de revisão (#9888), catálogo de peças atrás de flag (#9979), API do app (#8607…#8784),
correção Tier 0 da venda de outra empresa no Show (#10146) e saída dos testes da quarentena da lane
Pest MySQL (#10118–#10124).

## Proveniência (destilado de)

- auditoria 2026-11-05, eixo 3 (requisitos/docs/fluxo), base `46a6f44d22`
- `git log -- Modules/OficinaAuto resources/js/Pages/OficinaAuto` (2026-08-01 → 2026-11-05)
- `git log` dos mesmos caminhos e deste diretório (2026-12-21 → 2026-12-29), conferido em `origin/main` `3bf2b8146b`:
  `Routes/recursos.php`, `Services/Recursos/RecursosDaOficina.php`, `Services/UmaPorVez.php`,
  `Services/AprovacaoDosItens.php`, `Jobs/MarcarLinkEnviadoJob.php`, `Config/config.php`
