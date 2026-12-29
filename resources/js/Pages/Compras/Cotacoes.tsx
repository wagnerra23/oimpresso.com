// @memcofre
//   tela: /compras/cotacoes
//   module: Compras (US-COM-036)
//   tipo: LIST + cotação aberta na mesma tela
//   rules: fechar gera um pedido por fornecedor; não move estoque nem conta a pagar · Tier 0 e filial no servidor
//   adrs: 0093, 0104

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import { Icon } from '@/Components/Icon';
import EscolherVariacao from '@/Components/shared/EscolherVariacao';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader } from '@/Components/ui/card';
import { FieldError } from '@/Components/ui/field-state';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import SupplierCombobox from '@/Pages/Purchase/_components/SupplierCombobox';
import { casasDe } from '@/Lib/numberPtBR';
import { pedir } from '@/Lib/pedir';
import { router } from '@inertiajs/react';
import { ArrowLeft, Plus, X } from 'lucide-react';
import { useState, type ReactNode } from 'react';

type Situacao = 'aberta' | 'fechada' | 'cancelada';

interface Resumo {
  id: number;
  ref: string;
  status: Situacao;
  data: string;
  local: string;
  itens: number;
  fornecedores: number;
  responderam: number;
}

interface ItemCotado {
  id: number;
  produto: string;
  unidade: string;
  quantidade: number;
  melhor: number | null;
  vencedor: number | null;
  /** Nulo para quem não vê preço de compra. */
  respostas: { fornecedor_id: number; preco: number | null; prazo: number | null }[];
  ja_pago: { fornecedor_id: number; fornecedor: string; ultimo: number; em: string; menor: number; compras: number; codigo: string | null }[];
}

export interface CotacaoAberta {
  id: number;
  ref: string;
  status: Situacao;
  data: string;
  local: string;
  itens: ItemCotado[];
  fornecedores: { id: number; nome: string; frete: number | null }[];
  pedidos: { id: number; ref: string }[];
  /** `false`: a pessoa só acompanha, sem ver valor. */
  ve_preco?: boolean;
}

interface Opcao {
  id: number;
  nome: string;
}

export interface CotacoesPageProps {
  cotacoes: Resumo[];
  cotacao: CotacaoAberta | null;
  filiais: Opcao[];
  requisicoes: Opcao[];
  pode_cotar: boolean;
  /** A empresa ligou o endereço para o fornecedor responder sozinho. */
  pelo_link?: boolean;
}

const SITUACAO: Record<Situacao, { texto: string; tom: 'warning' | 'success' | 'neutral' }> = {
  aberta: { texto: 'Aberta', tom: 'warning' },
  fechada: { texto: 'Virou pedido', tom: 'success' },
  cancelada: { texto: 'Cancelada', tom: 'neutral' },
};
const reais = (v: number, casas = 2) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL', maximumFractionDigits: casas });
const quantidade = (v: number) => v.toLocaleString('pt-BR', { maximumFractionDigits: 4 });
const data = (iso: string) => iso.split('-').reverse().join('/');

function NovaCotacao({ filiais, requisicoes, onPronta, onDesistir }: {
  filiais: Opcao[];
  requisicoes: Opcao[];
  onPronta: (id: number) => void;
  onDesistir: () => void;
}) {
  const [origem, setOrigem] = useState('produtos');
  const [filial, setFilial] = useState(filiais.length === 1 ? String(filiais[0]!.id) : '');
  const [itens, setItens] = useState<{ variation_id: number; nome: string; quantidade: number }[]>([]);
  const [fornecedores, setFornecedores] = useState<{ id: number; label: string }[]>([]);
  const [erro, setErro] = useState<string | null>(null);
  const [indo, setIndo] = useState(false);
  const daRequisicao = origem !== 'produtos';

  const criar = async () => {
    setIndo(true);
    setErro(null);
    try {
      const j = await pedir<{ cotacao: CotacaoAberta }>('/compras/cotacoes', {
        fornecedores: fornecedores.map((f) => f.id),
        ...(daRequisicao ? { requisicao_id: Number(origem) } : {
          location_id: filial ? Number(filial) : null,
          itens: itens.map(({ variation_id, quantidade: q }) => ({ variation_id, quantidade: q })),
        }),
      });
      onPronta(j.cotacao.id);
    } catch (e) {
      setErro((e as Error).message);
      setIndo(false);
    }
  };

  return (
    <Card className="py-0" data-contract="cotacao-nova">
      <CardContent className="p-4">
        <Stack>
          <Grid min="md" gap={3}>
            <div>
              <Label htmlFor="cot-origem">O que cotar</Label>
              <Select value={origem} onValueChange={setOrigem}>
                <SelectTrigger id="cot-origem" className="mt-1 w-full"><SelectValue /></SelectTrigger>
                <SelectContent>
                  <SelectItem value="produtos">Escolher os produtos</SelectItem>
                  {requisicoes.map((r) => <SelectItem key={r.id} value={String(r.id)}>Requisição {r.nome}</SelectItem>)}
                </SelectContent>
              </Select>
            </div>
            {!daRequisicao && (
              <div>
                <Label htmlFor="cot-filial">Entregar em *</Label>
                <Select value={filial} onValueChange={setFilial}>
                  <SelectTrigger id="cot-filial" className="mt-1 w-full"><SelectValue placeholder="Escolha a filial" /></SelectTrigger>
                  <SelectContent>
                    {filiais.map((f) => <SelectItem key={f.id} value={String(f.id)}>{f.nome}</SelectItem>)}
                  </SelectContent>
                </Select>
              </div>
            )}
          </Grid>

          {!daRequisicao && (
            <>
              <EscolherVariacao rotulo="Buscar produto para cotar" onEscolher={(v) => {
                setItens((atuais) => (atuais.some((i) => i.variation_id === v.variation_id) ? atuais : [...atuais, { ...v, quantidade: 1 }]));
              }} />
              <ul className="divide-y divide-border">
                {itens.map((i) => (
                  <Inline asChild key={i.variation_id} gap={2} justify="between">
                    <li className="py-1.5 text-sm">
                      <span>{i.nome}</span>
                      <Inline>
                        <div className="w-28 shrink-0"><NumericInputPtBR value={i.quantidade} precision={casasDe(i.quantidade)} className="text-right" aria-label={`Quantidade de ${i.nome}`}
                          onChange={(q) => setItens((atuais) => atuais.map((x) => (x.variation_id === i.variation_id ? { ...x, quantidade: q } : x)))} /></div>
                        <Button type="button" size="sm" variant="ghost" aria-label={`Tirar ${i.nome}`} onClick={() => setItens((atuais) => atuais.filter((x) => x !== i))}>
                          <X className="h-4 w-4" />
                        </Button>
                      </Inline>
                    </li>
                  </Inline>
                ))}
              </ul>
            </>
          )}

          <div>
            <Label>Fornecedores *</Label>
            <SupplierCombobox value={null} onChange={(f) => {
              if (f) setFornecedores((atuais) => (atuais.some((x) => x.id === f.id) ? atuais : [...atuais, f]));
            }} />
            <Inline className="mt-2 flex-wrap">
              {fornecedores.map((f) => (
                <Button key={f.id} type="button" size="sm" variant="outline" aria-label={`Tirar ${f.label}`} onClick={() => setFornecedores((atuais) => atuais.filter((x) => x !== f))}>
                  {f.label} <X className="ml-1 h-3 w-3" />
                </Button>
              ))}
            </Inline>
          </div>
          <FieldError>{erro}</FieldError>
          <Inline>
            <Button type="button" size="sm" disabled={indo} onClick={() => void criar()}>Abrir cotação</Button>
            <Button type="button" size="sm" variant="ghost" onClick={onDesistir}>Desistir</Button>
          </Inline>
        </Stack>
      </CardContent>
    </Card>
  );
}

/** Digitar o que um fornecedor respondeu. Item em branco (preço zero) fica sem resposta. */
function RespostaDoFornecedor({ cotacao, fornecedorId, onGravar, onVoltar }: {
  cotacao: CotacaoAberta;
  fornecedorId: number;
  onGravar: (corpo: Record<string, unknown>) => void;
  onVoltar: () => void;
}) {
  const fornecedor = cotacao.fornecedores.find((f) => f.id === fornecedorId)!;
  const [frete, setFrete] = useState(fornecedor.frete ?? 0);
  const [linhas, setLinhas] = useState(() => cotacao.itens.map((i) => {
    const r = i.respostas.find((x) => x.fornecedor_id === fornecedorId);
    return { id: i.id, preco: r?.preco ?? 0, prazo: r?.prazo ?? 0 };
  }));
  const mudar = (id: number, campo: 'preco' | 'prazo', v: number) => setLinhas((atuais) => atuais.map((l) => (l.id === id ? { ...l, [campo]: v } : l)));

  return (
    <Stack>
      <h3 className="text-sm font-medium">Resposta de {fornecedor.nome}</h3>
      <ul className="divide-y divide-border">
        {cotacao.itens.map((i, n) => (
          <Inline asChild key={i.id} gap={2} justify="between" wrap>
            <li className="py-2 text-sm">
              <span>{i.produto} · {quantidade(i.quantidade)} {i.unidade}</span>
              <Inline>
                <div className="w-28 shrink-0"><NumericInputPtBR value={linhas[n]!.preco} precision={casasDe(linhas[n]!.preco, 4, 2)} className="text-right" aria-label={`Preço de ${i.produto}`} onChange={(v) => mudar(i.id, 'preco', v)} /></div>
                <span className="whitespace-nowrap text-muted-foreground">por {i.unidade}, em</span>
                <div className="w-16 shrink-0"><NumericInputPtBR value={linhas[n]!.prazo} precision={0} className="text-right" aria-label={`Prazo de ${i.produto} em dias`} onChange={(v) => mudar(i.id, 'prazo', Math.round(v))} /></div>
                <span className="text-muted-foreground">dias</span>
              </Inline>
            </li>
          </Inline>
        ))}
      </ul>
      <Inline>
        <Label htmlFor="cot-frete">Frete</Label>
        <div className="w-28 shrink-0"><NumericInputPtBR id="cot-frete" value={frete} precision={2} className="text-right" onChange={setFrete} /></div>
      </Inline>
      <Inline>
        <Button type="button" size="sm" onClick={() => onGravar({
          fornecedor_id: fornecedorId, frete, itens: linhas.map((l) => ({ id: l.id, preco: l.preco > 0 ? l.preco : null, prazo: l.preco > 0 ? l.prazo : null })),
        })}>Gravar resposta</Button>
        <Button type="button" size="sm" variant="ghost" onClick={onVoltar}>Voltar</Button>
      </Inline>
    </Stack>
  );
}

function Cotando({ inicial, podeCotar, peloLink }: { inicial: CotacaoAberta; podeCotar: boolean; peloLink: boolean }) {
  const [c, setC] = useState(inicial);
  const [respondendo, setRespondendo] = useState<number | null>(null);
  const [escolhas, setEscolhas] = useState<Record<number, number>>({});
  const [confirmar, setConfirmar] = useState<'fechar' | 'cancelar' | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const [link, setLink] = useState<{ de: string; url: string; copiado: boolean } | null>(null);

  const pegarLink = async (f: Opcao) => {
    try {
      const { link: url } = await pedir<{ link: string }>(`/compras/cotacoes/${c.id}/link`, { fornecedor_id: f.id });
      const copiado = await navigator.clipboard.writeText(url).then(() => true, () => false);
      setLink({ de: f.nome, url, copiado });
      setErro(null);
    } catch (e) {
      setErro((e as Error).message);
    }
  };

  const fazer = async (acao: string, corpo: Record<string, unknown> = {}) => {
    try {
      setC((await pedir<{ cotacao: CotacaoAberta }>(`/compras/cotacoes/${c.id}/${acao}`, corpo)).cotacao);
      setErro(null);
      setRespondendo(null);
    } catch (e) {
      setErro((e as Error).message);
    }
    setConfirmar(null);
  };

  const vePreco = c.ve_preco !== false;
  const aberta = c.status === 'aberta' && podeCotar && vePreco;
  const escolhido = (i: ItemCotado) => (c.status === 'fechada' ? i.vencedor : (escolhas[i.id] ?? i.melhor));
  const nome = (id: number) => c.fornecedores.find((f) => f.id === id)?.nome ?? '';
  // Um pedido por fornecedor escolhido, com o frete dele.
  const pedidos = c.fornecedores.map((f) => {
    const dele = c.itens.filter((i) => escolhido(i) === f.id);
    const itens = dele.reduce((s, i) => s + i.quantidade * (i.respostas.find((r) => r.fornecedor_id === f.id)?.preco ?? 0), 0);
    return { ...f, quantos: dele.length, total: itens + (f.frete ?? 0) };
  }).filter((p) => p.quantos > 0);
  // Quem respondeu tudo, com o frete: mostra quando comprar de um só sai mais barato que dividir.
  const tudoNumSo = c.fornecedores.filter((f) => c.itens.every((i) => i.respostas.some((r) => r.fornecedor_id === f.id)))
    .map((f) => ({ ...f, total: c.itens.reduce((s, i) => s + i.quantidade * i.respostas.find((r) => r.fornecedor_id === f.id)!.preco!, f.frete ?? 0) }))
    .sort((a, b) => a.total - b.total)[0];
  const dividido = pedidos.reduce((s, p) => s + p.total, 0);

  return (
    <Card className="gap-2 py-2" data-contract="cotacao-aberta">
      <CardHeader className="px-4 pb-2 pt-3">
        <Inline wrap>
          <h2 className="flex-1 text-sm font-medium">{c.ref} · {c.local} · {data(c.data)}</h2>
          <Badge variant={SITUACAO[c.status].tom} dot>{SITUACAO[c.status].texto}</Badge>
        </Inline>
      </CardHeader>
      <CardContent className="px-4 pb-4">
        <FieldError className="mb-2">{erro}</FieldError>
        {respondendo !== null ? (
          <RespostaDoFornecedor cotacao={c} fornecedorId={respondendo} onGravar={(corpo) => void fazer('responder', corpo)} onVoltar={() => setRespondendo(null)} />
        ) : (
          <Stack>
            {link && (
              <div role="status">
                <Label htmlFor="cot-link">{link.copiado ? 'Link copiado' : 'Copie o link'}: só {link.de} deve receber. Vale 15 dias.</Label>
                <Input id="cot-link" readOnly value={link.url} className="mt-1" onFocus={(e) => e.currentTarget.select()} />
              </div>
            )}
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead>
                  <tr className="border-b border-border align-bottom text-left text-xs text-muted-foreground">
                    <th className="py-2 pr-2 font-medium">Produto</th>
                    {c.fornecedores.map((f) => (
                      <th key={f.id} className="px-2 py-2 font-medium">
                        {f.nome}
                        {aberta && (
                          <Button type="button" size="sm" variant="ghost" className="-ml-3 mt-1 block" aria-label={`Digitar a resposta de ${f.nome}`} onClick={() => setRespondendo(f.id)}>
                            {c.itens.some((i) => i.respostas.some((r) => r.fornecedor_id === f.id)) ? 'Mudar resposta' : 'Digitar resposta'}
                          </Button>
                        )}
                        {aberta && peloLink && (
                          <Button type="button" size="sm" variant="ghost" className="-ml-3 block" aria-label={`Copiar o link de resposta de ${f.nome}`} onClick={() => void pegarLink(f)}>Copiar link</Button>
                        )}
                      </th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {c.itens.map((i) => (
                    <tr key={i.id} className="border-b border-border align-top">
                      <td className="py-2 pr-2">
                        {i.produto}
                        <span className="block text-xs text-muted-foreground">{quantidade(i.quantidade)} {i.unidade}</span>
                        {i.ja_pago.map((p) => (
                          <span key={p.fornecedor_id} className="block text-xs text-muted-foreground">
                            {p.fornecedor}{p.codigo && ` (cód. ${p.codigo})`}: {reais(p.ultimo, 4)} em {data(p.em)}{p.menor < p.ultimo && `, já fez ${reais(p.menor, 4)}`}
                          </span>
                        ))}
                      </td>
                      {c.fornecedores.map((f) => {
                        const r = i.respostas.find((x) => x.fornecedor_id === f.id);
                        const vence = escolhido(i) === f.id;
                        return (
                          <td key={f.id} className={`px-2 py-2 tabular-nums ${vence ? 'bg-muted font-medium' : ''}`}>
                            {!r ? <span className="text-muted-foreground">sem resposta</span> : (
                              <Button type="button" variant={vence ? 'outline' : 'ghost'} className="h-auto flex-col items-start" disabled={!aberta}
                                aria-pressed={vence} aria-label={`${i.produto} com ${f.nome}`} onClick={() => setEscolhas((e) => ({ ...e, [i.id]: f.id }))}>
                                {r.preco === null ? 'respondeu' : reais(r.preco, 4)}
                                <span className="text-xs font-normal text-muted-foreground">
                                  {r.prazo === null ? 'sem prazo' : `${r.prazo} ${r.prazo === 1 ? 'dia' : 'dias'}`}{i.melhor === f.id && ' · melhor'}
                                </span>
                              </Button>
                            )}
                          </td>
                        );
                      })}
                    </tr>
                  ))}
                  <tr className="text-muted-foreground">
                    <td className="py-2 pr-2">Frete</td>
                    {c.fornecedores.map((f) => <td key={f.id} className="px-2 py-2 tabular-nums">{!vePreco ? '' : f.frete === null ? 'não informado' : reais(f.frete)}</td>)}
                  </tr>
                </tbody>
              </table>
            </div>

            {!vePreco && <p className="text-sm text-muted-foreground">Seu acesso não mostra preço de compra.</p>}
            {vePreco && c.status === 'aberta' && pedidos.length > 0 && (
              <p className="text-sm">
                {pedidos.map((p) => `${p.nome}: ${reais(p.total)}`).join(' · ')}. Total com frete: <strong>{reais(dividido)}</strong>.
                {tudoNumSo && pedidos.length > 1 && tudoNumSo.total < dividido && ` Tudo com ${tudoNumSo.nome} sai por ${reais(tudoNumSo.total)}.`}
              </p>
            )}
            {c.pedidos.length > 0 && (
              <p className="text-sm">
                {c.pedidos.length === 1 ? 'Pedido gerado: ' : 'Pedidos gerados: '}
                {c.pedidos.map((p, n) => <span key={p.id}>{n > 0 && ', '}<a className="underline" href={`/purchase-order/${p.id}/edit`}>{p.ref}</a></span>)}.
              </p>
            )}

            {aberta && (
              <Inline className="flex-wrap">
                {confirmar === null ? (
                  <>
                    <Button type="button" size="sm" disabled={pedidos.length === 0} onClick={() => setConfirmar('fechar')}>
                      {pedidos.length > 1 ? `Gerar ${pedidos.length} pedidos` : 'Gerar pedido'}
                    </Button>
                    <Button type="button" size="sm" variant="ghost" onClick={() => setConfirmar('cancelar')}>Cancelar cotação</Button>
                  </>
                ) : (
                  <>
                    <span className="text-sm">
                      {confirmar === 'fechar'
                        ? `Gerar ${pedidos.map((p) => `${reais(p.total)} para ${nome(p.id)}`).join(' e ')}? A cotação fecha.`
                        : 'Cancelar esta cotação? Nenhum pedido é gerado.'}
                    </span>
                    <Button type="button" size="sm" variant={confirmar === 'cancelar' ? 'destructive' : 'default'} onClick={() => void fazer(confirmar, confirmar === 'fechar' ? { escolhas } : {})}>Sim</Button>
                    <Button type="button" size="sm" variant="ghost" onClick={() => setConfirmar(null)}>Não</Button>
                  </>
                )}
              </Inline>
            )}
          </Stack>
        )}
      </CardContent>
    </Card>
  );
}

function Cotacoes({ cotacoes, cotacao, filiais, requisicoes, pode_cotar, pelo_link }: CotacoesPageProps) {
  const [nova, setNova] = useState(false);
  const abrir = (id: number) => router.visit(`/compras/cotacoes?cotacao=${id}`);

  return (
    <div>
      <PageHeader
        leading={<Icon name="scale" size={18} className="mr-2 inline-block align-[-2px] text-primary" />}
        title="Cotações"
        subtitle="Compare preço, prazo e frete e gere o pedido de quem ganhou."
        actions={cotacao ? (
          <Button type="button" variant="outline" size="sm" onClick={() => router.visit('/compras/cotacoes')}>
            <ArrowLeft className="mr-1 h-4 w-4" /> Todas as cotações
          </Button>
        ) : pode_cotar && !nova ? (
          <Button type="button" size="sm" onClick={() => setNova(true)}>
            <Plus className="mr-1 h-4 w-4" /> Nova cotação
          </Button>
        ) : undefined}
      />
      <Stack className="px-6 pb-8 pt-4">
      {cotacao ? <Cotando key={cotacao.id} inicial={cotacao} podeCotar={pode_cotar} peloLink={pelo_link ?? false} /> : (
        <>
          {nova && <NovaCotacao filiais={filiais} requisicoes={requisicoes} onPronta={abrir} onDesistir={() => setNova(false)} />}
          <Card className="py-0" data-contract="cotacao-lista">
            <CardContent className="p-0">
              {cotacoes.length === 0 ? (
                <p className="py-10 text-center text-sm text-muted-foreground">Nenhuma cotação ainda.</p>
              ) : (
                <ul className="divide-y divide-border">
                  {cotacoes.map((c) => (
                    <li key={c.id}>
                      <button type="button" className="w-full px-4 py-3 text-left text-sm hover:bg-muted" onClick={() => abrir(c.id)}>
                        <Inline gap={4} wrap>
                          <span className="min-w-40 flex-1 font-medium">{c.ref} · {c.local}</span>
                          <span className="text-muted-foreground">{data(c.data)}</span>
                          <span>{c.itens} {c.itens === 1 ? 'produto' : 'produtos'}</span>
                          <span>{c.responderam} de {c.fornecedores} responderam</span>
                          <Badge variant={SITUACAO[c.status].tom} dot>{SITUACAO[c.status].texto}</Badge>
                        </Inline>
                      </button>
                    </li>
                  ))}
                </ul>
              )}
            </CardContent>
          </Card>
        </>
      )}
      </Stack>
    </div>
  );
}

Cotacoes.layout = (page: ReactNode) => (
  <AppShellV2 title="Cotações" breadcrumbItems={[{ label: 'Compras', href: '/compras' }, { label: 'Cotações' }]}>{page}</AppShellV2>
);

export default Cotacoes;
