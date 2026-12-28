---
id: resources-js-pages-comunicacao-visual-agenda-charter
page: /comunicacao-visual/agenda
component: resources/js/Pages/ComunicacaoVisual/Agenda.tsx
runbook: memory/requisitos/ComunicacaoVisual/RUNBOOK-agenda.md
related_us: [US-COMVIS-007]
related_prototype: prototipo-ui/cowork/Wagner/producao-cv-campo.jsx
status: draft
---

# Charter — Pages/ComunicacaoVisual/Agenda.tsx

## Persona-alvo

Coordenador de instalação da gráfica de comunicação visual. Monitor 1280px. Precisa ver quem da equipe está
livre na semana e agendar a próxima fachada sem mandar duas equipes ao mesmo tempo para o mesmo carro.

## Objetivo desta página

1. **Semana × equipe** — uma linha por pessoa da empresa, uma coluna por dia (segunda a domingo); cada
   instalação aparece no dia de início, na linha de cada pessoa da equipe, com horário, OS, veículo e estado.
2. **Agendar** — escolher a OS, o dia, início e fim, a equipe e o veículo, e enviar pela API
   `POST /comunicacao-visual/api/os/{os}/instalacao`. Vinda da ficha da OS (`?os={id}`), a OS já vem escolhida;
   OS de outra empresa ou encerrada é ignorada (Ordem.casos.md UC-CVOSF-05).
3. **Bloqueio visível** — quando a API recusa por falta de janela, o alerta "Horário ocupado: não agendado" mostra
   com quem e quando o horário conflita, e nada é gravado.
4. **Abrir a instalação** — cada instalação da grade leva a `/comunicacao-visual/instalacoes/{id}`
   ([`Instalacao.charter.md`](Instalacao.charter.md)), onde ficam as fotos, a assinatura e o concluir.

Contrato comportamental: [`Agenda.casos.md`](Agenda.casos.md).

## Fora desta versão

Ainda não estão na tela (não assuma que estão): arrastar instalação entre dias; checklist de EPI. Foto,
assinatura e comprovante moram na tela da instalação, não aqui.
A regra de conflito mora no backend (`AgendaInstalacao`); a tela só mostra a recusa.

Desde 2026-10-21 ([PR #9723](https://github.com/wagnerra23/oimpresso.com/pull/9723)), agendar avisa o cliente
por WhatsApp com OS, dia e hora: o evento `InstalacaoAgendada` é ouvido pelo `Modules/Whatsapp`
(UC-CVINST-08..10). A tela não mostra nem controla o aviso. Até essa data ele constava aqui como fora desta versão.
