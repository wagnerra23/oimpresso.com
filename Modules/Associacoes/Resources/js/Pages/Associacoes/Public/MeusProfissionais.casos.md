---
id: modules-associacoes-pages-associacoes-public-meusprofissionais-casos
casos: Meus profissionais · /associacoes/m/{token}/profissionais
irmaos: MeusProfissionais.charter.md (lei) · MeusProfissionais.tsx (tela)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: o paciente só indica se puder escolher e tirar o acesso quando quiser.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "_pendente_ — veredito quando a lane verticais-pest publicar o manifesto."
related_us: [US-ASSOC-029]
---

# Casos de Uso & Aceite — Meus profissionais

> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-AMPROF-01 | convite por WhatsApp: link único, uso único, com validade | must | `ClinicaConviteContratoTest` (C4-01) |
| UC-AMPROF-02 | convite por e-mail; sem PIN ninguém convida | must | `ClinicaConviteContratoTest` (C4-01) |
| UC-AMPROF-03 | mudar uma das 4 permissões vale na hora | must | `ClinicaCompartilhamentoContratoTest` (C4-11) |
| UC-AMPROF-04 | revogar tira o acesso na hora | must | `ClinicaCompartilhamentoContratoTest` (C4-04) |
| UC-AMPROF-05 | o paciente vê quem abriu o quê | must | `ClinicaFluxoIndicacaoContratoTest` (C4-08) |
| UC-AMPROF-06 | E2E no celular: convida, profissional aceita e atende, paciente vê a etapa | must | `e2e/c4-clinica-indicada.spec.ts` · `ClinicaFluxoIndicacaoContratoTest` (C4-08) |

---

## UC-AMPROF-01 · Convite pelo WhatsApp · `must`
- **Aceite:** Dado o associado com o PIN aceito · Quando convida pelo celular do profissional · Então a mensagem sai pelo canal da associação com o link, o banco guarda só o hash e o número mascarado, e o link vale 7 dias e uma vez.
- **Status: 🧪**

## UC-AMPROF-02 · Convite por e-mail · `must`
- **Aceite:** Dado o e-mail do profissional · Quando convida · Então sai o e-mail sem dado de saúde; sem o PIN, 403.
- **Status: 🧪**

## UC-AMPROF-03 · Mudar vale na hora · `must`
- **Aceite:** Dado um profissional que aceitou · Quando o associado liga ou desliga uma permissão · Então a próxima leitura da clínica já segue a mudança, e a mudança fica registrada.
- **Status: 🧪**

## UC-AMPROF-04 · Retirar o acesso · `must`
- **Aceite:** Dado um profissional com acesso · Quando o associado retira · Então a clínica não lê mais nada, e o que ela já escreveu fica no prontuário dela.
- **Status: 🧪**

## UC-AMPROF-05 · Quem abriu o quê · `must`
- **Aceite:** Dado leituras da clínica · Quando o associado abre o profissional · Então vê a data e a seção que foi aberta.
- **Status: 🧪**

## UC-AMPROF-06 · Do convite à etapa · `must`
- **Aceite:** Dado o associado no celular · Quando convida, o profissional aceita e registra o 1º atendimento · Então o associado vê "Em atendimento" e "Primeiro atendimento", sem o texto clínico.
- **Status: 🧪**

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Dado a equipe de cuidado · Quando o associado abre as permissões de um profissional · Então existe a 5ª permissão "Diário e remédios", desligada por padrão, e ligar ou desligar vale na hora (US-ASSOC-047).

## Histórico

- 2026-12-04 · [CC] backlog das funções ainda não construídas (sem id, fora do gate), a partir das US planned do SPEC.
