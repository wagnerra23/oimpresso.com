// Fechamento de um caixa (/cash-register/{id}, /cash-register/register-details e a contagem em
// /cash-register/close-register) · charter/casos ao lado.
// Não calcula valor: formas, esperado, diferença e totais chegam prontos de App\Services\Caixa\FechamentoDoCaixa.
import AppShellV2 from '@/Layouts/AppShellV2';
import type { ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Button } from '@/Components/ui/button';
import { Grid, Inline, Stack } from '@/Components/layout';
import { formatDecimalPtBR } from '@/Lib/numberPtBR';
import { RelatoriosAcoes } from '../_shared/RelatoriosAcoes';
import { ContagemDoCaixa, type Contagem } from './_components/ContagemDoCaixa';
import { textoDaDiferenca } from './_components/diferenca';

type Forma = { chave: string; rotulo: string; vendas: number; devolucoes: number; despesas: number };
type Item = { sku?: string; nome: string; quantidade?: number; total: number };
export type Caixa = {
  id: number; aberto: boolean; aberto_em: string; fechado_em: string | null;
  pessoa: string; email: string; loja: string; observacao: string;
  formas: Forma[];
  soma_das_formas: { vendas: number; devolucoes: number; despesas: number };
  totais: {
    troco_inicial: number; vendas: number; sem_venda: number; do_financeiro: number; devolucoes: number; despesas: number; movimentos: number;
    vendido: number; a_prazo: number; dinheiro_vendas: number; dinheiro_devolucoes: number; dinheiro_despesas: number;
  };
  /** `informado` e `diferenca` só existem depois de fechar. */
  conferencia: { esperado: number; informado: number | null; diferenca: number | null; cartoes: number; cheques: number };
  cedulas: { valor: number; quantidade: number; total: number }[];
  produtos: Item[];
  marcas: Item[];
  /** null = a empresa não usa tipos de serviço. */
  tipos_de_servico: Item[] | null;
  rodape: { quantidade: number; produtos: number; imposto: number; desconto: number; frete: number; total: number };
};
type Props = {
  caixa: Caixa | null;
  contagem: Contagem | null;
  fechar_url: string | null;
  historico_url: string | null;
  moeda: { simbolo: string; casas: number };
};

const th = 'px-[10px] py-[7px] font-semibold max-sm:px-1.5 max-[23.75rem]:px-1 print:px-1 print:py-0.5 print:text-[6.5pt]';
const espaco = 'px-[10px] py-[5px] max-sm:px-1.5 max-[23.75rem]:px-1 print:px-1 print:py-0.5';
const td = `${espaco} print:text-[8pt]`;
const num = `${espaco} text-right font-mono text-xs tabular-nums whitespace-nowrap max-sm:text-[11px] max-[23.75rem]:text-[10px] print:text-[7.5pt]`;
const cabecalho = 'bg-muted text-[10px] leading-[1.2] uppercase tracking-[.05em] text-muted-foreground max-[23.75rem]:text-[9px]';

function Quadro({ titulo, contrato, children }: { titulo: string; contrato: string; children: ReactNode }) {
  return (
    <section data-contract={contrato} className="overflow-x-auto rounded-lg border bg-card break-inside-avoid-page">
      <h2 className="px-[10px] py-2 text-[13px] font-semibold max-sm:px-1.5 print:px-1 print:py-1 print:text-[9pt]">{titulo}</h2>
      {children}
    </section>
  );
}

/** Linha "rótulo … valor" das contas do fechamento. */
function Conta({ rotulo, valor, forte = false, id }: { rotulo: string; valor: string; forte?: boolean; id?: string }) {
  return (
    <tr className={forte ? 'border-t bg-muted font-semibold' : 'border-t'}>
      <th scope="row" className={`${td} text-left ${forte ? 'font-semibold' : 'font-normal'}`}>{rotulo}</th>
      <td className={num} data-testid={id}>{valor}</td>
    </tr>
  );
}

function FechamentoCaixaIndex({ caixa, contagem, fechar_url, historico_url, moeda }: Props) {
  const dinheiro = (v: number) => `${v < 0 ? '-' : ''}${moeda.simbolo} ${formatDecimalPtBR(Math.abs(Number(v)), moeda.casas)}`;
  const menos = (v: number) => (v === 0 ? dinheiro(0) : dinheiro(-v));
  const qtd = (v: number) => formatDecimalPtBR(Number(v), 2);

  if (!caixa) {
    return (
      <>
        <div data-contract="header"><PageHeader title="Fechamento de caixa" subtitle="Nenhum caixa aberto para você" /></div>
        <Stack gap={3} align="start" className="px-6 pt-4">
          <p className="text-sm">Você não tem caixa aberto agora. Abra o caixa para vender, ou veja os caixas já fechados.</p>
          <Inline wrap gap={2}>
            <Button asChild size="sm"><a href="/vendas/caixa">Abrir o caixa</a></Button>
            {historico_url ? <Button asChild size="sm" variant="outline"><a href={historico_url}>Ver caixas anteriores</a></Button> : null}
          </Inline>
        </Stack>
      </>
    );
  }

  const { totais: t, conferencia: c, rodape: r } = caixa;
  const titulo = contagem ? 'Fechar o caixa' : caixa.aberto ? 'Caixa aberto' : 'Fechamento de caixa';
  const quando = caixa.aberto ? `aberto em ${caixa.aberto_em}` : `${caixa.aberto_em} a ${caixa.fechado_em}`;

  const itens = (linhas: Item[], rotulo: string, comSku: boolean, comQtd: boolean) => (
    <table className="w-full border-t text-[12.5px]">
      <thead className={cabecalho}>
        <tr>
          {comSku ? <th scope="col" className={`${th} text-left max-sm:hidden`}>SKU</th> : null}
          <th scope="col" className={`${th} text-left`}>{rotulo}</th>
          {comQtd ? <th scope="col" className={`${th} text-right`}>Quantidade</th> : null}
          <th scope="col" className={`${th} text-right`}>Total</th>
        </tr>
      </thead>
      <tbody>
        {linhas.map((l, i) => (
          <tr key={`${l.sku ?? ''}-${l.nome}-${i}`} className="border-t">
            {comSku ? <td className={`${td} whitespace-nowrap max-sm:hidden`}>{l.sku}</td> : null}
            <td className={td}>{l.nome}</td>
            {comQtd ? <td className={num}>{qtd(l.quantidade ?? 0)}</td> : null}
            <td className={num}>{dinheiro(l.total)}</td>
          </tr>
        ))}
      </tbody>
      {comQtd ? (
        <tfoot className="border-t bg-muted font-semibold">
          <tr>
            <th scope="row" className={`${th} text-left`}>Soma</th>
            {comSku ? <td className="max-sm:hidden" /> : null}
            <td className={num}>{qtd(r.quantidade)}</td>
            <td className={num}>{dinheiro(r.produtos)}</td>
          </tr>
        </tfoot>
      ) : null}
    </table>
  );

  return (
    <>
      <div data-contract="header">
        <PageHeader title={titulo} subtitle={[caixa.pessoa, caixa.loja, quando].filter(Boolean).join(' · ')} />
      </div>
      <Stack gap={4} className="px-6 pt-4 pb-6">
        <Inline justify="end">
          <RelatoriosAcoes url={`/cash-register/${caixa.id}`} classica={null}>
            {fechar_url ? <Button asChild size="sm"><a href={fechar_url} data-contract="fechar-caixa">Fechar este caixa</a></Button> : null}
            {historico_url ? <Button asChild size="sm" variant="outline"><a href={historico_url}>Histórico de caixas</a></Button> : null}
          </RelatoriosAcoes>
        </Inline>

        {contagem ? <ContagemDoCaixa contagem={contagem} esperado={c.esperado} cartoes={c.cartoes} cheques={c.cheques} dinheiro={dinheiro} /> : null}

        <Grid data-contract="tabela" gap={4} className="items-start lg:grid-cols-2 print:grid-cols-2">
          <Quadro titulo="Dinheiro na gaveta" contrato="gaveta">
            <table className="w-full text-[12.5px]">
              <tbody>
                <Conta rotulo="Troco inicial" valor={dinheiro(t.troco_inicial)} />
                <Conta rotulo="Recebido em dinheiro" valor={dinheiro(t.dinheiro_vendas)} />
                {t.dinheiro_devolucoes !== 0 ? <Conta rotulo="Devolvido em dinheiro" valor={menos(t.dinheiro_devolucoes)} /> : null}
                {t.dinheiro_despesas !== 0 ? <Conta rotulo="Despesas pagas em dinheiro" valor={menos(t.dinheiro_despesas)} /> : null}
                {t.movimentos !== 0 ? <Conta rotulo="Sangria e suprimento" valor={dinheiro(t.movimentos)} /> : null}
                <Conta rotulo="Esperado em dinheiro" valor={dinheiro(c.esperado)} forte id="fc-esperado" />
                {c.informado !== null ? <Conta rotulo="Informado no fechamento" valor={dinheiro(c.informado)} id="fc-informado" /> : null}
                {c.diferenca !== null ? <Conta rotulo="Diferença" valor={textoDaDiferenca(c.diferenca, dinheiro)} forte id="fc-diferenca" /> : null}
                <Conta rotulo="Comprovantes de cartão" valor={String(c.cartoes)} />
                <Conta rotulo="Cheques" valor={String(c.cheques)} />
              </tbody>
            </table>
          </Quadro>

          <Quadro titulo="Por forma de pagamento" contrato="formas">
            <table className="w-full border-t text-[12.5px]">
              <thead className={cabecalho}>
                <tr>
                  <th scope="col" className={`${th} text-left`}>Forma</th>
                  <th scope="col" className={`${th} text-right`}>Vendas</th>
                  <th scope="col" className={`${th} text-right`}>Devoluções</th>
                  <th scope="col" className={`${th} text-right`}>Despesas</th>
                </tr>
              </thead>
              <tbody>
                {caixa.formas.map(f => (
                  <tr key={f.chave} className="border-t">
                    <td className={td}>{f.rotulo}</td>
                    <td className={num}>{dinheiro(f.vendas)}</td>
                    <td className={num}>{dinheiro(f.devolucoes)}</td>
                    <td className={num}>{dinheiro(f.despesas)}</td>
                  </tr>
                ))}
              </tbody>
              <tfoot className="border-t bg-muted font-semibold">
                <tr>
                  <th scope="row" className={`${th} text-left`}>Soma</th>
                  <td className={num}>{dinheiro(caixa.soma_das_formas.vendas)}</td>
                  <td className={num}>{dinheiro(caixa.soma_das_formas.devolucoes)}</td>
                  <td className={num}>{dinheiro(caixa.soma_das_formas.despesas)}</td>
                </tr>
              </tfoot>
            </table>
            <table className="w-full text-[12.5px]">
              <tbody>
                <Conta rotulo="Recebido das vendas" valor={dinheiro(caixa.soma_das_formas.vendas)} />
                <Conta rotulo="Vendido a prazo" valor={dinheiro(t.a_prazo)} id="fc-a-prazo" />
                <Conta rotulo="Total vendido" valor={dinheiro(t.vendido)} forte id="fc-vendido" />
                <Conta rotulo="Recebido, já sem o devolvido" valor={dinheiro(t.vendas)} id="fc-vendas" />
                {t.sem_venda !== 0 ? <Conta rotulo="Vale-presente, sinal e crédito (não é venda)" valor={dinheiro(t.sem_venda)} /> : null}
                {t.do_financeiro !== 0 ? <Conta rotulo="Recebido no Financeiro (não é venda)" valor={dinheiro(t.do_financeiro)} /> : null}
              </tbody>
            </table>
          </Quadro>

          {caixa.cedulas.length > 0 ? (
            <Quadro titulo="Cédulas e moedas contadas" contrato="cedulas">
              <table className="w-full border-t text-[12.5px]">
                <thead className={cabecalho}>
                  <tr>
                    <th scope="col" className={`${th} text-left`}>Valor</th>
                    <th scope="col" className={`${th} text-right`}>Quantidade</th>
                    <th scope="col" className={`${th} text-right`}>Total</th>
                  </tr>
                </thead>
                <tbody>
                  {caixa.cedulas.map(n => (
                    <tr key={n.valor} className="border-t">
                      <td className={td}>{dinheiro(n.valor)}</td>
                      <td className={num}>{n.quantidade}</td>
                      <td className={num}>{dinheiro(n.total)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </Quadro>
          ) : null}
          {/* Ao lado das cédulas, na tela e no papel: sem isto a folha saía com metade em branco. */}
          <Stack gap={4} className="min-w-0">
            {caixa.observacao ? (
              <Quadro titulo="Observação do fechamento" contrato="observacao">
                <p className="whitespace-pre-line border-t px-[10px] py-2 text-[12.5px] max-sm:px-1.5">{caixa.observacao}</p>
              </Quadro>
            ) : null}
            {caixa.marcas.length > 0 ? <Quadro titulo="Por marca" contrato="marcas">{itens(caixa.marcas, 'Marca', false, true)}</Quadro> : null}
            {caixa.tipos_de_servico && caixa.tipos_de_servico.length > 0
              ? <Quadro titulo="Por tipo de serviço" contrato="tipos-de-servico">{itens(caixa.tipos_de_servico, 'Tipo', false, false)}</Quadro> : null}
          </Stack>
        </Grid>

        <Quadro titulo="Produtos vendidos" contrato="produtos">
          {caixa.produtos.length === 0
            ? <p className="border-t px-[10px] py-4 text-center text-[12.5px] text-muted-foreground">Nenhum produto vendido neste caixa.</p>
            : itens(caixa.produtos, 'Produto', true, true)}
          {caixa.produtos.length > 0 && (r.imposto !== 0 || r.desconto !== 0 || r.frete !== 0) ? (
            <table className="w-full text-[12.5px]">
              <tbody>
                {r.imposto !== 0 ? <Conta rotulo="Imposto da venda" valor={dinheiro(r.imposto)} /> : null}
                {r.desconto !== 0 ? <Conta rotulo="Desconto" valor={menos(r.desconto)} /> : null}
                {r.frete !== 0 ? <Conta rotulo="Frete" valor={dinheiro(r.frete)} /> : null}
                <Conta rotulo="Total geral" valor={dinheiro(r.total)} forte id="fc-total-geral" />
              </tbody>
            </table>
          ) : null}
        </Quadro>
      </Stack>
    </>
  );
}

FechamentoCaixaIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

export default FechamentoCaixaIndex;
