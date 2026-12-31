---
module: PaymentGateway
purpose: "Camada técnica de cobrança BR — drivers de API bancária (Inter, C6, Asaas, Pagar.me, Sicoob, Pix Automático BCB) e 11 drivers CNAB, webhooks assinados e cofre de credenciais, atrás do PaymentGatewayContract. Consumida hoje por Financeiro, Sell (core) e Superadmin."
migracao_ui: "concluido — 0 Blade servido"
contains:
  # PaymentGatewayController saiu em 2026-08-10: NUNCA foi construído (0 arquivos em
  # 16.238 rastreados). Nenhuma rota o referencia — `Routes/web.php` registra
  # install/uninstall/update no InstallController, e o resto em Settings/* e Webhooks/*.
  # O resíduo que este comentário declarava — os 5 endpoints `→ PaymentGatewayController@*`
  # na §6 do CONTRACTS.md (que saiu daqui pra memory/requisitos/PaymentGateway/ no #5548)
  # — foi corrigido em 2026-08-11, junto com a §6 inteira, que era
  # plano de Onda 0 nunca confrontado com o código. Os 5 existiam sob outro nome e outro
  # prefixo (`Settings\PaymentGatewaysController`, `/settings/payment-gateways`, método
  # `healthCheck`), entregues na Onda 4d.3. Na mesma passagem: CobrancaController virou
  # ponteiro pro Financeiro (é lá que ele vive), os webhooks passaram de 4 pra 7 com o
  # path real, e caiu a frase que afirmava 301 redirect após cutover da Onda 3 — não há
  # redirect de webhook em nenhum dos 56 arquivos de rota, e o RecurringBilling segue
  # servindo `/webhooks/inter/pix/{businessId}` em paralelo (coerente com "sem cutover").
  - "Settings/PaymentGatewaysController — F3 PaymentGateway UI Tela 2 (CRUD credenciais + health check + toggle, Onda 4d.3)"
  - "Settings/PaymentGatewaysCnabRetornoController — POST /settings/payment-gateways/{credential}/cnab-retorno (upload arquivo retorno + prévia + histórico, Onda 4f.0) e POST …/cnab-retorno/{upload}/confirmar (aplica o arquivo depois da prévia)"
  - "CobrancaCnabArquivosController — (Settings/) GET /settings/payment-gateways/cobrancas/{cobranca}/remessa|boleto (baixar a remessa CNAB e o PDF do boleto da cobrança, só da empresa da sessão — P-157)"
  - "InterRemessaController — (Settings/) POST /settings/payment-gateways/{credentialId}/remessa e GET …/remessa/{nome} (Inter por arquivo: gerar e baixar o arquivo de envio com o lote, só da empresa da sessão; não envia ao banco)"
  - "DataController — 3 hooks UltimatePOS (Onda 1)"
  - "TefController — POST/GET /paymentgateway/tef/cobrancas, maquininha integrada ao caixa (US-SELL-075); Services/Tef/TefService + SimuladorTefDriver, contrato TefDriver; flag SELLS_TEF_ENABLED"
  - "InstallController — extends BaseModuleInstallController (Onda 1)"
  - "Webhooks/InterWebhookController — POST /paymentgateway/webhooks/inter/{businessId} (Onda 3 sem cutover)"
  - "Webhooks/C6WebhookController — POST /paymentgateway/webhooks/c6/{businessId} (Onda 3 sem cutover)"
  - "Webhooks/AsaasWebhookController — POST /paymentgateway/webhooks/asaas/{businessId} (Onda 3 sem cutover)"
  - "Webhooks/BcbPixWebhookController — POST /paymentgateway/webhooks/bcb-pix/{businessId} (Onda 3 novo)"
  - "Webhooks/InterPixWebhookController — POST /webhooks/inter/{credentialId} (Onda 26 US-FIN-032 PIX recebido → titulo auto-pago)"
  - "Webhooks/PagarmeWebhookController — POST /paymentgateway/webhooks/pagarme/{businessId} (Onda 4e) — HMAC-SHA256 via header X-Hub-Signature-256"
  - "Webhooks/SicoobApiWebhookController — POST /paymentgateway/webhooks/sicoob-api/{businessId} (Onda 4f.sicoob_api · US-FIN-044) — HMAC-SHA256 via header x-sicoob-signature"
  - "Webhooks/CoraWebhookController — POST /paymentgateway/webhooks/cora/{businessId}?token= — aviso da Cora sem corpo e sem assinatura: headers viram o payload, token aleatório na URL, valor conferido na consulta ao banco"
  - "Webhooks/SicrediApiWebhookController — POST /paymentgateway/webhooks/sicredi-api/{businessId}?token= — aviso de liquidação do Sicredi sem assinatura: token aleatório na URL, valor conferido na consulta ao banco"
  - "Services/Webhook/EnderecoWebhook — endereço do aviso por credencial, tirado das rotas, para a aba Webhook da tela de gateways (UC-PGSET-16); nunca devolve o valor do segredo"
  - "Services/PaymentGatewayService — implementa PaymentGatewayContract; for(Account) resolve credential; idempotência (Onda 4a); DRIVERS mapa atualizado Onda 4b com 3 drivers"
  - "Services/Drivers/InterDriver — Inter API v3 OAuth2+mTLS (boleto Onda 4a + pix_cob/pix_cobv Onda 4b/4c + refund PIX Onda 4c + cancelar + consultar + healthCheck + processWebhook). Refund de boleto Inter NÃO via API — exige TED reverso manual"
  - "Services/Drivers/AsaasDriver — Asaas REST v3 (boleto + pix_cob + card + refund parcial + cancelar + consultar + healthCheck + processWebhook); Onda 4b"
  - "Services/Drivers/C6Driver — C6 Open Banking PJ OAuth2 (boleto + pix_cob + cancelar + consultar + healthCheck + processWebhook); Onda 4b. CNAB legacy fallback fica em RB"
  - "Services/Drivers/BcbPixDriver — PSP-agnóstico PIX Automático (Resolução BCB 380/2024) — pix_recv (mandato recorrente) + revogar + consultar + healthCheck + processWebhook; Onda 4d.1. base_url configurável via credential"
  - "Services/Drivers/PagarmeDriver — Pagar.me v5 REST (boleto + pix_cob + card + refund parcial + cancelar + consultar + healthCheck + processWebhook); Onda 4e. HTTP Basic Auth via secret_key, sandbox via prefixo sk_test_*"
  - "Services/Drivers/SicoobApiDriver — Sicoob API Cobrança Bancária v3 REST OAuth2+mTLS (boleto + cancelar + consultar + healthCheck + processWebhook); Onda 4f.sicoob_api · US-FIN-044 + US-FIN-046. Convênio + carteira (1 Simples / 3 Caucionada) + modalidade. Cache token Redis-safe por business_id. mTLS REUSA NfeCertificado canon via CertificadoService::carregarParaSefaz (single source of truth — mesmo cert A1 usado pra NFe SEFAZ)"
  - "Services/Drivers/CoraDriver — Cora Integração Direta mTLS + client_credentials (boleto registrado v2 com Pix + cancelar + consultar + healthCheck + processWebhook + registerWebhook); valores em centavos"
  - "Services/Drivers/SicrediApiDriver — Sicredi API de Cobrança v4.0 (x-api-key + token password; boleto híbrido/normal + baixa + consultar + healthCheck + processWebhook + contrato de webhook); valores em reais 14,2; homologação pelo prefixo /sb"
  # Saíram de `contains` em 2026-08-10 — estes NOMES nunca existiram (0 arquivos em
  # 16.238). ⚠️ Mas a CAPACIDADE CNAB não é planejada: está entregue sob outros nomes,
  # já declarados acima ou vivos no repo — `Services/Cnab/CnabBoletoAdapter`,
  # `Jobs/CnabRetornoProcessor`, `Models/CnabRetornoUpload` e 11 `*CnabDriver`.
  # Ler estes 3 como "a fazer" descreveria o módulo como menos pronto do que é:
  #   · RemessaCnabService               (nome nunca usado; remessa = CnabBoletoAdapter + drivers)
  #   · RetornoCnabService               (nome nunca usado; retorno = CnabRetornoProcessor)
  #   · PaymentGatewayCredentialResolver (Onda 4d, "se realmente precisar" — este sim, só intenção)
  # ↓ E aqui o comentário acima vira DECLARAÇÃO: as 4 linhas abaixo são os arquivos
  #   reais que a capacidade CNAB usa hoje. Citar em comentário não os põe no
  #   contains[] — medido por parse YAML (não por grep): sem estas linhas o array
  #   tem 21 itens e NENHUM CNAB, enquanto o purpose já promete "11 drivers CNAB".
  - "Services/Cnab/CnabBoletoAdapter — adapta boleto → layout CNAB (ponte pro contrato do módulo)"
  - "Services/Cnab/Drivers/* — 11 drivers CNAB por banco (Ailos · BB · Banrisul · Bradesco · BTG · Caixa · Cresol · Itaú · Santander · Sicoob · Sicredi)"
  - "Services/Cnab/CnabRetornoLeitura — regra de leitura do retorno, compartilhada entre a prévia da tela e o processador"
  - "Jobs/CnabRetornoProcessor — processa o arquivo de retorno enviado via Settings/PaymentGatewaysCnabRetornoController"
  - "Models/CnabRetornoUpload — histórico dos uploads de retorno (tabela cnab_retorno_uploads)"
  - "Webhooks/WebhookProcessor + Services/Webhook/CobrancaWebhookResolver — grava gateway_webhook_events e liga cobranca_id (US-PG-008)"
  - "Jobs/ProcessarWebhookPixInterJob — processa inter_webhook_log (PIX Inter recebido → título quitado)"
  - "Jobs/RetryOrphanWebhookJob — reprocessa gateway_webhook_events órfãos (comando paymentgateway:retry-orphan-webhooks)"
  - "Listeners/LancarPagamentoDaCobrancaNaVenda — CobrancaPaga → pagamento na venda (flag PAYMENTGATEWAY_LANCAR_PAGAMENTO_NA_VENDA, ligada por padrão desde 2026-12-11)"
  # Saíram em 2026-11-19 (auditoria): "CobrancaController" vive em Modules/Financeiro (ver
  # not_contains); "BoletoService (Onda 4d alto-nível)" só existe em
  # Modules/RecurringBilling/Services/Boleto/BoletoService.php; "PesaPalDriver" nunca foi criado.
not_contains:
  - "Plan / Assinatura / Invoice recorrente → Modules/RecurringBilling (consome este módulo)"
  - "Sale / Transaction de venda → app/ core (consome este módulo via PaymentGatewayContract)"
  - "NFSe / NFe emissão → Modules/NFSe / Modules/NfeBrasil (escuta evento CobrancaPaga)"
  - "Subscription SaaS Wagner→tenants → Plan em RecurringBilling biz=1 + handler Superadmin"
  - "Plano de contas contábil → Modules/Accounting — módulo REMOVIDO (ADR 0174 + DEPRECATION-PLAN); hoje o plano de contas vive em Modules/Financeiro (fin_planos_conta)"
  - "Account (saldo bancário) → app/Account.php (core); só recebe FK das credenciais"
  - "Tela de cobrança (CobrancaController, /cobranca) → Modules/Financeiro (consome este módulo)"
  - "BoletoService de recorrência → Modules/RecurringBilling/Services/Boleto/"
  - "Saber se a empresa-cliente tem contrato de mensalidade → Modules/Officeimpresso (Services/SituacaoPagamento; a cobrança do fim do teste só pergunta, US-RB-086)"
trust_required: L3
owner: wagner
permission_prefix: paymentgateway.*
charter_adr: 0170
related_adrs:
  - 0079-constituicao-oimpresso-7-camadas-governanca
  - 0080-trust-tiers-operacional-audit-findings
  - 0093-multi-tenant-isolation-tier-0
  - 0094-constituicao-v2-7-camadas-8-principios
  - 0143-fsm-pipeline-live-prod-marco-2026-05-12
url_prefixes:
  # Medido em 2026-09-02: os webhooks vivem sob /paymentgateway/webhooks/* — o cutover
  # pro topo (/webhooks/<driver>) é a Onda 3.5, que NÃO aconteceu. Rotas em
  # Modules/PaymentGateway/Routes/web.php (procure "webhooks"; número de linha apodrece).
  - /paymentgateway/* (install + webhooks/{inter,c6,asaas,bcb-pix,pagarme,sicoob-api} + tef/cobrancas)
  - /settings/payment-gateways/* (UI de credenciais — health-check · quota · toggle · cnab-retorno)
  - /webhooks/inter/* (único no topo; o PIX de /webhooks/inter/pix/ é servido por Modules/RecurringBilling)
db_tables_owned:
  - payment_gateway_credentials
  - cobrancas
  - gateway_webhook_events
  - inter_webhook_log
  - cnab_retorno_uploads
  - tef_transacoes
drift_alerts:
  - "Linkage gateway_webhook_events.cobranca_id IMPLEMENTADO (US-PG-008, PR #3371 mergeado em 2026-06-25): WebhookProcessor resolve a Cobrança no recebimento + RetryOrphanWebhookJob re-resolve a race, ambos via CobrancaWebhookResolver (reusa driver->processWebhook — correto p/ BCB idRec). A branch de quitação do Job deixou de ser inalcançável. PORÉM o cron paymentgateway:retry-orphan-webhooks SEGUE DORMENTE (flag PAYMENTGATEWAY_RETRY_ORPHAN_WEBHOOKS_ENABLED default OFF) — habilitar só após cutover dos webhooks Onda 3 (registrar URLs nos gateways; tabela VAZIA em prod hoje) + dry-run + tabela antes→depois + aprovação Wagner (REGRA MESTRE valor/estoque). A quitação PIX biz=1 LIVE continua por inter_webhook_log + ProcessarWebhookPixInterJob, não por aqui."
---

# Modules/PaymentGateway

## Missão

Camada técnica de cobrança BR — drivers Inter/C6/Asaas/Pix Automático BCB, webhooks, CNAB, credenciais. Consumida por Sell, RecurringBilling, NFSe, Superadmin license.

Extraído de `Modules/RecurringBilling` (ADR 0170) pra desacoplar **infra de cobrança** (este módulo) de **lógica de recorrência** (RecurringBilling).

## Trust level

**L3** — toca dinheiro, dados de pagador (LGPD), credenciais de API bancária (segredos), regulação CMN/BCB. Ver [TRUST-TIERS.md](../../governance/TRUST-TIERS.md).

## Quando NÃO é tocado

Ver `not_contains[]` no frontmatter. Em dúvida, consulte [ARCHITECTURE.md](../../governance/ARCHITECTURE.md).

Regra de ouro: **se a operação envolve "quando cobrar / com que frequência", é RecurringBilling. Se envolve "como falar com banco pra emitir/cancelar", é PaymentGateway.**

## Contrato público

Quem consome este módulo (Sell, RecurringBilling, NFSe, Superadmin) **só conhece** [`PaymentGatewayContract`](../../../Modules/PaymentGateway/Contracts/PaymentGatewayContract.php) e os 5 eventos broadcast (`CobrancaEmitida`, `CobrancaPaga`, `CobrancaVencida`, `CobrancaCancelada`, `CobrancaErro`).

Drivers concretos (`InterDriver`, `AsaasDriver`, etc) **nunca aparecem fora do módulo**.

Ver [CONTRACTS.md](CONTRACTS.md) pra interface + DTOs + payloads de evento.

---

- **v0.1.0** (2026-05-19) — SCOPE.md inicial, ADR 0170 proposto. Módulo registrado mas **não habilitado** (Onda 0 do roadmap).
- **v0.1.1** (2026-06-24) — Fix ghost-scheduled `paymentgateway:retry-orphan-webhooks` (censo artisan): docblock prometia cron `everyFiveMinutes` que NÃO existia no Kernel. Schedule **registrado** (sai do limbo + aparece em `schedule:list`) porém **DORMENTE** via flag default-OFF `PAYMENTGATEWAY_RETRY_ORPHAN_WEBHOOKS_ENABLED` (REGRA MESTRE valor/estoque — o Job quita título). Backlog prod = **0** (tabela `gateway_webhook_events` vazia, dry-run confirmou). Docblock corrigido + drift_alert + testes (schedule-registration + command). Habilitar só após cutover Onda 3 + linkage cobranca_id + dry-run aprovado.
- **v0.1.2** (2026-06-24) — Linkage `cobranca_id` destravado (US-PG-008, PR pendente): `CobrancaWebhookResolver` (reusa `driver->processWebhook`, correto p/ BCB `idRec`) + `WebhookProcessor` linka no recebimento + persiste `payment_gateway_credential_id` + `RetryOrphanWebhookJob` re-resolve a race (antes desistia em `still_orphan`). `--dry-run` mostra taxa de linkage. Drive-by: `PagarmeWebhookController` passa `signatureValid` (corrige ArgumentCountError latente). Cron **SEGUE DORMENTE** (flag OFF) até cutover Onda 3 + dry-run/antes→depois aprovado. Pest linkage + multi-tenant biz=1/99.
- **v0.1.3** (2026-11-19) — Reconciliação da auditoria: `db_tables_owned` passa de 3 para as 6 tabelas que as migrations do módulo criam (+ `inter_webhook_log`, `cnab_retorno_uploads`, `tef_transacoes`); saem de `contains` `CobrancaController` (Financeiro) e `BoletoService` (RecurringBilling), que viram `not_contains`, e `PesaPalDriver` (nunca criado); entram os 4 caminhos de webhook/baixa; linha de rota sem número. O registro v0.1.0 ("não habilitado") é fato de 2026-05-19: hoje há agendamentos ativos no Kernel. O `charter_adr: 0170` aponta para ADR arquivada sem sucessora — decisão pendente [W].
