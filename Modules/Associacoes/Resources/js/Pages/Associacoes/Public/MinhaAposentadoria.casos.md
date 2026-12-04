---
id: modules-associacoes-pages-associacoes-public-minhaaposentadoria-casos
casos: Minha aposentadoria · /associacoes/m/{token}/aposentadoria
irmaos: MinhaAposentadoria.charter.md (lei) · MinhaAposentadoria.tsx (tela)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: o associado com deficiência quer saber quanto falta sem depender de ninguém, e a conta não pode prometer o que só o INSS decide.
owner: wagner
last_run: "2026-12-04"
last_run_ci: "_pendente_ — veredito quando a lane verticais-pest publicar o manifesto."
related_us: [US-ASSOC-038]
---

# Casos de Uso & Aceite — Minha aposentadoria

> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-AMAPOS-01 | sem PIN nada sai; ações dão 403 | must | `AssociadoAposentadoriaContratoTest` |
| UC-AMAPOS-02 | sem extrato, pede o extrato e os dados | must | `AssociadoAposentadoriaContratoTest` |
| UC-AMAPOS-03 | PDF do CNIS vira vínculos; o PDF não fica; PDF errado tem recado claro | must | `AssociadoAposentadoriaContratoTest` |
| UC-AMAPOS-04 | conta dos 3 graus e da idade, cortada na data da deficiência, como estimativa | must | `AssociadoAposentadoriaContratoTest` · `JuridicoSimulacaoDesdeContratoTest` |
| UC-AMAPOS-05 | o associado apaga tudo | must | `AssociadoAposentadoriaContratoTest` |
| UC-AMAPOS-06 | isolamento entre empresas (ADR 0093) | must | `AssociadoAposentadoriaContratoTest` |

---

## UC-AMAPOS-01 · Sem PIN, nada · `must`
- **Aceite:** Dado o link sem o PIN aceito · Quando abre a tela ou chama enviar, salvar ou apagar · Então volta para o PIN ou recebe 403, e nada é gravado.
- **Status: 🧪**

## UC-AMAPOS-02 · Pede o extrato · `must`
- **Aceite:** Dado o associado sem extrato · Quando abre a tela · Então vê os 3 passos do Meu INSS e o botão de enviar, sem conta.
- **Status: 🧪**

## UC-AMAPOS-03 · Lê o extrato · `must`
- **Aceite:** Dado o PDF do CNIS · Quando envia · Então o servidor guarda só os vínculos lidos (sem o PDF) e mostra quantos leu e as pendências; com um PDF que não é o CNIS, diz o que baixar no Meu INSS.
- **Status: 🧪**

## UC-AMAPOS-04 · A conta · `must`
- **Aceite:** Dado extrato, sexo, nascimento e o mês em que a deficiência começou · Quando salva · Então vê o tempo com e sem deficiência e quanto falta em cada grau e pela idade, pela regra do SimuladorLc142, com o selo "Estimativa"; data no futuro ou antes do nascimento é recusada.
- **Status: 🧪**

## UC-AMAPOS-05 · Apagar · `must`
- **Aceite:** Dado o que o associado enviou · Quando toca em apagar e confirma · Então a linha some e a tela volta a pedir o extrato.
- **Status: 🧪**

## UC-AMAPOS-06 · Isolamento · `must`
- **Aceite:** Dado associados em duas empresas · Quando um apaga ou lê · Então só alcança a própria linha.
- **Status: 🧪**
