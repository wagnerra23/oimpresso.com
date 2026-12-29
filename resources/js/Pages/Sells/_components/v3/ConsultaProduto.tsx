/**
 * ConsultaProduto — "Consultar produto… F3" do passo 2 da Nova venda.
 *
 * Porte de `ConsultaProduto` em `prototipo-ui/cowork/Wagner/venda-v3.jsx`: modal de 880px com
 * busca, filtro por categoria e uma tabela (SKU · Produto / serviço · Cód. EAN · Cód. fábrica ·
 * Categoria · Tipo · Unid. · Tabela · Estoque). Clicar na linha lança o item: abre o MESMO lançamento da busca
 * do passo 2 (`LancarItem`), que pede medidas e quantidade.
 *
 * Não busca nada sozinho: recebe a busca da Page. Gravando, é o `/products/list`
 * (`ProductUtil::filterProduct`) que a busca do passo 2 já usa, a partir de 2 letras ou de uma
 * categoria escolhida; sem gravar, é o catálogo da cena. Uma busca só, dois jeitos de ver o
 * resultado.
 *
 * Gravando, a categoria (UC-V426) e o código de fábrica (UC-V454) vêm da rota da V3. O código de
 * fábrica é o do item no fornecedor, guardado na entrada por XML; produto que nunca entrou por
 * nota mostra travessão. O EAN também mostra travessão: o cadastro não tem coluna própria para
 * ele, e escolher um campo personalizado seria inventar o dado (dívida no UC-V412).
 *
 * A janela é uma coluna em que só a tabela rola: o rodapé com "Fechar" fica sempre à vista
 * (UC-V456).
 *
 * Fica de fora o "Novo cadastro" do rodapé do protótipo: a nova venda não cadastra produto,
 * e botão que promete e não entrega é pior que botão ausente.
 *
 * TIER 0 — VALOR: a consulta não muda número. Mostra o preço que a busca já trouxe (o mesmo
 * da lista do passo 2) e devolve o produto ao lançamento, que calcula como antes.
 */
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { buscaPronta, type OpcaoDeCategoria } from './consulta-produto-dominio';
import type { ProdutoCatalogo } from './LancarItem';
import { brl, num } from './numeros';
import { Pill } from './primitivos';
import { useCockpit } from './cockpit-portal';

const COLUNAS = ['SKU', 'Produto / serviço', 'Cód. EAN', 'Cód. fábrica', 'Categoria', 'Tipo', 'Unid.', 'Tabela', 'Estoque'];
const A_DIREITA = new Set(['Tabela', 'Estoque']);
/** O Radix não aceita opção de valor vazio: "todas" tem um valor próprio. */
const TODAS = '__todas__';

export default function ConsultaProduto({
  aberta,
  onFechar,
  busca,
  onBuscaChange,
  categorias,
  categoria,
  onCategoriaChange,
  encontrados,
  buscando,
  temMais,
  remoto,
  onEscolher,
}: {
  aberta: boolean;
  onFechar: () => void;
  busca: string;
  onBuscaChange: (v: string) => void;
  /** Opções do filtro (UC-V455); vazio = a empresa não tem categoria e o filtro não aparece. */
  categorias: OpcaoDeCategoria[];
  /** Id da categoria escolhida; vazio = todas. */
  categoria: string;
  onCategoriaChange: (id: string) => void;
  encontrados: ProdutoCatalogo[];
  buscando: boolean;
  /** O cadastro tem mais produtos que os mostrados. */
  temMais: boolean;
  /** Gravando: a busca é no cadastro e só começa com 2 letras ou uma categoria. */
  remoto: boolean;
  onEscolher: (p: ProdutoCatalogo) => void;
}) {
  const cockpit = useCockpit();
  const nadaPedido = remoto && !buscaPronta(busca, categoria);
  const vazio = nadaPedido
    ? 'Digite pelo menos 2 letras ou escolha uma categoria.'
    : buscando
      ? 'Buscando…'
      : `Nenhum produto encontrado${busca.trim() ? ` para “${busca.trim()}”` : ''}${categoria ? ' nesta categoria' : ''}.`;

  return (
    <Dialog open={aberta} onOpenChange={(v) => !v && onFechar()}>
      <DialogContent container={cockpit} showCloseButton={false} className="venda-v3 overflow-hidden sm:max-w-[880px]">
        {/* 80vh da janela, menos a folga (24px em cima e embaixo) e a borda. */}
        <Stack gap={4} className="max-h-[calc(80vh-50px)] min-w-0">
          <DialogHeader>
            <DialogTitle>Consulta de produtos e serviços</DialogTitle>
          </DialogHeader>

          {/* A largura mora no contêiner: o campo e o seletor do Design System ocupam sempre 100%. */}
          <Inline gap={2} align="center" wrap>
            <div className="min-w-[240px] flex-1">
              <Input
                autoFocus
                value={busca}
                onChange={(e) => onBuscaChange(e.target.value)}
                placeholder="Buscar por nome, SKU, EAN ou código de fábrica…"
                aria-label="Buscar produto"
              />
            </div>
            {categorias.length > 0 && (
              <div className="w-full sm:w-[220px]">
                <Select value={categoria || TODAS} onValueChange={(v) => onCategoriaChange(v === TODAS ? '' : v)}>
                  <SelectTrigger aria-label="Filtrar por categoria">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent container={cockpit}>
                    <SelectItem value={TODAS}>Todas as categorias</SelectItem>
                    {categorias.map((c) => (
                      <SafeSelectItem key={c.id} value={c.id}>
                        {c.nome}
                      </SafeSelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
            )}
          </Inline>

          <div className="min-h-0 flex-1 overflow-auto">
            <table className="w-full text-[12px]">
              <thead className="sticky top-0 bg-muted text-left text-[10px] leading-none tracking-[.05em] text-muted-foreground uppercase">
                <tr>
                  {COLUNAS.map((c) => (
                    <th key={c} className={'whitespace-nowrap border-b border-border px-2 py-2 font-semibold' + (A_DIREITA.has(c) ? ' text-right' : '')}>
                      {c}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {encontrados.map((p) => (
                  <tr key={p.sku} className="border-t border-border hover:bg-muted/50">
                    {/* A linha inteira lança o item, mas quem recebe o clique é um <button> de
                        verdade na primeira célula — `<tr onClick>` não é alcançável por teclado. */}
                    <td className="whitespace-nowrap px-2 py-2 font-mono">
                      <button
                        type="button"
                        onClick={() => {
                          onFechar();
                          onEscolher(p);
                        }}
                        className="cursor-pointer text-left underline decoration-dotted underline-offset-2"
                        aria-label={`Lançar ${p.nome}`}
                      >
                        {p.sku}
                      </button>
                    </td>
                    <td className="min-w-[150px] px-2 py-2 font-semibold">{p.nome}</td>
                    <td className="whitespace-nowrap px-2 py-2 font-mono">{p.ean || '—'}</td>
                    <td className="px-2 py-2 font-mono" title={p.fabricas && p.fabricas.length > 1 ? p.fabricas.join(' · ') : undefined}>
                      {p.fabrica || '—'}
                      {p.fabricas && p.fabricas.length > 1 && <span className="text-muted-foreground"> +{p.fabricas.length - 1}</span>}
                    </td>
                    <td className="px-2 py-2">{p.categoria ? <Pill>{p.categoria}</Pill> : '—'}</td>
                    <td className="px-2 py-2">
                      {p.tipo === 'servico' ? <Pill tom="info">serviço</Pill> : <Pill tom="primary">produto</Pill>}
                    </td>
                    <td className="px-2 py-2 font-mono">{p.un}</td>
                    <td className="whitespace-nowrap px-2 py-2 text-right font-mono tabular-nums">{brl(p.preco)}</td>
                    <td className="whitespace-nowrap px-2 py-2 text-right font-mono tabular-nums">{p.estoque === null ? '—' : num(p.estoque, 2)}</td>
                  </tr>
                ))}
                {encontrados.length === 0 && (
                  <tr>
                    <td colSpan={COLUNAS.length} className="px-3 py-6 text-center text-muted-foreground">
                      {vazio}
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>

          <p className="text-[11.5px] leading-[1.5] text-muted-foreground">
            Clique no SKU para lançar o item — a próxima tela pede medidas, quantidade e, se for serviço, o funcionário vinculado.
          </p>

          <DialogFooter className="sm:items-center">
            <span className="mr-auto text-[11.5px] text-muted-foreground">
              {!remoto
                ? `${encontrados.length} itens na lista`
                : temMais
                  ? `Mostrando os ${encontrados.length} primeiros. Digite mais para achar os outros.`
                  : `${encontrados.length} encontrado(s) no cadastro`}
            </span>
            <Button type="button" variant="outline" size="sm" onClick={onFechar}>
              Fechar
            </Button>
          </DialogFooter>
        </Stack>
      </DialogContent>
    </Dialog>
  );
}
