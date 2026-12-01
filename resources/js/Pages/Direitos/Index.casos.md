---
id: pages-direitos-index-casos
casos: Direitos · /meus-direitos
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa da equipe da associação que acompanha os pedidos dos pacientes + critério de aceite verificável (Dado/Quando/Então)
por_que: dossiê de outro paciente ou de outra empresa é vazamento de dado de saúde; menu sem pacote vende o que a empresa não comprou; prazo de recurso esquecido é direito perdido.
owner: wagner
last_run: "2026-12-02"
last_run_ci: "_pendente_ — o veredito entra quando a lane verticais-pest (MySQL) rodar DireitosDossieTelaContratoTest e DireitosPedidosContratoTest."
related_us: [US-DIREITOS-003, US-DIREITOS-006]
---

# Casos de Uso & Aceite — Direitos (`/meus-direitos`)

> **Âncora:** ADR 0461 (D4, D5), ADR 0462 (grupo REDE) e SPEC US-DIREITOS-003/006. Padrão PT-01 Lista. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-DR-00 | menu "Direitos" no grupo REDE: dossiê com o premium; guia gratuito na empresa da rede; nada fora da rede; pacote desligado por padrão | must | `DireitosMenuContratoTest` |
| UC-DR-01 | a lista traz os planos do alcance do LinhaCuidado; a carteira vê todos; a 99 nunca | must | `DireitosDossieTelaContratoTest` |
| UC-DR-02 | sem `direitos.access`, sem o pacote Direitos ou sem o do LinhaCuidado → 403; o guia continua aberto | must | `DireitosDossieTelaContratoTest` |
| UC-DR-03 | pedido de outra empresa ou de plano fora do alcance → 404, nada muda | must | `DireitosPedidosContratoTest` |

---

## UC-DR-00 · Menu no grupo REDE · `must`
- **Aceite:** Dado a empresa com `direitos_module` e `linhacuidado_module` e o usuário com `direitos.access` · Quando a sidebar é montada · Então "Direitos" aparece no grupo REDE e leva a `/meus-direitos`. Empresa da rede (LinhaCuidado ou Associações) sem o premium · Então leva ao guia gratuito. Empresa fora da rede · Então nenhum item.
- **Teste:** `DireitosMenuContratoTest` — `UC-DR-00`.
- **Status: 🧪**

## UC-DR-01 · Só os pacientes do meu alcance · `must`
- **Aceite:** Dado a assistente social na equipe do plano A e a carteira do LinhaCuidado · Quando cada um abre `/meus-direitos` · Então a assistente vê só o A; a carteira vê A e B; a 99 vê só o plano dela.
- **Teste:** `DireitosDossieTelaContratoTest` — `UC-DR-01`.
- **Status: 🧪**

## UC-DR-02 · Premium barrado sem pacote ou permissão · `must`
- **Aceite:** Dado o usuário sem `direitos.access`, ou a empresa sem `direitos_module`, ou sem `linhacuidado_module` · Quando abre o dossiê, a lista ou o simulador · Então 403; `/meus-direitos/guia` continua 200.
- **Teste:** `DireitosDossieTelaContratoTest` — `UC-DR-02`.
- **Status: 🧪**

## UC-DR-03 · Isolamento do pedido · `must`
- **Aceite:** Dado um pedido da 99 · Quando o usuário da 98 tenta mudar a situação ou abrir pedido no plano da 99 · Então 404 e o pedido segue como estava.
- **Teste:** `DireitosPedidosContratoTest` — `UC-DR-03`.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Lembrete agendado D-2 da perícia e D-5 do prazo de recurso (US-DIREITOS-008).

## Trilha do tempo
- 2026-12-02 · [CC] criado com as US-DIREITOS-003/006 (lote D1 da ADR 0461). Refs: UI-0013 · ADR 0264 G-1/G-2.
