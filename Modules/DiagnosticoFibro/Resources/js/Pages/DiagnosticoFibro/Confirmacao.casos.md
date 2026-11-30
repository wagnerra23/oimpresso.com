---
id: modules-diagnosticofibro-pages-diagnosticofibro-confirmacao-casos
casos: DiagnosticoFibro · Confirmação item a item · /diagnostico-fibro/avaliacoes/{avaliacao}/confirmacao
irmaos: Confirmacao.charter.md (lei) · Confirmacao.tsx (tela) · Regulado/ConfirmacaoItens.tsx (componente regulado)
tecnica: Caso de uso = narrativa do médico + critério de aceite verificável (Dado/Quando/Então)
por_que: o uso pretendido (ADR 0458 D2) só vale com a confirmação item a item pelo médico e com o registro de cada uso (D8).
owner: wagner
last_run: "2026-11-29"
last_run_ci: "_pendente_ — o veredito entra quando a lane verticais-pest (MySQL) rodar DfibConfirmacaoTest, DfibDiferenciaisTest, DfibRegistroAuditavelTest e DfibAssinaturaTest."
related_us: [US-DFIB-005, US-DFIB-009, US-DFIB-010, US-DFIB-011, US-DFIB-012, US-DFIB-013]
---

# Casos de Uso & Aceite — DiagnosticoFibro · Confirmação item a item

> **Âncora:** SPEC US-DFIB-009, US-DFIB-010, US-DFIB-011, US-DFIB-012 e US-DFIB-013, ADR 0458 D2/D3/D4/D6/D8/D9. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-DFC-01 | modo desligado: a tela não existe (404) | must | `DfibConfirmacaoTest` |
| UC-DFC-02 | sem CRM ativo na empresa 403; avaliação de outra empresa 404 | must | `DfibConfirmacaoTest` · `DfibAcessoMedicoTest` |
| UC-DFC-03 | resposta do paciente, versão, frase de apoio e faixa no modo pesquisa | must | `DfibConfirmacaoTest` |
| UC-DFC-04 | item pendente: sem cálculo, diz qual falta, nada gravado | must | `DfibConfirmacaoTest` |
| UC-DFC-05 | todos confirmados: a conta é a do núcleo | must | `DfibConfirmacaoTest` |
| UC-DFC-06 | correção grava paciente e confirmado; a conta segue o confirmado | must | `DfibConfirmacaoTest` |
| UC-DFC-07 | sem diferenciais ou decisão não há conclusão | must | `DfibConfirmacaoTest` |
| UC-DFC-08 | registro com hash, saída, versão, commit, modo e médico; um por avaliação | must | `DfibRegistroAuditavelTest` |
| UC-DFC-09 | discordar exige motivo | must | `DfibRegistroAuditavelTest` |
| UC-DFC-10 | só inclusão, no model e no banco | must | `DfibRegistroAuditavelTest` |
| UC-DFC-11 | registro da 98 invisível na 99 | must | `DfibRegistroAuditavelTest` |
| UC-DFC-12 | discordâncias por versão só ao superadmin, sem dado do paciente | must | `DfibRegistroAuditavelTest` |
| UC-DFC-13 | encerrar sem usar o cálculo: registrado, sem conclusão depois | must | `DfibAcessoMedicoTest` |
| UC-DFC-14 | lista de diferenciais do config obrigatória, conclusão válida | must | `DfibDiferenciaisTest` |
| UC-DFC-15 | registro guarda conclusão, rótulo da época e outros | must | `DfibDiferenciaisTest` |
| UC-DFC-16 | limite do campo outros; isolamento 98×99 | must | `DfibDiferenciaisTest` |
| UC-DFC-17 | conta inteira: cada número com o item de origem, limiares, duração e versão | must | `dfib-conta-inteira.spec.tsx` |
| UC-DFC-18 | limites do critério e frase de apoio na tela | must | `dfib-conta-inteira.spec.tsx` |
| UC-DFC-19 | sem assinatura nada sai para o prontuário | must | `DfibAssinaturaTest` |
| UC-DFC-20 | assinada, o prontuário recebe decisão, cálculo anexo, nome e CRM | must | `DfibAssinaturaTest` |
| UC-DFC-21 | assinar não se desfaz; sem prontuário ligado nada sai; isolamento 98×99 | must | `DfibAssinaturaTest` |
| UC-DFC-22 | resultado só no payload do médico; nenhuma rota do paciente o alcança | must | `DfibAssinaturaTest` |
| UC-DFC-23 | o documento assinado leva o aviso de apoio de software em campo próprio, fora do anexo | must | `DfibAvisoPacienteTest` |
| UC-DFC-24 | o aviso não tem escore, limiar, conclusão nem número | must | `DfibAvisoPacienteTest` |
| UC-DFC-25 | o aviso não abre canal ao paciente; só a assinatura o lê | must | `DfibAvisoPacienteTest` |

---

## UC-DFC-01 · Modo desligado não tem tela `[T0]` · `must`
- **Aceite:** Com o pacote e o modo desligado, abrir a confirmação ou enviar itens responde 404.
- **Teste:** `Modules/DiagnosticoFibro/Tests/Feature/DfibConfirmacaoTest.php`
- **Status: 🧪**

## UC-DFC-02 · Só o médico, só a própria empresa `[T0]` · `must`
- **Aceite:** Usuário com `dfib.access` sem CRM ativo declarado na empresa da sessão (sem CRM, CRM inativo ou declarado só em outra empresa) recebe 403 na tela e no registro (US-DFIB-005). Avaliação da 99 responde 404 para o médico da 98.
- **Teste:** `Modules/DiagnosticoFibro/Tests/Feature/DfibConfirmacaoTest.php` · `Modules/DiagnosticoFibro/Tests/Feature/DfibAcessoMedicoTest.php`
- **Status: 🧪**

## UC-DFC-03 · O que a tela mostra · `must`
- **Persona:** médico conferindo as respostas antes de qualquer conta.
- **Aceite:** Dado modo pesquisa · Quando o médico abre a avaliação · Então a página traz as respostas do paciente por item, a versão do núcleo, a frase "apoio à verificação dos critérios do ACR 2016; a decisão é do médico", a faixa "USO INVESTIGACIONAL" e nenhuma conta.
- **Teste:** `Modules/DiagnosticoFibro/Tests/Feature/DfibConfirmacaoTest.php`
- **Status: 🧪**

## UC-DFC-04 · Item pendente bloqueia o cálculo `[T0]` · `must`
- **Aceite:** Com o item 7 sem confirmação, conferir responde "Falta confirmar o item 7." sem conta na sessão, e registrar é recusado sem gravar nada.
- **Teste:** `Modules/DiagnosticoFibro/Tests/Feature/DfibConfirmacaoTest.php`
- **Status: 🧪**

## UC-DFC-05 · Conta do núcleo · `must`
- **Aceite:** Com os 26 itens confirmados do caso de referência, a tela volta com WPI 7, SSS 6 e critérios atendidos.
- **Teste:** `Modules/DiagnosticoFibro/Tests/Feature/DfibConfirmacaoTest.php`
- **Status: 🧪**

## UC-DFC-06 · Correção do médico `[T0]` · `must`
- **Aceite:** O paciente marcou dor no quadril direito (item 12) e o médico corrige para não · Então o registro guarda `paciente: 1`, `confirmado: 0`, `corrigido: true`, e a saída do núcleo usa o confirmado (WPI 6, critérios não atendidos).
- **Teste:** `Modules/DiagnosticoFibro/Tests/Feature/DfibConfirmacaoTest.php`
- **Status: 🧪**

## UC-DFC-07 · Conclusão exige diferenciais e decisão `[T0]` · `must`
- **Aceite:** Faltando a conclusão de um diferencial da lista (`config('diagnosticofibro.diferenciais')`), ou faltando a decisão, o registro é recusado e nada é gravado.
- **Teste:** `Modules/DiagnosticoFibro/Tests/Feature/DfibConfirmacaoTest.php`
- **Status: 🧪**

## UC-DFC-08 · O que o registro guarda `[T0]` · `must`
- **Aceite:** O registro tem empresa, médico, modo vigente, versão do núcleo, commit, hash sha256 dos 26 valores confirmados em ordem, saída do núcleo, diferenciais e decisão. Uma segunda conclusão na mesma avaliação é recusada.
- **Teste:** `Modules/DiagnosticoFibro/Tests/Feature/DfibRegistroAuditavelTest.php`
- **Status: 🧪**

## UC-DFC-09 · Discordância com motivo `[T0]` · `must`
- **Aceite:** Discordar sem motivo é recusado; com motivo, ele fica gravado.
- **Teste:** `Modules/DiagnosticoFibro/Tests/Feature/DfibRegistroAuditavelTest.php`
- **Status: 🧪**

## UC-DFC-10 · Só inclusão `[T0]` · `must`
- **Aceite:** Alterar ou apagar registro e avaliação pelo model lança erro; pelo banco, o trigger recusa UPDATE e DELETE.
- **Teste:** `Modules/DiagnosticoFibro/Tests/Feature/DfibRegistroAuditavelTest.php`
- **Status: 🧪**

## UC-DFC-11 · Isolamento 98×99 `[T0]` · `must`
- **Aceite:** Registro da 98 não aparece na sessão da 99, e o médico da 99 recebe 404 ao registrar avaliação da 98.
- **Teste:** `Modules/DiagnosticoFibro/Tests/Feature/DfibRegistroAuditavelTest.php`
- **Status: 🧪**

## UC-DFC-12 · Tecnovigilância sem identificação `[T0]` · `must`
- **Aceite:** O relatório por versão do núcleo (usos e discordâncias) responde 403 para quem não é superadmin; para o superadmin, traz só versão e contagens, sem motivo nem contato.
- **Teste:** `Modules/DiagnosticoFibro/Tests/Feature/DfibRegistroAuditavelTest.php`
- **Status: 🧪**

## UC-DFC-13 · Encerrar sem usar o cálculo `[T0]` · `must`
- **Aceite:** O médico encerra a avaliação sem calcular (motivo opcional): fica uma linha só-inclusão com o médico e o motivo, a tela mostra o encerramento e a avaliação não aceita conclusão nem novo encerramento (ADR 0458 D12, US-DFIB-005).
- **Teste:** `Modules/DiagnosticoFibro/Tests/Feature/DfibAcessoMedicoTest.php`
- **Status: 🧪**

## UC-DFC-14 · Lista de diferenciais obrigatória `[T0]` · `must`
- **Persona:** médico concluindo depois de considerar artrite reumatoide, lúpus, hipotireoidismo e outros.
- **Aceite:** Sem marcar a lista, ou com conclusão fora de excluído/não excluído, a conclusão é recusada e nada é gravado. Um diferencial acrescentado a `config('diagnosticofibro.diferenciais')` aparece na tela e passa a ser exigido (US-DFIB-011).
- **Teste:** `Modules/DiagnosticoFibro/Tests/Feature/DfibDiferenciaisTest.php`
- **Status: 🧪**

## UC-DFC-15 · O que fica dos diferenciais `[T0]` · `must`
- **Aceite:** O registro guarda, por diferencial da lista, a conclusão e o rótulo vigente, mais o texto livre de outros (sem espaços nas pontas). Chave fora da lista não entra. Mudar a lista depois não muda a leitura do registro na tela.
- **Teste:** `Modules/DiagnosticoFibro/Tests/Feature/DfibDiferenciaisTest.php`
- **Status: 🧪**

## UC-DFC-16 · Limite e isolamento `[T0]` · `must`
- **Aceite:** Outros diferenciais com mais de 2000 caracteres é recusado sem gravar. O registro da 98 não abre para o médico da 99 (404) nem existe com o `business_id` da 99.
- **Teste:** `Modules/DiagnosticoFibro/Tests/Feature/DfibDiferenciaisTest.php`
- **Status: 🧪**

## UC-DFC-17 · A conta inteira, com a origem de cada número · `must`
- **Persona:** médico conferindo a conta antes de concluir.
- **Aceite:** Dado o caso de referência "FPS-41 mandíbulas, tórax e abdome não abrem região" · Quando o núcleo devolve a conta · Então a tela lista as 19 áreas do WPI com o item, a região (mandíbulas, tórax e abdome "não abrem região") e o valor confirmado; o WPI 9 como soma dos itens 1–19; as seis parcelas do SSS com item e valor somando 12; os dois caminhos do limiar com WPI e SSS aplicados; as regiões com dor (3 de 5); a duração (item 26); a conclusão e a versão do núcleo. Sem conta do núcleo, nada disso aparece.
- **Teste:** `tests/js/dfib-conta-inteira.spec.tsx`
- **Status: 🧪**

## UC-DFC-18 · Limites do critério na tela · `must`
- **Aceite:** Antes de qualquer conta, a tela mostra os quatro limites medidos na literatura (qms/01 §6: autorrelato, sensibilidade 78% e especificidade 90,5%, falso positivo em artrite reumatoide e lúpus, concordância com o médico) e a frase "apoio à verificação dos critérios do ACR 2016; a decisão é do médico".
- **Teste:** `tests/js/dfib-conta-inteira.spec.tsx`
- **Status: 🧪**

## UC-DFC-19 · Nada sai antes da assinatura `[T0]` · `must`
- **Persona:** médico que conferiu e registrou a conclusão, mas ainda não assinou.
- **Aceite:** Dado um prontuário ligado ao contrato `RecebeAvaliacaoAssinada` · Quando o médico confere, registra, tenta assinar sem a confirmação explícita, ou outro médico da empresa tenta assinar a conclusão dele · Então o prontuário não recebe nada e não há assinatura gravada. Sem conclusão registrada, assinar é recusado.
- **Teste:** `Modules/DiagnosticoFibro/Tests/Feature/DfibAssinaturaTest.php`
- **Status: 🧪**

## UC-DFC-20 · Assinada, vai ao prontuário `[T0]` · `must`
- **Aceite:** Quando o médico que registrou assina com a confirmação · Então o prontuário recebe, uma vez, a decisão do médico, o nome dele, o CRM (número e UF) e o cálculo como anexo (versão do núcleo, itens confirmados, saída, diferenciais); a assinatura guarda nome, CRM, o hash do documento entregue e a referência devolvida; a tela do médico mostra quem assinou.
- **Teste:** `Modules/DiagnosticoFibro/Tests/Feature/DfibAssinaturaTest.php`
- **Status: 🧪**

## UC-DFC-21 · Assinatura só-inclusão `[T0]` · `must`
- **Aceite:** Sem prontuário ligado, a assinatura vale e grava `sem_prontuario`. Assinar de novo é recusado; o model e o banco recusam alterar e apagar a assinatura. O médico da 99 recebe 404 na avaliação da 98 e nada é gravado na 99.
- **Teste:** `Modules/DiagnosticoFibro/Tests/Feature/DfibAssinaturaTest.php`
- **Status: 🧪**

## UC-DFC-22 · O paciente nunca vê o resultado `[T0]` · `must`
- **Aceite:** O payload da tela do médico contém o resultado do critério (âncora positiva); sem CRM ativo é 403 e sem login vai para /login. Toda rota do módulo que mostra ou move o resultado passa pelo DfibMedico. Nenhum controller de rota sem autenticação (portal do paciente do Fisio incluído) referencia o resultado; fora do módulo só o contrato o cita; o módulo não tem e-mail, notificação, WhatsApp nem PDF.
- **Teste:** `Modules/DiagnosticoFibro/Tests/Feature/DfibAssinaturaTest.php`
- **Status: 🧪**

## UC-DFC-23 · Aviso de apoio de software no documento assinado `[T0]` · `must`
- **Persona:** paciente, que fica sabendo que houve apoio de software sem receber o resultado.
- **Aceite:** Quando o médico assina e o prontuário ligado recebe o documento · Então o documento traz `aviso_paciente` igual a `config('diagnosticofibro.aviso_paciente')`, em campo próprio e fora do anexo técnico; nenhum número da saída do cálculo aparece no aviso. É o único texto do documento que pode chegar ao paciente.
- **Teste:** `Modules/DiagnosticoFibro/Tests/Feature/DfibAvisoPacienteTest.php`
- **Status: 🧪**

## UC-DFC-24 · O aviso não leva o resultado `[T0]` · `must`
- **Aceite:** O aviso cita o software e o médico, não tem algarismo, não usa palavra de escore, limiar ou conclusão do critério e não usa termo de `termos_proibidos`; o detector acusa um aviso que vazasse o resultado.
- **Teste:** `Modules/DiagnosticoFibro/Tests/Feature/DfibAvisoPacienteTest.php`
- **Status: 🧪**

## UC-DFC-25 · O aviso não abre canal ao paciente `[T0]` · `must`
- **Aceite:** No código, só `DfibAssinatura` lê `aviso_paciente`; ela não usa e-mail, notificação, WhatsApp nem PDF; nenhuma rota `dfib.*` fica sem autenticação. O UC-DFC-22 segue provando o resto.
- **Teste:** `Modules/DiagnosticoFibro/Tests/Feature/DfibAvisoPacienteTest.php`
- **Status: 🧪**

## Trilha do tempo
- 2026-11-28 · US-DFIB-010/013 — tela nasce com a confirmação item a item no componente regulado e o registro só-inclusão.
- 2026-11-29 · US-DFIB-005 — médico = CRM ativo declarado na empresa (sai `dfib.confirmar`); UC-DFC-13 encerrar sem usar o cálculo.
- 2026-11-29 · US-DFIB-011 — diferenciais: rótulo da época no registro, limite do campo outros, UC-DFC-14..16.
- 2026-11-29 · US-DFIB-009 — conta inteira e limites do critério no componente regulado (CR-DFIB-0003); UC-DFC-17 e UC-DFC-18.
- 2026-11-29 · US-DFIB-012 — assinatura do médico (só inclusão) e saída só para o prontuário pelo contrato `RecebeAvaliacaoAssinada`; UC-DFC-19..22.
- 2026-11-29 · US-DFIB-015 — aviso de apoio de software ao paciente no documento assinado (campo `aviso_paciente`, fora do anexo); UC-DFC-23..25.
