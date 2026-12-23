---
sessao: "03"
titulo: Voz do Cliente — Caixa em Inertia
dono: "[CL]"
base: 2fe69ddc0280
---
# 03 · Voz do Cliente — Caixa em Inertia

Origem histórica: a Blade `vozdocliente::caixa`, removida no cutover de 2026-10-27; a fonte viva é `resources/js/Pages/VozDoCliente/Caixa.tsx`. Charter/casos propostos: `../voz-do-cliente.charter.md` + `.casos.md`; contrato: `../voz-do-cliente.contract.json`. Build: `voz-do-cliente-page.jsx` (rota `voz`).

**Caminho do Page a confirmar:** o pedido diz `resources/js/Pages/VozDoCliente/Caixa.tsx`; se o módulo resolver Pages dentro de `Modules/VozDoCliente/Resources/js/Pages/` (como o Cms), seguir a convenção do módulo e o recibo corrige a prova. Depende de PERM [W]. Tela > 300 linhas ⇒ quebrar antes do PR.

**Chamados:** Voz do Cliente está virando o módulo Chamados (Aceitar/Fechar/Reabrir). A triagem descrita aqui é anterior a isso; a decisão fica na ADR 0507, ainda a escrever.

## Prova
No JSON do `00-INDICE.md` — o placar confere. Recibo: `_saida-03.md`, de quem executar.
