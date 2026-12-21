# Esquemas XSD da DPS — NFS-e Nacional v1.02 (NT SE/CGNFS-e 009)

Cópia de 6 arquivos do pacote oficial **"Esquemas XSD Produção Restrita 20261208"**,
página Produção Restrita do Portal da NFS-e:
`https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/producao-restrita/esquemas-xsd-producao-restrita-20261208.zip/@@download/file`
(HTTP 200, 40.174 bytes, sha256 do zip
`1674752917cda3f7d7ba318c4550e2dd9a1c5af93009680f24f42616db4529e3`, baixado em
2026-12-20 com autorização do [W], pasta `1.02/`).

São só os que a DPS e o pedido de cancelamento usam: o `DPS_v1.02.xsd` inclui o
`tiposComplexos`, que inclui o `tiposSimples`; o `pedRegEvento_v1.02.xsd` inclui o
`tiposEventos`, que inclui o `tiposComplexos`; todos importam o `xmldsig-core-schema`.
Ficaram de fora `CNC_v1.00`, `tiposCnc_v1.02`, `NFSe_v1.02` e `evento_v1.02` (não são
gerados pelo emissor).

Única mudança: fim de linha CRLF → LF (o repositório exige LF, `.gitattributes`). Os
arquivos começam com BOM UTF-8, como no pacote.

| arquivo | sha256 (LF, versionado) | sha256 no pacote (CRLF) |
|---|---|---|
| `DPS_v1.02.xsd` | `16a8008c94f6b53819d4df7b133aa1f536c34f39be1ddf43a68928ea3f02d757` | `9a63a03fc220eb1859075354fd32e7acd96c0903ee905c5dd0ca928074c25a07` |
| `pedRegEvento_v1.02.xsd` | `6acd7e4c7a713699a7ebb44bfd1dcd94ab406a8163f9838f4fc1af67d7db7474` | `4577cd8b7ecfa97cf7feb48b34be9c03c67732895768528cc7d7833f37357a03` |
| `tiposComplexos_v1.02.xsd` | `32c5015a7bee057f63bd66e7570195927b881455bb6344556e2d4c4b5dba281c` | `e54883863f2add2dd7e14586cfc56519e2a79422e0d8bca113e962b921effe77` |
| `tiposEventos_v1.02.xsd` | `e0ca3f1623d541b42141f926b118d7558395e8c3f5b1e63747c56b3faf4cb41b` | `4e9ddebf9b88fc1841bda6658d8fce74a86041609372eb73b2add73bfc20faf0` |
| `tiposSimples_v1.02.xsd` | `e32df7b0156e1a4a2604301f58bb4c56f05b67e38723b469685e0f9e60d6577f` | `62b3de90b9678a587b00da737866399157c11368e3a673686d6ea65f275b9a6a` |
| `xmldsig-core-schema.xsd` | `bf43998b2df1fedd9ed7d6914f91ab4d34958e8730c3b500cbe0b21e60335f11` | `8c9792a056aedcadfc95bf16f2d7448a35da40df71533e20aea37d0329980c48` |

## Quando vale

`DpsXml::versaoDoAmbiente()`: homologação (Produção Restrita) = 1.02, porque a restrita só
aceita `versao="1.02"` (`TVerNFSe` = `1\.02`). Produção segue 1.01 (a Produção opera 1.01 e
1.02 em endpoints paralelos — gov.br/nfse, "Documentação atual", 18/12/2026) até a decisão de
migrar.

## O que muda na DPS em relação à 1.01

- `finNFSe` (obrigatório, `0` = regular) entra no `infDPS` depois de `tpEmit`/`cMotivoEmisTI`.
- `indDest` (obrigatório, `0` = o destinatário é o tomador) entra no `infDPS` depois de `toma`.
- Os dois saem do grupo `IBSCBS`; lá `cIndOp` e `indFinal` passam a opcionais.
- `cServ`: `xDescServ` vai para o fim (depois de `cNBS`/`cIntContrib`).
- Chave da NFS-e (`TSChaveNFSe`) e `Id` do pedido de evento aceitam letras (CNPJ alfanumérico).
- `TSSerieDPS` corrigido no próprio esquema (sem o `^`/`$` literal da 1.01).

Quem usa: `NfseDpsXmlTest`, `NfseAtendimentoDomiciliarTest` e `NfseEventoCancelamentoTest`
validam contra a pasta da versão que o próprio XML declara.

Atualizar: baixar o pacote novo, copiar os 6 arquivos, converter para LF, refazer os hashes.
