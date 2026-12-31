// Relatório de Caixa (register_report) · charter/casos ao lado.
// Não calcula valor: valores por forma, total do caixa (ReportController::totalDoCaixa, a mesma conta da
// coluna da Blade) e rodapé da página chegam prontos; datas já formatadas pelo format_date da Blade.
// Onda F-backend (2026-12-14): cada linha abre o fechamento do caixa (o mesmo detalhe do botão "Ver" da
// Blade, /cash-register/{id}) em outra aba; o link só vem para quem tem a permissão daquela tela.
import AppShellV2 from '@/Layouts/AppShellV2';
import { router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Inline, Stack } from '@/Components/layout';
import { formatDecimalPtBR } from '@/Lib/numberPtBR';
import { Paginacao, type PaginacaoInfo } from '../_shared/Paginacao';
import { CampoFiltro } from '../_shared/CampoFiltro';
import { RelatoriosAcoes } from '../_shared/RelatoriosAcoes';
import { PeriodoRelatorio } from '../_shared/PeriodoRelatorio';
import { classeCarregando, useCarregando } from '../_shared/useCarregando';
import { EstadoDaConsulta, LinhaVazia } from '../_shared/EstadoDaConsulta';

type Opcao = { id: number | string; nome: string };
type Forma = { chave: string; rotulo: string };
type Filtros = { user_id: string; status: string; start_date: string; end_date: string };
type Linha = {
  id: number; aberto_em: string; fechado_em: string; local: string; usuario: string; aberto: boolean;
  comprovantes_cartao: number; cheques: number; valores: Record<string, number>; total: number;
  /** null = sem a permissão de ver o caixa. */
  fechamento_url: string | null;
  /** Só no caixa aberto e para quem pode fechar: a janela de fechar é da versão clássica. */
  fechar_url?: string | null;
};
type Props = {
  linhas: Linha[];
  rodape: Record<string, number>;
  formas: Forma[];
  paginacao: PaginacaoInfo;
  filtros: Filtros;
  usuarios: Opcao[];
  moeda: { simbolo: string; casas: number };
};

const TODOS = 'todos';
const SEMPRE = ['card', 'cheque', 'cash', 'bank_transfer'];
const STATUS: Opcao[] = [{ id: 'open', nome: 'Aberto' }, { id: 'close', nome: 'Fechado' }];

function CaixaIndex({ linhas, rodape, formas, paginacao, filtros, usuarios, moeda }: Props) {
  const consulta = useCarregando();
  const dinheiro = (v: number) => `${moeda.simbolo} ${formatDecimalPtBR(Number(v), moeda.casas)}`;

  const navegar = (mudanca: Partial<Filtros> & { page?: number }) =>
    router.get('/reports/register-report', { tela: 'nova', ...filtros, page: 1, ...mudanca }, {
      preserveState: true, preserveScroll: true, replace: true, only: ['linhas', 'rodape', 'paginacao', 'filtros'],
    });

  /** '' = todos, como o select da Blade; o sentinela só existe porque o Radix não aceita value vazio. */
  const filtro = (rotulo: string, todos: string, opcoes: Opcao[], campo: 'user_id' | 'status') => (
    <CampoFiltro rotulo={rotulo} largura={filtros[campo] ? 'w-52' : 'w-52 print:hidden'}>
      <Select value={filtros[campo] || TODOS} onValueChange={v => navegar({ [campo]: v === TODOS ? '' : v })}>
        <SelectTrigger aria-label={rotulo}><SelectValue /></SelectTrigger>
        <SelectContent>
          <SafeSelectItem value={TODOS}>{todos}</SafeSelectItem>
          {opcoes.filter(o => o.id).map(o => <SafeSelectItem key={o.id} value={String(o.id)}>{o.nome}</SafeSelectItem>)}
        </SelectContent>
      </Select>
    </CampoFiltro>
  );

  // Adiantamento, outros e as formas personalizadas só ocupam coluna com movimento nesta página; o CSV leva todas.
  const colunasDeForma = formas.filter(f => SEMPRE.includes(f.chave) || linhas.some(l => (l.valores[f.chave] ?? 0) !== 0));

  // Cartão e cheque mostram também a quantidade, como a Blade: "valor (n)".
  const celula = (l: Linha, chave: string) => {
    const extra = chave === 'card' ? l.comprovantes_cartao : chave === 'cheque' ? l.cheques : null;
    return <>{dinheiro(l.valores[chave] ?? 0)}{extra !== null && <span className="text-muted-foreground"> ({extra})</span>}</>;
  };

  return (
    <>
      <div data-contract="header">
        <PageHeader title="Caixa (registro)" subtitle="Abertura e fechamento de caixa por operador, com o total por forma de recebimento" />
      </div>
      <Stack gap={4} className="px-6 pt-4">
        {/* Largura no wrapper: `.cw-input { width: 100% }` fica fora de @layer e vence o `w-*` no próprio controle. */}
        <Inline data-contract="filtros" wrap gap={null} align="start" className="gap-x-2 gap-y-3">
          {filtro('Usuário', 'Todos os usuários', usuarios, 'user_id')}
          {filtro('Status', 'Todos', STATUS, 'status')}
          <PeriodoRelatorio inicio={filtros.start_date} fim={filtros.end_date} onChange={(start_date, end_date) => navegar({ start_date, end_date })} aceitaVazio />
        </Inline>

        <Inline justify="end">
          <RelatoriosAcoes url="/reports/register-report" filtros={filtros} />
        </Inline>

        <EstadoDaConsulta {...consulta} />

        <div data-contract="tabela" aria-busy={consulta.carregando} className={`overflow-x-auto rounded-lg border bg-card ${classeCarregando(consulta.carregando)}`}>
          <table className="w-full text-[12.5px]">
            <caption className="sr-only">Caixas, página {paginacao.atual}</caption>
            <thead className="bg-muted text-[10px] leading-[1.2] uppercase tracking-[.05em] text-muted-foreground">
              <tr>
                <th scope="col" className="px-[10px] py-[7px] text-left font-semibold">Abertura</th>
                <th scope="col" className="px-[10px] py-[7px] text-left font-semibold">Fechamento</th>
                <th scope="col" className="px-[10px] py-[7px] text-left font-semibold">Local</th>
                <th scope="col" className="px-[10px] py-[7px] text-left font-semibold">Usuário</th>
                {colunasDeForma.map(f => <th key={f.chave} scope="col" className="px-[10px] py-[7px] text-right font-semibold whitespace-nowrap">{f.rotulo}</th>)}
                <th scope="col" className="px-[10px] py-[7px] text-right font-semibold">Total</th>
                <th scope="col" className="px-[10px] py-[7px] text-left font-semibold print:hidden"><span className="sr-only">Detalhe</span></th>
              </tr>
            </thead>
            <tbody>
              {linhas.length === 0 ? (
                <LinhaVazia colSpan={6 + colunasDeForma.length} texto="Nenhum caixa no período." />
              ) : linhas.map(l => (
                <tr key={l.id} className="border-t">
                  <td className="px-[10px] py-[5px] whitespace-nowrap">{l.aberto_em}</td>
                  <td className="px-[10px] py-[5px] whitespace-nowrap">{l.aberto ? <span className="text-muted-foreground">aberto</span> : l.fechado_em}</td>
                  <td className="px-[10px] py-[5px] whitespace-nowrap">{l.local}</td>
                  <td className="px-[10px] py-[5px] whitespace-nowrap">
                    {l.usuario.split(' · ')[0]}
                    {l.usuario.includes(' · ') ? <span className="block max-w-26 truncate print:max-w-none text-[11px] text-muted-foreground" title={l.usuario}>{l.usuario.split(' · ').slice(1).join(' · ')}</span> : null}
                  </td>
                  {colunasDeForma.map(f => <td key={f.chave} className="px-[10px] py-[5px] text-right font-mono text-xs tabular-nums whitespace-nowrap">{celula(l, f.chave)}</td>)}
                  <td className="px-[10px] py-[5px] text-right font-mono text-xs font-semibold tabular-nums whitespace-nowrap">{dinheiro(l.total)}</td>
                  <td className="px-[10px] py-[5px] whitespace-nowrap print:hidden">
                    {l.fechamento_url ? (
                      <a href={l.fechamento_url} target="_blank" rel="noopener" data-contract="abrir-fechamento"
                        className="text-primary underline-offset-2 hover:underline" title={`Abrir o caixa aberto em ${l.aberto_em} em outra aba`}>
                        {l.aberto ? 'Ver caixa' : 'Ver fechamento'}
                      </a>
                    ) : null}
                    {l.fechar_url ? (
                      <a href={l.fechar_url} data-contract="fechar-caixa"
                        className="ml-3 text-primary underline-offset-2 hover:underline" title="Fechar este caixa na versão clássica do relatório">
                        Fechar caixa
                      </a>
                    ) : null}
                  </td>
                </tr>
              ))}
            </tbody>
            <tfoot className="border-t bg-muted font-semibold">
              <tr>
                <th scope="row" colSpan={4} className="px-[10px] py-[7px] text-left">Total desta página</th>
                {colunasDeForma.map(f => <td key={f.chave} className="px-[10px] py-[5px] text-right font-mono text-xs tabular-nums whitespace-nowrap">{dinheiro(rodape[f.chave] ?? 0)}</td>)}
                <td className="px-[10px] py-[5px] text-right font-mono text-xs tabular-nums whitespace-nowrap" data-testid="cx-total-pagina">{dinheiro(rodape.total ?? 0)}</td>
                <td className="print:hidden" />
              </tr>
            </tfoot>
          </table>
        </div>

        <Paginacao info={paginacao} irPara={p => navegar({ page: p })} />
      </Stack>
    </>
  );
}

CaixaIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

export default CaixaIndex;
