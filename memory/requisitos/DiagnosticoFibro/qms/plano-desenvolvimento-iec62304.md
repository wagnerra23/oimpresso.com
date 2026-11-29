# Plano de desenvolvimento IEC 62304 — ponto de entrada

> Documento do sistema de qualidade · ponto de entrada com o nome fixado pela US-DFIB-001 · dono: [W] ·
> fonte: ADR 0458 (D11, D14.1).

O plano está em [02-plano-de-desenvolvimento.md](02-plano-de-desenvolvimento.md). Este arquivo não
repete o conteúdo: existe para o nome pedido pela US-DFIB-001 apontar para o documento único, sem
uma segunda cópia que possa divergir.

## O que o plano fixa

- **Classe de segurança de software: B**, com **A como alternativa** (o médico revisa toda saída, com a
  conta à vista). A escolha final é da consultoria — [a conferir com a consultoria]. Argumentos dos
  dois lados: [02 §2](02-plano-de-desenvolvimento.md).
- Escopo (núcleo regulado `Core/` + `Resources/js/Regulado/`), ciclo de vida ligado ao processo do repo
  e fluxo de uma mudança: [02 §1 e §3](02-plano-de-desenvolvimento.md).
- Mudanças no núcleo seguem o [envelope de mudanças](06-envelope-de-mudancas.md) e geram um registro em
  [`mudancas/`](mudancas/).
