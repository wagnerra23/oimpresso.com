---
id: resources-js-pages-jana-conexoes-ia-casos
casos: Conexões de IA · quem ligou o Claude por empresa · uso em 30 dias · cortar acesso · /superadmin/conexoes-ia
irmaos: ConexoesIa.charter.md (lei) · memory/requisitos/Jana/RUNBOOK-conexoes-ia.md (runbook) · governance/design/contracts/jana-conexoes-ia.contract.json (contrato visual)
tecnica: Caso de uso = narrativa + critério de aceite verificável
owner: wagner
last_run: "2026-12-22"
---

# Casos de uso — /superadmin/conexoes-ia

> **Status:** ✅ passa (provado por teste) · 🧪 em teste (escrito, aguarda run verde) · ⬜ não verificado · ❌ quebrou.
> Origem: conversa com [W] em 2026-12-22 e US-COPI-156.

## UC-CONIA-01 — Vejo quem conectou, em qual empresa e quanto usa
Status: 🧪 (`ConexoesIaTest` · `jana-conexoes-ia.test.tsx`)

**Aceite:** Dado conexões em duas empresas · Quando o superadmin abre a tela · Então cada uma aparece na empresa certa, com a pessoa, o último uso e as consultas dos últimos 30 dias. Desligada e vencida não aparecem, e nem a chave nem o hash vão nas props. No celular, nome de computador, pessoa ou empresa com 60 letras não causa rolagem lateral (`SuperadminTelasPlataformaTest`).

## UC-CONIA-02 — Corto uma conexão
Status: 🧪 (`ConexoesIaTest` · `jana-conexoes-ia.test.tsx`)

**Aceite:** Quando confirmo o corte · Então só ela é desligada, com quem cortou e quando, e o Claude é recusado em até um minuto. A que venceu com a tela aberta sai da lista e não conta como cortada.

## UC-CONIA-03 — Corto todas de uma empresa
Status: 🧪 (`ConexoesIaTest` · `jana-conexoes-ia.test.tsx`)

**Aceite:** Quando confirmo Cortar todas · Então as da empresa são desligadas e as das outras seguem. Na empresa da equipe e no grupo Sem empresa o botão não existe, e o servidor recusa. Empresa sem conexão ligada também é recusada, nunca "cortado".

## UC-CONIA-04 — Dono de empresa não abre nem corta
Status: 🧪 (`ConexoesIaTest`)

**Aceite:** Dado o dono de uma empresa · Quando pede a tela ou um corte, até o da própria empresa · Então é recusado e nada muda. Sem login, a tela leva à entrada.

## UC-CONIA-05 — Cortado, o dono só volta se ainda tiver a Jana no pacote
Status: 🧪 (`ConectarClaudeTest`)

**Aceite:** Dado uma empresa cortada · Quando o dono conecta de novo com a Jana no pacote · Então consegue. Sem a Jana no pacote, é recusado; e tirar o pacote sozinho não desliga a conexão que já existe.
