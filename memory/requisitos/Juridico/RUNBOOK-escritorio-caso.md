# RUNBOOK — Caso do escritório (`Juridico/EscritorioCaso`)

> Tela nativa Inertia do modo escritório (AdvPerícia, lote J2, [ADR 0468](../../decisions/0468-advpericia-juridico-para-escritorios-emenda-0461.md)).
> Não migra de Blade: este RUNBOOK é o plano F1 que o processo MWART ([ADR 0104](../../decisions/0104-processo-mwart-canonico-unico-caminho.md))
> pede antes de mexer na Page. Charter: [`EscritorioCaso.charter.md`](../../../resources/js/Pages/Juridico/EscritorioCaso.charter.md) ·
> casos: [`EscritorioCaso.casos.md`](../../../resources/js/Pages/Juridico/EscritorioCaso.casos.md) ·
> protótipo: [`advpericia/Caso.dc.html`](../../../prototipo-ui/cowork/Wagner/prototipos/advpericia/Caso.dc.html).

## 0. Estado final esperado

| Verificação | Como conferir |
|---|---|
| Abre só caso do escritório da empresa da sessão | `JuridicoEscritorioContratoTest` (UC-ESCAS-01): outra empresa ou caso da associação → 404 |
| Seis abas, uma por parte do caso | UC-ESCAS-00 |
| Encerrar pede o resultado e não apaga nada | `EncerramentoContratoTest` UC-ESCAS-09 |
| Exportar entrega o caso completo em ZIP | `EncerramentoContratoTest` UC-ESCAS-10 |
| Em só leitura (assinatura vencida), lê e exporta; não grava | `GestaoContratoTest` UC-ESCPLA-03 |

## 1. Objetivo

Reunir num lugar só o que o caso do escritório precisa para a perícia: provas, matriz prova × quesito, lacunas, linha do tempo,
dossiê, e o encerramento com exportação. Público: advogado do escritório (`juridico.access` + pacote `juridico_escritorio`).
Layout: `AppShellV2` + `PageHeader` + `PageHeaderTabs` (PT-03 Detalhe).

## 2. Pré-condições

- Pacote `juridico_escritorio` na assinatura da empresa (Superadmin), ou assinatura do escritório vencida (só leitura, US-JURIDICO-020).
- Permissão `juridico.access` e perfil OAB ativo (`jr_advogados`).
- Rotas do grupo `juridico.escritorio.*` (`Modules/Juridico/Routes/escritorio/*.php`, carregadas pelo `RouteServiceProvider` do módulo com `JuridicoLiberado:escritorio`).
- Migrations do lote J2 aplicadas (`jr_provas.sha256`, `jr_dossies`, `jr_sugestoes_matriz`).

## 3. Passo a passo (por onda)

1. **Controller** — `EscritorioController::show` monta `caso`, `abas`, `aba` e os dados da aba pedida em `?aba=`. Props caras vão em `Inertia::defer` (o `painel`).
2. **Abas** — `PageHeaderTabs` com `ghosts` montados de `abas`; cada aba é um link `?aba=<chave>` (visita Inertia).
3. **Conteúdo por aba** — cada onda troca só o componente da sua aba (`_components/ProvasDoCaso`, `MatrizDoCaso`, `LacunasDoCaso`, `AcoesDoCaso`).
4. **Encerrar e exportar (US-JURIDICO-021)** — `_components/EncerramentoDoCaso.tsx`: `ExportarCaso` no `actions` do `PageHeader`
   (link `GET /juridico/escritorio/casos/{id}/exportar`, download comum, não visita Inertia) e `SecaoEncerramento` na aba Visão geral
   (`POST /juridico/escritorio/casos/{id}/encerrar` com `resultado`). O controller manda `caso.encerrado` e `resultados`.
5. **Teste** — todo caso novo entra no `.casos.md` com um teste que o cite, na lane Verticais.

## 4. Tokens CSS

Só tokens do DS (`text-muted-foreground`, `text-destructive`, variantes de `Button`/`Badge`). Nada de cor literal; cartões via `SecaoJuridica` (`AcoesDoCaso`).

## 5. Estados visuais

| Estado | Comportamento |
|---|---|
| Carregando | `Deferred` do painel mostra "Carregando o resumo do caso…" |
| Vazio | Aba sem dado mostra `EmptyState` com a próxima ação, sem número inventado |
| Erro de formulário | `ErroJuridico` abaixo do campo (ex.: resultado ausente ao encerrar) |
| Encerrado | `SecaoEncerramento` troca o formulário pela frase "Caso encerrado. Nada foi apagado…"; o botão Exportar continua |
| Só leitura | Qualquer gravação volta à tela com o aviso no flash (`JuridicoLiberado`) |
| Desabilitado | "Encerrar caso" desabilitado sem resultado escolhido ou durante o envio |

## 6. Responsividade

Cabe em 1280px sem rolagem horizontal; abas visíveis (`maxVisible = abas.length`). Abaixo de MD a seção de encerrar quebra em linhas (`Inline wrap`).

## 7. Atalhos

Nenhum atalho próprio. Navegação por teclado padrão dos componentes do DS (Tab, Enter, setas no `Select`).

## 8. Component contract

```ts
interface Caso { id: number; cliente: string; beneficio: string; situacao: string; encerrado: boolean }
interface Props {
  aviso: string;
  caso: Caso;
  abas: { chave: string; rotulo: string }[];
  aba: string;
  resultados: { value: string; label: string }[];
  painel?: Painel; // deferido
  // demais props por aba: ver EscritorioCaso.tsx
}
```

## 9. DoD

- [ ] Caso de outra empresa ou da associação → 404 (teste 98 × 99)
- [ ] Toda ação que grava fica no registro de acesso (`jr_acessos`)
- [ ] Encerrar não apaga nem marca para descarte (decisão [W] 2026-12-08)
- [ ] Exportar funciona em só leitura
- [ ] Novo caso de uso no `.casos.md` com teste que o cite
- [ ] `tsc` sem erro novo no arquivo; `casos-coverage-guard` sem violação nova
- [ ] Smoke em produção depois do deploy (screenshot), por quem tiver acesso

## 10. Pegadinhas

- O download do ZIP é `<a href>` comum: visita Inertia num arquivo binário quebra a navegação.
- `Select` do Radix não aceita `value=""` em item: filtrar opções vazias antes do `.map` (§5 2026-06-29).
- Encerrar é escrita: em só leitura volta com o aviso; exportar é GET e passa.
- Rotas do escritório só existem dentro do grupo do `RouteServiceProvider`; nome `juridico.escritorio.casos.*`.
- O resultado do caso usa a mesma lista da associação (`juridico.resultados_caso`, US-JURIDICO-008); reabrir o caso limpa o resultado (`Caso::saving`).

## 11. ADR de origem

- [ADR 0468](../../decisions/0468-advpericia-juridico-para-escritorios-emenda-0461.md) — AdvPerícia, modo escritório
- [ADR 0104](../../decisions/0104-processo-mwart-canonico-unico-caminho.md) — processo MWART (este RUNBOOK é o F1)
- [ADR 0358](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md) — testes no tenant 98 × 99

Última atualização: 2026-12-08.
