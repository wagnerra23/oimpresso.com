---
id: pages-juridico-appautorizar-casos
casos: Jurídico · meu advogado no app do paciente · /juridico/p/{token}
irmaos: AppAutorizar.charter.md (lei) · AppAutorizar.tsx (tela)
tecnica: Caso de uso = narrativa do próprio associado no app + critério de aceite verificável (Dado/Quando/Então)
por_que: consentimento que só um intermediário registra não é autosserviço (LGPD art. 8º §5º e 18 IX); lista de advogados com destaque vira captação de clientela (OAB).
owner: wagner
last_run: "2026-12-04"
last_run_ci: "pendente — lane verticais-pest (MySQL) do PR da US-JURIDICO-011"
related_us: [US-JURIDICO-011]
---

# Casos de Uso & Aceite — Jurídico · meu advogado no app (`/juridico/p/{token}`)

> **Âncora:** SPEC US-JURIDICO-011, ADR 0461, ADR 0485 D4, LGPD art. 8º §5º, 18 IX e 37, Lei 8.906/94 art. 1º II e
> Provimento 205/2021. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-JURAPP-00 | o cartão só aparece com o pacote do Juridico e advogado ativo | must | `JuridicoAutorizacaoPeloAppContratoTest` |
| UC-JURAPP-01 | lista alfabética, sem destaque nem métrica, só ativos da mesma associação | must | `JuridicoAutorizacaoPeloAppContratoTest` |
| UC-JURAPP-02 | conceder pelo app cria autorização `meio=app` e o caso, com a mesma validação da equipe | must | `JuridicoAutorizacaoPeloAppContratoTest` |
| UC-JURAPP-03 | revogar pelo app corta o acesso do advogado na próxima requisição | must | `JuridicoAutorizacaoPeloAppContratoTest` |
| UC-JURAPP-04 | `jr_acessos` registra o associado como ator em conceder e revogar | must | `JuridicoAutorizacaoPeloAppContratoTest` |
| UC-JURAPP-05 | o associado só vê e revoga as próprias autorizações | must | `JuridicoAutorizacaoPeloAppContratoTest` |
| UC-JURAPP-06 | isolamento 98 × 99 | must | `JuridicoAutorizacaoPeloAppContratoTest` |

---

## UC-JURAPP-00 · O cartão no app · `must`
- **Aceite:** Dado o associado com plano aberto e um advogado ativo na associação · Quando abre o app · Então vê o cartão "Meu advogado" com link para `/juridico/p/{token}`. Sem o pacote do Juridico, ou sem advogado ativo e sem autorização ativa · Então não há cartão.
- **Teste:** `JuridicoAutorizacaoPeloAppContratoTest` — `UC-JURAPP-00`.
- **Status: 🧪**

## UC-JURAPP-01 · Lista de advogados · `must`
- **Aceite:** Dado dois advogados ativos, um desligado e um de outra associação · Quando o associado abre a tela · Então vê só os dois ativos da sua associação, em ordem alfabética, cada um só com id, nome e OAB, e o aviso "Você pode levar o seu dossiê a qualquer advogado. A associação não indica advogado."
- **Teste:** `JuridicoAutorizacaoPeloAppContratoTest` — `UC-JURAPP-01`.
- **Status: 🧪**

## UC-JURAPP-02 · Autorizar pelo app · `must`
- **Aceite:** Dado o associado na tela · Quando autoriza o advogado A com pedidos e CNIS · Então grava a autorização com `meio=app`, sem usuário que registrou, e nasce o caso. Sem parte marcada ou com parte fora da lista · Então erro e nada gravado. O mesmo advogado de novo · Então o mesmo erro da equipe. Advogado desligado ou de outra associação · Então 404.
- **Teste:** `JuridicoAutorizacaoPeloAppContratoTest` — `UC-JURAPP-02`.
- **Status: 🧪**

## UC-JURAPP-03 · Cancelar pelo app · `must`
- **Aceite:** Dado o caso aberto pelo advogado A · Quando o associado cancela no app · Então a autorização fica revogada pelo associado e a próxima requisição do advogado ao caso dá 404. Cancelar de novo · Então erro.
- **Teste:** `JuridicoAutorizacaoPeloAppContratoTest` — `UC-JURAPP-03`.
- **Status: 🧪**

## UC-JURAPP-04 · Registro de acesso · `must`
- **Aceite:** Dado a autorização dada e cancelada no app · Então `jr_acessos` tem `autorizacao_concedida` e `autorizacao_revogada` sem usuário e com `ator=associado` e o paciente; a da equipe grava `ator=equipe` com o usuário.
- **Teste:** `JuridicoAutorizacaoPeloAppContratoTest` — `UC-JURAPP-04`.
- **Status: 🧪**

## UC-JURAPP-05 · Só as próprias · `must`
- **Aceite:** Dado a autorização de outro associado da mesma associação · Quando o associado tenta cancelar pelo app · Então 404 e nada muda; a tela não lista a autorização do outro.
- **Teste:** `JuridicoAutorizacaoPeloAppContratoTest` — `UC-JURAPP-05`.
- **Status: 🧪**

## UC-JURAPP-06 · Isolamento 98 × 99 · `must`
- **Aceite:** Dado o associado da 98 · Quando tenta autorizar o advogado da 99 ou cancelar a autorização da 99 · Então 404 e nada muda; a tela da 98 não lista advogado da 99.
- **Teste:** `JuridicoAutorizacaoPeloAppContratoTest` — `UC-JURAPP-06`.
- **Status: 🧪**

## Trilha do tempo
- 2026-12-04 · [CC] criado com a US-JURIDICO-011. Refs: ADR 0485 D4 · ADR 0264 G-1/G-2.
