---
id: modules-associacoes-pages-associacoes-paciente-casos
casos: Dossiê do paciente · /associacoes/associadas/{id}/dossie
irmaos: Paciente.charter.md (lei) · Paciente.tsx (tela)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: dado de saúde da associada aparecendo para a associação sem o aceite dela; documento ou direito errado no dossiê.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "_pendente_ — veredito quando a lane Pest (Unit) publicar o manifesto."
related_us: [US-ASSOC-024, US-ASSOC-028, US-ASSOC-037, US-ASSOC-012, US-ASSOC-013]
---

# Casos de Uso & Aceite — Dossiê do paciente (`/associacoes/associadas/{id}/dossie`)

> **Página da associada (ADR 0470 D6):** a tela ganhou as abas Dados · Mensalidade · Autorizações · Portal · Documentos · Saúde (`?aba=`). A aba Saúde é o dossiê abaixo e segue o aceite `dossie_saude` (UC-PAC-01/02). A aba Mensalidade é defendida por UC-ASSOCI-18 (`Associadas.casos.md`); "Marcar como pago" passa pela baixa do Financeiro (UC-ASSOCM-02).

> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-PAC-01 | sem aceite, nada de saúde sai do servidor | must | `DossieDoPacienteTest` |
| UC-PAC-02 | com aceite, o bloco de saúde abre com a data | must | `DossieDoPacienteTest` |
| UC-PAC-03 | documentos da carteirinha pela etapa do pedido | must | `DossieDoPacienteTest` |
| UC-PAC-04 | direitos na ordem federal, estadual e municipal | should | `DossieDoPacienteTest` |
| UC-PAC-05 | ficha única: 6 abas, cada uma com a permissão do módulo e a autorização da pessoa (U1-06) | must | `EspacoDaAssociacaoU1ContratoTest` · `espaco-associacao.spec.ts` |
| UC-PAC-06 | Pacientes e Linha de cuidado abrem a ficha pelo mesmo contato (U1-06) | must | `EspacoDaAssociacaoU1ContratoTest` |
| UC-PACDOC-01 | aba Documentos: documentos da carteirinha com situação e validade (canvas AssocAssociadaDocs) | must | `AssociacoesFichaDocumentosContratoTest` |
| UC-PACDOC-02 | "Pedir documentos que faltam" só com WhatsApp autorizado; o sistema não envia | must | `AssociacoesFichaDocumentosContratoTest` |
| UC-PACDOC-03 | a 99 não abre a ficha nem os documentos da 98 `[T0]` | must | `AssociacoesFichaDocumentosContratoTest` |
| UC-PACMEN-01 | cartão da mensalidade só lê o histórico do Financeiro (forma do canvas AssocAssociada, sem cálculo novo) | must | `AssociacoesFichaDocumentosContratoTest` |
| UC-PACPR-01 | pedido de direito pelo modelo de processo, com checklist e documento do site `[T0]` | must | `AssociacoesMotorDocumentosProcessosContratoTest` |
| UC-PACLD-01 | conferência dos 7 itens do laudo: só "N de 7" e o motivo a quem enviou `[T0]` | must | `AssociacoesMotorDocumentosProcessosContratoTest` |

---

## UC-PAC-01 · Sem aceite, nada de saúde sai do servidor · `must`
- **Aceite:** Dado uma associada sem o aceite "Mostrar minha saúde à associação" · Quando a associação abre o dossiê dela · Então a resposta traz `saude: null` (nenhum CID, dor ou laudo) e o bloco Saúde aparece fechado com o motivo e o botão "Mandar o link do portal".
- **Teste:** `DossieDoPacienteTest` — `UC-PAC-01`.
- **Status: 🧪**

## UC-PAC-02 · Com aceite, o bloco de saúde abre · `must`
- **Aceite:** Dado uma associada que autorizou em 02/12/2026 · Quando a associação abre o dossiê · Então o bloco Saúde mostra "Liberado pela associada em 02/12/2026" e as linhas CID, dor de 0 a 10 e laudo.
- **Teste:** `DossieDoPacienteTest` — `UC-PAC-02`.
- **Status: 🧪**

## UC-PAC-03 · Documentos da carteirinha pela etapa · `must`
- **Aceite:** Dado um pedido de carteirinha na etapa 1 ou sem pedido · Então os 4 documentos aparecem como "Falta"; da etapa 2 em diante, como "Entregue".
- **Teste:** `DossieDoPacienteTest` — `UC-PAC-03`.
- **Status: 🧪**

## UC-PAC-04 · Direitos na ordem certa · `should`
- **Aceite:** Dado leis federais, estaduais e municipais para a cidade da associada · Então a lista vem federal → estadual → municipal, cada uma com o nível.
- **Teste:** `DossieDoPacienteTest` — `UC-PAC-04`.
- **Status: 🧪**

## UC-PAC-05 · Ficha única com 6 abas · `must`
- **Aceite:** Dado um associado sem o aceite de fazer parte e sem `dossie_saude` · Quando a diretoria abre `/associacoes/associados/{id}` · Então vê Dados · Saúde · Direitos · Jurídico · Documentos · Autorizações; `aceite_pendente` é verdadeiro; Saúde e Documentos vêm fechados, sem nenhum dado clínico; sem o pacote do módulo, a aba diz o motivo. Outra empresa recebe 404.
- **Teste:** `Modules/Associacoes/Tests/Feature/EspacoDaAssociacaoU1ContratoTest.php` · `e2e/associacao/espaco-associacao.spec.ts`
- **Status: 🧪**

## UC-PAC-06 · Pacientes e Linha de cuidado abrem a ficha · `must`
- **Aceite:** Dado um paciente da Saúde com o mesmo contato de um associado · Quando se abre `/associacoes/associados/do-paciente/{id}` · Então vai para a ficha dele; paciente que não é associado volta para o dossiê de saúde.
- **Teste:** `Modules/Associacoes/Tests/Feature/EspacoDaAssociacaoU1ContratoTest.php`
- **Status: 🧪**

## UC-PACDOC-01 · Documentos da carteirinha na ficha · `must`
- **Aceite:** Dado uma associada sem pedido de carteirinha · Quando a diretoria abre a aba Documentos · Então vê os 4 documentos (os mesmos do portal) como "Faltando", cada um com a validade (comprovante de residência: 90 dias da emissão) e "N de 4 documentos enviados".
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesFichaDocumentosContratoTest.php`
- **Status: 🧪**

## UC-PACDOC-02 · Pedir os documentos que faltam · `must`
- **Aceite:** Dado documentos faltando · Quando a associada NÃO autorizou WhatsApp · Então não há mensagem pronta; quando autorizou · Então a ficha traz a mensagem ("Olá, <primeiro nome>. Para a sua carteirinha faltam N documentos: …") e o link wa.me para copiar ou abrir. O sistema não envia.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesFichaDocumentosContratoTest.php`
- **Status: 🧪**

## UC-PACDOC-03 · Isolamento `[T0]` · `must`
- **Aceite:** Dado uma associada da 98 · Quando a 99 abre a ficha · Então 404.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesFichaDocumentosContratoTest.php`
- **Status: 🧪**

## UC-PACMEN-01 · Mensalidade na forma do canvas, sem cálculo novo · `must`
- **Aceite:** O cartão da mensalidade (aba Dados; `?aba=mensalidade` cai nela) mostra os títulos em tabela Vencimento · Valor · Situação, a nota de que a baixa é do Financeiro e Pedir 2ª via / Ver no Financeiro / Marcar como pago / Suspender. A prop `mensalidade` continua sendo a do `MensalidadesDaAssociada` (situação + histórico): nenhuma soma ou total novo.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesFichaDocumentosContratoTest.php`
- **Status: 🧪**

## UC-PACPR-01 · Pedido de direito pelo modelo de processo `[T0]` · `must`
- **Aceite:** Dado os modelos prontos de direito (IPVA/ICMS, CNH, INSS, passe livre, cota) · Quando a associação abre o pedido na ficha (aba Direitos) · Então ele segue o modelo: etapas, checklist de documentos (laudo e exame aparecem como "no app de saúde da pessoa", nunca como arquivo aqui) e o documento de apoio do site. A 99 não abre pedido para associada da 98.
- **Prioridade:** must · **US:** US-ASSOC-012
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesMotorDocumentosProcessosContratoTest.php` — `UC-PACPR-01`.
- **Status: 🧪**

## UC-PACLD-01 · Conferência dos 7 itens do laudo `[T0]` · `must`
- **Aceite:** Dado um laudo da associada · Quando a associação confere os 7 itens do manual · Então a ficha mostra só a situação ("laudo conferido: 6 de 7") e o que falta vira o motivo, que a associada vê na área dela; o conteúdo do laudo não passa por aqui (fica no app de saúde e só abre com autorização). Quem só lê não confere; a 99 recebe 404.
- **Prioridade:** must · **US:** US-ASSOC-013
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesMotorDocumentosProcessosContratoTest.php` — `UC-PACLD-01`.
- **Status: 🧪**

## Histórico

- 2026-12-24 · [CC] lote de usabilidade "falhas visíveis": pedido de direito e conferência do laudo mostram a recusa e travam o botão no envio; bloco que não carrega mostra aviso com "Tentar de novo". Só forma e avisos: o aceite dos demais UCs não foi alterado (sem nova execução dos testes PHP).
- 2026-12-04 · [CC] backlog das funções ainda não construídas (sem id, fora do gate), a partir das US planned do SPEC.
- 2026-12-04 · [CC] onda C: os 2 bullets (US-ASSOC-012 e 013) viraram UC-PACPR-01 e UC-PACLD-01, com teste em `AssociacoesMotorDocumentosProcessosContratoTest`. Prefixos novos de propósito: `UC-PAC-08` já existe em outro módulo. UCs anteriores revalidados: nenhum muda.
