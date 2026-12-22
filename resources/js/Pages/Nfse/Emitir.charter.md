---
id: resources-js-pages-nfse-emitir-charter
page: /nfse/emitir
component: resources/js/Pages/Nfse/Emitir.tsx
related_prototype: n/a (herda PT-02 Formulário; segue o Padrão de Tela)
owner: wagner
status: draft
last_validated: "2026-07-11"
parent_module: NFSe
related_us: [US-NFSE-009]
related_adrs: [114, 101, 93]
tier: B
charter_version: 1
---

# Page Charter — /nfse/emitir (DRAFT)

> **Status:** draft criado em 2026-07-11 no lote de cobertura de charters (telas sem contrato). Wagner aprova **Non-Goals + Anti-hooks** ANTES de virar `status: live`.
>
> **Errata 2026-11-16 (lote 3 da auditoria NFSe, PRs #11041 · #11044 · este):** os itens marcados *(errata 2026-11-16)* foram medidos contra o código e corrigidos. O texto anterior de cada um fica citado no próprio item.
>
> Backend: `Modules/NFSe/Http/Controllers/NfseController@create` (GET, form) + `@store` (POST → `NfseEmissaoService::montarPayload` + `despacharEmissaoAsync`). Gate `nfse.emit`. Pode pré-preencher a partir de uma venda (`?transaction_id=`). US-NFSE-009.

---

## Mission

Formulário de emissão de uma NFS-e: o operador informa competência, tomador (nome + CNPJ/CPF + e-mail), descrição do serviço, código LC 116, valor dos serviços, alíquota de ISS e retenção — a tela calcula ISS e valor líquido em tempo real e envia pra processamento assíncrono. Quando aberta a partir de uma venda, herda os dados do contato e do total. É onde a NFS-e nasce; o acompanhamento vive na listagem `/nfse`.

---

## Goals — Features (faz)

- Formulário `useForm` (Inertia) com campos: competência, tomador (nome/CNPJ/CPF/e-mail), descrição, código LC 116, valor dos serviços, alíquota ISS, `iss_retido`
- Marcação "Serviço sujeito à retenção de PIS/COFINS/CSLL (Lei 10.833/2003, art. 30)", desligada por padrão; quem emite decide (decisão [W] 2026-10-13, R-NFSE-003)
- Seletor "Desdobro nacional do serviço" quando o item LC 116 tem mais de um código na lista nacional (Anexo B oficial, R-NFSE-006); com um só, nada a escolher
- Cálculo local em tempo real de ISS (`valor × alíquota`) e valor líquido (líquido = valor − ISS quando retido)
- Pré-preenchimento a partir de uma venda (`venda` prop, via `?transaction_id=`, só venda da própria empresa) — contato, total e descrição default
- Com `&separada=1` (link da OS da gráfica): só a parte de serviço da venda, ou o motivo de não poder sair, com o envio travado (UC-NFSEM-08)
- Defaults do provider (`config`): código LC 116, alíquota, ambiente (produção/homologação)
- Alerta quando o módulo não está configurado (`semConfig`) ou o certificado está inválido/expirado (`certAlerta`)
- Submit `POST /nfse/emitir` → redireciona pra listagem; o "enviada para processamento" sai pelo toast global (flash compartilhado). O `store` recusa `transaction_id` de venda de outra empresa (lote 0, #10972)
- Erros de validação server-side por campo (`errors`), AppShellV2 + PageHeader canon (`@/Components/PageHeader`, migrado em 2026-10-13 — ADR 0409: tocar a tela exigiu a cura)

---

## Non-Goals — Features (NÃO faz)

- ❌ NÃO emite de forma síncrona — dispara job assíncrono (`despacharEmissaoAsync`); status vem depois na listagem
- ❌ NÃO configura certificado / provider / município (isso é setup do módulo, não desta tela)
- ❌ NÃO edita nota já emitida (NFS-e autorizada é imutável)
- ❌ NÃO calcula na tela tributos além de ISS: a retenção de PIS/COFINS/CSLL é marcada aqui e calculada no envio pelo backend (regime da empresa). IRRF e INSS seguem fora. *(Revisado em 2026-10-13 por decisão [W]: "Marcação na nota". Antes dizia "sem IR/PIS/COFINS retidos nesta tela".)*
- ❌ NÃO permite emitir sem certificado válido / módulo configurado — **na tela**: alerta e botão de envio desabilitado. O `store` não recusa o POST por isso. Medido no `main` de 2026-11-16: o job falhava **antes** de gravar a nota (`getConfig`/`validarCertificado` vinham antes do `create`), e nenhuma nota aparecia na lista. O #11025 (lote 2) passa a gravar a nota antes, em `erro` com o motivo, visível em `/nfse` *(errata 2026-11-16: dizia só "bloqueia com alerta")*
- ❌ NÃO cria/edita o cadastro do tomador (usa o que veio da venda ou digitado; não persiste contato)

---

## UX targets

- p95 < 1500ms no GET do formulário
- Cabe em 1280px (ROTA LIVRE)
- Cálculo de ISS/líquido instantâneo (client-side), sem round-trip
- Alerta de certificado/config antes do operador perder tempo preenchendo

---

## Automation hooks (faz)

- `store` monta DTO no `NfseEmissaoService` e despacha job (Controller thin: HTTP/auth/validate)
- Job assíncrono SEMPRE recebe `business_id` no payload (fila não tem `session()` — Tier 0)
- Pré-preenchimento automático dos campos quando `transaction_id` resolve uma `Transaction` do tenant

---

## Anti-hooks (NÃO faz automaticamente)

- ❌ NÃO emite **nota nova** automaticamente depois de um erro ("Nova emissão" é ação explícita no detalhe). A fila retenta a emissão até 3 vezes, 60 s entre tentativas (`EmitirNfseJob::$tries`/`$backoff`); o que cada tentativa reenvia (linha e nº de DPS) é do serviço de emissão — ver lote 2, #11025 *(errata 2026-11-16: dizia "NÃO reenvia/retenta emissão automaticamente em erro", e a fila retenta)*
- ❌ NÃO salva rascunho automático do formulário
- ❌ NÃO dispara emissão sem submit explícito do operador

---

## Pendências antes de `status: live`

- [ ] Wagner aprova Non-Goals + Anti-hooks
- [ ] Smoke visual 1280/1440 (screenshot, não tabela) — caminho vazio e caminho vindo-de-venda
- [ ] Confirmar cópia do cálculo ISS × parser pt-BR (regra-mestre valor — dupla conferência antes de qualquer mudança de cálculo)
