---
id: pages-juridico-escritorioimportar-casos
casos: Jurídico · /juridico/escritorio/casos/{id}/importar
irmaos: EscritorioImportar.charter.md (lei) · EscritorioImportar.tsx (tela)
tecnica: Caso de uso = narrativa do advogado do escritório + critério de aceite verificável (Dado/Quando/Então)
por_que: histórico de saúde entrando sem aceite, em caso de outro cliente ou de outra empresa, quebra LGPD e o consentimento do titular (ADR 0459).
owner: wagner
last_run: "2026-12-03"
last_run_ci: "pendente — lane do Juridico (MySQL) do PR da onda 2 do lote J2"
related_us: [US-JURIDICO-015]
---

# Casos de Uso & Aceite — Jurídico · /juridico/escritorio/casos/{id}/importar

> **Âncora:** ADR 0468, ADR 0459 D2-D4/D6, SPEC US-JURIDICO-015. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## UC-ESIMP-00 · A tela abre com o caso pré-selecionado · `must`
- **Aceite:** Dado o caso do escritório da 98 · Quando o advogado abre `/juridico/escritorio/casos/{id}/importar` · Então vê o caso escolhido e a leitura fica no registro de acesso; o caso da 99 dá 404.
- **Teste:** `RecebimentoHistoricoContratoTest` — `UC-ESIMP-00`.
- **Status: 🧪**

## UC-ESIMP-01 · Convite gerado a partir do caso · `must`
- **Aceite:** Dado o caso da 98 e a permissão de convite do NucleoPaciente · Quando o advogado gera o convite · Então o convite nasce na empresa do caso e o vínculo com o caso fica no registro de acesso; sem a permissão, 403; sem o pacote do NucleoPaciente, 404.
- **Teste:** `RecebimentoHistoricoContratoTest` — `UC-ESIMP-01`.
- **Status: 🧪**

## UC-ESIMP-02 · Só os pacotes dos convites deste caso, com o resumo · `must`
- **Aceite:** Dado um pacote pelo convite do caso e outro por convite gerado fora dele · Quando a tela carrega · Então lista só o do caso, com titular, 6 meses (jun a nov de 2026), 2 registros funcionais e 1 documento.
- **Teste:** `RecebimentoHistoricoContratoTest` — `UC-ESIMP-02`.
- **Status: 🧪**

## UC-ESIMP-03 · Importar aceita e grava no caso, uma vez só · `must`
- **Aceite:** Dado o pacote pendente do caso · Quando o advogado importa · Então o NucleoPaciente registra o aceite com o cliente do caso, o caso ganha 3 provas (`origem = pacote`, texto cifrado) e 2 eventos, e o id do recebimento fica no registro de acesso; importar de novo não duplica.
- **Teste:** `RecebimentoHistoricoContratoTest` — `UC-ESIMP-03`.
- **Status: 🧪**

## UC-ESIMP-04 · Recusar não grava nada · `must`
- **Aceite:** Dado o pacote pendente do caso · Quando o advogado recusa · Então o recebimento fica recusado, nada entra no caso nem no NucleoPaciente, e importar depois dá 409.
- **Teste:** `RecebimentoHistoricoContratoTest` — `UC-ESIMP-04`.
- **Status: 🧪**

## UC-ESIMP-05 · Aceite na caixa do NucleoPaciente entra no caso · `must`
- **Aceite:** Dado o pacote do convite do caso · Quando é aceito na caixa do NucleoPaciente para o cliente do caso · Então entra no caso; aceito para outro contato, não entra nem pela tela.
- **Teste:** `RecebimentoHistoricoContratoTest` — `UC-ESIMP-05`.
- **Status: 🧪**

## UC-ESIMP-06 · Isolamento 98 × 99 · `must`
- **Aceite:** Dado o pacote da 99 · Quando o advogado da 98 tenta importar ou recusar · Então 404 e nada muda; a 99 importa o próprio pacote.
- **Teste:** `RecebimentoHistoricoContratoTest` — `UC-ESIMP-06`.
- **Status: 🧪**

## UC-ESIMP-07 · Revogação bloqueia o que não entrou; o que entrou segue · `must`
- **Aceite:** Dado um pacote já importado e outro cancelado pela revogação do cliente · Quando o advogado tenta importar ou recusar o cancelado · Então 409, e o que já entrou segue no caso.
- **Teste:** `RecebimentoHistoricoContratoTest` — `UC-ESIMP-07`.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Link "Importar pacote" a partir do caso e item no menu JURÍDICO (protótipo Sidebar.dc.html).
- **[BACKLOG]** Escolher outro caso ou "Novo caso" no seletor (protótipo); hoje o caso vem da rota.

## Desvios do protótipo (FORMA)

- O protótipo recebe um link gerado pelo paciente; aqui o vínculo é o convite do NucleoPaciente (código), conforme ADR 0459 D2. O card 1 mostra o convite e o pacote recebido em vez do campo de link.
- "Titular", "Aceite registrado" e "Finalidade" do card Consentimento não aparecem: o consentimento vive na empresa de origem e não é lido daqui. Fica o texto do controlador; o titular aparece no seletor do pacote.
- Botão "Recusar" acrescentado (DoD da US: recusar não grava nada).

## Trilha do tempo
- 2026-12-03 · [CC] criado com a US-JURIDICO-015 (onda 2 do lote J2, ADR 0468/0459).
