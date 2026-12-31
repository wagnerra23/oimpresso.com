---
id: pages-direitos-public-guia-casos
casos: Meus direitos (guia gratuito) · /meus-direitos/guia
irmaos: Guia.charter.md (lei) · Guia.tsx (tela)
tecnica: Caso de uso = narrativa da pessoa com fibromialgia (associada ou não) + critério de aceite verificável (Dado/Quando/Então)
por_que: o guia é a porta gratuita da associação; texto que promete resultado ou que esquece que o CID sozinho não basta leva a pedido negado. Checklist que guarda resposta expõe dado de saúde.
owner: wagner
last_run: "2026-12-31"
last_run_ci: "_pendente_ — o veredito entra quando a lane rodar DireitosGuiaChecklistContratoTest."
related_us: [US-DIREITOS-001, US-DIREITOS-002]
---

# Casos de Uso & Aceite — Meus direitos (`/meus-direitos/guia`)

> **Âncora:** ADR 0461 e SPEC US-DIREITOS-001/002. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-DRG-01 | o guia abre sem login e sem pacote, com seções, checklist e aviso educativo | must | `DireitosGuiaChecklistContratoTest` |
| UC-DRG-02 | o guia cita as Leis 14.705 e 15.176, LC 142 e BPC; IFBr-M sem decreto; CID isolado não basta (TJSC); sem promessa e sem valor em reais | must | `DireitosGuiaChecklistContratoTest` |
| UC-DRG-03 | checklist com regra explícita; pergunta sem resposta não satisfaz; resposta fora de sim/não ignorada | must | `DireitosGuiaChecklistContratoTest` |
| UC-DRG-04 | quem entrou no sistema abre o guia dentro do menu, com caminho de volta | must | `DireitosGuiaChecklistContratoTest`, `direitos-guia-no-sistema.test.tsx` |

---

## UC-DRG-01 · O guia é de todos · `must`
- **Aceite:** Dado alguém sem login · Quando abre `/meus-direitos/guia` · Então vê o guia, o checklist e o aviso educativo; nenhum pacote é exigido.
- **Teste:** `DireitosGuiaChecklistContratoTest` — `UC-DRG-01`.
- **Status: 🧪**

## UC-DRG-02 · O que a lei exige, sem prometer · `must`
- **Aceite:** Dado o guia · Quando a pessoa lê · Então encontra as Leis 14.705/2023 e 15.176/2025, a LC 142 e o BPC; lê que o IFBr-M não tem decreto regulamentador e que CID isolado não basta (TJSC); não acha "garantido" nem valor em reais.
- **Teste:** `DireitosGuiaChecklistContratoTest` — `UC-DRG-02`.
- **Status: 🧪**

## UC-DRG-03 · Checklist sem dado guardado · `must`
- **Aceite:** Dado as respostas de sim/não · Quando a pessoa responde · Então vê só os caminhos cujas regras batem; pergunta não respondida não conta; nada é enviado ao servidor.
- **Teste:** `DireitosGuiaChecklistContratoTest` — `UC-DRG-03` (a regra; a tela espelha em `_components/checklist.ts`).
- **Status: 🧪**

## UC-DRG-04 · Aberto pelo menu, o guia fica no sistema · `must`
- **Aceite:** Dado alguém que entrou no sistema · Quando abre "Direitos" no menu · Então o guia abre dentro do sistema, com o menu da empresa e o caminho de volta. Sem login, ou como cliente no portal · Então segue a página pública de sempre.
- **Teste:** `DireitosGuiaChecklistContratoTest` e `tests/js/direitos-guia-no-sistema.test.tsx` — `UC-DRG-04`.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Leis da cidade lidas do Gerente de Associações (US-DIREITOS-010).

## Trilha do tempo
- 2026-12-02 · [CC] criado com as US-DIREITOS-001/002 (lote D1 da ADR 0461).
- 2026-12-31 · [CC] UC-DRG-04: quem entrou no sistema vê o guia dentro do menu.
