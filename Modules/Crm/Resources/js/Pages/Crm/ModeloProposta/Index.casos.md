---
id: modules-crm-pages-crm-modeloproposta-index-casos
casos: Crm · Modelo de proposta · /crm/proposal-template
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: o modelo de proposta é o e-mail comercial que a empresa manda aos contatos. Errar o escopo mostra o modelo de outra empresa; errar a permissão deixa quem não pode editar ou mandar a proposta.
owner: felipe
last_run: "2026-12-14"
last_run_nota: "2026-12-14 onda F-backend: editar o modelo numa gaveta com rota JSON (UC-CRMMOD-07). 2026-12-14 onda F de usabilidade (só apresentação): cartão e corpo do CRM, \"Cópia\"/\"Cópia oculta\" no lugar de Cc/Bcc, \"Exibir\" e \"Mandar\" com o rótulo do protótipo e o destino no title, vazio que explica o modelo com \"Adicionar modelo\" em destaque. Nenhuma prop mudou."
last_run_ci: "_pendente_ — o trio nasce na Onda 1 do RUNBOOK-modelo-proposta. O veredito por UC entra quando a lane verticais-pest rodar; até lá o Status é 🧪."
---

# Casos de Uso & Aceite — Crm · Modelo de proposta (`/crm/proposal-template`)

> **Âncora:** o [charter](Index.charter.md) e a tabela de paridade do RUNBOOK-modelo-proposta (§10). Os UCs não
> derivam do `.tsx`.

---

## UC-CRMMOD-01 · A tela responde em Inertia; `?classico=1` redireciona para ela · `must`

**Dado** o meu negócio com o módulo CRM
**Quando** abro `/crm/proposal-template`
**Então** recebo Inertia `Crm/ModeloProposta/Index`; com `?classico=1`, um 302 para `/crm/proposal-template`.
**Por quê:** F5 de 2026-12-17 ([W]: *"não deixe telas duplicadas no sistema"): a Blade foi apagada. A view `crm::proposal_template.index` não existe mais.

Status: 🧪

---

## UC-CRMMOD-02 · O modelo exibido é o da minha empresa · `must`

**Dado** um modelo na minha empresa e outro numa empresa vizinha
**Quando** abro a tela
**Então** vejo o assunto do meu modelo e nunca o da vizinha.

Status: 🧪

---

## UC-CRMMOD-03 · O corpo chega como texto, sem HTML · `must`

**Dado** um modelo cujo corpo tem marcação do editor (`<p>`, `<br>`, `<strong>`)
**Quando** abro a tela
**Então** a prop `modelo.corpo` traz o texto, com quebra de linha no lugar dos blocos, sem nenhuma tag.

Status: 🧪

---

## UC-CRMMOD-04 · Sem modelo, a tela avisa e só quem pode cadastrar vê "Adicionar" · `must`

**Dado** que minha empresa não tem modelo
**Quando** abro a tela
**Então** a prop `modelo` é nula; `pode_editar` é verdadeira só com `crm.add_proposal_template`.

Status: 🧪

---

## UC-CRMMOD-05 · Sem o módulo CRM na assinatura, a tela não abre · `must`

**Dado** um usuário sem superadmin numa empresa sem `crm_module`
**Quando** abro `/crm/proposal-template`
**Então** recebo 403, como na Blade.

Status: 🧪

---

## UC-CRMMOD-06 · Sem modelo, a tela explica e leva a criar · `should`

**Dado** a empresa sem modelo de proposta
**Então** a tela diz para que serve o modelo e que sem ele "Propostas" não envia ·
**E** quem pode editar vê "Adicionar modelo"; quem não pode vê a quem pedir.

Status: 🧪 — `tests/js/crm-onda-f-usabilidade.test.tsx` verde no vitest local em 2026-12-14 (13/13); o veredito do CI entra no manifesto quando o job Frontend rodar no PR.

---

## UC-CRMMOD-07 · Editar o modelo numa gaveta · `must` `[T0]`

**Dado** que tenho `crm.add_proposal_template` e a minha empresa tem modelo (a vizinha também)
**Quando** clico em "Editar", mudo assunto, cópia, cópia oculta ou o corpo e salvo
**Então** a gaveta lê de `GET /crm/proposal-template/dados` e grava por `PATCH` na mesma rota, o cartão recarrega e avisa ·
o corpo é texto: linha em branco vira parágrafo, quebra vira `<br>`, e o que se digita é escapado (nada vira tag) —
ler de novo devolve exatamente o texto salvo · anexos seguem no "Editor completo" · o modelo da vizinha não muda ·
sem a permissão, 403; assunto ou corpo vazio, 422 com o erro ligado ao campo.

Status: 🧪 — onda F-backend 2026-12-14; `CrmModeloPropostaContratoTest` (lane Verticais).
