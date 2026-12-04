---
id: pages-juridico-autorizacoes-casos
casos: Jurídico · autorizações · /juridico/autorizacoes
irmaos: Autorizacoes.charter.md (lei) · Autorizacoes.tsx (tela)
tecnica: Caso de uso = narrativa da equipe que registra a escolha do associado + critério de aceite verificável (Dado/Quando/Então)
por_que: autorização sem a confirmação do associado, ou que não se revoga na hora, quebra o consentimento (LGPD); lista de advogados com destaque vira captação de clientela (OAB).
owner: wagner
last_run: "2026-12-02"
last_run_ci: "pendente — lane verticais-pest (MySQL) do PR do lote J1"
related_us: [US-JURIDICO-002]
---

# Casos de Uso & Aceite — Jurídico · autorizações (`/juridico/autorizacoes`)

> **Âncora:** ADR 0461, LGPD art. 7º I, 8º §5º, 18 IX e 37, Lei 8.906/94 art. 1º II, Provimento 205/2021 e SPEC US-JURIDICO-002. Padrão de tela PT-01 Lista. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-JURA-01 | a equipe vê os planos do alcance e os advogados em ordem alfabética, só nome e OAB | must | `JuridicoConsentimentoContratoTest` |
| UC-JURA-02 | registrar exige a confirmação do associado; nasce o caso e o registro; repetido ou de outra empresa, recusado | must | `JuridicoConsentimentoContratoTest` |
| UC-JURA-03 | revogar corta o acesso na próxima requisição e fica registrado; revogar de novo é recusado | must | `JuridicoConsentimentoContratoTest` |
| UC-JURA-04 | a 99 não revoga autorização da 98 e quem não é da equipe do plano não registra | must | `JuridicoConsentimentoContratoTest` |

---

## UC-JURA-01 · Planos e advogados · `must`
- **Aceite:** Dado a equipe do plano A com `juridico.autorizar` · Quando abre `/juridico/autorizacoes` · Então vê só o plano A e os advogados com perfil OAB em ordem alfabética, cada um só com id, nome e OAB.
- **Teste:** `JuridicoConsentimentoContratoTest` — `UC-JURA-01`.
- **Status: 🧪**

## UC-JURA-02 · Registrar a escolha do associado · `must`
- **Aceite:** Dado o associado que escolheu o advogado A e liberou pedidos e CNIS · Quando a equipe registra sem confirmar que a escolha é dele, ou com parte fora da lista · Então erro e nada gravado. Confirmado · Então grava escopo, finalidade, paciente e quem registrou, nasce o caso e o registro `autorizacao_concedida`. O mesmo advogado de novo · Então erro. Plano da 99 · Então 404.
- **Teste:** `JuridicoConsentimentoContratoTest` — `UC-JURA-02`.
- **Status: 🧪**

## UC-JURA-03 · Revogar · `must`
- **Aceite:** Dado o caso aberto pelo advogado · Quando a equipe revoga a pedido do associado · Então grava data, quem e motivo, registra `autorizacao_revogada`, o caso sai da caixa e dá 404 (inclusive para incluir prazo). Revogar de novo · Então erro. Depois, uma nova escolha gera nova autorização e novo caso.
- **Teste:** `JuridicoConsentimentoContratoTest` — `UC-JURA-03`.
- **Status: 🧪**

## UC-JURA-04 · Alcance · `must`
- **Aceite:** Dado a autorização da 98 · Quando a equipe da 99 tenta revogar · Então 404 e nada muda. Quem tem a permissão mas não é da equipe do plano · Então não vê o plano e o registro dá 404.
- **Teste:** `JuridicoConsentimentoContratoTest` — `UC-JURA-04`.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- (vazio — a autorização feita pelo próprio associado no app virou UC-JURP-03/04 em `Public/MeuAdvogado.casos.md`; aqui ela aparece marcada "pelo associado no app".)

## Trilha do tempo
- 2026-12-02 · [CC] criado com a US-JURIDICO-002 (lote J1 da ADR 0461). Refs: UI-0013 · ADR 0264 G-1/G-2.
- 2026-12-04 · [CC] o backlog do app do associado (US-JURIDICO-011) saiu para `Public/MeuAdvogado.casos.md`.
