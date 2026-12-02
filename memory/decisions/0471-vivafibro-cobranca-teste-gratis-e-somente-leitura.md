---
slug: 0471-vivafibro-cobranca-teste-gratis-e-somente-leitura
number: 471
title: "VivaFibro: a associação se cadastra sozinha, testa 30 dias sem cartão e, sem pagar, fica só leitura"
type: adr
status: proposto
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-02"
module: Associacoes
quarter: 2026-Q4
tags: [associacoes, vivafibro, cobranca, recurringbilling, paymentgateway, nfse, lgpd, multi-tenant]
supersedes: []
superseded_by: []
related:
  - 0464-associacoes-cada-associacao-uma-empresa-rede-ve-agregado
  - 0469-associacoes-sem-papel-de-rede-plataforma-ve-agregado-emenda-0464
  - 0472-campos-clinicos-cifrados-em-repouso
  - 0093-multi-tenant-isolation-tier-0
pii: false
review_triggers:
  - "uma associação pedir cartão de crédito como forma de pagamento"
  - "a primeira associação inadimplente reclamar do modo só leitura"
  - "a tabela de preços mudar (decisão [W]): muda config/vivafibro.php e nada mais"
---

# ADR 0471 — VivaFibro: cadastro sozinho, 30 dias grátis e só leitura sem pagamento

## Contexto

O plano de comercialização (aba "Comercialização", PR C1) pede que a associação compre a VivaFibro
sem passar pelo administrador: cadastro no vivafibro.com.br, teste grátis, cobrança Pix/boleto,
nota fiscal e contratos LGPD. Já existiam três peças: a criação da empresa da associação
(`EmpresaDaAssociacao`, ADR 0464), a assinatura em teste no RecurringBilling (`CobrancaVivaFibro`,
US-ASSOC-018) e os webhooks idempotentes do PaymentGateway/RecurringBilling. Faltava ligar as três
sem abrir um segundo caminho e decidir o que acontece quando o teste acaba sem pagamento.

## Decisão

**D1 — Um caminho só para criar a empresa.** O cadastro público (`/cadastro/vivafibro`,
`CadastroVivaFibro`) grava a ficha na empresa que vende (`config('vivafibro.empresa_vendedora')`) e
chama `EmpresaDaAssociacao::criar` — o mesmo serviço do superadmin. Cadastro repetido (mesmo CNPJ,
e-mail, usuário ou nome) é recusado antes de criar qualquer coisa. Tudo numa transação.

**D2 — Preço numa config só, cobrança no que já existe.** Planos, faixas (associados ativos),
ciclos (anual = 10 mensalidades), fidelidade (nenhuma) e prazo do teste moram **só** em
`config/vivafibro.php`; `App\Services\VivaFibro\Planos` é o único leitor. A assinatura nasce em
`trialing` no RecurringBilling, sem cartão. O comando `vivafibro:ciclo` (02:30, antes do
`rb:generate-invoices` das 03:00) vira o teste em cobrança **pré-paga** (a 1ª mensalidade vence no
último dia do teste) e, perto de cada vencimento, confere a faixa pelos associados ativos: a faixa
muda **no ciclo seguinte**, nunca numa fatura já emitida. O pagamento chega pelos webhooks Pix
(Inter) e boleto (Asaas) já existentes, com assinatura e idempotência deles; o `InvoicePaid` dispara
a NFS-e pelo Modules/NFSe (`EmitirNfseDaMensalidadeVivaFibro`), uma por fatura (marca
`nfse_despachada_em` na fatura). Sem configuração de NFS-e na vendedora, não emite e avisa no log.

**D3 — Sem pagamento, só leitura; nunca refém.** Teste encerrado sem pagamento, mensalidade vencida
em aberto, ou assinatura atrasada/pausada/cancelada põem a empresa em `somente_leitura`
(`SituacaoAssinatura`). O middleware `SomenteLeituraSemAssinatura` (grupo `web`) deixa passar todo
GET/HEAD/OPTIONS — ler e exportar nunca param — e devolve **403 com o aviso** para qualquer escrita,
exceto sair e trocar a senha. Superadmin e empresas sem assinatura VivaFibro não são afetados.
Nada é apagado por falta de pagamento. O pacote Associações da empresa (Superadmin) não expira por
falta de pagamento: quem controla a escrita é a assinatura do RecurringBilling.

**D4 — Aceite versionado antes de existir.** Sem aceitar termos de uso, política de privacidade e
contrato de operador de dados (associação controladora, plataforma operadora), não há empresa. Cada
aceite fica em `vivafibro_aceites` (append-only) com versão, data e o SHA-256 do texto aceito. Os
textos e o RIPD são publicados em `vivafibro.com.br/documentos/{termos|privacidade|operador|ripd}`;
versão vem só da config. Texto mudou = versão nova = aceite novo.

## Consequências

- Nenhum valor monetário fixo em código ou tela: a tela formata o que a config manda (C1-04).
- Teste e cobrança nunca tocam produção: credenciais `sandbox` e NFS-e despachada com o job falso
  nos testes (C1-05/06).
- O middleware faz 1 consulta indexada só em requisições de escrita de usuário autenticado.
- Os textos jurídicos nascem como **rascunho** para revisão de [E] antes do primeiro cliente pagar.

## Testes

C1-01..C1-08 e C1-11 em `Modules/Associacoes/Tests/Feature/VivaFibroVendaContratoTest.php`;
C1-12 no E2E `tests/e2e/vivafibro-cadastro.spec.ts`.
