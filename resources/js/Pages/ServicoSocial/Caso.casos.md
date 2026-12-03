---
id: pages-servicosocial-caso-casos
casos: Caso do serviço social · /servico-social/casos/{plano}
irmaos: Caso.charter.md (lei) · Caso.tsx (tela)
tecnica: Caso de uso = narrativa do assistente social + critério de aceite verificável (Dado/Quando/Então)
por_que: material sigiloso lido por outro papel viola a Res. CFESS 556/2009; desligar sem transferência formal deixa o material sem dono; estudo social alterado depois de assinado perde a validade.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "2026-12-01 · verticais-pest run 46702928150 (MySQL): ServicoSocialSigilosoContratoTest verde — todos os UCs passaram."
related_us: [US-SS-001, US-SS-002]
---

# Casos de Uso & Aceite — Caso do serviço social (`/servico-social/casos/{plano}`)

> **Âncora:** ADR 0461, SPEC US-SS-001/002 e Res. CFESS 556/2009. Padrão de tela PT-03 Detalhe. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-SSC-01 | o assistente social escreve e lê; texto cifrado no banco; acesso na auditoria | must | `ServicoSocialSigilosoContratoTest` |
| UC-SSC-02 | nenhum outro papel lê — nem médico, nem gestor; tentativa na auditoria; 99 → 404 | must | `ServicoSocialSigilosoContratoTest` |
| UC-SSC-03 | desligamento com transferência formal ao substituto; quem saiu perde o acesso | must | `ServicoSocialSigilosoContratoTest` |
| UC-SSC-04 | sem substituto, o sigiloso é lacrado para o CRESS | must | `ServicoSocialSigilosoContratoTest` |
| UC-SSC-05 | estudo e parecer social só do assistente social, assinados com ICP-Brasil e travados | must | `ServicoSocialSigilosoContratoTest` |

---

## UC-SSC-01 · Escrever e ler o sigiloso · `must`
- **Aceite:** Dado o assistente social do caso com perfil CRESS ativo · Quando grava uma entrevista · Então o texto fica cifrado no banco, ele é o custodiante e o lê na tela; criação e abertura ficam na auditoria. O registro não muda nem se apaga.
- **Teste:** `ServicoSocialSigilosoContratoTest` — `UC-SSC-01`.
- **Status: 🧪**

## UC-SSC-02 · Nenhum outro papel lê · `must`
- **Aceite:** Dado um registro sigiloso · Quando o médico da equipe, o gestor com `servicosocial.gerir` e outro assistente social fora do caso tentam abrir ou escrever · Então 403, e cada tentativa fica na auditoria como negada. O usuário da 99 recebe 404. O gestor não registra o próprio perfil CRESS.
- **Teste:** `ServicoSocialSigilosoContratoTest` — `UC-SSC-02`.
- **Status: 🧪**

## UC-SSC-03 · Transferência no desligamento · `must`
- **Aceite:** Dado o assistente social com um registro · Quando o gestor registra o desligamento para quem não tem perfil CRESS · Então erro. Para outro assistente social com perfil ativo · Então a transferência registra 1 registro, quem fez e para quem; o substituto vira custodiante e lê (sem escrever, pois não está na equipe); quem saiu recebe 403.
- **Teste:** `ServicoSocialSigilosoContratoTest` — `UC-SSC-03`.
- **Status: 🧪**

## UC-SSC-04 · Lacre para o CRESS · `must`
- **Aceite:** Dado o desligamento sem substituto · Quando o gestor escolhe lacrar · Então o registro fica lacrado e sem custodiante; um novo assistente social do caso não o vê.
- **Teste:** `ServicoSocialSigilosoContratoTest` — `UC-SSC-04`.
- **Status: 🧪**

## UC-SSC-05 · Estudo social e parecer social · `must`
- **Aceite:** Dado o assistente social do caso · Quando grava um estudo social e um parecer social · Então os campos ficam cifrados e aparecem na tela; ao assinar o estudo com o .p7s certo · Então ele guarda o hash e não muda mais. O médico não cria nem altera documento (403).
- **Teste:** `ServicoSocialSigilosoContratoTest` — `UC-SSC-05`.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Relatório da auditoria do sigiloso para o próprio assistente social.

## Trilha do tempo
- 2026-12-01 · [CC] criado com a US-SS-001/002 (lote 5 da ADR 0461). Refs: UI-0013 · ADR 0264 G-1/G-2.
