---
id: pages-juridico-public-meuadvogado-casos
casos: Jurídico · app do associado · /juridico/p/{token}
irmaos: MeuAdvogado.charter.md (lei) · MeuAdvogado.tsx (tela)
tecnica: Caso de uso = narrativa do associado com fibromialgia no app do paciente + critério de aceite verificável (Dado/Quando/Então)
por_que: escolha de advogado sem a confirmação do próprio associado, ou que não se revoga na hora, quebra o consentimento (LGPD); lista com destaque vira captação de clientela (OAB); aviso com conteúdo do caso expõe o associado a quem vê a notificação.
owner: wagner
last_run: "2026-12-04"
last_run_ci: "_pendente_ — o veredito entra quando a lane verticais-pest (MySQL) rodar JuridicoAssociadoAppContratoTest."
related_us: [US-JURIDICO-011, US-JURIDICO-007]
---

# Casos de Uso & Aceite — Jurídico · app do associado (`/juridico/p/{token}`)

> **Âncora:** ADR 0461, ADR 0485 D4, LGPD art. 7º I, 8º §5º, 18 IX e 37, Lei 8.906/94 art. 1º II, Provimento 205/2021 e SPEC US-JURIDICO-011 e US-JURIDICO-007. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-JURP-01 | o cartão "Meu advogado" entra no app só com os pacotes, fora do modo escritório e com plano de cuidado aberto | must | `JuridicoAssociadoAppContratoTest` |
| UC-JURP-02 | sem PIN ou com link inválido nada aparece; com PIN, advogados da associação em ordem alfabética, só nome e OAB | must | `JuridicoAssociadoAppContratoTest` |
| UC-JURP-03 | o associado autoriza: exige a confirmação dele; nasce o caso sem usuário da equipe; o advogado vê | must | `JuridicoAssociadoAppContratoTest` |
| UC-JURP-04 | o associado revoga: o advogado perde o caso na hora; autorização de outro plano dá 404 | must | `JuridicoAssociadoAppContratoTest` |
| UC-JURP-05 | pede e cancela o aviso das datas; pedido não se apaga | must | `JuridicoAssociadoAppContratoTest` |
| UC-JURP-06 | o aviso sai só para quem pediu, só do prazo marcado, uma vez, sem a descrição do prazo | must | `JuridicoAssociadoAppContratoTest` |
| UC-JURP-07 | revogada a autorização ou cumprido o prazo, não sai aviso; advogado de outra empresa, 404 | must | `JuridicoAssociadoAppContratoTest` |
| UC-JURP-08 | o aviso sai também na véspera, dizendo "amanhã", uma vez por antecedência | must | `JuridicoAssociadoAppContratoTest` |

---

## UC-JURP-01 · Cartão no app · `must`
- **Aceite:** Dado o associado com plano de cuidado aberto e a empresa com os pacotes do Jurídico, do LinhaCuidado e do app · Quando abre o app · Então vê o cartão "Meu advogado" apontando para `/juridico/p/{token}`, sem alerta. Sem o pacote do Jurídico, ou com a empresa no modo escritório · Então sem cartão e a tela diz `indisponivel`.
- **Teste:** `JuridicoAssociadoAppContratoTest` — `UC-JURP-01`.
- **Status: 🧪**

## UC-JURP-02 · Portões e lista · `must`
- **Aceite:** Link inválido → `link_invalido`; sem PIN → `pin_pendente` e nenhum advogado nas props; autorizar sem PIN → 403. Com PIN · Então os advogados ativos da associação em ordem alfabética, cada um só com id, nome e OAB, sem os de outra empresa, e o lembrete de que pode levar o dossiê a qualquer advogado.
- **Teste:** `JuridicoAssociadoAppContratoTest` — `UC-JURP-02`.
- **Status: 🧪**

## UC-JURP-03 · Autorizar no app · `must`
- **Aceite:** Dado o associado no app · Quando autoriza sem confirmar que a escolha é dele, ou com parte fora da lista · Então 422 e nada gravado. Advogado de outra empresa · Então 404. Confirmado · Então grava o meio `app_do_associado`, sem quem registrou, o caso nasce e o registro `autorizacao_concedida` marca `por: associado`. O mesmo advogado de novo · Então 422. O advogado abre o caso e vê o meio "pelo próprio associado no app".
- **Teste:** `JuridicoAssociadoAppContratoTest` — `UC-JURP-03`.
- **Status: 🧪**

## UC-JURP-04 · Revogar no app · `must`
- **Aceite:** Dado o caso aberto pelo app · Quando o associado revoga · Então grava a data sem usuário da equipe e o advogado recebe 404 no caso. Revogar de novo · Então 422. Autorização de outro associado da mesma empresa · Então 404 e nada muda.
- **Teste:** `JuridicoAssociadoAppContratoTest` — `UC-JURP-04`.
- **Status: 🧪**

## UC-JURP-05 · Pedir e cancelar o aviso · `must`
- **Aceite:** Dado a autorização ativa · Quando o associado pede o aviso (duas vezes) · Então um pedido ativo só, e a tela mostra que pediu. Cancela · Então nenhum ativo e o pedido continua gravado; apagar o pedido é recusado.
- **Teste:** `JuridicoAssociadoAppContratoTest` — `UC-JURP-05`.
- **Status: 🧪**

## UC-JURP-06 · O aviso sai · `must`
- **Aceite:** Dado o prazo de perícia que vence em 11/12 com o que levar · Quando o comando roda em 09/12 sem o pedido do associado · Então nada sai. Com o pedido, em 08/12 · Então nada (faltam 3 dias). Em 09/12, duas vezes · Então um aviso só, pelo contrato do núcleo, para o contato do associado, com "Perícia em 11/12/2026" e o que levar — sem a descrição do prazo, o tipo do caso nem o advogado —, e o registro `aviso_prazo`.
- **Teste:** `JuridicoAssociadoAppContratoTest` — `UC-JURP-06`.
- **Status: 🧪**

## UC-JURP-07 · Quando não sai · `must`
- **Aceite:** Dado o prazo cumprido e o prazo aberto de uma autorização revogada · Quando o comando roda · Então nenhum aviso e nenhuma reserva. Pedir aviso em autorização revogada · Então 409. Autorizar advogado da 99 pelo link da 98 · Então 404.
- **Teste:** `JuridicoAssociadoAppContratoTest` — `UC-JURP-07`.
- **Status: 🧪**

## UC-JURP-08 · Também na véspera · `must`
- **Aceite:** Dado o prazo de perícia que vence em 11/12 e o pedido de aviso · Quando o comando roda em 09/12 e em 10/12 (duas vezes) e em 11/12 · Então dois avisos: em 09/12 com "Perícia em 11/12/2026" e em 10/12 com "Perícia amanhã, 11/12/2026" e o que levar; no dia, nada. `jr_avisos_prazo` guarda uma linha por antecedência (2 e 1). Mais de um lembrete reduz falta à perícia (Clio manda vários).
- **Teste:** `JuridicoAssociadoAppContratoTest` — `UC-JURP-08`.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Mais de um aviso por prazo (véspera e no dia), se os associados pedirem.

## Trilha do tempo
- 2026-12-04 · [CC] criado com a US-JURIDICO-011 e a US-JURIDICO-007 (fim do lote J1 da ADR 0461). Refs: UI-0013 · ADR 0264 G-1/G-2.
