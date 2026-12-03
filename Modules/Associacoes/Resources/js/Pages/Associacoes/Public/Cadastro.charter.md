---
id: modules-associacoes-pages-associacoes-public-cadastro-charter
page: /associacoes/entrar/{codigo}
component: Modules/Associacoes/Resources/js/Pages/Associacoes/Public/Cadastro.tsx
related_prototype: n/a (herda PT-02 Form-Drawer; segue o Padrão de Tela)
related_us: [US-ASSOC-034]
owner: wagner
status: draft
last_validated: "2026-12-03"
parent_module: Associacoes
related_adrs: [93, 478]
alcance:
  rota: /associacoes/entrar/{codigo}
  rota_nome: associacoes.entrar.show
  permission: n/a (pública, sem login — o código é da associação; a empresa vem da linha do código)
  pacote: associacoes_module (AssociacoesAcesso::pacoteAtivo() na empresa do código, em CadastroPeloLink::associacaoDoCodigo — rota pública, sem o middleware AssociacoesLiberado)
tier: B
charter_version: 2
---

# Page Charter — /associacoes/entrar/{codigo} (cadastro em 30 segundos)

> E1-01/E1-02 · ADR 0478. Casos: [`Cadastro.casos.md`](Cadastro.casos.md). Abre pelo link ou pelo QR do cartaz da associação.

## Mission

A pessoa aponta o celular para o QR da associação e, em 30 segundos, chega ao "Recebemos": nome, celular, cidade e os aceites. A confirmação com o PIN chega no WhatsApp do número; confirmada, vira associada e recebe o acesso à área.

## Goals — Features (faz)

- Uma tela só, no celular, sem login: nome com sobrenome, celular com DDD, cidade e os aceites da config — UC-ACAD-01.
- Cadastrar com número novo não cria contato: grava o pedido pendente (nome, cidade e celular cifrados) e manda o link de confirmar + PIN para o número; contato, associada e aceites (canal `link`) nascem na confirmação com o PIN; 5 por hora por IP e 100 por dia por associação; a tela só diz "Recebemos" — UC-ACAD-02.
- Erro diz o que fazer, no campo, e nada é gravado — UC-ACAD-03.
- Código ruim, associação parada ou pacote desligado: o mesmo estado vazio; POST não cadastra — UC-ACAD-04.
- O POST só valida e enfileira (`ProcessarCadastroPeloLink`): a resposta, o status e o custo são idênticos para celular novo, ficha existente e associada antiga; o acesso vai ao WhatsApp da ficha; limite de 1 a cada 10 min e 3 por dia por número — UC-ACAD-05.
- Ficha que já existe e não é associada: nada muda antes da prova de posse; o WhatsApp da ficha recebe o link `/associacoes/confirmar/{token}` + PIN, e a associada e os aceites nascem só quando a dona confirma com o PIN (mesma tela, modo `confirmar`). O celular é comparado como número nacional (`CelularDoContato`) — UC-ACAD-06.

## Non-Goals — Features (NÃO faz)

- Não pede CPF, endereço nem documento: o resto vem depois, uma vez só, quando for preciso.
- Não cobra nem mostra preço.

## Anti-hooks

- ⛔ Nunca diz se o celular já é de alguém (UC-ACAD-05): a resposta (tela, props, status) é a mesma para celular novo, ficha existente e associada antiga.
- ⛔ Nunca mostra PIN nem link na tela de quem digitou: o acesso vai só pelo WhatsApp do número da ficha (prova de posse), e a conversa gravada guarda "PIN ••••". Sem canal, nada é emitido; a associação entrega pelo botão "Área".
- ⛔ Nunca cria associada nem grava aceite antes da confirmação com o PIN — nem para número novo; nunca completa a ficha de quem já existia.
- ⛔ Nunca promete cura nem fala de diagnóstico.
- ⛔ A empresa nunca vem da sessão nem do corpo: só da linha do código (Tier-0).

## Refs

- ADR 0478 · `Modules/Associacoes/Services/CadastroPeloLink.php` · `app/Services/Pessoa/CelularDoContato.php`
