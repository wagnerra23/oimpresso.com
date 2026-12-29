---
id: pages-direitos-dossie-casos
casos: Dossiê de direitos · /meus-direitos/planos/{id}
irmaos: Dossie.charter.md (lei) · Dossie.tsx (tela)
tecnica: Caso de uso = narrativa da equipe da associação que acompanha os pedidos do paciente + critério de aceite verificável (Dado/Quando/Então)
por_que: pedido que pula etapa perde o protocolo; aviso de perícia sem data ou de negativa sem prazo e sem orientação jurídica faz a pessoa perder o direito; aviso mandado sem o paciente pedir é invasão.
owner: wagner
last_run: "2026-12-21"
last_run_ci: "_pendente_ — o veredito entra quando a lane verticais-pest (MySQL) rodar DireitosDossieTelaContratoTest e DireitosPedidosContratoTest."
related_us: [US-DIREITOS-003, US-DIREITOS-006, US-DIREITOS-007, US-DIREITOS-008, US-DIREITOS-009]
---

<!-- REVALIDAÇÃO 2026-12-21 (G-6): a data sugerida saía do dia em UTC, que das 21h à meia-noite de Brasília já é o
seguinte. Agora sai de `hojeLocal` (`resources/js/Lib/datetime-br.ts`). Nasce UC-DRD-11; os demais UCs não mudam. -->

# Casos de Uso & Aceite — Dossiê de direitos (`/meus-direitos/planos/{id}`)

> **Âncora:** ADR 0461 (D4, D5) e SPEC US-DIREITOS-003/006/007. Padrão PT-03. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-DRD-01 | o dossiê mostra o laudo conjunto do ServicoSocial (lido do dono); fora do alcance e 99 → 404 | must | `DireitosDossieTelaContratoTest` |
| UC-DRD-03 | abrir pedido grava "preparando" e o evento; a situação só anda pelo caminho previsto; protocolo obrigatório | must | `DireitosPedidosContratoTest` |
| UC-DRD-04 | perícia marcada avisa pelo WhatsApp com data, local e o que levar, para o contato do paciente | must | `DireitosPedidosContratoTest` |
| UC-DRD-05 | indeferido no INSS: prazo de 30 dias como referência, aviso com advogado/Defensoria, recurso liberado; deferido não recorre | must | `DireitosPedidosContratoTest` |
| UC-DRD-06 | sem pedido de aviso nada sai; sem o Whatsapp ligado o evento registra o motivo | must | `DireitosPedidosContratoTest` |
| UC-DRD-07 | 2 dias antes da perícia sai um lembrete, uma vez só, só para quem pediu aviso e só na empresa do pedido com o pacote | must | `DireitosLembretesContratoTest` |
| UC-DRD-08 | 5 dias antes do fim do prazo de recurso sai o lembrete com advogado/Defensoria; `--simular` não manda nem registra | must | `DireitosLembretesContratoTest` |
| UC-DRD-09 | o PDF do dossiê só sai com a autorização vigente do paciente no app; cada saída vai para a auditoria do núcleo; retirar vale na hora | must | `DireitosExportacaoContratoTest` |
| UC-DRD-10 | a autorização aparece no app só para quem tem plano na empresa com o pacote; aceite de uma empresa não vale na outra; plano da 99 → 404 | must | `DireitosExportacaoContratoTest` |

---

## UC-DRD-01 · Laudo do dono, sem cópia · `must`
- **Aceite:** Dado um laudo conjunto do plano no ServicoSocial · Quando a equipe abre o dossiê · Então vê o laudo com a situação e o link para o ServicoSocial. Plano fora do alcance ou da 99 · Então 404.
- **Teste:** `DireitosDossieTelaContratoTest` — `UC-DRD-01`.
- **Status: 🧪**

## UC-DRD-03 · Pedido anda pelo caminho · `must`
- **Aceite:** Dado um pedido novo · Quando tenta ir direto a "decidido", ou protocolar sem número, ou com data futura · Então recusa; com protocolo e data · Então "protocolado" e evento gravado.
- **Teste:** `DireitosPedidosContratoTest` — `UC-DRD-03`.
- **Status: 🧪**

## UC-DRD-04 · Aviso da perícia · `must`
- **Aceite:** Dado o pedido com aviso pedido · Quando a perícia é marcada com data e local · Então o contrato `AvisaClienteWhatsapp` recebe, para o contato do paciente, a data, a hora, o local, o que levar e o aviso informativo; o evento registra "enviado"; a lista mostra o prazo.
- **Teste:** `DireitosPedidosContratoTest` — `UC-DRD-04` (dublê; nenhum envio real).
- **Status: 🧪**

## UC-DRD-05 · Negativa com prazo e orientação · `must`
- **Aceite:** Dado o pedido no INSS indeferido · Quando a decisão é registrada · Então o prazo de recurso fica em decisão + 30 dias, o aviso pede para conferir a carta e procurar advogado ou Defensoria, e o recurso é liberado. Deferido · Então sem prazo e sem recurso.
- **Teste:** `DireitosPedidosContratoTest` — `UC-DRD-05`.
- **Status: 🧪**

## UC-DRD-06 · Aviso só com pedido e com canal · `must`
- **Aceite:** Dado o paciente que não pediu aviso · Quando a perícia é marcada · Então nada sai. Dado o Whatsapp não ligado · Então o evento registra `whatsapp_indisponivel`.
- **Teste:** `DireitosPedidosContratoTest` — `UC-DRD-06`.
- **Status: 🧪**

## UC-DRD-07 · Lembrete da perícia · `must`
- **Aceite:** Dado o pedido com perícia marcada daqui a 2 dias e aviso pedido · Quando o comando `direitos:lembretes` roda · Então o contrato `AvisaClienteWhatsapp` recebe um lembrete com a data, a hora, o local, o que levar e o aviso informativo, e o evento guarda a chave do lembrete; rodar de novo no mesmo dia não repete. Perícia em outro dia, paciente que não pediu aviso ou empresa sem o pacote · Então nada sai. Cada lembrete vai só para o contato da empresa do pedido.
- **Teste:** `DireitosLembretesContratoTest` — `UC-DRD-07` (dublê; nenhum envio real).
- **Status: 🧪**

## UC-DRD-08 · Lembrete do prazo de recurso · `must`
- **Aceite:** Dado o pedido indeferido no INSS cujo prazo de recurso acaba daqui a 5 dias · Quando o comando roda · Então o lembrete diz a data pela nossa conta, pede para conferir a carta de decisão e para procurar advogado ou Defensoria. Com `--simular` · Então nada é mandado nem registrado.
- **Teste:** `DireitosLembretesContratoTest` — `UC-DRD-08`.
- **Status: 🧪**

## UC-DRD-09 · Exportar só com autorização · `must`
- **Aceite:** Dado o paciente que não autorizou no app · Quando a equipe pede o PDF · Então volta com o motivo, nada sai e nada é registrado, e o botão aparece desligado. Dado que ele ligou "Levar o meu dossiê de direitos para fora do sistema" nas autorizações do app · Então o consentimento fica no NucleoPaciente (versão vigente, canal app), o PDF sai e a auditoria do núcleo registra `download` com quem baixou. Retirou no app · Então para de sair na hora.
- **Teste:** `DireitosExportacaoContratoTest` — `UC-DRD-09`.
- **Status: 🧪**

## UC-DRD-10 · Autorização no lugar certo · `must`
- **Aceite:** Dado o paciente com plano numa empresa com o pacote · Quando abre as autorizações do app · Então vê a autorização do Direitos, desligada até ele ligar. Sem plano ou sem o pacote · Então ela não aparece e não grava. Finalidade desconhecida não grava. Aceite na 98 não vale na 99, e o plano da 99 é 404 para a 98.
- **Teste:** `DireitosExportacaoContratoTest` — `UC-DRD-10`.
- **Status: 🧪**

## UC-DRD-11 · Depois das 21h, protocolo e decisão usam a data de hoje `[must]`
- **Persona:** a equipe que registra o protocolo à noite.
- **Aceite:** Dado 20/12 às 22h de Brasília (21/12 em UTC) · Quando mudo a situação para protocolado ou decidido · Então a data sugerida e a máxima são 20/12, e é ela que vai no envio.
- **Teste:** `tests/js/juridico-hoje-no-fuso-do-brasil.test.tsx` — `UC-DRD-11` (Vitest do `Frontend / Vite build`, relógio e fuso fixos).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)


## Trilha do tempo
- 2026-12-02 · [CC] criado com as US-DIREITOS-003/006/007 (lote D1 da ADR 0461).
- 2026-12-08 · [CC] UC-DRD-07/08 — lembretes agendados (US-DIREITOS-008).
- 2026-12-08 · [CC] UC-DRD-09/10 — exportar o dossiê com a autorização do paciente (US-DIREITOS-009).
