---
casos: Vida do bem · /asset/vida
irmaos: Vida.charter.md (lei) · Vida.tsx
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: bem que sumiu ou parou por falta de manutenção só aparece quando faz falta; a baixa errada muda o patrimônio da empresa.
owner: wagner
last_run: "2026-12-31"
last_run_ci: "trio nasce neste PR; veredito pendente da lane PHP / Pest (Estoque · MySQL)"
---

# Casos de Uso & Aceite: Vida do bem

> **Fonte:** [US-ASSET-010 e US-ASSET-012](../../../../memory/requisitos/AssetManagement/SPEC.md). **Status:** ✅ passa · 🧪 com teste, sem veredito da lane · ⬜ não verificado · ❌ quebrou.

## UC-VIDA-01 · Baixar e desfazer `[V0]` `[must]`
- **Aceite:** Dado 10 unidades com residual de 60 cada · Quando baixo 3 vendidas por 100 · Então ficam 7 e o resultado é um prejuízo de 80; desfazer volta para 10, uma vez só. O que está com alguém não é baixado. Clique duplo manda uma vez; o servidor também grava uma vez só o mesmo envio repetido em segundos, e a resposta de envio repetido não quebra a tela.
- **Teste:** `tests/Feature/Estoque/VidaDoBemTest.php` (servidor) · `tests/js/patrimonio-vida.test.tsx` (tela)
- **Status: 🧪**

## UC-VIDA-02 · Mudar de filial `[must]`
- **Aceite:** Dado um bem na matriz · Quando mudo para outra filial · Então o histórico guarda de onde e para onde; a mesma filial e filial de outra empresa são recusadas.
- **Teste:** `tests/Feature/Estoque/VidaDoBemTest.php` (servidor) · `tests/js/patrimonio-vida.test.tsx` (tela)
- **Status: 🧪**

## UC-VIDA-03 · Plano de manutenção e custo `[must]`
- **Aceite:** Dado um plano a cada 500 horas, com leitura 100 · Então a próxima é 600, avisa perto em 560 e vencida em 600; lançar a manutenção com leitura 610 marca 1.110 e soma o custo. Leitura menor que a última é recusada.
- **Teste:** `tests/Feature/Estoque/VidaDoBemTest.php` (servidor) · `tests/js/patrimonio-vida.test.tsx` (tela)
- **Status: 🧪**

## UC-VIDA-04 · Conferir pela etiqueta `[should]`
- **Aceite:** Dado o código lido na filial certa · Então o bem fica conferido; lido em outra, avisa onde foi achado sem mudar o cadastro. A lista mostra quem falta desde a data escolhida.
- **Teste:** `tests/Feature/Estoque/VidaDoBemTest.php` (servidor) · `tests/js/patrimonio-vida.test.tsx` (tela)
- **Status: 🧪**

## UC-VIDA-05 · Quem pode `[must]`
- **Aceite:** Sem a regra a tela não existe; bem de outra empresa ou de filial que não é do usuário não abre; quem só vê não muda; sem ver preço de compra, nenhum valor sai do servidor.
- **Teste:** `tests/Feature/Estoque/VidaDoBemTest.php` (servidor) · `tests/js/patrimonio-vida.test.tsx` (tela)
- **Status: 🧪**
