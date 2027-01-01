// PurchaseReturn/Registrar — registro de uma devolução ao fornecedor (ocorrência DC-xxxx).
// Rotas: /purchase-return/nova (achar a nota) e /purchase-return/compra/{compra} (os itens).
// Onda 5 do roteiro Devolução V3.2 ("Compras: achar a nota do fornecedor"), ADR 0465 item 11.
//
// O que a tela faz:
//   - sem compra: acha a NF-e de entrada pela chave (44 dígitos) ou pelo número, lê o XML, ou
//     escolhe nas "Entradas recentes"; a nota sem compra pode ser ligada a uma compra do mesmo
//     fornecedor (a compra lançada à mão) — tudo conferido no servidor (NotaDoFornecedor);
//   - com compra: mostra, por linha, comprado, vendido/ajustado, já devolvido (e em qual DC) e o
//     SALDO; a pessoa digita a quantidade até o saldo; várias devoluções parciais por compra;
//   - salva o rascunho NO SERVIDOR (o mesmo DC a cada salvamento; ?rascunho= retoma) e conclui;
//   - onda 6 (flag NFEBRASIL_DEVOLUCAO_COMPRA): painel "NF-e de devolução" com o regime e os parâmetros
//     (gravados na ocorrência) e "Emitir a NF-e ao concluir" — _components/PainelNfeRegistro.tsx;
//   - onda 7 (chave COMPRAS_DEVOLUCAO_EXPEDICAO): o local de onde cada item sai ("Sai de") e o bloco
//     "Financeiro" com o acerto combinado com o fornecedor — _components/AcertoFinanceiroCompra.tsx;
//   - onda 9 (chave DEVOLUCAO_DESVIOS): "Não é devolução?" no pé da seção 1 abre o painel de garantia ou
//     de remessa e retorno no modo compra (CFOPs do lado da empresa), que troca o corpo da seção 1 e a
//     lateral. Só informa — SellReturn/_components/desvios.tsx · UC-DCREG-22.
//
// REGRA MESTRE: a tela não decide valor nem estoque. O total ao lado vem do servidor (POST /previa,
// a mesma conta que grava); o saldo é conferido de novo no servidor, com as linhas da compra
// travadas. Quando o estoque sai (decisão 1): sem a chave da onda 7, ao concluir, do local da compra;
// com ela, pela NF-e de devolução autorizada (compra com nota) ou ao concluir (compra sem nota).
// Refs: Registrar.charter.md · Registrar.casos.md (UC-DCREG-*) · ADR 0465

import { useEffect, useMemo, useRef, useState, type FormEvent, type ReactNode } from 'react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { dadosDaTela } from '@/Lib/dados-da-tela';
import { Deferred, Head, Link, router } from '@inertiajs/react';
import { toast } from 'sonner';
import { FileText, Info, Link2, Package, Search, TriangleAlert, Upload } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import EmptyState from '@/Components/shared/EmptyState';
import { Grid, Inline, Stack } from '@/Components/layout';
import { AvisoConferencia, SecaoDevolucao } from '@/Pages/SellReturn/_components/secao';
import { fmtDataBr } from '@/Lib/datetime-br';
import { parseDecimalPtBR as numBR } from '@/Lib/numberPtBR';
import { fmtQtd } from '@/Pages/Sells/_components/v3/numeros';
import { buscar, enviar } from '@/Pages/SellReturn/Ocorrencias/_components/ocorrencia';
import PainelNfeRegistro from './_components/PainelNfeRegistro';
import { useEscolhaNfe, type FiscalCompra, type ParametrosFiscais } from './_components/fiscalCompra';
import AcertoFinanceiroCompra from './_components/AcertoFinanceiroCompra';
import { acertoCompleto, escolhaInicialAcerto, type EscolhaAcerto, type ExpedicaoDaTela } from './_components/acertoCompra';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { AsideDesvio, BlocoDesvio, PainelDesvio } from '@/Pages/SellReturn/_components/desvios';
import { subDoDesvio, tituloDoAside, type DesvioEscolhido, type Desvios } from '@/Pages/SellReturn/_components/desviosTipos';

// ──────────────────────────────────────────────────────────────
// TIPOS — paridade DevolucaoCompraController + NotaDoFornecedor
// ──────────────────────────────────────────────────────────────
interface CompraResumo {
  id: number;
  ref_no: string;
  data: string | null;
  status: string;
  recebida: boolean;
  fornecedor: string | null;
  total: number;
  total_texto: string;
  tem_nota: boolean;
}
interface Nota {
  chave: string;
  numero: string;
  serie: string;
  cnpj: string;
  fornecedor: string | null;
  emissao: string | null;
  valor: number | null;
  valor_texto: string | null;
  recebida: boolean;
  compra: CompraResumo | null;
  candidatas: CompraResumo[];
}
interface Linha {
  purchase_line_id: number;
  produto: string;
  sku: string | null;
  unidade: string;
  permite_decimal: boolean;
  comprado: number;
  vendido_ajustado: number;
  devolvido: number;
  saldo: number;
  /** Onda 7: até quanto volta saindo de um local que não é o da compra (o já vendido também conta). */
  saldo_outro_local: number;
  preco: number;
  preco_texto: string;
  ja_voltou: { numero: string; quantidade: number }[];
}
interface Compra {
  id: number;
  ref_no: string;
  data: string | null;
  status: string;
  recebida: boolean;
  fornecedor: string | null;
  cnpj: string | null;
  local: string | null;
  imposto: { nome: string; aliquota: number } | null;
  linhas: Linha[];
  tem_saldo: boolean;
}
interface Rascunho {
  id: number;
  numero: string;
  motivo_geral: string | null;
  itens: { purchase_line_id: number; quantidade: number; local_id?: number | null }[];
  frete_volta?: boolean | null;
  fiscal?: Partial<ParametrosFiscais> | null;
}
interface Props {
  compra: Compra | null;
  nota: Nota | null;
  recentes: Nota[] | null;
  rascunho: Rascunho | null;
  xml_guardado: boolean;
  /** Onda 6: null com a NF-e de devolução de compra desligada (ou sem permissão fiscal); adiada. */
  fiscal?: FiscalCompra | null;
  /** Onda 7: null/ausente com a chave da expedição e do acerto desligada. */
  expedicao?: ExpedicaoDaTela | null;
  /** Onda 9: painel "Não é devolução?"; null com a chave DEVOLUCAO_DESVIOS desligada. */
  desvios?: Desvios | null;
}
interface Previa {
  totais: { antes_imposto_texto: string; desconto_texto: string; desconto_valor: number; imposto_texto: string; acrescimos_texto: string; acrescimos_valor: number; total_texto: string; total: number };
}
interface Gravada {
  ocorrencia: { id: number; numero: string; estado: string; total: number };
  nfe: { ok: boolean; mensagem: string } | null;
}

const rotulo = 'text-[10.5px] font-semibold uppercase tracking-[.04em] text-[var(--text-dim)]';

function csrf(): string {
  return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
}

/** Chave de 44 dígitos em grupos de 4, como no DANFE. */
const chaveEmGrupos = (chave: string) => chave.replace(/(\d{4})(?=\d)/g, '$1 ');

// ──────────────────────────────────────────────────────────────
// ORIGEM — achar a nota de entrada
// ──────────────────────────────────────────────────────────────
function CartaoDaNota({ nota, onUsar }: { nota: Nota; onUsar: (compraId: number) => void }) {
  const [ligando, setLigando] = useState<number | null>(null);

  const ligar = async (compraId: number) => {
    setLigando(compraId);
    const r = await enviar<{ nota: Nota }>(`/purchase-return/compra/${compraId}/nota`, 'POST', { chave: nota.chave });
    setLigando(null);
    if (!r.ok) {
      toast.error(r.mensagem);
      return;
    }
    toast.success(`NF-e ${nota.numero} ligada à compra.`);
    onUsar(compraId);
  };

  return (
    <Stack gap={2} className="rounded-lg border border-[var(--border)] p-3 text-sm" data-contract="nota">
      <Inline justify="between" gap={2} wrap>
        <Stack gap={0}>
          <strong>
            NF-e {nota.numero} · série {nota.serie}
          </strong>
          <span className="text-xs text-muted-foreground">
            {nota.fornecedor ?? 'Fornecedor sem nome'} · emitida em {fmtDataBr(nota.emissao)}
            {nota.valor_texto ? ` · ${nota.valor_texto}` : ''}
          </span>
          <span className="font-mono text-[11px] text-muted-foreground">{chaveEmGrupos(nota.chave)}</span>
        </Stack>
        {nota.compra && (
          <Button type="button" onClick={() => onUsar(nota.compra!.id)} disabled={!nota.compra.recebida} data-contract="usar-nota">
            Usar esta nota
          </Button>
        )}
      </Inline>

      {nota.compra ? (
        <span className="text-xs text-muted-foreground">
          Compra {nota.compra.ref_no || `#${nota.compra.id}`} de {fmtDataBr(nota.compra.data)} · {nota.compra.total_texto}
          {!nota.compra.recebida && ' · a compra ainda não foi recebida: só compra recebida pode ser devolvida.'}
        </span>
      ) : nota.candidatas.length > 0 ? (
        <Stack gap={1} data-contract="candidatas">
          <span className="text-xs">Esta nota ainda não está em nenhuma compra. Ligue-a à compra que você lançou:</span>
          {nota.candidatas.map((c) => (
            <Inline key={c.id} justify="between" gap={2} className="rounded-md bg-[var(--bg-2)] px-2.5 py-1.5">
              <span className="text-xs">
                Compra <span className="font-mono font-semibold">{c.ref_no || `#${c.id}`}</span> · {fmtDataBr(c.data)} · {c.total_texto}
                {!c.recebida && ' · não recebida'}
              </span>
              <Button type="button" size="sm" variant="outline" disabled={ligando !== null} onClick={() => ligar(c.id)}>
                <Link2 className="size-3.5" /> Ligar a esta compra
              </Button>
            </Inline>
          ))}
        </Stack>
      ) : (
        <AvisoConferencia tom="warning" icone={<TriangleAlert />} titulo="Nota sem compra">
          Nenhuma compra deste fornecedor (mesmo CNPJ) está sem nota. Lance a compra antes de devolver, ou confira o CNPJ no cadastro do fornecedor.
        </AvisoConferencia>
      )}
    </Stack>
  );
}

/** Lateral do painel de desvios (`asideDesvio`), no tom da seção. */
function LateralDesvio({ desvios, escolhido }: { desvios: Desvios; escolhido: DesvioEscolhido }) {
  return (
    <SecaoDevolucao data-contract="lateral-desvio" titulo={tituloDoAside(escolhido)} sub="Fora da tela de devolução" icone={<Info />} tom="info">
      <AsideDesvio desvios={desvios} escolhido={escolhido} />
    </SecaoDevolucao>
  );
}

function Origem({ recentes, xmlGuardado, desvios }: { recentes: Nota[] | null; xmlGuardado: boolean; desvios: Desvios | null }) {
  const [desvio, setDesvio] = useState<DesvioEscolhido | null>(null);
  const [termo, setTermo] = useState('');
  const [procurando, setProcurando] = useState(false);
  const [achadas, setAchadas] = useState<{ notas: Nota[]; compras: CompraResumo[] } | null>(null);
  const [aviso, setAviso] = useState<string | null>(null);
  const arquivo = useRef<HTMLInputElement>(null);

  const usar = (compraId: number) => router.visit(`/purchase-return/compra/${compraId}`);

  const procurar = async (e: FormEvent) => {
    e.preventDefault();
    if (!termo.trim()) return;
    setProcurando(true);
    setAviso(null);
    const r = await buscar<{ notas: Nota[]; compras: CompraResumo[] }>(`/purchase-return/notas?q=${encodeURIComponent(termo.trim())}`);
    setProcurando(false);
    if (!r.ok || !r.dados) {
      toast.error(r.mensagem);
      return;
    }
    setAchadas(r.dados);
  };

  const lerXml = async (f: File | undefined) => {
    if (!f) return;
    setProcurando(true);
    setAviso(null);
    const corpo = new FormData();
    corpo.append('xml', f);
    try {
      const res = await fetch('/purchase-return/notas/xml', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf() },
        body: corpo,
      });
      const json = await res.json().catch(() => null);
      if (!res.ok) {
        const erros = json?.errors ? Object.values(json.errors as Record<string, string[]>).flat() : [];
        toast.error(String(json?.mensagem ?? erros[0] ?? `Não foi possível ler o XML (HTTP ${res.status}).`));
        return;
      }
      setAchadas({ notas: [json.nota as Nota], compras: [] });
      setAviso((json.aviso as string | null) ?? null);
    } catch {
      toast.error('Erro de rede. Tente de novo.');
    } finally {
      setProcurando(false);
      if (arquivo.current) arquivo.current.value = '';
    }
  };

  if (desvios && desvio) {
    return (
      <Grid gap={4} className="lg:grid-cols-[minmax(0,1fr)_320px]">
        <SecaoDevolucao data-contract="origem" passo={1} icone={<FileText />} titulo="Nota de entrada" sub={subDoDesvio(desvios)}>
          <PainelDesvio desvios={desvios} escolhido={desvio} onVoltar={() => setDesvio(null)} />
        </SecaoDevolucao>
        <LateralDesvio desvios={desvios} escolhido={desvio} />
      </Grid>
    );
  }

  return (
    <Stack gap={3}>
      <SecaoDevolucao data-contract="origem" passo={1} icone={<FileText />} titulo="Nota de entrada" sub="Ache a NF-e do fornecedor pela chave de acesso, pelo número ou pelo XML.">
        <Stack gap={3}>
          <form onSubmit={procurar} role="search">
            <Inline gap={2} wrap>
              <div className="relative min-w-64 flex-1">
                <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                <Input
                  className="cw-input-icon-left font-mono"
                  value={termo}
                  onChange={(e) => setTermo(e.target.value)}
                  placeholder="Chave de acesso (44 dígitos) ou número da nota"
                  aria-label="Chave de acesso ou número da nota"
                  data-contract="busca-nota"
                />
              </div>
              <Button type="submit" disabled={procurando || !termo.trim()}>
                Buscar nota
              </Button>
              <Button type="button" variant="outline" disabled={procurando} onClick={() => arquivo.current?.click()} data-contract="importar-xml">
                <Upload className="size-4" /> Importar XML
              </Button>
              <input ref={arquivo} type="file" accept=".xml,text/xml,application/xml" className="hidden" onChange={(e) => lerXml(e.target.files?.[0])} />
            </Inline>
          </form>
          {!xmlGuardado && (
            <span className="text-xs text-muted-foreground">O XML é só lido para achar a compra; a entrada por XML desta empresa ainda está desligada.</span>
          )}
          {aviso && (
            <AvisoConferencia tom="info" icone={<Info />} titulo="XML lido">
              {aviso}
            </AvisoConferencia>
          )}

          {achadas && (
            <Stack gap={2} data-contract="resultado">
              {achadas.notas.map((n) => (
                <CartaoDaNota key={n.chave} nota={n} onUsar={usar} />
              ))}
              {achadas.compras.map((c) => (
                <Inline key={c.id} justify="between" gap={2} className="rounded-lg border border-[var(--border)] p-3 text-sm" data-contract="compra-achada">
                  <span>
                    Compra <span className="font-mono font-semibold">{c.ref_no}</span> · {c.fornecedor ?? 'sem fornecedor'} · {fmtDataBr(c.data)} · {c.total_texto}
                    {!c.tem_nota && <span className="block text-xs text-muted-foreground">Sem NF-e ligada: dá para ligar na próxima tela.</span>}
                  </span>
                  <Button type="button" variant="outline" disabled={!c.recebida} onClick={() => usar(c.id)}>
                    Usar esta compra
                  </Button>
                </Inline>
              ))}
              {achadas.notas.length === 0 && achadas.compras.length === 0 && (
                <EmptyState
                  icon="search-x"
                  variant="search"
                  title="Nenhuma nota com esse número"
                  description="Confira a chave ou o número. A nota precisa estar numa compra ou nas notas recebidas desta empresa; o XML também serve."
                />
              )}
            </Stack>
          )}
          {desvios && <BlocoDesvio onEscolher={setDesvio} />}
        </Stack>
      </SecaoDevolucao>

      <SecaoDevolucao data-contract="recentes" icone={<Package />} tom="info" titulo="Entradas recentes" sub="As notas de entrada dos últimos meses." semPadding>
        <Deferred data="recentes" fallback={<p className="p-3 text-sm text-muted-foreground">Carregando entradas…</p>}>
          {recentes && recentes.length > 0 ? (
            <div className="overflow-x-auto">
              <table className="w-full text-[12.5px]" aria-label="Entradas recentes">
                <thead>
                  <tr className="border-b border-[var(--border)] bg-[var(--bg-2)] text-left text-[10.5px] uppercase tracking-[.04em] text-[var(--text-dim)] [&>th]:font-semibold">
                    <th className="px-2.5 py-2">Fornecedor</th>
                    <th className="px-2.5 py-2">NF-e</th>
                    <th className="px-2.5 py-2">Emissão</th>
                    <th className="px-2.5 py-2 text-right">Produtos + frete</th>
                    <th className="px-2.5 py-2" />
                  </tr>
                </thead>
                <tbody>
                  {recentes.map((n) => (
                    <tr key={n.chave} className="border-t border-[var(--border-2)]">
                      <td className="px-2.5 py-2">{n.fornecedor ?? '—'}</td>
                      <td className="px-2.5 py-2 font-mono">
                        {n.numero} · {n.serie}
                      </td>
                      <td className="px-2.5 py-2">{fmtDataBr(n.emissao)}</td>
                      <td className="px-2.5 py-2 text-right font-mono">{n.valor_texto ?? n.compra?.total_texto ?? '—'}</td>
                      <td className="px-2.5 py-2 text-right">
                        {n.compra ? (
                          <Button type="button" size="sm" variant="outline" disabled={!n.compra.recebida} onClick={() => usar(n.compra!.id)}>
                            Usar
                          </Button>
                        ) : (
                          <Button type="button" size="sm" variant="ghost" onClick={() => setAchadas({ notas: [{ ...n, candidatas: [] }], compras: [] })} title="Busque pela chave para ver as compras que podem receber esta nota">
                            Sem compra
                          </Button>
                        )}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          ) : (
            <p className="p-3 text-sm text-muted-foreground">Nenhuma entrada nos últimos meses. Busque pela chave ou pelo número.</p>
          )}
        </Deferred>
      </SecaoDevolucao>
    </Stack>
  );
}

// ──────────────────────────────────────────────────────────────
// NOTA DA COMPRA — mostrar ou ligar
// ──────────────────────────────────────────────────────────────
function NotaDaCompra({ compra, nota }: { compra: Compra; nota: Nota | null }) {
  const [chave, setChave] = useState('');
  const [ligando, setLigando] = useState(false);

  if (nota) {
    return (
      <Stack gap={0} data-contract="nota-da-compra">
        <span className={rotulo}>Nota de entrada</span>
        <strong>
          NF-e {nota.numero} · série {nota.serie}
        </strong>
        <span className="font-mono text-[11px] text-muted-foreground">{chaveEmGrupos(nota.chave)}</span>
      </Stack>
    );
  }

  const ligar = async (e: FormEvent) => {
    e.preventDefault();
    setLigando(true);
    const r = await enviar(`/purchase-return/compra/${compra.id}/nota`, 'POST', { chave });
    setLigando(false);
    if (!r.ok) {
      toast.error(r.mensagem);
      return;
    }
    toast.success('Nota ligada à compra.');
    router.reload({ only: ['nota'] });
  };

  return (
    <Stack gap={1} data-contract="ligar-nota">
      <span className={rotulo}>Nota de entrada</span>
      <span className="text-xs text-muted-foreground">Compra lançada sem a NF-e do fornecedor. Ligue a chave para a nota de devolução referenciar a entrada.</span>
      <form onSubmit={ligar}>
        <Inline gap={2}>
          <Input className="font-mono" value={chave} onChange={(e) => setChave(e.target.value)} placeholder="Chave de acesso (44 dígitos)" aria-label="Chave de acesso da nota de entrada" />
          <Button type="submit" variant="outline" disabled={ligando || chave.replace(/\D/g, '').length !== 44}>
            Ligar
          </Button>
        </Inline>
      </form>
    </Stack>
  );
}

// ──────────────────────────────────────────────────────────────
// ITENS — quantidade até o saldo
// ──────────────────────────────────────────────────────────────
function Itens({
  compra,
  nota,
  rascunho,
  fiscal,
  expedicao,
  desvios,
}: {
  compra: Compra;
  nota: Nota | null;
  rascunho: Rascunho | null;
  fiscal: FiscalCompra | null | undefined;
  expedicao: ExpedicaoDaTela | null | undefined;
  desvios: Desvios | null;
}) {
  const [desvio, setDesvio] = useState<DesvioEscolhido | null>(null);
  const comDesvio = desvios !== null && desvio !== null;
  const inicial = useMemo(() => {
    const m: Record<number, string> = {};
    for (const i of rascunho?.itens ?? []) m[i.purchase_line_id] = String(i.quantidade).replace('.', ',');
    return m;
  }, [rascunho]);
  const [qtd, setQtd] = useState<Record<number, string>>(inicial);
  const [motivo, setMotivo] = useState(rascunho?.motivo_geral ?? '');
  const [salva, setSalva] = useState<{ id: number; numero: string } | null>(rascunho ? { id: rascunho.id, numero: rascunho.numero } : null);
  const [enviando, setEnviando] = useState(false);
  const [previa, setPrevia] = useState<Previa['totais'] | null>(null);
  const [previaErro, setPreviaErro] = useState<string | null>(null);
  const nfe = useEscolhaNfe(fiscal, rascunho?.fiscal);
  // Onda 7: de onde cada item sai (padrão: o local da compra) e o acerto no Financeiro.
  const [locais, setLocais] = useState<Record<number, string>>(() => {
    const m: Record<number, string> = {};
    for (const i of rascunho?.itens ?? []) if (i.local_id) m[i.purchase_line_id] = String(i.local_id);
    return m;
  });
  const [acerto, setAcerto] = useState<EscolhaAcerto>(() => escolhaInicialAcerto(expedicao?.financeiro));
  // Há fornecedor que não devolve o frete: a pessoa escolhe por devolução (padrão: volta).
  const [freteVolta, setFreteVolta] = useState(rascunho?.frete_volta ?? true);
  const escolheFrete = expedicao?.frete_texto != null;
  const localDe = (linhaId: number): string => locais[linhaId] ?? String(expedicao?.local_padrao ?? '');

  // Saindo de outro local, a peça já vendida que voltou do cliente (garantia) também pode ser devolvida.
  const limiteDe = (l: Linha): number =>
    expedicao && Number(localDe(l.purchase_line_id)) !== expedicao.local_padrao ? l.saldo_outro_local : l.saldo;

  const itens = compra.linhas
    .map((l) => ({ purchase_line_id: l.purchase_line_id, quantidade: numBR(qtd[l.purchase_line_id] ?? '') }))
    .filter((i) => i.quantidade > 0);
  const acimaDoSaldo = compra.linhas.filter((l) => numBR(qtd[l.purchase_line_id] ?? '') > limiteDe(l) + 0.00001);
  const locaisDosItens = Object.fromEntries(itens.map((i) => [i.purchase_line_id, Number(localDe(i.purchase_line_id)) || null]));
  const pedido = JSON.stringify(expedicao ? { itens, locais: locaisDosItens, ...(escolheFrete ? { frete_volta: freteVolta } : {}) } : { itens });

  // A conta é do servidor: a prévia usa a mesma rotina que grava (OcorrenciaDevolucaoCompra::simular).
  useEffect(() => {
    setPreviaErro(null);
    if (itens.length === 0 || acimaDoSaldo.length > 0) {
      setPrevia(null);
      return;
    }
    const espera = window.setTimeout(async () => {
      const r = await enviar<Previa>(`/purchase-return/compra/${compra.id}/previa`, 'POST', JSON.parse(pedido));
      if (r.ok && r.dados) setPrevia(r.dados.totais);
      else setPreviaErro(r.mensagem);
    }, 350);
    return () => window.clearTimeout(espera);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [pedido, compra.id]);

  const tudo = () => {
    const m: Record<number, string> = {};
    for (const l of compra.linhas) if (limiteDe(l) > 0) m[l.purchase_line_id] = String(limiteDe(l)).replace('.', ',');
    setQtd(m);
  };

  const gravar = async (concluir: boolean) => {
    setEnviando(true);
    const r = await enviar<Gravada>(`/purchase-return/compra/${compra.id}/${concluir ? 'concluir' : 'rascunho'}`, 'POST', {
      itens,
      motivo_geral: motivo.trim() || null,
      rascunho_id: salva?.id ?? null,
      ...(nfe.escolha.fiscal ? { fiscal: nfe.escolha.fiscal, emitir_nfe: nfe.escolha.emitir } : {}),
      ...(expedicao
        ? {
            locais: locaisDosItens,
            ...(escolheFrete ? { frete_volta: freteVolta } : {}),
            ...(concluir && acerto.opcao
              ? { financeiro: { opcao: acerto.opcao, forma: acerto.opcao === 'receber' ? acerto.forma : null, vencimento: acerto.opcao === 'receber' ? acerto.vencimento : null } }
              : {}),
          }
        : {}),
    });
    setEnviando(false);
    if (!r.ok || !r.dados) {
      toast.error(r.mensagem);
      return;
    }
    const oc = r.dados.ocorrencia;
    if (!concluir) {
      setSalva({ id: oc.id, numero: oc.numero });
      toast.success(`Rascunho ${oc.numero} salvo.`);
      return;
    }
    toast.success(
      !expedicao
        ? `${oc.numero} concluída. A mercadoria saiu do estoque ${compra.local ? `de ${compra.local}` : 'da loja da compra'}.`
        : oc.estado === 'expedida'
          ? `${oc.numero} concluída e expedida: a mercadoria saiu do estoque.`
          : `${oc.numero} concluída. A mercadoria sai do estoque, e o acerto entra no Financeiro, quando a NF-e de devolução for autorizada.`,
    );
    if (r.dados.nfe) {
      if (r.dados.nfe.ok) toast.success(r.dados.nfe.mensagem);
      else toast.error(`A devolução foi salva, mas a NF-e não saiu: ${r.dados.nfe.mensagem}`);
    }
    router.visit(`/purchase-return?ver=${oc.id}`);
  };

  const podeGravar = itens.length > 0 && acimaDoSaldo.length === 0 && !enviando;
  // Com a onda 7, concluir pede o acerto combinado com o fornecedor (o rascunho, não).
  const podeConcluir = podeGravar && (!expedicao || acertoCompleto(acerto));

  return (
    <Grid gap={4} className="mt-4 lg:grid-cols-[minmax(0,1fr)_320px]">
      <Stack gap={3} className="min-w-0">
        <SecaoDevolucao data-contract="compra-origem" passo={1} icone={<FileText />} titulo="Origem da devolução" sub={desvios && desvio ? subDoDesvio(desvios) : 'A compra recebida e a nota de entrada do fornecedor.'}>
          {desvios && desvio ? (
            <PainelDesvio desvios={desvios} escolhido={desvio} onVoltar={() => setDesvio(null)} />
          ) : (
          <>
          <Grid min="sm" gap={4} className="text-sm">
            <Stack gap={0}>
              <span className={rotulo}>Compra</span>
              <Link href={`/purchases/${compra.id}`} className="font-mono font-semibold">
                {compra.ref_no || `#${compra.id}`}
              </Link>
              <span className="text-xs text-muted-foreground">Lançada em {compra.data ?? '—'}</span>
            </Stack>
            <Stack gap={0}>
              <span className={rotulo}>Fornecedor</span>
              <strong className="break-words">{compra.fornecedor ?? '—'}</strong>
              {compra.cnpj && <span className="font-mono text-xs text-muted-foreground">{compra.cnpj}</span>}
            </Stack>
            <Stack gap={0}>
              <span className={rotulo}>Sai do estoque de</span>
              <strong className="break-words">{expedicao ? 'A loja de cada item' : (compra.local ?? '—')}</strong>
              <span className="text-xs text-muted-foreground" data-contract="quando-sai">
                {expedicao ? (expedicao.modo === 'nota' ? 'Na autorização da NF-e de devolução' : 'Ao concluir') : 'Ao concluir'}
              </span>
            </Stack>
            <NotaDaCompra compra={compra} nota={nota} />
          </Grid>
          <Inline justify="end" className="mt-2">
            <Button asChild variant="ghost" size="sm">
              <Link href="/purchase-return/nova">{nota ? 'Trocar nota' : 'Escolher outra compra'}</Link>
            </Button>
          </Inline>
          {desvios && <BlocoDesvio onEscolher={setDesvio} />}
          </>
          )}
        </SecaoDevolucao>

        {!comDesvio && (
        <SecaoDevolucao
          data-contract="itens"
          passo={2}
          icone={<Package />}
          tom="success"
          titulo="Itens que voltam ao fornecedor"
          sub={
            expedicao
              ? 'Até o saldo de cada linha. Peça vendida que o cliente devolveu: escolha em "Sai de" a loja onde ela está.'
              : 'Até o saldo de cada linha: o comprado menos o vendido, o ajustado e o que já foi devolvido.'
          }
          semPadding
          direita={
            <Inline gap={1}>
              <Button type="button" variant="outline" size="sm" onClick={tudo} disabled={!compra.tem_saldo} data-contract="devolver-tudo">
                Devolver todo o saldo
              </Button>
              <Button type="button" variant="ghost" size="sm" onClick={() => setQtd({})}>
                Limpar
              </Button>
            </Inline>
          }
        >
          <div className="overflow-x-auto">
            <table className="w-full text-[12.5px]" aria-label="Itens da compra, saldo e a quantidade a devolver">
              <thead>
                <tr className="border-b border-[var(--border)] bg-[var(--bg-2)] text-left text-[10.5px] uppercase tracking-[.04em] text-[var(--text-dim)] [&>th]:font-semibold">
                  <th className="px-2.5 py-2">Item</th>
                  <th className="px-2.5 py-2 text-right">Comprado</th>
                  <th className="px-2.5 py-2 text-right">Vendido/ajustado</th>
                  <th className="px-2.5 py-2 text-right">Já devolvido</th>
                  <th className="px-2.5 py-2 text-right">Saldo</th>
                  <th className="px-2.5 py-2 text-right">Preço</th>
                  {expedicao && <th className="px-2.5 py-2">Sai de</th>}
                  <th className="px-2.5 py-2 text-right">Devolver</th>
                </tr>
              </thead>
              <tbody>
                {compra.linhas.map((l) => {
                  const valor = qtd[l.purchase_line_id] ?? '';
                  const limite = limiteDe(l);
                  const acima = numBR(valor) > limite + 0.00001;
                  return (
                    <tr key={l.purchase_line_id} className={`border-t border-[var(--border-2)] align-top ${l.saldo_outro_local <= 0 ? 'text-[var(--text-dim)]' : ''}`} data-contract="linha">
                      <td className="px-2.5 py-2">
                        <strong className="block break-words">{l.produto}</strong>
                        {l.sku && <span className="block font-mono text-xs text-[var(--text-dim)]">{l.sku}</span>}
                        {l.ja_voltou.length > 0 && (
                          <span className="block text-xs text-[var(--text-dim)]" data-contract="ja-voltou">
                            {l.ja_voltou.map((j) => `${fmtQtd(j.quantidade)} na ${j.numero}`).join(' · ')}
                          </span>
                        )}
                      </td>
                      <td className="px-2.5 py-2 text-right font-mono">
                        {fmtQtd(l.comprado)} {l.unidade}
                      </td>
                      <td className="px-2.5 py-2 text-right font-mono">{fmtQtd(l.vendido_ajustado)}</td>
                      <td className="px-2.5 py-2 text-right font-mono">{fmtQtd(l.devolvido)}</td>
                      <td className="px-2.5 py-2 text-right font-mono font-semibold">
                        {fmtQtd(l.saldo)}
                        {expedicao && l.saldo_outro_local > l.saldo && (
                          <span className="block font-sans text-xs font-normal text-[var(--text-dim)]" data-contract="saldo-outro-local">
                            até {fmtQtd(l.saldo_outro_local)} se a peça estiver em outra loja
                          </span>
                        )}
                      </td>
                      <td className="px-2.5 py-2 text-right font-mono whitespace-nowrap">{l.preco_texto}</td>
                      {expedicao && (
                        <td className="px-2.5 py-2" data-contract="local-saida">
                          <Select value={localDe(l.purchase_line_id)} onValueChange={(v) => setLocais((m) => ({ ...m, [l.purchase_line_id]: v }))} disabled={l.saldo_outro_local <= 0}>
                            <SelectTrigger className="h-[35px] w-40" aria-label={`Loja de onde ${l.produto} sai`}>
                              <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                              {expedicao.locais.map((loc) => (
                                <SelectItem key={loc.id} value={String(loc.id)}>
                                  {loc.nome}
                                </SelectItem>
                              ))}
                            </SelectContent>
                          </Select>
                        </td>
                      )}
                      <td className="px-2.5 py-2 text-right">
                        <Input
                          inputMode={l.permite_decimal ? 'decimal' : 'numeric'}
                          className={`ml-auto h-[35px] w-24 text-right font-mono ${acima ? 'border-destructive' : ''}`}
                          value={valor}
                          disabled={limite <= 0 && valor === ''}
                          onChange={(e) => setQtd((m) => ({ ...m, [l.purchase_line_id]: e.target.value }))}
                          aria-label={`Quantidade de ${l.produto} a devolver`}
                          aria-invalid={acima || undefined}
                          data-contract="quantidade"
                        />
                        {acima && <span className="block text-xs text-destructive">Saldo {fmtQtd(limite)}</span>}
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        </SecaoDevolucao>
        )}
      </Stack>

      {desvios && desvio ? (
        <LateralDesvio desvios={desvios} escolhido={desvio} />
      ) : (
      <Stack gap={3} data-contract="painel">
        <SecaoDevolucao titulo="Valor que volta" sub="Conta do servidor, a mesma que grava." icone={<Info />} tom="info">
          <Stack gap={3}>
            {previa ? (
              <Grid asChild cols={2} gap={1} className="text-sm">
                <dl data-contract="totais">
                  <dt className="text-muted-foreground">Itens</dt>
                  <dd className="text-right font-mono">{previa.antes_imposto_texto}</dd>
                  {previa.desconto_valor > 0 && (
                    <>
                      <dt className="text-muted-foreground">Desconto da compra (proporcional)</dt>
                      <dd className="text-right font-mono">− {previa.desconto_texto}</dd>
                    </>
                  )}
                  <dt className="text-muted-foreground">{compra.imposto ? `Imposto (${compra.imposto.nome})` : 'Imposto'}</dt>
                  <dd className="text-right font-mono">{previa.imposto_texto}</dd>
                  {previa.acrescimos_valor > 0 && (
                    <>
                      <dt className="text-muted-foreground">{escolheFrete && !freteVolta ? 'Despesas da compra (proporcional)' : 'Frete e despesas da compra (proporcional)'}</dt>
                      <dd className="text-right font-mono">{previa.acrescimos_texto}</dd>
                    </>
                  )}
                  <dt className="font-semibold">Total</dt>
                  <dd className="text-right font-mono font-semibold">{previa.total_texto}</dd>
                </dl>
              </Grid>
            ) : (
              <span className="text-sm text-muted-foreground">{previaErro ?? 'Digite as quantidades para ver o valor.'}</span>
            )}
            {escolheFrete && (
              <Inline gap={2} className="items-start" data-contract="frete-volta">
                <Checkbox id="frete-volta" checked={freteVolta} onCheckedChange={(v) => setFreteVolta(v === true)} />
                <Label htmlFor="frete-volta" className="font-normal">
                  {/* Um filho só: o Label do DS é flex e poria o título e a explicação lado a lado. */}
                  <span className="text-sm">
                    O fornecedor devolve o frete
                    <span className="block text-xs text-muted-foreground">
                      Frete da compra: {expedicao?.frete_texto}. Volta só a parte do que está sendo devolvido.
                    </span>
                  </span>
                </Label>
              </Inline>
            )}
            <Stack gap={1}>
              <Label htmlFor="motivo-geral">Motivo</Label>
              <Input id="motivo-geral" className="h-[35px]" value={motivo} maxLength={191} onChange={(e) => setMotivo(e.target.value)} placeholder="Ex.: avaria, item errado (opcional)" />
            </Stack>
            {salva && (
              <p className="text-xs text-muted-foreground" data-contract="rascunho-salvo">
                Rascunho {salva.numero} salvo. Salvar de novo atualiza o mesmo número.
              </p>
            )}
            <AvisoConferencia tom="warning" icone={<TriangleAlert />} titulo="Estoque">
              {expedicao
                ? expedicao.texto
                : `Ao concluir, a mercadoria sai do estoque e a devolução da compra soma este valor para o fornecedor pagar.${fiscal ? '' : ' A NF-e de devolução vem na próxima etapa.'}`}
            </AvisoConferencia>
            <Inline gap={2} wrap>
              <Button type="button" variant="outline" disabled={!podeGravar} onClick={() => gravar(false)} data-contract="salvar-rascunho">
                Salvar rascunho
              </Button>
              <Button type="button" disabled={!podeConcluir} onClick={() => gravar(true)} data-contract="concluir">
                Concluir devolução
              </Button>
            </Inline>
          </Stack>
        </SecaoDevolucao>
        {expedicao && <AcertoFinanceiroCompra situacao={expedicao.financeiro} escolha={acerto} onChange={setAcerto} valorTexto={previa?.total_texto ?? null} />}
        <Deferred data="fiscal" fallback={<span className="text-xs text-muted-foreground">Carregando a NF-e de devolução…</span>}>
          {fiscal ? (
            <PainelNfeRegistro
              fiscal={fiscal}
              compraId={compra.id}
              valor={nfe.valor}
              onChange={nfe.setValor}
              emitir={nfe.emitir}
              onEmitir={nfe.setEmitir}
            />
          ) : (
            <></>
          )}
        </Deferred>
      </Stack>
      )}
    </Grid>
  );
}

// ──────────────────────────────────────────────────────────────
// PÁGINA
// ──────────────────────────────────────────────────────────────
const tituloDaDevolucao = (compra: Props['compra'], rascunho: Props['rascunho']) =>
  compra && rascunho ? `Devolução ${rascunho.numero}` : 'Nova devolução de compra';

export default function RegistrarDevolucaoCompra({ compra, nota, recentes, rascunho, xml_guardado, fiscal, expedicao, desvios = null }: Props) {
  const titulo = tituloDaDevolucao(compra, rascunho);

  return (
    <>
      <Head title={titulo} />
      <div data-contract="cabecalho">
        <PageHeader
          title={titulo}
          subtitle={compra ? `Compra ${compra.ref_no || `#${compra.id}`} · ${compra.fornecedor ?? 'sem fornecedor'}` : 'Comece pela nota de entrada do fornecedor'}
          actions={
            <Button asChild variant="outline">
              <Link href="/purchase-return">Voltar à lista</Link>
            </Button>
          }
        />
      </div>

      <div className="px-6 pb-6">
        {!compra ? (
          <div className="mt-4">
            <Origem recentes={recentes} xmlGuardado={xml_guardado} desvios={desvios} />
          </div>
        ) : !compra.recebida ? (
          <div className="mt-4" data-contract="nao-recebida">
            <EmptyState icon="package" title="A compra ainda não foi recebida" description="Só a compra recebida pode ser devolvida: a mercadoria precisa ter entrado no estoque." />
          </div>
        ) : !compra.tem_saldo && !rascunho ? (
          <div className="mt-4" data-contract="sem-saldo">
            <EmptyState
              icon="check"
              title="Tudo desta compra já voltou ou foi usado"
              description="Não sobra saldo: o comprado já foi vendido, ajustado ou devolvido. As devoluções desta compra estão na lista."
            />
          </div>
        ) : (
          <Itens compra={compra} nota={nota} rascunho={rascunho} fiscal={fiscal} expedicao={expedicao} desvios={desvios} />
        )}
      </div>
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
RegistrarDevolucaoCompra.layout = (page: ReactNode) => {
  const { compra, rascunho } = dadosDaTela<Props>(page);
  return (
    <AppShellV2
      title={tituloDaDevolucao(compra, rascunho)}
      breadcrumbItems={[{ label: 'Compras' }, { label: 'Devoluções', href: '/purchase-return' }, { label: 'Registrar' }]}
    >
      {page}
    </AppShellV2>
  );
};
