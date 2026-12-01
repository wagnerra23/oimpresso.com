---
id: pages-direitos-simulador-casos
casos: Simulador LC 142 · /meus-direitos/simulador
irmaos: Simulador.charter.md (lei) · Simulador.tsx (tela)
tecnica: Caso de uso = narrativa de quem orienta a pessoa sobre a aposentadoria da pessoa com deficiência + critério de aceite verificável (Dado/Quando/Então)
por_que: simulador que mostra valor vira promessa; que escolhe um grau decide no lugar da perícia; que guarda o CNIS guarda dado sem necessidade.
owner: wagner
last_run: "2026-12-02"
last_run_ci: "_pendente_ — o veredito entra quando a lane rodar DireitosSimuladorLc142ContratoTest e DireitosDossieTelaContratoTest."
related_us: [US-DIREITOS-005]
---

# Casos de Uso & Aceite — Simulador LC 142 (`/meus-direitos/simulador`)

> **Âncora:** ADR 0461, LC 142/2013 e SPEC US-DIREITOS-005. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-DRS-01 | o simulador devolve só tempo pelos 3 graus e por idade e não grava nada | must | `DireitosDossieTelaContratoTest` · `DireitosSimuladorLc142ContratoTest` |
| UC-DRS-02 | entrada inválida volta 422 com a mensagem | must | `DireitosDossieTelaContratoTest` · `DireitosSimuladorLc142ContratoTest` |

---

## UC-DRS-01 · Só tempo, três graus · `must`
- **Aceite:** Dado uma mulher com 240 meses com deficiência e 50 anos · Quando calcula · Então o grau grave aparece atingido, moderada e leve com o que falta, e por idade faltam 5 anos; nenhuma chave de valor volta e nada é gravado.
- **Teste:** `DireitosDossieTelaContratoTest` — `UC-DRS-01`; bordas em `DireitosSimuladorLc142ContratoTest`.
- **Status: 🧪**

## UC-DRS-02 · Entrada inválida · `must`
- **Aceite:** Dado sexo fora de M/F, meses negativos ou acima do teto · Quando calcula · Então 422 com a mensagem.
- **Teste:** `DireitosDossieTelaContratoTest` — `UC-DRS-02`.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Ler o CNIS em PDF em vez de digitar os períodos.

## Trilha do tempo
- 2026-12-02 · [CC] criado com a US-DIREITOS-005 (lote D1 da ADR 0461).
