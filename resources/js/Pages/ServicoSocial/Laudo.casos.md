---
id: pages-servicosocial-laudo-casos
casos: Laudo biopsicossocial conjunto · /servico-social/laudos/{id}
irmaos: Laudo.charter.md (lei) · Laudo.tsx (tela)
tecnica: Caso de uso = narrativa da equipe multiprofissional + critério de aceite verificável (Dado/Quando/Então)
por_que: um profissional escrevendo na seção de outro conselho invalida o laudo (CFESS 557/2009); assinatura que não confere com o texto não vale; conclusão sem todas as assinaturas não é conjunta; laudo apresentado como certificação da deficiência induz o paciente a erro.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "2026-12-03 · verticais-pest run 47125937697 (MySQL, commit b451952dcd do PR E1 sobre a main 9c3d4bfb87; depois dele só mudam esta linha e as fotos da grade): LaudoQueSeMontaE1ContratoTest verde (UC-SSL-07..11, com o texto da Jana em revisão fora das props de quem não é da seção) e ServicoSocialLaudoConjuntoContratoTest verde."
related_us: [US-SS-003, US-SS-010]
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
| UC-SSL-05 | a seção do fisio vem do Model do Fisio (e a do médico, da Medicina); sem módulo, texto livre; o laudo SES-SC segue intacto | must | `ServicoSocialLaudoConjuntoContratoTest` |
| UC-SSL-06 | o laudo sai como subsídio técnico, nunca certificação | must | `ServicoSocialLaudoConjuntoContratoTest` |
| UC-SSL-07 | sem autorização nada vai para a IA; com ela, rascunho só do registrado | must | `LaudoQueSeMontaE1ContratoTest` |
| UC-SSL-08 | o texto da IA nunca diz diagnóstico nem promete cura | must | `LaudoQueSeMontaE1ContratoTest` |
| UC-SSL-09 | texto da Jana marcado; a seção não assina antes do "Revisei"; descartar tira o texto da IA; quem não é da seção não recebe o texto em revisão ("Texto da Jana em revisão pelo profissional da seção") | must | `LaudoQueSeMontaE1ContratoTest` |
| UC-SSL-10 | estado de cada seção e da conclusão | must | `LaudoQueSeMontaE1ContratoTest` |
| UC-SSL-11 | a última assinatura avisa o paciente uma vez só | must | `LaudoQueSeMontaE1ContratoTest` |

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
- **Aceite:** Dado um laudo SES-SC finalizado no Fisio · Quando a fisioterapeuta salva a sua seção · Então ela guarda a referência ao laudo do Fisio, lido pelo Model do Fisio. A seção do médico também vem do módulo dono desde a US-MED-004 (`SecaoMedicaDoLaudo`, registrada pelo provider da Medicina); a do psicólogo segue texto livre (sem fonte registrada). O laudo do Fisio continua finalizado e intacto.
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

## UC-SSL-07 · A Jana só com autorização `[T0]` · `must`

- **Dado** um paciente sem a autorização `rascunho_ia`,
- **Quando** o profissional pede o rascunho,
- **Então** nada vai para a IA; com a autorização, a Jana escreve só com o que foi registrado e cita as fontes.
- **Status:** 🧪

## UC-SSL-08 · Linguagem do rascunho · `must`

- **Dado** um texto da IA que fale em diagnóstico ou cura,
- **Quando** o rascunho é guardado,
- **Então** vira "avaliação registrada" e "escore calculado", e promessa de cura sai. Vale para todo o
  radical `diagn[oó]s(e|tic|tiqu)…` (diagnose, diagnosticada, diagnostiquei, hipótese diagnóstica) e
  para a família de "cura" (cura, curas, curar, curou, curam, curará, curada, curado, curável), também
  com acento decomposto (o texto é normalizado em NFC antes), e também com prefixo colado
  (psicodiagnóstico, radiodiagnóstico, autodiagnóstico). "Curativo", "curatela", "curatelado",
  "curetagem" e "curadoria" ficam. Também saem as formas com pronome e prefixo (curá-la, curá-lo,
  curar-se, autocura, recurar) e "curo", e "diagnosticá-la" sai inteiro; "curador", "curatorial", "cureta", "curetar", "procura", "loucura" e "recurso" ficam. Se depois de
  limpar ainda sobrar termo proibido, o rascunho não é gravado (erro em `jana`).
- **Status:** 🧪

## UC-SSL-09 · Rascunho marcado até o "Revisei" · `must`

- **Dado** texto da Jana usado na seção,
- **Quando** o profissional tenta assinar sem marcar "Revisei",
- **Então** a assinatura é recusada; depois do "Revisei", assina normalmente. A IA nunca assina.
- **E se** o profissional descarta o rascunho que já está na seção (`em_revisao`), o texto da IA sai
  dela na mesma transação: volta o texto que ele tinha antes de usar o rascunho, ou a seção fica vazia
  (e vazia não assina: "Escreva a seção antes de assinar"). Nada da IA é assinado sem o "Revisei".
- **E** enquanto o texto da IA está na seção sem o "Revisei", quem não é da seção não recebe o texto (nem nas props):
  a seção aparece como "em revisão" com "Texto da Jana em revisão pelo profissional da seção".
- **Status:** 🧪

## UC-SSL-10 · Onde o laudo está · `must`

- **Dado** o laudo conjunto,
- **Quando** a equipe abre,
- **Então** vê o estado de cada seção (a fazer, rascunho, em revisão, escrevendo, assinada) e da conclusão.
- **Status:** 🧪

## UC-SSL-11 · "Seu laudo ficou pronto" uma vez `[T0]` · `must`

- **Dado** a conclusão com uma assinatura faltando,
- **Quando** a última assina,
- **Então** o paciente é avisado uma vez só (nada antes), sem CID nem diagnóstico, e a etapa do laudo vai para "laudo pronto".
- **Status:** 🧪
