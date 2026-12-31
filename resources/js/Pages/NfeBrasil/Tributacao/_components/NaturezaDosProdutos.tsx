/**
 * Mercadoria ou serviço, produto por produto (UC-NFTR-110). É o que decide se a venda sai em NF-e, em NFS-e ou nas duas.
 * A pessoa busca, marca e escolhe; a fonte vai pronta, e a escolha entra na lista que o contador aprova.
 */
import { useCallback, useEffect, useState } from 'react';
import { toast } from 'sonner';

import { Inline } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { BuscaDeServico, type Servico } from '@/Pages/Fiscal/_components/ServicoDaNfse';

interface Produto { id: number; nome: string; sku: string | null; categoria: string | null; natureza: 'mercadoria' | 'servico' | 'pendente' | null; codigo: string | null }
interface Resposta { produtos: Produto[]; achados: number; totais: Record<'todos' | 'servico' | 'mercadoria' | 'pendente' | 'sem', number> }
type Filtro = '' | 'pendente' | 'sem' | 'servico' | 'mercadoria';

const csrf = () => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
const FILTROS: Array<[Filtro, string, keyof Resposta['totais']]> = [['', 'Todos', 'todos'], ['pendente', 'A decidir', 'pendente'], ['sem', 'Sem escolha', 'sem'], ['servico', 'Serviço', 'servico'], ['mercadoria', 'Mercadoria', 'mercadoria']];

function saiEm(p: Produto): string {
  if (p.natureza === 'servico') return `Serviço${p.codigo ? ` ${p.codigo}` : ''}: sai na NFS-e`;
  if (p.natureza === 'pendente') return 'A decidir: a venda espera';
  return p.natureza === 'mercadoria' ? 'Mercadoria: sai na NF-e' : 'Sem escolha: sai na NF-e';
}

export default function NaturezaDosProdutos() {
  const [q, setQ] = useState('');
  const [filtro, setFiltro] = useState<Filtro>('');
  const [r, setR] = useState<Resposta | null>(null);
  const [falhou, setFalhou] = useState(false);
  const [marcados, setMarcados] = useState<Set<number>>(new Set());
  const [servico, setServico] = useState<Servico | null>(null);
  const [comoServico, setComoServico] = useState(false);
  const [salvando, setSalvando] = useState(false);
  const [erro, setErro] = useState<string | null>(null);

  const carregar = useCallback((sinal?: AbortSignal) => {
    fetch(`/nfe-brasil/tributacao/naturezas-dos-produtos?q=${encodeURIComponent(q.trim())}&situacao=${filtro}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: sinal })
      .then((x) => (x.ok ? x.json() : Promise.reject(new Error(String(x.status)))))
      .then((j: Resposta) => { setR(j); setFalhou(false); })
      .catch(() => { if (!sinal?.aborted) setFalhou(true); });
  }, [q, filtro]);
  useEffect(() => {
    const ctrl = new AbortController();
    const t = setTimeout(() => carregar(ctrl.signal), 250);
    return () => { clearTimeout(t); ctrl.abort(); };
  }, [carregar]);
  // Veio do botão de uma recusa: a tela já abre neste quadro.
  useEffect(() => {
    if (new URLSearchParams(window.location.search).get('aba') === 'produtos') document.getElementById('produtos')?.scrollIntoView?.({ block: 'start' });
  }, []);

  const marcar = (id: number) => setMarcados((m) => {
    const n = new Set(m);
    if (!n.delete(id)) n.add(id);
    return n;
  });
  const visiveis = r?.produtos ?? [];
  const todosMarcados = visiveis.length > 0 && visiveis.every((p) => marcados.has(p.id));

  const salvar = async (natureza: 'mercadoria' | 'servico') => {
    setSalvando(true);
    setErro(null);
    try {
      const x = await fetch('/nfe-brasil/tributacao/naturezas-dos-produtos', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() },
        body: JSON.stringify({ produtos: [...marcados], natureza, servico: natureza === 'servico' ? servico?.codigo : null }),
      });
      const j = await x.json().catch(() => null);
      if (!x.ok) {
        setErro(j?.errors ? (Object.values(j.errors)[0] as string[])[0] ?? null : j?.message ?? 'Nada foi salvo. Tente de novo.');
        return;
      }
      toast.success(j.message);
      setMarcados(new Set());
      setComoServico(false);
      carregar();
    } catch {
      setErro('Sem conexão. Nada foi salvo.');
    } finally {
      setSalvando(false);
    }
  };

  return (
    <Card id="produtos" data-contract="natureza-dos-produtos" style={{ scrollMarginTop: 80 }}>
      <CardHeader className="pb-3">
        <CardTitle className="text-base">Mercadoria ou serviço</CardTitle>
        <p className="text-xs text-muted-foreground">
          Marque os produtos e diga o que são. Feito sob encomenda para quem vai usar, como placa, banner e adesivo, em regra é serviço (NFS-e).
          O que o cliente vai revender ou usar como embalagem é mercadoria (NF-e). Sem escolha, sai na NF-e.
        </p>
      </CardHeader>
      <CardContent className="space-y-3">
        <Inline wrap align="stretch">
          <Input aria-label="Buscar produto" placeholder="Nome, código ou categoria" value={q} onChange={(e) => setQ(e.target.value)} className="max-w-xs" />
          {FILTROS.map(([f, rotulo, chave]) => (
            <Button key={f} type="button" size="sm" variant={filtro === f ? 'default' : 'outline'} aria-pressed={filtro === f} onClick={() => setFiltro(f)}>
              {rotulo}{r ? ` · ${r.totais[chave]}` : ''}
            </Button>
          ))}
        </Inline>

        {falhou && <p role="alert" className="text-sm text-destructive">A lista não abriu. <button type="button" className="underline" onClick={() => carregar()}>Tentar de novo</button></p>}
        {r && visiveis.length === 0 && <p className="text-sm text-muted-foreground">Nenhum produto aqui.</p>}
        {visiveis.length > 0 && (
          <div className="max-h-96 overflow-y-auto rounded-md border border-border">
            <Inline asChild gap={3} className="min-h-11 border-b border-border px-3 text-xs text-muted-foreground">
              <label>
                <Checkbox checked={todosMarcados} onCheckedChange={() => setMarcados(todosMarcados ? new Set() : new Set([...marcados, ...visiveis.map((p) => p.id)]))} />
                Marcar os {visiveis.length} desta lista
              </label>
            </Inline>
            {visiveis.map((p) => (
              <Inline asChild key={p.id} gap={3} className="min-h-11 border-b border-border px-3 py-1 text-sm last:border-0">
                <label>
                  <Checkbox checked={marcados.has(p.id)} onCheckedChange={() => marcar(p.id)} aria-label={p.nome} />
                  <span className="min-w-0 flex-1">
                    <span className="block truncate">{p.nome}</span>
                    <span className="block truncate text-xs text-muted-foreground">{[p.categoria, p.sku].filter(Boolean).join(' · ')}</span>
                  </span>
                  <span className={'shrink-0 text-xs ' + (p.natureza === 'pendente' ? 'text-destructive' : 'text-muted-foreground')}>{saiEm(p)}</span>
                </label>
              </Inline>
            ))}
          </div>
        )}
        {r && r.achados > visiveis.length && <p className="text-xs text-muted-foreground">Mostrando {visiveis.length} de {r.achados}. Busque pelo nome para achar os outros.</p>}

        {marcados.size > 0 && (
          <div className="rounded-md border border-border p-3" role="group" aria-label="O que são os marcados">
            <p className="mb-2 text-sm"><b>{marcados.size}</b> {marcados.size === 1 ? 'produto marcado' : 'produtos marcados'}. São:</p>
            {comoServico && (
              <div className="mb-3 max-w-md">
                <label htmlFor="natureza-servico" className="mb-1 block text-xs font-medium">Qual serviço?</label>
                <BuscaDeServico id="natureza-servico" servico={servico} onServico={setServico} />
              </div>
            )}
            {erro && <p role="alert" className="mb-2 text-sm text-destructive">{erro}</p>}
            <Inline wrap align="stretch">
              {comoServico ? (
                <>
                  <Button type="button" size="sm" disabled={salvando || !servico} onClick={() => void salvar('servico')}>{salvando ? 'Salvando…' : 'Salvar como serviço'}</Button>
                  <Button type="button" size="sm" variant="ghost" disabled={salvando} onClick={() => setComoServico(false)}>Voltar</Button>
                </>
              ) : (
                <>
                  <Button type="button" size="sm" variant="outline" disabled={salvando} onClick={() => setComoServico(true)}>Serviço</Button>
                  <Button type="button" size="sm" variant="outline" disabled={salvando} onClick={() => void salvar('mercadoria')}>{salvando ? 'Salvando…' : 'Mercadoria'}</Button>
                </>
              )}
            </Inline>
          </div>
        )}
      </CardContent>
    </Card>
  );
}
