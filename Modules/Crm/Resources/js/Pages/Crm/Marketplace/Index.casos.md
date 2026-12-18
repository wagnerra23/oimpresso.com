---
id: modules-crm-pages-crm-marketplace-index-casos
casos: Crm · Marketplace B2B · /crm/b2b-marketplace
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a tela guarda a credencial de uma integração externa e cria leads atribuídos a usuários. Errar o escopo mostra a credencial de outra empresa ou atribui lead a usuário de outra empresa.
owner: felipe
last_run: "2026-12-14"
last_run_nota: "2026-12-14 onda F-backend: resumo da última importação em contagens (UC-CRMMKT-07). 2026-12-14 onda F de usabilidade (só apresentação): cartão do CRM, erro ligado ao campo (aria-invalid + aria-describedby), usuários num fieldset com legenda, placeholder no vocabulário do usuário, motivo do \"Importar leads\" desativado escrito ao lado, aviso de salvo, lista de fontes dentro do .cockpit. Mesmo POST e mesmo GET."
last_run_ci: "_pendente_ — o trio nasce na Onda 1 do RUNBOOK-marketplace. O veredito por UC entra quando a lane verticais-pest rodar; até lá o Status é 🧪."
---

# Casos de Uso & Aceite — Crm · Marketplace B2B (`/crm/b2b-marketplace`)

> **Âncora:** o [charter](Index.charter.md) e o RUNBOOK-marketplace (§10 paridade, §11 endurecimento). Os UCs não
> derivam do `.tsx`.

---

## UC-CRMMKT-01 · Admin abre a tela React; ?classico=1 redireciona para ela · `must`

**Dado** a integração ligada
**Quando** um Admin do negócio abre `/crm/b2b-marketplace`
**Então** recebe Inertia `Crm/Marketplace/Index`; com `?classico=1`, um 302 para `/crm/b2b-marketplace`.
**Por quê:** F5 de 2026-12-17 ([W]: *"não deixe telas duplicadas no sistema"): a Blade foi apagada.

Status: 🧪

---

## UC-CRMMKT-02 · Quem não é Admin recebe 403 · `must`

**Dado** um usuário do negócio sem o papel de Admin
**Quando** abre a tela
**Então** recebe 403.

Status: 🧪

---

## UC-CRMMKT-03 · A configuração exibida é a da minha empresa · `must`

**Dado** uma configuração salva na minha empresa e outra numa empresa vizinha
**Quando** abro a tela
**Então** a prop `config.chave` é a minha.

Status: 🧪

---

## UC-CRMMKT-04 · Salvar recusa usuário ou fonte de outra empresa · `must`

**Dado** um usuário e uma fonte que pertencem a uma empresa vizinha
**Quando** salvo a configuração escolhendo esse usuário ou essa fonte
**Então** recebo erro de validação no campo e nada é gravado.

Status: 🧪

---

## UC-CRMMKT-05 · Salvar com dados da minha empresa grava e avisa · `must`

**Dado** um usuário e uma fonte da minha empresa
**Quando** salvo chave, e-mail, o usuário e a fonte
**Então** a configuração fica gravada no meu negócio e volto com o aviso de sucesso.

Status: 🧪

---

## UC-CRMMKT-06 · Erro no campo e motivo do botão desativado à vista · `should`

**Dado** o servidor devolveu erro na chave e não há configuração salva
**Então** o campo Chave fica `aria-invalid` e aponta para a mensagem ·
**E** "Importar leads" desativado aponta para o texto "Salve a configuração antes de importar." · os usuários formam um grupo rotulado.

Status: 🧪 — `tests/js/crm-onda-f-usabilidade.test.tsx` verde no vitest local em 2026-12-14 (13/13); o veredito do CI entra no manifesto quando o job Frontend rodar no PR.

---

## UC-CRMMKT-07 · Depois de importar, a tela diz o que entrou · `should` `[T0]`

**Dado** a configuração salva e consultas no marketplace (uma nova, uma de lead que já existe, uma repetida, uma sem e-mail
e uma com e-mail que só existe como lead na empresa vizinha)
**Quando** clico em "Importar leads"
**Então** a tela importa por `POST /crm/import-leads` (o GET segue só para a Blade) e mostra o resumo — consultas recebidas,
leads novos, leads que já existiam, acompanhamentos criados, já importadas antes e sem e-mail — só contagens, nenhum dado do lead ·
o e-mail que só existe no vizinho vira lead novo aqui e o lead do vizinho não é tocado · quem não é Admin recebe 403.

Status: 🧪 — onda F-backend 2026-12-14; `CrmMarketplaceContratoTest` com a fonte do marketplace trocada por lista fixa
(nada sai para o Exporters India em teste). Junto veio o conserto do `followup_category_id` ausente, que derrubava a importação inteira.
