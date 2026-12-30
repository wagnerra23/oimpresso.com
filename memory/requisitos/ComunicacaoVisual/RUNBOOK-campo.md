---
last_validated: "2026-12-24"
slug: runbook-comunicacao-visual-campo
title: "RUNBOOK — visitas técnicas, dia da equipe e serviço a mais"
type: runbook
module: ComunicacaoVisual
page: /comunicacao-visual/visitas
component: resources/js/Pages/ComunicacaoVisual/Visitas.tsx
status: rascunho
updated_at: 2026-12-30
version: 0.1
owner: W
---

# RUNBOOK — o trabalho fora da gráfica

> Quatro telas novas, sem Blade anterior: [`Visitas`](../../../resources/js/Pages/ComunicacaoVisual/Visitas.charter.md),
> [`Visita`](../../../resources/js/Pages/ComunicacaoVisual/Visita.charter.md),
> [`Dia`](../../../resources/js/Pages/ComunicacaoVisual/Dia.charter.md) e
> [`ExtraPublico`](../../../resources/js/Pages/ComunicacaoVisual/ExtraPublico.charter.md). SPEC: US-COMVIS-062 a 065.

## 1. Ligar e desligar

Chaves `visitas`, `equipe_de_rua`, `extras_no_local` e `treinamentos`, em Materiais ou pelo comando
`comunicacao-visual:funcoes`. Desde 2026-12-30 as quatro vêm ligadas em quem tem o pacote e nunca escolheu
(US-COMVIS-088). Desligada, a rota responde 404 e nada muda no que já existia. **Com `equipe_de_rua` ligada**, a OS
fora das etapas Entrega ou Instalação não registra chegada nem conclui a instalação, inclusive a agendada antes de a
função ligar: na gráfica cujas OS não chegam a essas etapas, desligue a função em Materiais. "Material gasto" no
celular do instalador tira do estoque de verdade, mesmo com `baixa_estoque` desligada.

Desligar `extras_no_local` vale também para o link que já foi enviado: a página `/extra-cv/{token}` responde 404 para
abrir e para responder, e nada é gravado (UC-CVRUA-35). O que o cliente já aceitou continua na venda da OS. Ligando de
novo dentro das 48 horas, o mesmo link volta a valer; depois disso, gere outro no pedido.

## 2. Quem pode

`comvis.os.update_status` coordena. `comvis.campo` é de quem trabalha na rua: vê só o que é da equipe dele, sem preço.

## 3. Sem internet

Fotos, chegada e assinatura ficam numa fila no próprio celular (`_lib/campo.ts`, IndexedDB) e sobem quando a
rede volta. O que a API recusa sai da fila e aparece na tela. Limpar os dados do navegador apaga a fila.

A fila só descarta o que o servidor recusa de vez (dado inválido, sem permissão). Sessão vencida (401 ou 419)
mantém a foto no aparelho e mostra "Entrar de novo"; depois de entrar, "Mandar agora".

## 4. Verificação

- Pest: `VisitaTecnicaContratoTest` e `EquipeDeRuaContratoTest` (tenant 98 × 99, MySQL).
- vitest: `tests/js/cv-visita-e-rua.test.tsx`.
