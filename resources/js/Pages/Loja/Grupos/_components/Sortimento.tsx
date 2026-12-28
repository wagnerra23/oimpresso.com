// As peças de um grupo: marcar põe em todas as lojas dele, desmarcar tira. Só vai ao servidor o que a pessoa mexeu.
import { useCallback, useEffect, useState } from 'react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import { EscolhaDoFiltro } from '../../_shared/Filtros';
import Tabela from '../../_shared/Tabela';
import { primeiroErro, qtd, semVazios } from '../../_shared/texto';

interface Peca { id: number; nome: string; sku: string; em: 'todas' | 'algumas' | 'nenhuma'; saldo: number }

export default function Sortimento({ grupo, categorias, colecoes }: { grupo: { id: number; nome: string }; categorias: Record<string, string>; colecoes: string[] }) {
  const [filtro, setFiltro] = useState<{ categoria: string | null; colecao: string | null; busca: string }>({ categoria: null, colecao: null, busca: '' });
  const [lista, setLista] = useState<{ pecas: Peca[]; cortou: boolean } | null>(null);
  const [mexidas, setMexidas] = useState<Record<number, boolean>>({});
  const [aviso, setAviso] = useState<{ erro: boolean; texto: string } | null>(null);
  const [ocupado, setOcupado] = useState(false);

  const carregar = useCallback(async (sinal?: AbortSignal) => {
    try {
      const r = await fetch(`/loja/grupos/${grupo.id}/sortimento?${new URLSearchParams(semVazios(filtro) as Record<string, string>)}`, { headers: { Accept: 'application/json' }, signal: sinal });
      if (!r.ok) throw new Error();
      setLista((await r.json()) as { pecas: Peca[]; cortou: boolean });
      setMexidas({});
    } catch (e) {
      if ((e as Error).name !== 'AbortError') setAviso({ erro: true, texto: 'Não deu para carregar as peças. Tente de novo.' });
    }
  }, [grupo.id, filtro]);
  useEffect(() => {
    const corta = new AbortController();
    const t = window.setTimeout(() => void carregar(corta.signal), 250);
    return () => { window.clearTimeout(t); corta.abort(); };
  }, [carregar]);

  const marcada = (p: Peca) => mexidas[p.id] ?? p.em === 'todas';
  const entram = Object.keys(mexidas).filter((id) => mexidas[Number(id)]).map(Number);
  const saem = Object.keys(mexidas).filter((id) => !mexidas[Number(id)]).map(Number);
  async function gravar() {
    setOcupado(true);
    const r = await enviarJson<{ entraram: number; sairam: number; ficaram: string[] }>(`/loja/grupos/${grupo.id}/sortimento`, { entram, saem });
    setOcupado(false);
    if (!r.ok) { setAviso({ erro: true, texto: primeiroErro(r.erros) }); return; }
    setAviso({ erro: false, texto: `Pronto: ${r.dados.entraram} inclusões e ${r.dados.sairam} retiradas nas lojas do grupo.${r.dados.ficaram.length ? ` Ainda têm saldo e ficaram na loja: ${r.dados.ficaram.join(', ')}.` : ''}` });
    await carregar();
  }
  return (
    <Stack gap={3} align="stretch">
      <Inline gap={3} align="end" wrap>
        {colecoes.length > 0 && <EscolhaDoFiltro rotulo="Coleção" valor={filtro.colecao} opcoes={colecoes.map((c) => ({ id: c, nome: c }))} todas="Todas" mudar={(colecao) => setFiltro({ ...filtro, colecao })} />}
        {Object.keys(categorias).length > 0 && <EscolhaDoFiltro rotulo="Categoria" valor={filtro.categoria} opcoes={categorias} todas="Todas" mudar={(categoria) => setFiltro({ ...filtro, categoria })} />}
        <Stack gap={1} align="start"><Label htmlFor="sort-busca">Peça</Label><Input id="sort-busca" type="search" className="w-52!" placeholder="Nome ou código" value={filtro.busca} onChange={(e) => setFiltro({ ...filtro, busca: e.target.value })} /></Stack>
      </Inline>
      {lista?.cortou && <p className="text-sm">Mostrando as primeiras {lista.pecas.length} peças. Use os filtros para ver as outras.</p>}
      {lista && lista.pecas.length === 0 && <p className="text-sm text-muted-foreground">Nenhuma peça com este filtro.</p>}
      {lista && lista.pecas.length > 0 && (
        <Tabela legenda={`Peças do grupo ${grupo.nome}`} linhas={lista.pecas} chave={(p) => p.id} colunas={[
          { titulo: 'No grupo', ver: (p) => <Checkbox aria-label={`${p.nome} no grupo`} checked={marcada(p)} onCheckedChange={(v) => setMexidas((m) => {
            const novo = { ...m };
            // Voltou ao que era: não é mudança. "Em algumas" não é igual a marcado nem a desmarcado.
            if ((v === true && p.em === 'todas') || (v !== true && p.em === 'nenhuma')) delete novo[p.id]; else novo[p.id] = v === true;
            return novo;
          })} /> },
          { titulo: 'Peça', ver: (p) => <>{p.nome} <span className="font-mono text-xs text-muted-foreground">{p.sku}</span> {p.em === 'algumas' && mexidas[p.id] === undefined && <Badge variant="secondary">Em algumas lojas</Badge>}</> },
          { titulo: 'Saldo no grupo', numero: true, ver: (p) => qtd(p.saldo) },
        ]} />
      )}
      <Inline gap={3} wrap>
        <Button disabled={ocupado || (entram.length === 0 && saem.length === 0)} onClick={() => void gravar()}>Gravar sortimento ({entram.length + saem.length})</Button>
        <span className="text-xs text-muted-foreground">Peça fora do sortimento não aparece no caixa das lojas do grupo.</span>
      </Inline>
      {aviso && <p role={aviso.erro ? 'alert' : 'status'} className={aviso.erro ? 'text-sm text-destructive' : 'text-sm'}>{aviso.texto}</p>}
    </Stack>
  );
}
