---
authority: generated
---

<!-- GERADO por scripts/governance/requisitos-status.mjs — NÃO editar à mão.
     Status é DERIVADO da cadeia US→CU→UC→teste. Editar aqui não muda nada:
     mude o SPEC/SDD/casos/teste e re-rode. (ADR 0256: derivado sobrevive.) -->

# Requisitos — Financeiro · status derivado

> **Cadeia medida:** `US (SPEC) → CU (SDD §6) → UC (casos.md) → teste → veredito`.
> O veredito final (✅/❌) vem da **lane de CI**, nunca deste gerador — status aqui
> nunca afirma verde sem execução (G-7 · [ADR 0264](../../decisions/0264-governanca-executavel-trio-dominio-e2e.md)).

## Placar da cadeia

| Elo | Quantidade |
|---|---:|
| US no SPEC | 106 |
| CU no SDD | 16 |
| Telas (.tsx) | 25 |
| Telas com `casos.md` | 25 |
| UC declarados | 448 |
| UC com teste que os cita | 446 |

## Onde a cadeia QUEBRA — esta é a fila de crescimento

| Lacuna | O que falta escrever |
|---|---|
| `CU-FIN-10` sem UC | caso de uso que o exercite — Importar OFX é idempotente por hash |
| `CU-FIN-11` sem UC | caso de uso que o exercite —  |
| `CU-FIN-12` sem UC | caso de uso que o exercite —  |
| `CU-FIN-23` sem UC | caso de uso que o exercite — Abrir/fechar turno |
| `US-FIN-015` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Fix BUG-3 — Listener cria titulo_pagar pra purchase com paym |
| `US-FIN-026` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — UI lista anexos GET no drawer Unificado + thumbnail PDF + de |
| `US-FIN-027` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Pill aprovacao_status na tabela Unificado + filtro workflow |
| `US-FIN-028` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Spatie permission financeiro.titulo.aprovar + gate UI |
| `US-FIN-029` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — OCR boleto upload — OpenAI Vision API extrai linha digitável |
| `US-FIN-032` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Inter API webhook PIX recebido → titulo auto-pago (auto-conc |
| `US-FIN-033` **entregue sem contrato** (`status: doing`) | UC que prove o que foi entregue — Notificações vencimento próximo (e-mail + WhatsApp X dias an |
| `US-FIN-085` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Porta pública para outro módulo lançar conta a receber (e fo |
| `US-FIN-037` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Customer service network — Portal Advisor Contadores parceir |
| `US-FIN-046` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Sicoob mTLS reusa NfeCertificado (single source of truth) |
| `US-FIN-053` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — WR2 backfill recorrência 2026 biz=1 — assinaturas+invoices+c |
| `US-FIN-059` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Observers Sells/Compras→Financeiro: try/catch + report() (nu |
| `US-FIN-062` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Tela Impostos & obrigações (/financeiro/impostos) — estimati |
| `US-FIN-063` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Tela Atualizar Cobrança de assinatura (/financeiro/assinatur |
| `US-FIN-064` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Redirect ContasReceber/ContasPagar → Unificado (deprecação) |
| `US-FIN-068` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — BridgeExpenseToTitulosCommand filtra transactions.deleted_at |
| `US-FIN-070` **entregue sem contrato** (`status: doing`) | UC que prove o que foi entregue — Custeio RKW e ponto de equilíbrio no fechamento do mês (UC-F |
| `US-FIN-074` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Extrato automático via Pluggy (Open Finance) entra na concil |
| `US-FIN-080` **entregue sem contrato** (`status: doing`) | UC que prove o que foi entregue — Conciliação automática por regras — **P1** |
| `US-FIN-092` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Título de venda importado do sistema antigo aponta para a ve |
| `US-FIN-095` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Recorrência uma vez por ciclo, conta da própria empresa e mê |
| `US-FIN-096` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Receber e pagar uma vez só, na origem ou no Financeiro — **P |
| `US-FIN-097` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Cobrança paga baixa a conta certa pelo valor certo, e a mens |
| `US-FIN-098` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Extrato, resultado, caixa e impostos mostram o que aconteceu |
| `US-FIN-099` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Dez funções para a empresa pequena, desligadas por empresa — |
| `US-FIN-102` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Integração, parceiro, loja e contador, desligados por empres |
| `US-FIN-104` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Números que batem com o dinheiro, desligados por empresa — * |
| `US-FIN-103` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Dinheiro que entrou não some nem volta a ser cobrado — **P0* |
| `US-FIN-108` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — O que a sexta avaliação reprovou — **P0** |
| `US-FIN-107` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — O que a quinta avaliação reprovou — **P0** |
| `US-FIN-106` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — O que a avaliação de 24/12/2026 reprovou — **P0** |
| `US-FIN-105` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Resultado do mês para quem decide, desligado por empresa — * |
| `US-FIN-117` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — O dinheiro recebido ou pago no Financeiro passa pelo caixa a |
| `US-FIN-116` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Cobrança que o cliente já pagou não é cancelada — **P0** |
| `US-FIN-110` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — ICMS-ST cobrado na venda não é receita na DRE, em todas as e |

### Backlog — NÃO é lacuna

> US ainda não entregue (`todo`/`backlog`) **não deve** ganhar UC agora: caso sem código vira
> **UC órfão**, que o `casos-gate` G-2 pune e que bloqueia o merge de quem for implementar
> ([proibicoes §5](../../proibicoes.md) 2026-07-16 — UC não é canal de pedido). O contrato
> nasce **junto** com a implementação, não antes.

| US | status | Título |
|---|---|---|
| US-FIN-001 | `desconhecido` | Listar Contas a Receber em aberto |
| US-FIN-002 | `desconhecido` | Lançar título a receber manual |
| US-FIN-004 | `desconhecido` | Listar Contas a Pagar com vencimento próximo |
| US-FIN-005 | `desconhecido` | Cadastrar título a pagar com upload de boleto OCR |
| US-FIN-006 | `desconhecido` | Pagar título (registrar saída do caixa) |
| US-FIN-007 | `desconhecido` | Visualizar fluxo de caixa projetado |
| US-FIN-008 | `desconhecido` | Cadastrar conta bancária |
| US-FIN-009 | `desconhecido` | Importar extrato OFX e conciliar |
| US-FIN-010 | `desconhecido` | Emitir boleto bancário (CNAB ou via gateway) |
| US-FIN-011 | `desconhecido` | DRE (Demonstração de Resultado) |
| US-FIN-012 | `desconhecido` | Aging de inadimplência |
| US-FIN-014 | `todo` | Imprimir 2ª via boleto Inter pelo título financeiro (botão na tela /boletos) |
| US-FIN-016 | `todo` | Auto-emite boleto Inter ao criar titulo_receber (Observer + Job idempotente) |
| US-FIN-017 | `todo` | Boletos — Sheet Emitir multi-título (bulk emission) |
| US-FIN-018 | `desconhecido` | Boletos — Sheet Remessa/Retorno CNAB upload + processing |
| US-FIN-019 | `todo` | Boletos — Drawer timeline cronológica rica via activity_log Spatie |
| US-FIN-020 | `todo` | Boletos — Jobs automáticos cobrança (lembrete + ativa + protesto) |
| US-FIN-021 | `todo` | Fluxo de caixa — Margem mínima configurável via business_settings |
| US-FIN-022 | `todo` | Onda 4d.6.1 — Widget Asaas JS tokenização cartão (PCI-DSS) |
| US-FIN-023 | `todo` | Onda 4d.6.2 — SheetNovaCobranca UI tipo=card (campos cartão) |
| US-FIN-024 | `todo` | Onda 5 — Dogfooding Superadmin (Plan SaaS Oimpresso Premium biz=1) |
| US-FIN-025 | `todo` | Onda 6 — Cleanup colunas legacy + remover redirects 301 |
| US-FIN-030 | `todo` | Aging buckets <30/30-60/60-90/90+ no header Unificado + filtro |
| US-FIN-034 | `todo` | Importação massiva CSV/Excel — mapping wizard + dry-run + commit |
| US-FIN-075 | `todo` | Centro de custo com rateio no título |
| US-FIN-076 | `todo` | Orçado × realizado no fluxo de caixa |
| US-FIN-077 | `desconhecido` | Exportar lançamentos contábeis (Domínio, Alterdata, Questor) |
| US-FIN-082 | `todo` | Portal do cliente: títulos em aberto, segunda via, histórico e pagamento |
| US-FIN-084 | `desconhecido` | Extrato dos bancos além do Inter: OFX por conta e drivers de API — **P0** |
| US-FIN-086 | `desconhecido` | Rastro da baixa automática até a cobrança que pagou — **P1** |
| US-FIN-087 | `desconhecido` | Boleto do título em qualquer banco (fim do Inter fixo) — **P1** |
| US-FIN-088 | `desconhecido` | Boleto do título pago baixa o título em qualquer empresa — **P1** |
| US-FIN-089 | `desconhecido` | Boleto pago sem título aberto vira pendência visível — **P1** |
| US-FIN-035 | `desconhecido` | Repetir lançamento próximo mês + Combobox autocomplete contraparte |
| US-FIN-036 | `desconhecido` | PWA básico Financeiro — manifest + service worker + offline cache + install prom |
| US-FIN-039 | `todo` | Artisan command financeiro:vincular-baixas-sem-conta - reconciliacao posterior |
| US-FIN-040 | `desconhecido` | Artisan command financeiro:health-check cron daily 06:00 BRT - detecta gaps brid |
| US-FIN-041 | `todo` | Onda 6 Accounting DROP TABLE - 6 vazias + ARCHIVE 2 seed + DELETE permissions |
| US-FIN-042 | `todo` | Backfill cliente_descricao biz=1 - 52 fin_titulos pre-Onda-Edit NULL |
| US-FIN-043 | `todo` | Coleta pre-migracao Financeiro Delphi cliente piloto (Maiara) |
| US-FIN-044 | `desconhecido` | SicoobApiDriver nativo (OAuth2 + mTLS + webhook real-time) |
| US-FIN-045 | `todo` | Wizard bank-first 2-step (banco → modo conexão) |
| US-FIN-055 | `todo` | Purgar coluna-fantasma transactions.total_remaining_amount (resto Financeiro + T |
| US-FIN-058 | `todo` | Reparar 59 boletos órfãos + 3.372 fin_titulos com origem_id bug (Firebird) |
| US-FIN-060 | `todo` | Reabilitar acesso OpenAI gpt-4o do BoletoOcrService (403 silencioso em prod) |
| US-FIN-061 | `todo` | Otimizar LCP das telas núcleo (Financeiro/Unificado + Sells) — verificar prod re |
| US-FIN-065 | `todo` | Elevar tela Unificado/Novo a ≥70 (form unificado real de cobrança) |
| US-FIN-066 | `todo` | Elevar tela AssinaturaAtualizar a ≥70 (PageHeader canon + preview de valor) |
| US-FIN-067 | `todo` | Elevar tela Advisor/Login a ≥70 (DS v4 roxo + @/ui + charter) |
| US-FIN-069 | `todo` | Baseline de pixel do DRE (#7767) não reproduz o render do CI — visual-regression |
| US-FIN-090 | `desconhecido` | Cobrança emitida vencida há mais de 5 dias conta como vencida na tela — **P1** |
| US-FIN-091 | `desconhecido` | Ao emitir a nota, o boleto vai junto (DANFE + XML + boleto anexados) — **P1** |
| US-FIN-111 | `desconhecido` | O que falta lançar para analisar a DRE do ramo da empresa — **P1** |
| US-FIN-109 | `desconhecido` | Conferir se cada venda, compra e despesa chegou à DRE — **P1** |

## UC por status

| UC | Tela | Status |
|---|---|---|
| UC-ADVC-01 | Advisor/Cliente | 🧪 aguarda veredito da lane |
| UC-ADVC-02 | Advisor/Cliente | 🧪 aguarda veredito da lane |
| UC-ADVD-01 | Advisor/Dashboard | 🧪 aguarda veredito da lane |
| UC-ADVD-02 | Advisor/Dashboard | 🧪 aguarda veredito da lane |
| UC-ADVD-03 | Advisor/Dashboard | 🧪 aguarda veredito da lane |
| UC-ADVD-04 | Advisor/Dashboard | 🧪 aguarda veredito da lane |
| UC-ADVD-05 | Advisor/Dashboard | 🧪 aguarda veredito da lane |
| UC-ADVL-01 | Advisor/Login | 🧪 aguarda veredito da lane |
| UC-ADVL-02 | Advisor/Login | 🧪 aguarda veredito da lane |
| UC-ADVL-03 | Advisor/Login | 🧪 aguarda veredito da lane |
| UC-ADVL-04 | Advisor/Login | 🧪 aguarda veredito da lane |
| UC-ADVS-01 | Advisor/Senha | 🧪 aguarda veredito da lane |
| UC-ADVS-02 | Advisor/Senha | 🧪 aguarda veredito da lane |
| UC-ASS-01 | AssinaturaAtualizar | 🧪 aguarda veredito da lane |
| UC-ASS-02 | AssinaturaAtualizar | 🧪 aguarda veredito da lane |
| UC-ASS-03 | AssinaturaAtualizar | 🧪 aguarda veredito da lane |
| UC-ASS-04 | AssinaturaAtualizar | 🧪 aguarda veredito da lane |
| UC-ASS-05 | AssinaturaAtualizar | 🧪 aguarda veredito da lane |
| UC-ASS-06 | AssinaturaAtualizar | 🧪 aguarda veredito da lane |
| UC-ASS-07 | AssinaturaAtualizar | 🧪 aguarda veredito da lane |
| UC-CAT-01 | Categorias/Index | 🧪 aguarda veredito da lane |
| UC-CAT-02 | Categorias/Index | 🧪 aguarda veredito da lane |
| UC-CAT-03 | Categorias/Index | 🧪 aguarda veredito da lane |
| UC-CAT-04 | Categorias/Index | 🧪 aguarda veredito da lane |
| UC-CAT-05 | Categorias/Index | 🧪 aguarda veredito da lane |
| UC-CAT-06 | Categorias/Index | 🧪 aguarda veredito da lane |
| UC-CAT-07 | Categorias/Index | 🧪 aguarda veredito da lane |
| UC-CAT-08 | Categorias/Index | 🧪 aguarda veredito da lane |
| UC-CATD-01 | CategoriasDespesa/Index | 🧪 aguarda veredito da lane |
| UC-CATD-02 | CategoriasDespesa/Index | 🧪 aguarda veredito da lane |
| UC-CATD-03 | CategoriasDespesa/Index | 🧪 aguarda veredito da lane |
| UC-CATD-04 | CategoriasDespesa/Index | 🧪 aguarda veredito da lane |
| UC-CATD-05 | CategoriasDespesa/Index | 🧪 aguarda veredito da lane |
| UC-CATD-06 | CategoriasDespesa/Index | 🧪 aguarda veredito da lane |
| UC-COB-01 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-02 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-03 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-04 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-05 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-06 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-07 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-08 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-09 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-10 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-11 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-12 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-13 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-14 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-15 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-16 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-17 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-18 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-19 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-20 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-21 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-22 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-23 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-24 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-25 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-26 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-27 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-28 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-29 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-30 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-31 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-32 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-33 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-34 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-35 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-36 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-37 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-38 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-39 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COB-40 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COBENV-01 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COBENV-02 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COBENV-03 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COBENV-04 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COBENV-05 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COBENV-06 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COBENV-07 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COBENV-08 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COBENV-09 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COBENV-10 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COBENV-11 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COBJ-01 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COBJ-02 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COBJ-03 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COBJ-04 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COBJ-05 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COBJ-06 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-COBJ-08 | Cobranca/Index | 🧪 aguarda veredito da lane |
| UC-CONTAB-00 | Contabilidade | 🧪 stub (não executa) |
| UC-CONTAB-01 | Contabilidade | 🧪 stub (não executa) |
| UC-CRAB-01 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRAB-02 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRAB-03 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRAB-04 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRBX-01 | Unificado/Index | 📝 sem_teste |
| UC-CRISS-01 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRISS-02 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRISS-03 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRISS-04 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRISS-05 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRISS-06 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRISS-07 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRISS-08 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRREG-01 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRREG-02 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRREG-03 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRREG-04 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRREG-05 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRREG-06 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRREG-07 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRREG-08 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRREG-09 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRREG-10 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRREG-11 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRREG-12 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRREG-13 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRREG-14 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRREG-15 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRREG-16 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRREG-17 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRREG-18 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRREG-19 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRREG-20 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRREG-21 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRREG-22 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRREG-23 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRREG-24 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRREG-25 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CRREG-26 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-CTB-01 | ContasBancarias/Index | 🧪 aguarda veredito da lane |
| UC-CTB-02 | ContasBancarias/Index | 🧪 aguarda veredito da lane |
| UC-CTB-03 | ContasBancarias/Index | 🧪 aguarda veredito da lane |
| UC-CTB-04 | ContasBancarias/Index | 🧪 aguarda veredito da lane |
| UC-CTB-05 | ContasBancarias/Index | 🧪 aguarda veredito da lane |
| UC-CTB-06 | ContasBancarias/Index | 🧪 aguarda veredito da lane |
| UC-CTB-07 | ContasBancarias/Index | 🧪 aguarda veredito da lane |
| UC-CTB-08 | ContasBancarias/Index | 🧪 aguarda veredito da lane |
| UC-CTB-09 | ContasBancarias/Index | 🧪 aguarda veredito da lane |
| UC-CTB-10 | ContasBancarias/Index | 🧪 aguarda veredito da lane |
| UC-CTB-11 | ContasBancarias/Index | 🧪 aguarda veredito da lane |
| UC-CTB-12 | ContasBancarias/Index | 🧪 aguarda veredito da lane |
| UC-CTB-13 | ContasBancarias/Index | 🧪 aguarda veredito da lane |
| UC-CTB-14 | ContasBancarias/Index | 🧪 aguarda veredito da lane |
| UC-CTB-15 | ContasBancarias/Index | 🧪 aguarda veredito da lane |
| UC-CTB-16 | ContasBancarias/Index | 🧪 aguarda veredito da lane |
| UC-CTB-17 | ContasBancarias/Index | 🧪 aguarda veredito da lane |
| UC-CTB-18 | ContasBancarias/Index | 🧪 aguarda veredito da lane |
| UC-CTB-19 | ContasBancarias/Index | 🧪 aguarda veredito da lane |
| UC-CTD-01 | Configuracoes/Contador | 🧪 aguarda veredito da lane |
| UC-CTD-02 | Configuracoes/Contador | 🧪 aguarda veredito da lane |
| UC-CTD-03 | Configuracoes/Contador | 🧪 aguarda veredito da lane |
| UC-CTD-04 | Configuracoes/Contador | 🧪 aguarda veredito da lane |
| UC-CTD-05 | Configuracoes/Contador | 🧪 aguarda veredito da lane |
| UC-CTD-06 | Configuracoes/Contador | 🧪 aguarda veredito da lane |
| UC-CTD-07 | Configuracoes/Contador | 🧪 aguarda veredito da lane |
| UC-DASH-01 | Dashboard/Index | 🧪 aguarda veredito da lane |
| UC-DDA-01 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-DDA-02 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-DDA-03 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-DDA-04 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-DDA-05 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-DDA-06 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-DDA-07 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-DESPES-01 | Despesas/Index | 🧪 aguarda veredito da lane |
| UC-DESPES-02 | Despesas/Index | 🧪 aguarda veredito da lane |
| UC-DESPES-03 | Despesas/Index | 🧪 aguarda veredito da lane |
| UC-DESPES-04 | Despesas/Index | 🧪 aguarda veredito da lane |
| UC-DESPES-05 | Despesas/Index | 🧪 aguarda veredito da lane |
| UC-DESPES-06 | Despesas/Index | 🧪 aguarda veredito da lane |
| UC-DESPES-07 | Despesas/Index | 🧪 aguarda veredito da lane |
| UC-DESPES-08 | Despesas/Index | 🧪 aguarda veredito da lane |
| UC-DESPES-09 | Despesas/Index | 🧪 aguarda veredito da lane |
| UC-DESPES-10 | Despesas/Index | 🧪 aguarda veredito da lane |
| UC-DRE-01 | Dre/Index | 🧪 aguarda veredito da lane |
| UC-DRE-02 | Dre/Index | 🧪 aguarda veredito da lane |
| UC-DRE-03 | Dre/Index | 🧪 aguarda veredito da lane |
| UC-DRE-04 | Dre/Index | 🧪 aguarda veredito da lane |
| UC-DRE-05 | Dre/Index | 🧪 aguarda veredito da lane |
| UC-DRE-06 | Dre/Index | 🧪 aguarda veredito da lane |
| UC-DRE-07 | Dre/Index | 🧪 aguarda veredito da lane |
| UC-DRE-08 | Dre/Index | 🧪 aguarda veredito da lane |
| UC-DRE-09 | Dre/Index | 🧪 aguarda veredito da lane |
| UC-DRE-10 | Dre/Index | 🧪 aguarda veredito da lane |
| UC-DRE-11 | Dre/Index | 🧪 aguarda veredito da lane |
| UC-DRE-12 | Dre/Index | 🧪 aguarda veredito da lane |
| UC-DRE-13 | Dre/Index | 🧪 aguarda veredito da lane |
| UC-DRE-14 | Dre/Index | 🧪 aguarda veredito da lane |
| UC-EMP-15 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-EXPC-01 | Contabilidade | 🧪 aguarda veredito da lane |
| UC-EXPC-06 | Contabilidade | 🧪 aguarda veredito da lane |
| UC-EXPC-07 | Contabilidade | 🧪 aguarda veredito da lane |
| UC-EXPC-08 | Contabilidade | 🧪 aguarda veredito da lane |
| UC-EXPC-09 | Contabilidade | 🧪 aguarda veredito da lane |
| UC-EXT-01 | Extrato/Index | 🧪 aguarda veredito da lane |
| UC-EXT-02 | Extrato/Index | 🧪 aguarda veredito da lane |
| UC-EXT-03 | Extrato/Index | 🧪 aguarda veredito da lane |
| UC-EXT-04 | Extrato/Index | 🧪 aguarda veredito da lane |
| UC-EXT-05 | Extrato/Index | 🧪 aguarda veredito da lane |
| UC-EXT-06 | Extrato/Index | 🧪 aguarda veredito da lane |
| UC-EXT-07 | Extrato/Index | 🧪 aguarda veredito da lane |
| UC-EXT-08 | Extrato/Index | 🧪 aguarda veredito da lane |
| UC-EXT-09 | Extrato/Index | 🧪 aguarda veredito da lane |
| UC-EXT-10 | Extrato/Index | 🧪 aguarda veredito da lane |
| UC-F01 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-F02 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-F03 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-F04 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-F05 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-F0N | Unificado/Index | 📝 sem_teste |
| UC-FAGR-01 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FAGR-02 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FBOL-01 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FBOL-02 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FBOL-03 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FBOL-04 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FBOL-05 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FBOL-06 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FBON-01 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FBON-02 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FBON-03 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FBON-04 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FBON-05 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FBT-01 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FBT-02 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FBT-03 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FBT-04 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FBT-05 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FBT-06 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FBT-07 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FBT-08 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FBT-09 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FBT-10 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FBT-11 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FBT-12 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FBT-13 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FBT-14 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FBT-15 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FBT-16 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FBT-17 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FBT-18 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FBT-19 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FBT-20 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FBT-21 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FBT-22 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FBT-23 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FBTLIN-01 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FCAN-01 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FCAN-02 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FCAN-03 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FCAN-04 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FCAN-05 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FCAN-06 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FCC-01 | Conciliacao/Index | 🧪 aguarda veredito da lane |
| UC-FCC-02 | Conciliacao/Index | 🧪 aguarda veredito da lane |
| UC-FCC-03 | Conciliacao/Index | 🧪 aguarda veredito da lane |
| UC-FCC-04 | Conciliacao/Index | 🧪 aguarda veredito da lane |
| UC-FCC-05 | Conciliacao/Index | 🧪 aguarda veredito da lane |
| UC-FCC-06 | Conciliacao/Index | 🧪 aguarda veredito da lane |
| UC-FCC-07 | Conciliacao/Index | 🧪 aguarda veredito da lane |
| UC-FCC-08 | Conciliacao/Index | 🧪 aguarda veredito da lane |
| UC-FCC-09 | Conciliacao/Index | 🧪 aguarda veredito da lane |
| UC-FCC-10 | Conciliacao/Index | 🧪 aguarda veredito da lane |
| UC-FCC-11 | Conciliacao/Index | 🧪 aguarda veredito da lane |
| UC-FCC-12 | Conciliacao/Index | 🧪 aguarda veredito da lane |
| UC-FCC-13 | Conciliacao/Index | 🧪 aguarda veredito da lane |
| UC-FCC-14 | Conciliacao/Index | 🧪 aguarda veredito da lane |
| UC-FCC-15 | Conciliacao/Index | 🧪 aguarda veredito da lane |
| UC-FCC-16 | Conciliacao/Index | 🧪 aguarda veredito da lane |
| UC-FCC-17 | Conciliacao/Index | 🧪 aguarda veredito da lane |
| UC-FCC-18 | Conciliacao/Index | 🧪 aguarda veredito da lane |
| UC-FCC-19 | Conciliacao/Index | 🧪 aguarda veredito da lane |
| UC-FCC-20 | Conciliacao/Index | 🧪 aguarda veredito da lane |
| UC-FCC-21 | Conciliacao/Index | 🧪 aguarda veredito da lane |
| UC-FCC-22 | Conciliacao/Index | 🧪 aguarda veredito da lane |
| UC-FCC-23 | Conciliacao/Index | 🧪 aguarda veredito da lane |
| UC-FCC-24 | Conciliacao/Index | 🧪 aguarda veredito da lane |
| UC-FCC-25 | Conciliacao/Index | 🧪 aguarda veredito da lane |
| UC-FCC-26 | Conciliacao/Index | 🧪 aguarda veredito da lane |
| UC-FCC-27 | Conciliacao/Index | 🧪 aguarda veredito da lane |
| UC-FCX-01 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-FCX-02 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-FCX-03 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-FCX-04 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-FCX-05 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-FCX-06 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-FCX-07 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-FCX-08 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-FCX-09 | Caixa/Index | 🧪 aguarda veredito da lane |
| UC-FDC-01 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FDC-02 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FDC-03 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FDC-04 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FINPAG-01 | PagamentoPublico | 🧪 aguarda veredito da lane |
| UC-FINPAG-02 | PagamentoPublico | 🧪 aguarda veredito da lane |
| UC-FINPAG-03 | PagamentoPublico | 🧪 aguarda veredito da lane |
| UC-FINPAG-04 | PagamentoPublico | 🧪 aguarda veredito da lane |
| UC-FINPAG-05 | PagamentoPublico | 🧪 aguarda veredito da lane |
| UC-FJV-01 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FJV-02 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FJV-03 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FJV-04 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FJV-05 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FJV-06 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FLX-01 | Fluxo/Index | 🧪 aguarda veredito da lane |
| UC-FLX-02 | Fluxo/Index | 🧪 aguarda veredito da lane |
| UC-FLX-03 | Fluxo/Index | 🧪 aguarda veredito da lane |
| UC-FLX-04 | Fluxo/Index | 🧪 aguarda veredito da lane |
| UC-FLX-05 | Fluxo/Index | 🧪 aguarda veredito da lane |
| UC-FLX-06 | Fluxo/Index | 🧪 aguarda veredito da lane |
| UC-FLX-07 | Fluxo/Index | 🧪 aguarda veredito da lane |
| UC-FLX-08 | Fluxo/Index | 🧪 aguarda veredito da lane |
| UC-FLX-09 | Fluxo/Index | 🧪 aguarda veredito da lane |
| UC-FLX-29 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FLX-30 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FLXR-01 | Fluxo/Index | 🧪 aguarda veredito da lane |
| UC-FMOT-01 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FPC-01 | PlanoContas/Index | 🧪 aguarda veredito da lane |
| UC-FPC-02 | PlanoContas/Index | 🧪 aguarda veredito da lane |
| UC-FPC-03 | PlanoContas/Index | 🧪 aguarda veredito da lane |
| UC-FPC-04 | PlanoContas/Index | 🧪 aguarda veredito da lane |
| UC-FPC-05 | PlanoContas/Index | 🧪 aguarda veredito da lane |
| UC-FPC-06 | PlanoContas/Index | 🧪 aguarda veredito da lane |
| UC-FPC-07 | PlanoContas/Index | 🧪 aguarda veredito da lane |
| UC-FROT-01 | Rotinas/Index | 🧪 aguarda veredito da lane |
| UC-FROT-02 | Rotinas/Index | 🧪 aguarda veredito da lane |
| UC-FROT-03 | Rotinas/Index | 🧪 aguarda veredito da lane |
| UC-FROT-04 | Rotinas/Index | 🧪 aguarda veredito da lane |
| UC-FROT-05 | Rotinas/Index | 🧪 aguarda veredito da lane |
| UC-FROT-06 | Rotinas/Index | 🧪 aguarda veredito da lane |
| UC-FROT-07 | Rotinas/Index | 🧪 aguarda veredito da lane |
| UC-FROT-08 | Rotinas/Index | 🧪 aguarda veredito da lane |
| UC-FROT-09 | Rotinas/Index | 🧪 aguarda veredito da lane |
| UC-FROT-10 | Rotinas/Index | 🧪 aguarda veredito da lane |
| UC-FROT-11 | Rotinas/Index | 🧪 aguarda veredito da lane |
| UC-FROT-12 | Rotinas/Index | 🧪 aguarda veredito da lane |
| UC-FROT-13 | Rotinas/Index | 🧪 aguarda veredito da lane |
| UC-FROT-14 | Rotinas/Index | 🧪 aguarda veredito da lane |
| UC-FROT-15 | Rotinas/Index | 🧪 aguarda veredito da lane |
| UC-FROT-16 | Rotinas/Index | 🧪 aguarda veredito da lane |
| UC-FROT-17 | Rotinas/Index | 🧪 aguarda veredito da lane |
| UC-FROT-18 | Rotinas/Index | 🧪 aguarda veredito da lane |
| UC-FROT-19 | Rotinas/Index | 🧪 aguarda veredito da lane |
| UC-FROT-20 | Rotinas/Index | 🧪 aguarda veredito da lane |
| UC-FROT-21 | Rotinas/Index | 🧪 aguarda veredito da lane |
| UC-FROT-22 | Rotinas/Index | 🧪 aguarda veredito da lane |
| UC-FROT-23 | Rotinas/Index | 🧪 aguarda veredito da lane |
| UC-FROT-24 | Rotinas/Index | 🧪 aguarda veredito da lane |
| UC-FSELO-01 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FSELO-02 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FSELO-03 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-01 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-02 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-03 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-04 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-05 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-06 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-07 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-08 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-09 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-10 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-11 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-12 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-13 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-14 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-15 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-16 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-17 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-18 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-19 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-20 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-21 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-22 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-23 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-24 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-25 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-26 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-27 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-28 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-29 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-30 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-31 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-32 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-33 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-34 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-35 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-36 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-37 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-38 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-39 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-40 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-41 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-42 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-43 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-44 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-45 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-46 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-47 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-48 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-49 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-50 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-FUNI-51 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-IMP-01 | Impostos/Index | 🧪 aguarda veredito da lane |
| UC-IMP-02 | Impostos/Index | 🧪 aguarda veredito da lane |
| UC-IMP-03 | Impostos/Index | 🧪 aguarda veredito da lane |
| UC-IMP-04 | Impostos/Index | 🧪 aguarda veredito da lane |
| UC-IMP-05 | Impostos/Index | 🧪 aguarda veredito da lane |
| UC-IMP-06 | Impostos/Index | 🧪 aguarda veredito da lane |
| UC-IMP-07 | Impostos/Index | 🧪 aguarda veredito da lane |
| UC-IMP-08 | Impostos/Index | 🧪 aguarda veredito da lane |
| UC-IMP-09 | Impostos/Index | 🧪 aguarda veredito da lane |
| UC-IMP-10 | Impostos/Index | 🧪 aguarda veredito da lane |
| UC-IMP-11 | Impostos/Index | 🧪 aguarda veredito da lane |
| UC-IMP-12 | Impostos/Index | 🧪 aguarda veredito da lane |
| UC-JUNICA-65 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-140 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-410 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-NOV-01 | Unificado/Novo | 🧪 aguarda veredito da lane |
| UC-PAGBAN-01 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-PAGBAN-02 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-PAGBAN-03 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-PAGBAN-04 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-PAGBAN-05 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-PAGBAN-06 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-PAGBAN-07 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-PAGBAN-08 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-PAGBAN-09 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-PAGBAN-10 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-PAGBAN-11 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-PCCH-07 | Dre/Index | 🧪 aguarda veredito da lane |
| UC-PCCH-08 | PlanoContas/Index | 🧪 aguarda veredito da lane |
| UC-PCLIB-08 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-REL-01 | Relatorios/Index | 🧪 aguarda veredito da lane |
| UC-REL-02 | Relatorios/Index | 🧪 aguarda veredito da lane |
| UC-REL-03 | Relatorios/Index | 🧪 aguarda veredito da lane |
| UC-REL-04 | Relatorios/Index | 🧪 aguarda veredito da lane |
| UC-REL-05 | Relatorios/Index | 🧪 aguarda veredito da lane |
| UC-REL-06 | Relatorios/Index | 🧪 aguarda veredito da lane |
| UC-REL-07 | Relatorios/Index | 🧪 aguarda veredito da lane |
| UC-S23 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-139 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-141 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-150 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-154 | Unificado/Index | 🧪 aguarda veredito da lane |
| UC-VLOJ-629 | PagamentoPublico | 🧪 aguarda veredito da lane |

---

**Como este arquivo cresce:** cada linha da tabela "onde a cadeia quebra" é o **próximo
requisito a escrever**. Fechou? Re-rode e ela some. Descobriu que NÃO se deve fazer?
Então não é lacuna — é **Non-Goal no charter** (só [W] preenche) ou entrada no **§5 de
`proibicoes.md`** se for padrão a nunca repetir. As duas saídas são legítimas; deixar
a lacuna aberta sem decisão é a única que não é.
