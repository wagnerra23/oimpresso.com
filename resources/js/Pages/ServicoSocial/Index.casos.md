---
id: pages-servicosocial-index-casos
casos: Serviço social · /servico-social
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa da equipe + critério de aceite verificável (Dado/Quando/Então)
por_que: laudo de outra empresa na lista é vazamento Tier 0; profissional fora da equipe vendo o laudo é quebra de sigilo; quem se registra sozinho como assistente social abre o sigiloso sem controle.
owner: wagner
last_run: "2026-12-01"
last_run_ci: "2026-12-01 · verticais-pest run 46702928150 (MySQL): ServicoSocialIndexTelaContratoTest verde — todos os UCs passaram."
related_us: [US-SS-001, US-SS-003]
---

# Casos de Uso & Aceite — Serviço social (`/servico-social`)

> **Âncora:** ADR 0461 e SPEC US-SS-001/003. Padrão de tela PT-01 Lista. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-SS-00 | menu no grupo Saúde com pacote e permissão; sem um deles, 403 | must | `ServicoSocialIndexTelaContratoTest` |
| UC-SS-01 | a lista traz só os laudos no alcance (equipe ou carteira); a 99 nunca | must | `ServicoSocialIndexTelaContratoTest` |
| UC-SS-02 | o assistente social vê o plano para iniciar o laudo; o médico não | must | `ServicoSocialIndexTelaContratoTest` |
| UC-SS-03 | só o gestor vê e registra perfis CRESS; usuário de outra empresa recusado | must | `ServicoSocialIndexTelaContratoTest` |

---

## UC-SS-00 · Menu e portão do módulo · `must`
- **Aceite:** Dado a empresa com o pacote `servicosocial_module` e o usuário com `servicosocial.access` · Quando abre o sistema · Então o item "Serviço social" aparece no grupo Saúde e `/servico-social` abre. Sem a permissão, o item some e a rota dá 403; sem o pacote, 403.
- **Teste:** `ServicoSocialIndexTelaContratoTest` — `UC-SS-00`.
- **Status: 🧪**

## UC-SS-01 · Laudos no alcance · `must`
- **Aceite:** Dado um laudo na 98 e outro na 99 · Quando o gestor (carteira), o assistente social e o médico da equipe abrem a lista · Então veem o laudo da 98 e nunca o da 99. Usuário da 98 fora da equipe vê a lista vazia; o da 99 vê só o dele.
- **Teste:** `ServicoSocialIndexTelaContratoTest` — `UC-SS-01`.
- **Status: 🧪**

## UC-SS-02 · Iniciar o laudo · `must`
- **Aceite:** Dado um plano aberto sem laudo · Quando o assistente social (perfil CRESS ativo, na equipe) abre "Novo laudo" · Então o plano aparece para escolher. O médico da equipe, que não é coordenador nem assistente social, não vê plano para iniciar.
- **Teste:** `ServicoSocialIndexTelaContratoTest` — `UC-SS-02`.
- **Status: 🧪**

## UC-SS-03 · Perfis CRESS · `must`
- **Aceite:** Dado o gestor com `servicosocial.gerir` · Quando abre a tela · Então vê os perfis e registra o de outro usuário da empresa; usuário da 99 é recusado. O assistente social não vê a lista de perfis e não registra (403).
- **Teste:** `ServicoSocialIndexTelaContratoTest` — `UC-SS-03`.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Checklist de direitos com encaminhamentos (US-SS-004) e ficha socioeconômica do CadÚnico (US-SS-005).

## Trilha do tempo
- 2026-12-01 · [CC] criado com a US-SS-001/003 (lote 5 da ADR 0461). Refs: UI-0013 · ADR 0264 G-1/G-2.
