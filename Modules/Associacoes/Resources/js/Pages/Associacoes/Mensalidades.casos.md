---
id: modules-associacoes-pages-associacoes-mensalidades-casos
casos: Associações · Mensalidades · /associacoes/mensalidades
irmaos: Mensalidades.charter.md (lei) · Mensalidades.tsx (tela)
tecnica: Caso de uso = narrativa de quem usa + critério de aceite verificável (Dado/Quando/Então)
por_que: mensalidade é dinheiro da associação: baixa fora do Financeiro ou de outra empresa quebra o caixa e vaza dado da associada.
owner: wagner
last_run: "2026-12-02"
last_run_ci: "_pendente_ — nasce com o canvas aprovado (ADR 0470). O veredito entra quando a lane MySQL rodar AssociacoesGestaoTelasContratoTest."
related_us: [US-ASSOC-024]
---

# Casos de Uso & Aceite — Associações · Mensalidades (`/associacoes/mensalidades`)

> **Âncora:** ADR 0470 (D0: cada associação é uma empresa). Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-ASSOCM-00 | lista do mês com situação e KPIs | must | `AssociacoesGestaoTelasContratoTest` |
| UC-ASSOCM-01 | gerar o mês | must | `AssociacoesGestaoTelasContratoTest` |
| UC-ASSOCM-02 | marcar como pago = baixa no Financeiro | must | `AssociacoesGestaoTelasContratoTest` |
| UC-ASSOCM-03 | suspender | must | `AssociacoesGestaoTelasContratoTest` |
| UC-ASSOCM-04 | 2ª via ainda não envia | must | `AssociacoesGestaoTelasContratoTest` |
| UC-ASSOCM-05 | exportar CSV | must | `AssociacoesGestaoTelasContratoTest` |
| UC-ASSOCM-06 | alcance e permissão [T0] | must | `AssociacoesGestaoTelasContratoTest` |

---

## UC-ASSOCM-00 · lista do mês com situação e KPIs · `must`
- **Aceite:** Dado associadas ativas com e sem título · Quando abre a tela · Então lista só as da empresa da sessão, com a situação (em dia, em aberto, atrasada, sem mensalidade) e os KPIs previsto, recebido, em aberto e sem mensalidade.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoTelasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCM-01 · gerar o mês · `must`
- **Aceite:** Dado a regra da mensalidade preenchida · Quando gera o mês · Então cada associada ativa ganha um título; gerar de novo não duplica.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoTelasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCM-02 · marcar como pago = baixa no Financeiro · `must`
- **Aceite:** Dado título em aberto e conta bancária cadastrada · Quando marca como pago · Então nasce a baixa (TituloBaixa) e o título fica quitado. Sem conta: recusa com aviso, nada muda.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoTelasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCM-03 · suspender · `must`
- **Aceite:** Quando suspende · Então a assinatura de mensalidade é pausada na Cobrança Recorrente.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoTelasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCM-04 · 2ª via ainda não envia · `must`
- **Aceite:** Quando pede a 2ª via · Então a tela avisa que o canal não está ligado e nada muda.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoTelasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCM-05 · exportar CSV · `must`
- **Aceite:** Quando exporta · Então baixa o CSV (;, UTF-8 com BOM) da lista do mês.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoTelasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCM-06 · alcance e permissão [T0] · `must`
- **Aceite:** A empresa 99 não age sobre associada da 98; quem só tem `associacoes.access` vê, mas agir responde 403.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoTelasContratoTest.php`
- **Status: 🧪**
