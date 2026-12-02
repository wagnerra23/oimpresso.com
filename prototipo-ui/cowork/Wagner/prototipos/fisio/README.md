# Fisio — protótipo (canvas Prescreve Pro)

Telas do módulo Fisio desenhadas no Artefato de design **Prescreve Pro**
(`https://claude.ai/artifact/2qtFppKCQKgwGpPDtW2C5N`). Copiadas para o git em 2026-11-04,
da versão `1793811641-3c35` do Artefato: os 40 `project/*.dc.html` e o `canvas.json`.

A partir daqui a fonte é esta pasta ([ADR 0438](../../../../../memory/decisions/0438-artefato-substitui-cowork-como-superficie-do-prototipo.md) D1).
Mudança de tela entra por PR aqui; o Artefato é republicado a partir destes arquivos, nunca o contrário.

## O que mudou na cópia

Só o runtime. Os arquivos do Artefato carregam `./support.js`; aqui apontam para
`../../../../design-system/support.js`, porque o `cowork-ssot-guard` não aceita uma segunda cópia
do mesmo arquivo. O resto é byte a byte o que estava no Artefato.

## Para ver

Sirva `prototipo-ui/` (não esta pasta, senão o `support.js` não resolve) e abra
`cowork/Wagner/prototipos/fisio/Main.dc.html`. Exemplo:
`python -m http.server 5598 --directory prototipo-ui`.

## Telas

| Clínica | Paciente (celular) |
|---|---|
| Main (Painel), Agenda, Avaliacao, Evolucao, EvolucaoDitada, Prescricao, Contraindicacao, Biblioteca, BuscaBiblioteca, Protocolos, Questionarios, Laudo, LaudoBiopsicossocial, Teleconsulta, Financeiro, FiscalFila, Planos, Onboarding, PacienteNovo, CameraLiberacao, ConfigAgendamentoOnline, ConfigWhatsApp, Pesquisa (2026-11-11, etapa 07) | PacienteAcesso, PacienteHoje, PacienteCheckin, PacienteCrise, PacienteNota, PacienteJornada, PacienteProgresso, PacienteConsultas, PacienteAgendar, PacienteAgendaConfirmar, PacienteConfirmarLink, PacienteSerieConfirmar, PacienteQuestionario, PacientePreAnamnese, PacienteCamera, PacienteCameraPreparo, PacienteCameraClasse2, PacienteConfig, PacienteInstalar |

`ComparativoAgendamento` é pesquisa de mercado, não tela.

## Charters que esperavam esta pasta

Os charters do Fisio declaram `related_prototype: n/a` porque o canvas não estava no repo.
Ligá-los a estes arquivos é um passo separado:

- `Painel.charter.md` → `Main.dc.html`
- `Biblioteca/Index.charter.md` → `Biblioteca.dc.html`
- `Public/Portal.charter.md` → `PacienteAcesso`, `PacienteHoje`, `PacienteCheckin`, `PacienteCrise`, `PacienteNota`

## Telas geradas no git depois da cópia

- `LaudoBiopsicossocial.dc.html` (2026-11-11, US-FISIO-060): cartão do laudo biopsicossocial na ficha do paciente, campo por campo do modelo da SES-SC (Deliberação 500/CIB/2026). Não veio do Artefato: o Code desenhou ancorado no DS porque faltava fonte visual (ADR 0282 §0.1). O PDF desse laudo segue o padrão do `Laudo.dc.html`.
- `ExamesReceitas.dc.html` (2026-11-11, US-FISIO-063): cartão "Exames e receitas" na ficha do paciente — anexar foto ou PDF com tipo, data e observação; envio do portal pendente de conferência; conferência da transcrição sugerida pela IA campo a campo (a IA só copia, não interpreta — ADR 0437 §5); lista de documentos (tirar da lista pede motivo, o arquivo fica); medicamentos em uso estruturados. Gerado pelo Code ancorado no cartão do laudo (ADR 0282 §0.1).
- `DocumentosClinica.dc.html` (2026-12-01, US-FISIO-085..090, lote G): cartão "Documentos da clínica" na aba Documentos da ficha — tipo do documento, texto do modelo da clínica, campos do tipo (receituário com categoria, item e uso), CREFITO, emitir; lista com Reimprimir e Enviar pelo WhatsApp; "Modelos da clínica" recolhido — e a tela da Recepção (busca por nome, só data e horário das sessões, declarações emitidas). Gerado pelo Code ancorado no `ExamesReceitas.dc.html` (ADR 0282 §0.1).
- `PacienteEnviarExame.dc.html` (2026-11-11, US-FISIO-063): portal do paciente — consentimento próprio antes do primeiro envio, tipo do documento, foto ou PDF e recado. Chega à clínica como pendente.
- `PacienteConfirmarLink.dc.html` (2026-11-23, US-FISIO-017): página de um toque do link da mensagem de confirmação da consulta — Confirmo, Preciso remarcar, Não vou poder ir, e os estados confirmado, desmarcado, fora do prazo e "voltou depois". Desenhada depois da tela, ancorada no `Button` do DS (14 px, raio 6) e medida contra a produção (`memory/requisitos/Fisio/Public-Confirmacao-visual-comparison.md`).
