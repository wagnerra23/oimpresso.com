---
id: pages-servicosocial-caso-casos
casos: Caso do serviço social · /servico-social/casos/{plano}
irmaos: Caso.charter.md (lei) · Caso.tsx (tela)
tecnica: Caso de uso = narrativa do assistente social + critério de aceite verificável (Dado/Quando/Então)
por_que: material sigiloso lido por outro papel viola a Res. CFESS 556/2009; desligar sem transferência formal deixa o material sem dono; estudo social alterado depois de assinado perde a validade.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "2026-12-01 · verticais-pest run 46702928150 (MySQL): ServicoSocialSigilosoContratoTest verde — todos os UCs passaram."
related_us: [US-SS-001, US-SS-002, US-SS-004, US-SS-005]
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
| UC-SSC-06 | encaminha só o que a regra do Direitos aplica às respostas, com a versão da regra, as respostas e o destino na rede | must | `ServicoSocialEncaminhamentosContratoTest` |
| UC-SSC-07 | a situação anda pela ordem; encerrar pede o retorno (cifrado); só o assistente social do caso escreve; 99 → 404 | must | `ServicoSocialEncaminhamentosContratoTest` |
| UC-SSC-08 | a ficha socioeconômica da folha resumo do CadÚnico: listas fechadas, só inclusão, cifrada, aviso de CadÚnico vencido; outros papéis 403, outra empresa 404 | must | `ServicoSocialFichaCadunicoContratoTest` |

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

## UC-SSC-06 · Encaminhar pela regra do Direitos · `must`
- **Aceite:** Dado o assistente social do caso · Quando marca as respostas do checklist (regras do `ChecklistDireitos`, versionadas) · Então encaminha só os direitos que a regra aplica àquelas respostas; direito que não se aplica é recusado. O encaminhamento guarda a versão da regra, as respostas válidas (chave desconhecida cai fora) e o destino na rede (o padrão do direito, ou o informado), e vai para a auditoria.
- **Teste:** `ServicoSocialEncaminhamentosContratoTest` — `UC-SSC-06`.
- **Status: 🧪**

## UC-SSC-07 · Situação e retorno da rede · `must`
- **Aceite:** Dado um encaminhamento enviado · Quando a rede responde · Então ele vai para "em andamento" e depois "atendido" ou "não atendido"; encerrar sem retorno é recusado; o retorno fica cifrado no banco; encerrado não volta; nada se apaga. Médico da equipe e gestor recebem 403; outra empresa, 404.
- **Teste:** `ServicoSocialEncaminhamentosContratoTest` — `UC-SSC-07`.
- **Status: 🧪**

## UC-SSC-08 · Ficha socioeconômica do CadÚnico · `must`
- **Aceite:** Dado o assistente social do caso · Quando copia a folha resumo do CadÚnico (data da última atualização, pessoas, renda per capita, faixa, benefícios, moradia) · Então a ficha é registrada sem integração automática; faixa, benefício e moradia fora das listas, data futura ou família sem pessoas são recusados; código familiar e observação ficam cifrados; vai para a auditoria. Registrar de novo cria outra linha e a vigente é a mais recente; passado o prazo de validade, a tela avisa para atualizar no CRAS. Nada muda nem se apaga (model e banco). Médico e gestor 403; outra empresa 404.
- **Teste:** `ServicoSocialFichaCadunicoContratoTest` — `UC-SSC-08`.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Relatório da auditoria do sigiloso para o próprio assistente social.

## Trilha do tempo
- 2026-12-01 · [CC] criado com a US-SS-001/002 (lote 5 da ADR 0461). Refs: UI-0013 · ADR 0264 G-1/G-2.
- 2026-12-08 · [CC] UC-SSC-06/07 — checklist de direitos com encaminhamentos (US-SS-004).
- 2026-12-08 · [CC] UC-SSC-08 — ficha socioeconômica compatível com o CadÚnico (US-SS-005).
