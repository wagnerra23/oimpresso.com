# Fiscal/Transporte — comparação com o protótipo

> Protótipo: `prototipo-ui/cowork/Wagner/fiscal-transporte.jsx` (`FxTransportePage` + `TxDrawer`).
> Tela: `resources/js/Pages/Fiscal/Transporte.tsx` + `_components/TransporteDrawer.tsx`. Fatia 1 (rascunho).
> Medição de computed style (design-diff) ainda não feita: a tela está atrás de flag e só abre com ela ligada.

| Vista do protótipo | Na tela | Veredito |
|---|---|---|
| Cabeçalho "MDF-e e CT-e" + crumb | igual, crumb termina em "rascunho" no lugar de "homologação" | diferente (de propósito: não há homologação ainda) |
| Botões "Emitir CT-e" · "Novo MDF-e" | "Novo CT-e" · "Novo MDF-e", só com `fiscal.nfe.acoes` | diferente (de propósito: o CT-e não é emitido nesta fatia) |
| Aviso "só em homologação" | "só em rascunho" | diferente (de propósito) |
| Ribbon de 4 números | os mesmos 4, contados dos rascunhos da empresa | igual na estrutura · não medida |
| Aviso "N notas fora do município sem MDF-e" + "Montar MDF-e com elas" | igual, lista NF-e pelo número | igual na estrutura · não medida |
| Chips MDF-e · CT-e com contagem | igual | igual na estrutura · não medida |
| Tabela MDF-e (7 colunas, com ações) | 6 colunas, sem a coluna de ações | diferente (de propósito: Encerrar/DAMDFE/Cancelar são da emissão) |
| Tabela CT-e (5 colunas, com ações) | 4 colunas, sem ações | diferente (de propósito) |
| Gaveta Novo MDF-e: notas com peso por nota | notas sem peso; peso bruto digitado; CPF do condutor a mais | diferente (a NF-e não guarda peso; o CPF é exigido pelo leiaute) |
| Gaveta: "Transmitir em homologação" | "Salvar rascunho" | diferente (de propósito) |
| Gaveta Emitir CT-e: Partes · Carga | igual, com municípios de início e fim a mais | diferente (exigidos pelo leiaute do CT-e) |
