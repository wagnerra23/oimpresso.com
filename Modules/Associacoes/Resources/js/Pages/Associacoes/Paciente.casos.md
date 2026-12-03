---
id: modules-associacoes-pages-associacoes-paciente-casos
casos: Dossiê do paciente · /associacoes/associadas/{id}/dossie
irmaos: Paciente.charter.md (lei) · Paciente.tsx (tela)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: dado de saúde da associada aparecendo para a associação sem o aceite dela; documento ou direito errado no dossiê.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "_pendente_ — veredito quando a lane Pest (Unit) publicar o manifesto."
related_us: [US-ASSOC-024, US-ASSOC-028]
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
