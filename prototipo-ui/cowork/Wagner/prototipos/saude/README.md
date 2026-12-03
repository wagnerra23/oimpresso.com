# Saúde — protótipo (canvas "Navegação SAÚDE — proposta")

Os **7 dossiês** no padrão da tela "Dossiê do paciente" do VivaFibro, desenhados no Artefato de design
(`https://claude.ai/artifact/EoRavxWfeUpTZFMqeAv9MB`) e copiados para o git em 2026-12-02, da versão
`1796246302-d3b0` do Artefato. Nota da revisão em grade: 9,8.

A partir daqui a fonte é esta pasta ([ADR 0438](../../../../../memory/decisions/0438-artefato-substitui-cowork-como-superficie-do-prototipo.md) D1).

## Arquivos

- `Dossie.dc.html` — o componente único; o prop `perfil` escolhe a visão: `paciente` (a equipe inteira), `medicina`,
  `psicologia`, `nutricao`, `ef` (educação física), `to` (terapia ocupacional) e `ss` (serviço social).
- `Dossie<Profissão>.dc.html` — cada visão com a barra lateral proposta (`Sidebar.dc.html`, modo `proposta`).
- A Fisioterapia usa o mesmo molde; as telas próprias dela estão em `../fisio/`.

## Sincronização de 2026-12-03 (revisão de navegação e usabilidade)

A pasta passa a espelhar o canvas inteiro (páginas Telas, Impressão, Empresa completa · AGFESC, Associação e
Plataforma), não só os 7 dossiês. Na revisão:

- **`Abas.dc.html` novo** — o componente de abas que 28 telas (Associação, Captação, Plataforma) importam e que faltava;
  sem ele a faixa de abas saía vazia. Aba sem tela desenhada aparece esmaecida, sem link.
- **`Sidebar.dc.html`** — os itens de SAÚDE e do grupo Associação abrem as telas no modo Play (antes eram `#`).
- **`Fisio.dc.html`** — sai do tema escuro solto para os tokens do DS (`.cockpit`), com caminho clicável.
- Os caminhos de `support.js` e do DS apontam para `../../../../design-system/`, como em `../advpericia/`.
- O quadro "O que já foi aplicado" (`Status.dc.html`) fica só no Artefato: é relatório datado, não tela.

## O que cobre

US-ASSOC-023 (dossiê de cada profissão). Mesmo esqueleto do dossiê do paciente da associação (US-ASSOC-020):
cabeçalho com etiquetas e quem vê, abas, faixa "para que serve", bloco largo (agenda, gráfico com a piora em
vermelho, registro rápido com os campos da profissão), trilha de etapas e duas colunas de linhas com selo.

## Leitura obrigatória antes de implementar

- Todos os nomes, datas e números são de exemplo; `[MÉDICO]`, `[PSICÓLOGO]` etc. são placeholders.
- O bloco "O paciente como um todo · IA" (perfis `paciente` e `medicina`) é **sugestão, não diagnóstico**: só vale
  depois que um médico avalia e assina. Entra em US própria, não na 023.
- O registro sigiloso de cada profissão continua no módulo dela (ADR 0461 D4); a linha de cuidado mostra só o
  que cada um liberou. A associação nunca vê estes dossiês.
