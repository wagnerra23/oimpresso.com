---
id: requisitos-crm-briefing
module: Crm
status: producao
updated_at: "2026-12-29"
distilled_at: "2026-09-06"
distilled_by: jana:distill-module-truth
---

# BRIEFING — Crm (verdade destilada)

## Estado atual
`Modules/Crm` é módulo SPLIT: parte A = cadastro de Cliente (canon em `memory/requisitos/Cliente/`, KEEP intocável — hospeda os endpoints do drawer, o autosave, o `BrLookupService` e a auditoria LGPD); parte B = pipeline pré-venda herdado do UltimatePOS (leads, campanhas, propostas e follow-ups; o portal `/contact/*` é zona cinza, fora do escopo do plano), que a ADR 0301 (aceita) põe em depreciação sem sucessor (`DEPRECATION-PLAN-pipeline.md`, com decisão por tabela). O código, porém, segue evoluindo: em 2026-10-26 a ADR 0441 (ainda `proposto`) tirou o funil de negócios da depreciação; em 2026-10-27 entraram a garantia com SLA (US-CRM-094), a captura de lead (US-CRM-096) e o RFM (US-CRM-098); em 2026-11-03 o [W] liberou a migração de UI (`SCOPE.md` `migracao_ui: liberado`, sem revogar a 0301); e em 2026-12-14 vieram as ondas F nas 15 telas React. A frase "silenciado desde 2026-06-08, só correções" deixou de valer. Se a parte B é depreciada ou evoluída é decisão do [W] ainda aberta (0301 × 0441); este BRIEFING só descreve o estado. Este arquivo é a casa única do BRIEFING (a lápide-ponteiro `Modules/Crm/BRIEFING.md` foi deletada por [W] em 2026-07-30). O carimbo de 2026-07-30 foi manual e o schedule do distiller segue desligado (ADR 0291, kill-switch no Kernel); o changelog legado foi desambiguado para CRM em 2026-07-22.

## Capacidades
- Cadastro com dados pessoais e comerciais (abas Identificação, Contato, Endereço, Comercial e Classificação do drawer).
- Drawer com autosave (`ClienteAutosaveController`).
- Score de risco do cliente — endpoint determinístico (zero LLM, sinais fixos), no drawer desde 2026-05.
- Exportação CSV e auditoria LGPD (`ClienteAuditoriaController`; o CSV nunca exporta `tax_number` em claro).
- Funil de vendas em kanban (`/crm/funil`, US-CRM-092): negócios de `crm_deals` por etapa, arrastar para mover, indicadores e previsão do mês. Saiu da depreciação pela ADR 0441 (proposta, 2026-10-26); permissões `crm.funil.ver`/`crm.funil.editar`, ninguém tem por padrão.
- Captura de lead com origem e UTM (US-CRM-096): `POST /api/crm/captura/{chave}` público, a empresa vem da chave do formulário (`crm_formularios_captura`), o lead nasce como negócio na etapa Lead com `origem = formulario` e os 5 UTM, anti-spam por campo-armadilha e 10 envios/min por IP. Atrás de `CRM_CAPTURA_LEAD_ENABLED` (padrão desligada; responde 404). O formulário só se cria por `php artisan crm:formulario-captura`; não há tela de gestão. O contato do site do oimpresso entra pela mesma captura quando `CRM_SITE_FORMULARIO_CHAVE` está configurada (padrão vazia).
- Chamado de garantia com SLA (US-CRM-094): acompanhamento do CRM (`crm_schedules`) marcado como garantia, ligado a uma venda ou OS, com prazo pela política do tipo (`crm_sla_politicas`, ou 48h padrão), fila e responsável; aba "Garantia" em Acompanhamentos. Atrás de `CRM_GARANTIA_SLA_ENABLED` (padrão desligada). O alerta de prazo vencendo (fatia 2) não existe.
- Segmentação RFM (US-CRM-098): `crm:rfm-calcular` grava recência, frequência, valor e segmento por cliente em `crm_rfm_clientes`, agendado às 04:30 em `CrmServiceProvider` só com `CRM_RFM_ENABLED` (padrão desligada). Quem consome é o público da campanha de WhatsApp (`segmento_rfm`), pelo contrato `App\Contracts\Crm\SegmentacaoRfm`. Não há tela de RFM.
- Estado das três flags em produção: não medido aqui.
- Venda e implantação por empresa (US-CRM-099 a 113, 2026-12-24): dezessete funções em `crm_recursos`, todas desligadas por padrão, ligadas em `/crm/vendas/ajustes` por quem tem `crm.vendas.gerir`. Página do negócio com tarefas e história, funis próprios, proposta com itens e aceite do cliente pelo link, aprovação de desconto, contrato que vira mensalidade só quando pedem, implantação com tarefas e prazos, link do cliente, primeiros 90 dias e fila de migração (só na empresa operadora). Nada manda mensagem ou cobra sozinho. Como ligar e voltar atrás: `RUNBOOK-vendas-e-implantacao.md`.
- API externa `/connector/api/crm/*` (módulo Connector) e portal do contato `/contact/*` (zona cinza; uso real medido — ver `DEPRECATION-PLAN-pipeline.md` §Recibo do portal, 2026-09-04).

## Gaps
- BLOQUEIO 1 do plano de depreciação — row count por business pagante nas tabelas `crm_*`: rodado no CT 100 em 2026-09-04, mas nenhum banco de lá é réplica de prod; o zero não autoriza DROP.
- BLOQUEIO 2 — consumidor externo `Connector/api/crm`: oráculo rodado em 2026-09-04, resultado no plano (§Recibo, #6804); fechar é ato [W]+[F].
- Zona cinza — portal `/contact/*`: uso real medido em 2026-09-04 com controle positivo (`DEPRECATION-PLAN-pipeline.md` §Recibo do portal); decisão [W].

- ADR 0441 segue `proposto` com o funil já em produção e as US-CRM-094/096 apoiadas nela — ratificar é ato [W].
- Assinatura digital com certificado na proposta e no contrato depende de serviço contratado: hoje há aceite com registro (nome, data, IP e retrato) e PDF para assinar.
- Abertos no código: alerta de prazo da garantia (094 fatia 2), tela de gestão dos formulários de captura (096) e tela de distribuição RFM (098).

## Última mudança
2026-12-29 — a lista nova de leads (`/crm/leads`) ganhou "Excluir" na coluna Ação, com diálogo que mostra o nome do lead. É exclusão para a lixeira (soft delete, recuperável), sem apagar os acompanhamentos e propostas ligados; usa a mesma rota (`leads.destroy`) e o mesmo escopo que a lista clássica já tinha — quem não pode excluir não vê a opção e é recusado na rota (403), e o id não alcança lead de outra empresa (404). Guarda: UC-CRMLD-27.
2026-12-29 — textos do CRM em português: "Lead" e "Leads" no lugar de "Conduzir" e "Conduz"; categoria de acompanhamento, comissões, documentos e notas e quadro kanban deixaram de sair em inglês.

2026-12-29 — depois de salvar a edição, a ficha do lead abre como página inteira com a mensagem de sucesso (abria dentro de uma janela, com aviso vermelho vazio); ao criar, a mensagem de sucesso e o aviso de contato repetido passam a aparecer na lista.

2026-12-28 — achado no teste em produção: lead sem celular voltou a ser salvo (o campo em branco dava "algo deu errado"), e a campanha de e-mail sai pela conta da empresa, como a proposta; empresa sem conta própria segue pela do sistema.

2026-12-28 — permissões conferidas nas portas que faltavam: criar acompanhamento ou campanha pede a mesma permissão de abrir a lista; excluir a campanha de um colega pede `crm.delete_campaign`; a proposta aberta pelo endereço segue o "só as que enviei"; faturas do acompanhamento antecipado respeitam local e "só as minhas vendas"; painel, chamadas e filtros de pedidos ficaram atrás do módulo e da permissão; a máscara da auditoria cobre CNPJ sem pontuação.

2026-12-24 — venda e implantação por empresa (US-CRM-099 a 113), tudo desligado, e consertos no que já existia: a tela do funil abria sem o menu do sistema; a soma da coluna contava só os cartões à mostra; o mesmo formulário do site criava dois negócios; quem pediu para não receber entrava na campanha; proposta por e-mail saía sem permissão, em dobro e ficava como enviada sem e-mail configurado; empresa nova com plano nascia com duas assinaturas e o teste não liberava o plano; importar clientes repetia. Antes: 2026-12-22 — BRIEFING revisto na auditoria do Crm: a frase "silenciado, só correções" saiu (o código desmente desde 2026-10-27), e as capacidades passam a citar captura de lead (096), garantia com SLA (094) e RFM (098), com as flags. Nenhuma linha de código mudou. Antes: 2026-12-14 — onda F-backend do CRM (o que a onda F de usabilidade deixou de fora por exigir servidor): editar login numa gaveta com rota JSON; trocar o status do pedido na linha (só Admin, status validado, valor intocado); excluir e enviar campanha pelo `destroy` e pelo envio que a Blade já usa, e ordenar campanhas por situação; editar o modelo de proposta numa gaveta e reenviar a proposta; período no Painel filtrando no servidor os números de fluxo; busca e filtro por responsável no Funil (a soma por coluna passa a ser do filtrado; os KPIs seguem do funil inteiro); resumo da última importação do Marketplace em contagens. Conserto junto: a importação do Marketplace caía com `followup_category_id` ausente. Todos com teste Pest 200/403/98×99. Antes: 2026-12-14 — onda F de usabilidade nas 15 telas React do CRM, só apresentação: molde de Leads nas listas (filtros recolhíveis com contador de filtros ligados, contador "x de y", busca na barra, Confortável/Compacto), estado vazio que diz o próximo passo ou oferece "Limpar filtros", carga adiada que falha com "Tentar de novo" (`DeferredComErro`), exclusão de chamadas no diálogo do DS, coluna "Ação" das campanhas, KPIs do Painel que abrem a lista filtrada, erros ligados ao campo no Marketplace, Configurações, Funil e Perfil do portal, e atalhos do portal como links. Nenhum controller, rota, prop ou valor mudou. Antes: 2026-10-26 — funil de vendas em kanban (US-CRM-092, ADR 0441). Antes: 2026-09-04/05 — os bloqueios do plano de depreciação passam a ter medição: BLOQUEIO 3 fechado (#6774, 2026-09-04), uso do portal medido em zero com controle positivo (#6804) e bloqueios 1 e 2 medidos no CT 100 (#6791), ambos 2026-09-05. Antes: gate de módulo real no endpoint de veículos (#5725/#5729, 2026-08-13) e o fix "salvar a tela apagava o CRM em silêncio" (#6302, 2026-08-26).

## Proveniência (destilado de)

- session `sessions/2026-08-14-censo-redacao-brl-em-codigo.md` (2026-08-14) — 2026-08-14-censo-redacao-brl-em-codigo.md
- session `sessions/2026-08-12-fronteiras-ciclo-fechado-e-a-premissa-derrubada.md` (2026-08-12) — 2026-08-12-fronteiras-ciclo-fechado-e-a-premissa-derrubada.md
- handoff `handoffs/2026-08-12-1617-arquitetura-react-modulos-e-as-3-claims-derrubadas.md` (2026-08-12) — 2026-08-12-1617-arquitetura-react-modulos-e-as-3-claims-derrubadas.md
- handoff `handoffs/2026-08-12-2115-fronteiras-3-eixos-e-a-mesa-refutada.md` (2026-08-12) — 2026-08-12-2115-fronteiras-3-eixos-e-a-mesa-refutada.md
