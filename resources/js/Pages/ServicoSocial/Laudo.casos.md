---
id: pages-servicosocial-laudo-casos
casos: Laudo biopsicossocial conjunto · /servico-social/laudos/{id}
irmaos: Laudo.charter.md (lei) · Laudo.tsx (tela)
tecnica: Caso de uso = narrativa da equipe multiprofissional + critério de aceite verificável (Dado/Quando/Então)
por_que: um profissional escrevendo na seção de outro conselho invalida o laudo (CFESS 557/2009); assinatura que não confere com o texto não vale; conclusão sem todas as assinaturas não é conjunta; laudo apresentado como certificação da deficiência induz o paciente a erro.
owner: wagner
last_run: "2026-12-01"
last_run_ci: "2026-12-01 · verticais-pest run 46702928150 (MySQL): ServicoSocialLaudoConjuntoContratoTest verde — todos os UCs passaram."
related_us: [US-SS-003]
---

# Casos de Uso & Aceite — Laudo conjunto (`/servico-social/laudos/{id}`)

> **Âncora:** ADR 0461, SPEC US-SS-003 e Res. CFESS 557/2009. Padrão de tela PT-03 Detalhe. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-SSL-01 | o laudo nasce com as seções obrigatórias e as escolhidas; fora da equipe e a 99 → 404 | must | `ServicoSocialLaudoConjuntoContratoTest` |
| UC-SSL-02 | cada seção é editável só pelo seu profissional; a equipe lê | must | `ServicoSocialLaudoConjuntoContratoTest` |
| UC-SSL-03 | assinatura ICP-Brasil trava a seção; certificado de fora e documento adulterado recusados | must | `ServicoSocialLaudoConjuntoContratoTest` |
| UC-SSL-04 | 4 seções por 4 profissionais; a conclusão só fecha com todas as assinaturas | must | `ServicoSocialLaudoConjuntoContratoTest` |
| UC-SSL-05 | a seção do fisio vem do Model do Fisio; sem módulo, texto livre; o laudo SES-SC segue intacto | must | `ServicoSocialLaudoConjuntoContratoTest` |
| UC-SSL-06 | o laudo sai como subsídio técnico, nunca certificação | must | `ServicoSocialLaudoConjuntoContratoTest` |

---

## UC-SSL-01 · Iniciar o laudo · `must`
- **Aceite:** Dado um plano com médico, assistente social, psicóloga e fisioterapeuta · Quando o assistente social inicia o laudo escolhendo psicologia e fisioterapia · Então nascem 4 seções (médico e assistente social são obrigatórias). Um 2º laudo em andamento no mesmo plano é recusado. O médico, sem ser coordenador, não inicia (403). Usuário fora da equipe e o da 99 recebem 404.
- **Teste:** `ServicoSocialLaudoConjuntoContratoTest` — `UC-SSL-01`.
- **Status: 🧪**

## UC-SSL-02 · Seção travada para os demais · `must`
- **Aceite:** Dado o laudo aberto · Quando o médico abre · Então só a seção médica é editável para ele e ele salva o texto. A psicóloga e o gestor (com a carteira, fora da equipe) recebem 403 ao escrever nela. A equipe lê o texto.
- **Teste:** `ServicoSocialLaudoConjuntoContratoTest` — `UC-SSL-02`.
- **Status: 🧪**

## UC-SSL-03 · Assinatura ICP-Brasil · `must`
- **Aceite:** Dado a seção médica escrita · Quando assinam com certificado de emissor fora da ICP-Brasil, sobre documento diferente ou com arquivo inválido · Então erro e cada recusa fica na auditoria. A psicóloga não assina a seção do médico (403). Com o .p7s certo · Então a seção fica assinada com o hash do documento, conselho CRM e cadeia "a conferir"; depois disso nem o médico altera.
- **Teste:** `ServicoSocialLaudoConjuntoContratoTest` — `UC-SSL-03`.
- **Status: 🧪**

## UC-SSL-04 · Conclusão conjunta com todas as assinaturas · `must`
- **Persona:** equipe da fibromialgia — critério de pronto do MVP (4 seções por 4 profissionais).
- **Aceite:** Dado uma seção pendente · Quando salvam a conclusão · Então erro. Com as 4 seções assinadas · Então a conclusão abre; depois da 1ª assinatura o texto não muda e a mesma profissão não assina duas vezes. O laudo só fica concluído quando as 4 profissões assinam. Quem está fora da equipe não assina (403).
- **Teste:** `ServicoSocialLaudoConjuntoContratoTest` — `UC-SSL-04`.
- **Status: 🧪**

## UC-SSL-05 · Seção do módulo dono · `must`
- **Aceite:** Dado um laudo SES-SC finalizado no Fisio · Quando a fisioterapeuta salva a sua seção · Então ela guarda a referência ao laudo do Fisio, lido pelo Model do Fisio. Médico e psicólogo são texto livre (módulos ainda não existem). O laudo do Fisio continua finalizado e intacto.
- **Teste:** `ServicoSocialLaudoConjuntoContratoTest` — `UC-SSL-05`.
- **Status: 🧪**

## UC-SSL-06 · Subsídio técnico · `must`
- **Aceite:** Dado qualquer laudo · Quando a tela abre ou o documento de assinatura é gerado · Então o aviso "Subsídio técnico… Não é certificação da deficiência" está presente.
- **Teste:** `ServicoSocialLaudoConjuntoContratoTest` — `UC-SSL-06`.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Cadeia ICP-Brasil conferida com a AC Raiz configurada (`SERVICOSOCIAL_ICP_CADEIA`).
- **[BACKLOG]** Seções de Medicina, Psicologia e TO lidas dos módulos dos lotes 2 e 3.

## Trilha do tempo
- 2026-12-01 · [CC] criado com a US-SS-003 (lote 5 da ADR 0461). Refs: UI-0013 · ADR 0264 G-1/G-2.
