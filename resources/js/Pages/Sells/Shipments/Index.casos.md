---
id: resources-js-pages-sells-shipments-index-casos
casos: Remessas · /shipments
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a fila de entrega reflete o que está gravado na venda — isso não muda quando a tela troca de Blade pra React.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "0 UC executado — trio nasce neste PR; veredito pendente da lane PHP / Pest (Sells · MySQL)"
---

# Casos de Uso & Aceite — Remessas

> **Fonte:** UC-REM-01..04 vêm do texto revisado em
> `prototipo-ui/cowork/Wagner/cowork-inbox/venda-menu/Remessas.casos.md` (Cowork, 2026-08-22).
> UC-REM-05..07 nascem nesta thread pra defender o que a migração pode quebrar
> (isolamento entre empresas, permissão e o caminho Inertia).
>
> **Teste:** `tests/Feature/Sells/SellsShipmentsContratoTest.php` — tenant 98 × 99
> (`seededSupportClientTenant()`), `DatabaseTransactions`. Nunca biz=4.
>
> ⚖️ **Lane:** `PHP / Pest (Sells · MySQL)` — [`.github/workflows/sells-pest.yml`](../../../../../.github/workflows/sells-pest.yml).
>
> **Status:** ✅ passa (manifesto G-7) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

## UC-REM-01 · Mudar o status salva na venda `[must]`
- **Persona:** quem monta o romaneio.
- **Aceite:** Dado uma remessa "Pedido", quando mudo pra "Enviado" e salvo, então a linha reflete e o aviso nomeia o novo status.
- **Teste:** `SellsShipmentsContratoTest` — `UC-REM-01 salvar pelo endpoint existente grava o novo status na própria venda` (o `PUT /sells/update-shipping/{id}` grava `shipped` na transação; o drawer lê o mesmo dado de volta em `GET /sells/edit-shipping/{id}`). O texto do aviso é do front e não tem teste de render.
- **Regressão que defende:** drawer salvando por outro caminho, ou criando registro novo em vez de atualizar a venda.
- **Status: 🧪**

## UC-REM-02 · Filtro por entregador `[must]`
- **Persona:** o entregador conferindo a própria fila.
- **Aceite:** Dado filtro por entregador, então só as remessas dele restam.
- **Teste:** `SellsShipmentsContratoTest` — `UC-REM-02 filtro por entregador deixa só as remessas dele` (`GET /sells?only_shipments=true&delivery_person=X`, a mesma fonte do Blade).
- **Regressão que defende:** filtro ignorado pela fonte de dados.
- **Status: 🧪**

## UC-REM-03 · Célula sem dado mostra "—"
- **Persona:** quem lê a fila.
- **Aceite:** Dado uma venda sem rastreio (no legado, o dado de envio fica em "Detalhes de envio"), então a coluna mostra "—", nunca vazio mudo.
- **Teste:** `SellsShipmentsContratoTest` — `UC-REM-03 a tela troca célula vazia por travessão` (estrutural: a função de célula do `.tsx`).
- **Regressão que defende:** coluna em branco que parece dado faltando por erro.
- **Status: 🧪**

## UC-REM-04 · Romaneio sem valores
- **Persona:** quem monta o romaneio.
- **Aceite:** Dado clique em "Imprimir romaneio", então sai a folha sem valores.
- **Teste:** `SellsShipmentsContratoTest` — `UC-REM-04 imprimir romaneio usa o modo packing_slip` (estrutural: a tela chama `printSaleReceipt` no modo `packing_slip`, que vira `?package_slip=true`).
- **Regressão que defende:** romaneio saindo como fatura com preço.
- **Status: 🧪**

## UC-REM-05 · Remessa de outra empresa não abre nem salva `[T0]` `[must]`
- **Persona:** qualquer operador — nunca vê nem altera a venda de outra empresa.
- **Aceite:** Dado uma venda do business 99 · Quando o usuário do 98 pede `GET /sells/edit-shipping/{id}` ou `PUT /sells/update-shipping/{id}` · Então não recebe os dados e o status da venda do 99 não muda.
- **Teste:** `SellsShipmentsContratoTest` — `UC-REM-05 [T0] remessa de outro business não abre nem muda`.
- **Regressão que defende:** endpoint de remessa perdendo o `where business_id` (ADR 0093).
- **Status: 🧪**

## UC-REM-06 · Sem permissão de remessa, sem tela `[must]`
- **Persona:** usuário sem `access_shipping`, `access_own_shipping` nem `access_commission_agent_shipping`.
- **Aceite:** Dado esse usuário · Quando abre `/shipments` pelo Inertia ou o drawer pede a remessa · Então recebe 403.
- **Teste:** `SellsShipmentsContratoTest` — `UC-REM-06 sem permissão de remessa a tela e o drawer devolvem 403`.
- **Regressão que defende:** tela nova sem a checagem que o Blade tinha.
- **Status: 🧪**

## UC-REM-07 · O browser recebe a tela React
- **Persona:** quem navega dentro do shell novo.
- **Aceite:** Dado uma requisição com `X-Inertia` e `X-Requested-With` (o que o cliente Inertia manda) · Quando abre `/shipments` · Então o componente é `Sells/Shipments/Index` com status de envio, filtros e as URLs dos endpoints, todas de rotas que existem (a de busca de cliente é a do UC-REM-08); sem `X-Inertia` segue o Blade.
- **Teste:** `SellsShipmentsContratoTest` — `UC-REM-07 Inertia renderiza Sells/Shipments/Index e o Blade segue como fallback`.
- **Regressão que defende:** o `ajax()` engolindo a requisição Inertia, ou a tela apontando pra rota inexistente.
- **Status: 🧪**

## UC-REM-08 · Filtro Cliente busca no servidor, sem travar a tela `[T0]` `[must]`
- **Persona:** quem monta o romaneio e procura as remessas de um cliente.
- **Aceite:** Dado a empresa com milhares de clientes · Quando abre Remessas · Então a tela não recebe a lista de clientes e não trava · Quando digita ao menos 2 letras no filtro Cliente · Então vê até 20 clientes ativos **da própria empresa** cujo nome, nome da empresa ou código casa cada palavra, só com id e nome · Quando escolhe um · Então a lista filtra por ele, e "Todos" limpa o filtro · Sem permissão de remessa, a busca devolve 403.
- **Teste:** `SellsShipmentsContratoTest` — `UC-REM-08 [T0] a busca do filtro Cliente traz só id e nome dos clientes ativos da própria empresa` e `UC-REM-08 a busca pede 2 letras, devolve no máximo 20 e exige a permissão da tela` (o `UC-REM-07` confere que `filters.customers` não vai mais para a tela). Front: `tests/js/sells-remessas-filtro-cliente.test.tsx` (não busca antes de 2 letras; digitar busca em `/shipments/clientes?q=`; escolher entrega id e nome; "Todos" limpa).
- **Regressão que defende:** a lista inteira voltando para o Select (em produção, 2026-12-18: 12.880 clientes e 19,7 s de thread presa ao abrir a aba) e a busca vazando cliente de outra empresa.
- **Status: 🧪**

## UC-REM-09 · Mudar só a situação não apaga nada `[V0]` `[must]`
- **Persona:** quem dá baixa na entrega com pressa.
- **Aceite:** Dado uma remessa com endereço, entregador, observações, campos próprios e anexo · Quando mudo só a situação e salvo · Então só a situação muda e o anexo continua · E o campo próprio que a empresa marcou como obrigatório é obrigatório aqui também · E o entregador que saiu da empresa aparece como está, em vez de parecer vazio.
- **Teste:** `SellsShipmentsContratoTest` (compara todas as colunas da venda antes e depois) e `tests/js/sells-remessas-editar.test.tsx` (a gaveta manda só o que mudou).
- **Regressão que defende:** a gaveta regravando todos os campos com o que leu ao abrir, por cima do que outra pessoa salvou nesse meio tempo.
- **Status: 🧪**

## UC-REM-10 · A linha abre a venda certa e mostra a hora gravada `[must]`
- **Aceite:** Dado uma venda feita às 21:40 · Quando abro Remessas · Então a linha mostra 21:40 · E "Editar remessa", "Ver venda" e as impressões abrem aquela venda.
- **Teste:** `SellsShipmentsContratoTest` (o id e a hora vão na linha) e `tests/js/sells-remessas-editar.test.tsx`.
- **Regressão que defende:** o servidor tira o id do JSON da lista, e a tela pedia a venda "NaN"; a hora vinha somada de 3 horas.
- **Status: 🧪**

## UC-REM-11 · Anexos e histórico na gaveta
- **Aceite:** Dado uma remessa com comprovante e mudanças anteriores · Quando abro a gaveta · Então vejo os anexos, com quem enviou, e o histórico com quem mudou, quando, de qual para qual situação e a observação, só desta venda.
- **Teste:** `SellsShipmentsContratoTest` e `tests/js/sells-remessas-editar.test.tsx`.
- **Status: 🧪**

## UC-REM-12 · Anexar comprovante, só na própria empresa `[T0]`
- **Aceite:** Dado uma remessa minha · Quando anexo um arquivo · Então ele aparece na lista · Dado a remessa de outra empresa · Então nada é gravado · E arquivo recusado ou acima de 5 MB é avisado, em vez de sumir.
- **Teste:** `SellsShipmentsContratoTest` e `tests/js/sells-remessas-editar.test.tsx`.
- **Status: 🧪**

## UC-REM-13 · Período, atendente e parcial vencido
- **Aceite:** Dado período pronto, duas datas ou uma só, então a lista filtra pelo dia da empresa · Dado o módulo de atendentes ligado, então há filtro e coluna de atendente · E a venda parcial com prazo passado aparece como "Parcial vencido".
- **Teste:** `SellsShipmentsContratoTest` e `tests/js/sells-remessas-editar.test.tsx`.
- **Status: 🧪**

## UC-REM-14 · A tela nova liga por empresa, e nasce desligada `[must]`
- **Aceite:** Dado nenhuma regra na flag `useV2VendasRemessas`, então nada muda: a empresa 1 segue na tela nova e as outras na antiga · Dado a flag ligada numa empresa, então só ela abre a nova, e a Lista do POS não vai junto · `?classico=1` abre a antiga.
- **Teste:** `tests/Feature/Mwart/MwartPortaGrowthbookTest.php`; o que cada endereço abre, em `tests/Feature/Sells/VendasMwartCutoverTest.php`.
- **Status: 🧪**

## Trilha do tempo
- 2026-10-01 · [CL] trio nasce na thread 02 do playbook venda-menu (charter + casos + teste juntos). Refs: ADR 0104 · ADR 0264 G-1/G-2.
- 2026-11-24 · [CL] revalidação G-6: a tela ganhou a barra de abas do módulo Vendas (`Pages/Sells/_components/AbasVendas.tsx`, slot `below` do `PageHeader`). Nenhum UC desta tela descreve o cabeçalho nem a navegação entre telas, então nenhum muda. Prova da barra: `tests/js/sells-abas-modulo.test.tsx`.
- 2026-12-11 · [L+C] revalidação G-6: o cabeçalho saiu de dentro do `p-6` do corpo (tinha recuo dobrado e a linha de baixo não ia de ponta a ponta), como nas outras telas de Vendas. Só espaçamento; nenhum UC muda.
- 2026-12-11 · [L+C] revalidação G-6: o botão ⋮ das ações da linha passou a ser o `BotaoAcoesLinha` (`_components/BotaoAcoesLinha.tsx`), com a anatomia do de Todas as vendas: 22px, com borda, ícone ⋮. Antes era um ghost de 36px sem borda e com o ⋯ deitado. O menu e o que ele faz não mudam; nenhum UC muda. Prova: `tests/js/sells-botao-acoes-linha.test.tsx`.
- 2026-12-11 · [L+C] revalidação G-6: o cabeçalho da tabela ganhou a faixa `--bg-2` do protótipo (`prototipo-ui/cowork/Wagner/styles.css`, `.vd-aplus-table thead th`), a mesma nas 9 telas de Vendas; antes era da cor das linhas. Só cor de fundo; nenhum UC muda.
- 2026-12-18 · [L+C] revalidação G-6: o filtro Cliente deixou de ser um Select com a lista inteira de clientes (travava a tela ao abrir a aba) e passou a buscar no servidor (`_components/FiltroCliente.tsx` + `GET /shipments/clientes`). Nasce o UC-REM-08; o aceite do UC-REM-07 passa a citar a rota de busca. Os demais UCs não mudam.
- 2026-12-25 · [W+C] a tela ganhou anexos, histórico, atendente, períodos prontos, recibo e nota de entrega, e a gaveta passou a gravar só o que mudou (UC-REM-09..13); a flag por empresa é o UC-REM-14. No celular, cada entrega vira um cartão. No UC-REM-04 mudou só a forma do código que o teste lê. Os demais UCs não mudam.

## UC-REM-15 · O nome aparece como foi escrito `[must]`
- **Aceite:** Dado o cliente "D'Ávila & Filhos", ou local, entregador, detalhe e situação com &, aspas ou apóstrofo, quando abro a lista, então leio o nome como foi escrito, sem código no meio.
- **Medido antes da correção (2026-12-25):** só o texto com marcação era convertido; o resto saía como "D&amp;#039;Ávila &amp;amp; Filhos".
- **Teste:** `tests/js/sells-remessas-editar.test.tsx`.
- **Status: 🧪**
