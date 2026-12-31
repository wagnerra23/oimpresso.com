---
id: resources-js-pages-configuracoes-empresa-index-charter
page: /business/settings
component: resources/js/Pages/Configuracoes/Empresa/Index.tsx
related_prototype: prototipo-ui/cowork/Wagner/configuracoes-page.jsx
owner: wagner
status: draft
last_validated: "2026-10-13"
parent_module: Configuracoes
related_adrs: [93, 104, 358]
related_us: [US-FIN-071]
tier: A
charter_version: 1
related_runbook: memory/requisitos/Configuracoes/RUNBOOK-empresa.md
---

# Page Charter — /business/settings (DRAFT)

> **Status:** draft. Thread `sistema/playbook/08`, F3-1 (Negócio) e F3-2 (Impostos · Produtos · Contatos). `GET /business/settings` responde Inertia só com a flag
> `useV2ConfiguracoesEmpresa` ligada para o negócio; desligada, ou com `?classico=1`, a Blade `business/settings` segue.
> Desde 2026-10-27 ([W]) a flag vem ligada para todas as empresas pelo `$fallbackDefaults` do `FeatureFlagService`; a
> Blade segue em `?classico=1`. Vira `live` depois do smoke em produção. Casos: [`Index.casos.md`](./Index.casos.md).

## Mission

Configurar o negócio em todas as abas da Configuração da empresa (Empresa, Operação, Sistema, Integrações), entregues
aba a aba atrás da mesma flag, sem perder nada do que o salvar da Blade grava.

## Goals

- Cabeçalho do protótipo (`configuracoes-page.jsx`, desde 2026-11-04): título do grupo, **"Configurações"**; o nome da
  tela, "Configuração da empresa", vai no subtítulo e na aba ativa da faixa das telas do grupo, logo abaixo do título.
  A rota (`/business/settings`) aparece à direita do título.
- Trilho de abas do protótipo (Empresa · Operação · Sistema · Integrações). O grupo **Empresa** (Negócio, Impostos,
  Produtos, Contatos) é da tela nova; as outras abrem a Blade por `?classico=1`.
- Aba Negócio com os campos da `settings_business` da Blade, incluindo o logo (multipart) e "permitir exportar listas".
- Salvar pelo `POST /business/update` de sempre, devolvendo o corpo inteiro que o servidor montou.
- Aba **Financeiro** (grupo Operação, também na Blade): liga a régua de cobrança do título vencido (US-FIN-071) e define
  os dias da régua — depois do vencimento e, vazio por padrão, antes dele (US-FIN-033) — em
  `common_settings['financeiro_regua_cobranca']` (UC-EMP-15). Fora do protótipo: a régua não tinha
  tela, e a aba segue o padrão das abas vizinhas.
- Aba **App das lojas** (grupo Integrações, na Blade desde o #9442): liga e desliga os ajustes `pos_settings.app_*` que o
  app lê, com chave, rótulo e padrão vindos de `AjustesDaEmpresa::CHAVES` (UC-EMP-17). Fora do protótipo, como o Financeiro.
- Aba **Venda**: "Vender peça reservada", logo depois de "Vender sem estoque" (UC-EMP-29). Ligado é o padrão e a ausência da chave: a venda
  avisa e passa. Desligado grava `pos_settings.bloquear_peca_reservada` e o servidor recusa. Também está na Blade.

## Non-Goals

- ❌ Mandar só os campos da aba: o salvar zera o que falta (`EmpresaBaselineTest`).
- ❌ Levar senha ou segredo de e-mail/SMS para as props: o corpo não os traz e o salvar os preserva.
- ❌ Formatar número com o separador da moeda: o corpo usa `1234,5`, que o `num_uf` lê igual em qualquer moeda.
- ❌ Levar `stripe_secret_key`/`razor_pay_key_secret` para as props: ficam fora do corpo (UC-EMP-07).
- ❌ Mudar `postBusinessSettings` além de preservar essas duas chaves quando o envio não as traz (a Blade sempre traz).
- ❌ Tirar da aba Produtos o que a Blade tem e o protótipo não mostra (marca, categoria, prateleiras, subunidades,
  garantia, 2ª unidade, imagem obrigatória).
- ❌ Converter o limite de crédito padrão: é texto que o cadastro de contato usa como sugestão, gravado como digitado.

## Regras

| # | Regra | Onde |
|---|---|---|
| R1 | Só o negócio da sessão | `BusinessController::getBusinessSettings` |
| R2 | Flag desligada ou `?classico=1` devolvem a Blade | `FLAG_EMPRESA_V2` |
| R3 | O corpo cobre tudo que o salvar sobrescreve quando falta | `BusinessController::corpoDoSalvar` |
| R4 | Sem `business_settings.access`, 403 | as duas ações |

## Refs

RUNBOOK: [`RUNBOOK-empresa.md`](../../../../../memory/requisitos/Configuracoes/RUNBOOK-empresa.md) · paridade: [`empresa-parity.md`](../../../../../memory/requisitos/Configuracoes/empresa-parity.md) · ADR 0093 · ADR 0104 · ADR 0358.
