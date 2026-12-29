---
id: pages-psicologia-paciente-casos
casos: Prontuário psicológico · /psicologia/planos/{id}
irmaos: Paciente.charter.md (lei) · Paciente.tsx (tela)
tecnica: Caso de uso = narrativa do psicólogo e da equipe multiprofissional + critério de aceite verificável (Dado/Quando/Então)
por_que: registro psicológico lido por quem não é o autor quebra a Res. CFP 001/2009 e o Código de Ética; texto em claro no banco vaza em backup; resumo automático para a equipe vaza o sigilo sem decisão do psicólogo; prontuário apagado quebra a guarda de 5 anos.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "_pendente_ — o veredito entra quando a lane verticais-pest (MySQL) rodar PsicologiaSigiloContratoTest e PsicologiaProntuarioContratoTest."
related_us: [US-PSI-001, US-PSI-002, US-PSI-003, US-PSI-004, US-PSI-005]
---

<!-- REVALIDAÇÃO 2026-12-25: UC-PSIP-07, a mensagem de gravado não repete o alerta do item 9. Os testes de Modules/Psicologia rodaram
inteiros em MySQL 8; a tela não foi percorrida no navegador. -->
<!-- REVALIDAÇÃO 2026-12-21 (G-6): a data sugerida saía do dia em UTC, que das 21h à meia-noite de Brasília já é o
seguinte. Agora sai de `hojeLocal` (`resources/js/Lib/datetime-br.ts`). Nasce UC-PSIP-09; os demais UCs não mudam. -->

# Casos de Uso & Aceite — Prontuário psicológico (`/psicologia/planos/{id}`)

> **Âncora:** ADR 0461 D4, Res. CFP 001/2009 e SPEC US-PSI-001/002/003. Padrão de tela PT-03 Detalhe. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-PSIP-01 | só o autor lê o registro privado; dono da empresa, superadmin, carteira do LinhaCuidado, outro psicólogo, profissional da equipe e 99 → 404 com log | must | `PsicologiaSigiloContratoTest` |
| UC-PSIP-02 | conteúdo cifrado com a chave da empresa; banco sem texto em claro; chave da 99 não abre | must | `PsicologiaSigiloContratoTest` |
| UC-PSIP-03 | o autor autoriza e revoga a leitura para outro psicólogo; só o autor revoga | must | `PsicologiaSigiloContratoTest` |
| UC-PSIP-04 | evolução para a equipe só com confirmação e só com o texto digitado; o LinhaCuidado lê só ela | must | `PsicologiaSigiloContratoTest` |
| UC-PSIP-05 | sem exclusão nem alteração (Model e banco); retificação preserva o original; guarda de 5 anos | must | `PsicologiaProntuarioContratoTest` |
| UC-PSIP-06 | exportação para o paciente com identificação, CRP e registros do autor, sem cache, no log | must | `PsicologiaProntuarioContratoTest` |
| UC-PSIP-07 | escalas PHQ-9/GAD-7/PCS com escore calculado no servidor e gráfico; item 9 do PHQ-9 positivo avisa só o autor; HADS fora sem licença | must | `PsicologiaEscalasContratoTest` |
| UC-PSIP-08 | documentos da Res. CFP 06/2019 com modelo próprio; declaração sem sintoma, diagnóstico nem CID; cifrado; só o autor abre e assina com ICP-Brasil | must | `PsicologiaDocumentosContratoTest` |

---

## UC-PSIP-01 · Só o autor lê o registro privado · `must`
- **Persona:** psicóloga da equipe da fibromialgia; dono da clínica curioso; superadmin da plataforma.
- **Aceite:** Dado um registro gravado pela psicóloga autora · Quando ela abre o prontuário · Então lê o texto e o acesso grava `prontuario_visto`. Quando o dono da empresa (papel Admin), o superadmin, o gestor com a carteira do LinhaCuidado, outra psicóloga sem autorização, o fisioterapeuta da equipe e a psicóloga da 99 abrem o prontuário ou a exportação · Então 404, cada tentativa grava `acesso_negado`, e nem o painel deles nem a tela do plano no LinhaCuidado contêm o texto. Mesmo criando perfil CRP e entrando na equipe como psicólogo, o administrador vê zero registros da autora.
- **Teste:** `PsicologiaSigiloContratoTest` — `UC-PSIP-01`.
- **Status: 🧪**

## UC-PSIP-02 · Cifrado com a chave da empresa · `must`
- **Aceite:** Dado o registro gravado · Quando se lê a coluna direto no banco · Então não há o texto em claro; a chave da empresa 98 abre e a da 99 lança erro de decifração. O registro serializado não expõe o conteúdo.
- **Teste:** `PsicologiaSigiloContratoTest` — `UC-PSIP-02`.
- **Status: 🧪**

## UC-PSIP-03 · Autorizar e revogar a leitura · `must`
- **Aceite:** Dado uma colega psicóloga fora da equipe · Quando abre o prontuário · Então 404. A autora não autoriza a si mesma; autoriza a colega, que passa a ler o registro (marcado como de outra autora) sem poder gravar registro, publicar evolução ou exportar o registro alheio. A colega e o administrador não revogam (404); a autora revoga e a colega volta ao 404. Conceder e revogar ficam no log.
- **Teste:** `PsicologiaSigiloContratoTest` — `UC-PSIP-03`.
- **Status: 🧪**

## UC-PSIP-04 · Evolução para a equipe, publicada de propósito · `must`
- **Aceite:** Dado a psicóloga da equipe · Quando envia a evolução sem confirmar a publicação · Então erro e nada é gravado. Confirmando · Então `Evolucao::publicadasDoPlano()` devolve exatamente o texto digitado, com autor e CRP, sem nada do registro privado; a tabela não tem coluna que ligue a evolução ao registro. Psicóloga fora da equipe recebe 404; a 99 não lê a evolução da 98.
- **Teste:** `PsicologiaSigiloContratoTest` — `UC-PSIP-04`.
- **Status: 🧪**

## UC-PSIP-05 · Prontuário sem exclusão, com retificação e guarda de 5 anos · `must`
- **Aceite:** Dado o psicólogo da equipe · Quando grava tipo fora da Res. 001/2009 ou data futura · Então erro. Um registro de 10/11/2026 guarda até 10/11/2031. Alterar ou apagar pelo Model lança erro; `UPDATE`/`DELETE` direto no banco é recusado pelo trigger (também no log). Retificar grava um registro novo que aponta o original, e os dois aparecem — o original marcado "retificado". Retificar registro inexistente ou de outro autor é recusado.
- **Teste:** `PsicologiaProntuarioContratoTest` — `UC-PSIP-05`.
- **Status: 🧪**

## UC-PSIP-06 · Exportação para o paciente · `must`
- **Aceite:** Dado um registro do psicólogo · Quando exporta · Então baixa um texto UTF-8 com o nome do paciente, o CRP, a data e o registro, a menção à Res. CFP 001/2009, `Cache-Control: no-store`, e a exportação grava `prontuario_exportado`.
- **Teste:** `PsicologiaProntuarioContratoTest` — `UC-PSIP-06`.
- **Status: 🧪**

## UC-PSIP-07 · Escalas com gráfico e alerta só para o autor · `must`
- **Âncora:** SPEC US-PSI-004 (DoD: item 9 do PHQ-9 avisa só o psicólogo; HADS só com licença; nada do SATEPSI).
- **Aceite:** Dado o psicólogo da equipe · Quando aplica o PHQ-9 com 9 itens de 0 a 3 · Então a aplicação é gravada com o escore somado pelo servidor (o escore enviado no formulário é ignorado), as respostas não aparecem em claro no banco, e o prontuário devolve o ponto no gráfico da escala. Número errado de itens, ponto acima do máximo ou escala desconhecida → erro e nada gravado. Com o item 9 acima de zero · Então a aplicação marca alerta, o log grava `alerta_risco`, e só o autor recebe o alerta: a colega autorizada vê o escore sem o alerta, e o administrador e a 99 recebem 404. A mensagem de gravado diz só "Escala gravada.": o alerta fica no prontuário, não num aviso que flutua. O HADS é recusado enquanto a licença não for confirmada. Alterar ou apagar a aplicação lança erro.
- **Teste:** `PsicologiaEscalasContratoTest` — `UC-PSIP-07`.
- **Status: 🧪**

## UC-PSIP-08 · Documentos da Res. CFP 06/2019 assinados com ICP-Brasil · `must`
- **Âncora:** SPEC US-PSI-005 (DoD: declaração com trava contra citar sintomas; o modelo de atestado médico não é reaproveitado).
- **Aceite:** Dado o psicólogo da equipe · Quando emite uma declaração que cita sintoma ou CID · Então erro e nada é gravado; tipo fora da resolução (ex.: atestado médico) também é recusado. Declaração só com comparecimento e horário, e atestado psicológico citando o estado psicológico · Então os dois são gravados com o CRP carimbado, o conteúdo cifrado no banco, `documento_emitido` no log, e sem alteração nem exclusão. O documento a assinar é o modelo do Psicologia (`psicologia.declaracao`, Res. CFP 06/2019, CRP), e a assinatura ICP-Brasil pela rota única fica válida. A colega da mesma equipe, o administrador e a 99 não veem nem baixam o documento (404).
- **Teste:** `PsicologiaDocumentosContratoTest` — `UC-PSIP-08`.
- **Status: 🧪**

## UC-PSIP-09 · Depois das 21h, registro, documento e escala usam a data de hoje `[must]`
- **Persona:** o psicólogo que registra à noite.
- **Aceite:** Dado 20/12 às 22h de Brasília (21/12 em UTC) · Quando gravo o registro privado, emito o documento ou aplico a escala · Então a data enviada é 20/12.
- **Teste:** `tests/js/saude-hoje-no-fuso-do-brasil.test.tsx` — `UC-PSIP-09` (Vitest do `Frontend / Vite build`, relógio e fuso fixos).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Mostrar as evoluções publicadas na tela do plano do LinhaCuidado, depois do consentimento LGPD (US-LC-006).
- **[BACKLOG]** Laudo psicológico e parecer da Res. CFP 06/2019 (US-PSI-005, depois).

## Trilha do tempo
- 2026-12-01 · [CC] tela nasce do PT-03 com as US-PSI-001/002/003 (lote 3 da ADR 0461). Refs: UI-0013 · ADR 0264 G-1/G-2.
- 2026-12-08 · [CC] UC-PSIP-07 escalas (US-PSI-004).
- 2026-12-25 · [CC] UC-PSIP-07: a mensagem de gravado não repete o alerta do item 9.
- 2026-12-08 · [CC] UC-PSIP-08 documentos da Res. CFP 06/2019 (US-PSI-005).
