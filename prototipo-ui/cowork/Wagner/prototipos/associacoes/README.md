# Associações — protótipo (canvas VivaFibro · Tela do paciente)

Tela **Dossiê do paciente** desenhada no Artefato de design
(`https://claude.ai/artifact/LbXpqtFSxhBeDHF1PBPVHf`). Copiada para o git em 2026-12-02,
da versão `1796214548-0a51` do Artefato (`project/Main.dc.html` → `DossiePaciente.dc.html`).

A partir daqui a fonte é esta pasta ([ADR 0438](../../../../../memory/decisions/0438-artefato-substitui-cowork-como-superficie-do-prototipo.md) D1).
Mudança de tela entra por PR aqui; o Artefato é republicado a partir destes arquivos, nunca o contrário.

## O que a tela cobre

US-ASSOC-015 (dossiê e acesso em duas camadas), US-ASSOC-016 (atendimentos) e US-ASSOC-017
(aposentadoria pela LC 142/2013), na ordem de prioridade decidida por [W] em 2026-12-02:
atendimentos → caminho até o reconhecimento como PcD → carteirinha e direitos → aposentadoria →
documentos faltando.

## Leitura obrigatória antes de implementar

- **Os blocos clínicos aparecem abertos no protótipo** (CID, dor de 0 a 10, laudo). Esse é o
  estado **com** aceite do associado. Sem aceite, a associação vê só presença, etapas, direitos
  e documentos, e os blocos clínicos nascem fechados com "Pedir autorização ao associado"
  (decisão [W] 2026-12-02 · ADR 0463 D6 · ADR 0461 · ADR 0459).
- Todos os nomes, datas e números são de exemplo. A data da próxima perícia é placeholder.
